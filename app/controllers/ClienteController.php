<?php
/**
 * Archivo: ClienteController.php
 * Modulo: Cliente
 * Responsable: Esteban Montero
 * Descripcion: Controla la busqueda y directorio de empresas (RF-09, RF-10),
 *              la generacion y consulta de proformas (RF-11, RF-12, RF-13),
 *              las solicitudes de servicio y su cancelacion (RF-14, RF-15),
 *              las resenas post-servicio (RF-17, RF-18) y el formulario de
 *              contacto a soporte (RF-25).
 *              Las operaciones principales usan los procedimientos almacenados
 *              sp_generar_proforma, sp_crear_solicitud y
 *              sp_calcular_calificacion_promedio.
 *              Las consultas viven en los modelos Proforma, Solicitud, Resena,
 *              Notificacion y Empresa; los correos se envian con Mailer.
 */

require_once __DIR__ . '/AuthController.php';
require_once __DIR__ . '/../models/Empresa.php';
require_once __DIR__ . '/../models/Tarifa.php';
require_once __DIR__ . '/../models/Proforma.php';
require_once __DIR__ . '/../models/Solicitud.php';
require_once __DIR__ . '/../models/Resena.php';
require_once __DIR__ . '/../models/Notificacion.php';
require_once __DIR__ . '/../services/Mailer.php';

// Escapa texto para imprimirlo de forma segura dentro del HTML
if (!function_exists('h')) {
    function h($valor): string
    {
        return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

// Da formato de colones a un monto (ej. 125000 -> ₡125.000,00)
if (!function_exists('colones')) {
    function colones($monto): string
    {
        return '₡' . number_format((float) $monto, 2, ',', '.');
    }
}

class ClienteController
{
    // Dias que una proforma se mantiene vigente antes de expirar (RF-13)
    public const DIAS_VIGENCIA_PROFORMA = 15;

    // Correo que recibe los mensajes del formulario de contacto (RF-25)
    public const CORREO_SOPORTE = 'soporte@mudaconecta.com';

    // Nombre visible de cada estado de proforma (la BD guarda aceptada/vencida)
    public const ESTADOS_PROFORMA = [
        'vigente'  => 'Vigente',
        'aceptada' => 'Reservada',
        'vencida'  => 'Expirada',
    ];

    // Nombre visible de cada estado de solicitud
    public const ESTADOS_SOLICITUD = [
        'pendiente'  => 'Pendiente',
        'aceptada'   => 'Aceptada',
        'rechazada'  => 'Rechazada',
        'completada' => 'Completada',
        'cancelada'  => 'Cancelada',
    ];

    private PDO $pdo;
    private Empresa $empresaModel;
    private Tarifa $tarifaModel;
    private Proforma $proformaModel;
    private Solicitud $solicitudModel;
    private Resena $resenaModel;
    private Notificacion $notificacionModel;

    // Recibe la conexion compartida e inicializa los modelos del modulo
    public function __construct(PDO $pdo)
    {
        $this->pdo               = $pdo;
        $this->empresaModel      = new Empresa($pdo);
        $this->tarifaModel       = new Tarifa($pdo);
        $this->proformaModel     = new Proforma($pdo);
        $this->solicitudModel    = new Solicitud($pdo);
        $this->resenaModel       = new Resena($pdo);
        $this->notificacionModel = new Notificacion($pdo);
    }

    /* =========================================================
     *  Sesion, seguridad y mensajes
     * ========================================================= */

    // Redirige al login si no hay una sesion de cliente activa; retorna el id del cliente
    public static function exigirCliente(PDO $pdo): int
    {
        return AuthController::exigirSesion($pdo, '../auth/login.php', 'cliente');
    }

    // Indica si la persona que navega es un cliente con sesion iniciada
    public static function esCliente(): bool
    {
        return isset($_SESSION['id_usuario']) && ($_SESSION['rol'] ?? '') === 'cliente';
    }

    // Genera (una vez por sesion) el token que protege los formularios POST
    public static function tokenCsrf(): string
    {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    // Compara el token recibido con el de la sesion; retorna true si coincide
    public static function validarCsrf(?string $token): bool
    {
        return is_string($token) && hash_equals($_SESSION['csrf'] ?? '', $token);
    }

    // Guarda un mensaje para mostrarlo despues de una redireccion
    public static function guardarAviso(string $tipo, string $texto): void
    {
        $_SESSION['aviso'] = ['tipo' => $tipo, 'texto' => $texto];
    }

    // Retorna y borra el mensaje pendiente de mostrar (o null si no hay)
    public static function tomarAviso(): ?array
    {
        $aviso = $_SESSION['aviso'] ?? null;
        unset($_SESSION['aviso']);
        return $aviso;
    }

    /* =========================================================
     *  RF-09 / RF-10: busqueda, directorio y perfil de empresa
     * ========================================================= */

    // Retorna todas las zonas de cobertura ordenadas por provincia y nombre
    public function listarZonas(): array
    {
        return $this->tarifaModel->listarZonas();
    }

    // Busca empresas activas por nombre, zona de origen/destino (texto) y calificacion minima
    public function buscarEmpresas(array $filtros): array
    {
        return $this->empresaModel->buscarActivas(
            trim($filtros['nombre'] ?? ''),
            trim($filtros['origen'] ?? ''),
            trim($filtros['destino'] ?? ''),
            (int) ($filtros['calificacion'] ?? 0)
        );
    }

    // Busca empresas con tarifa activa para una ruta exacta y retorna el monto estimado
    public function buscarRutas(int $idZonaOrigen, int $idZonaDestino, string $orden = 'precio'): array
    {
        if ($idZonaOrigen <= 0 || $idZonaDestino <= 0) {
            return [];
        }
        return $this->empresaModel->buscarPorRuta($idZonaOrigen, $idZonaDestino, $orden);
    }

    // Retorna los datos de una empresa activa, o null si no existe o no esta activa
    public function obtenerEmpresa(int $idEmpresa): ?array
    {
        return $this->empresaModel->obtenerActiva($idEmpresa);
    }

    // Retorna el promedio y total de resenas de una empresa usando sp_calcular_calificacion_promedio
    public function obtenerCalificacion(int $idEmpresa): array
    {
        // Si el procedimiento falla, el perfil publico sigue funcionando y muestra 0 estrellas
        try {
            return $this->resenaModel->calcularPromedio($idEmpresa);
        } catch (PDOException $e) {
            return ['promedio' => 0.0, 'total_resenas' => 0];
        }
    }

    // Retorna las zonas donde trabaja una empresa
    public function obtenerZonasEmpresa(int $idEmpresa): array
    {
        return $this->empresaModel->listarZonasDeEmpresa($idEmpresa);
    }

    // Retorna las rutas con tarifa activa de una empresa, con su precio estimado
    public function obtenerTarifasEmpresa(int $idEmpresa): array
    {
        return $this->empresaModel->listarTarifasPublicas($idEmpresa);
    }

    // Retorna las resenas visibles de una empresa, de la mas reciente a la mas antigua
    public function obtenerResenasEmpresa(int $idEmpresa): array
    {
        return $this->resenaModel->listarVisiblesPorEmpresa($idEmpresa);
    }

    // Retorna las empresas activas (id y nombre) para el selector de la proforma
    public function listarEmpresasActivas(): array
    {
        return $this->empresaModel->listarActivas();
    }

    // Retorna las rutas con tarifa activa agrupadas por empresa: [id_empresa => [[origen, destino], ...]]
    public function listarRutasPorEmpresa(): array
    {
        $rutas = [];
        foreach ($this->empresaModel->listarRutasActivas() as $r) {
            $rutas[(int) $r['id_empresa']][] = [(int) $r['id_zona_origen'], (int) $r['id_zona_destino']];
        }
        return $rutas;
    }

    /* =========================================================
     *  RF-11 / RF-12 / RF-13: proformas
     * ========================================================= */

    // Genera una proforma con sp_generar_proforma; retorna el id creado o los errores
    public function generarProforma(int $idCliente, array $datos): array
    {
        $idEmpresa = (int) ($datos['id_empresa'] ?? 0);
        $origen    = (int) ($datos['zona_origen'] ?? 0);
        $destino   = (int) ($datos['zona_destino'] ?? 0);

        $errores = [];
        if ($idEmpresa <= 0) {
            $errores[] = 'Elige la empresa con la que quieres cotizar.';
        }
        if ($origen <= 0) {
            $errores[] = 'Elige la zona de origen.';
        }
        if ($destino <= 0) {
            $errores[] = 'Elige la zona de destino.';
        }
        if (!empty($errores)) {
            return ['exito' => false, 'errores' => $errores];
        }

        try {
            $idProforma = $this->proformaModel->generar($idCliente, $idEmpresa, $origen, $destino);
            return ['exito' => true, 'id_proforma' => $idProforma];
        } catch (PDOException $e) {
            return ['exito' => false, 'errores' => [$this->mensajeAmigable($e)]];
        }
    }

    // Marca como vencidas las proformas vigentes del cliente que ya pasaron su plazo (RF-13)
    public function marcarProformasVencidas(int $idCliente): void
    {
        $this->proformaModel->marcarVencidas($idCliente, self::DIAS_VIGENCIA_PROFORMA);
    }

    // Retorna una proforma del cliente con los nombres de empresa y zonas, o null
    public function obtenerProforma(int $idCliente, int $idProforma): ?array
    {
        $this->marcarProformasVencidas($idCliente);
        return $this->proformaModel->obtener($idCliente, $idProforma, self::DIAS_VIGENCIA_PROFORMA);
    }

    // Retorna el historial de proformas del cliente, opcionalmente filtrado por estado
    public function listarProformas(int $idCliente, string $estado = ''): array
    {
        $this->marcarProformasVencidas($idCliente);
        $filtro = array_key_exists($estado, self::ESTADOS_PROFORMA) ? $estado : null;
        return $this->proformaModel->listarPorCliente($idCliente, self::DIAS_VIGENCIA_PROFORMA, $filtro);
    }

    /* =========================================================
     *  RF-14 / RF-15: solicitudes de servicio
     * ========================================================= */

    // Valida los datos del formulario de solicitud; retorna la lista de errores
    private function validarSolicitud(array $d): array
    {
        $errores = [];
        $origen  = trim($d['direccion_origen'] ?? '');
        $destino = trim($d['direccion_destino'] ?? '');
        $fecha   = $d['fecha_mudanza'] ?? '';

        if ((int) ($d['id_proforma'] ?? 0) <= 0) {
            $errores[] = 'La proforma indicada no es válida.';
        }
        if ($origen === '' || mb_strlen($origen) > 255) {
            $errores[] = 'Escribe la dirección de origen (máximo 255 caracteres).';
        }
        if ($destino === '' || mb_strlen($destino) > 255) {
            $errores[] = 'Escribe la dirección de destino (máximo 255 caracteres).';
        }
        $fechaObj = DateTime::createFromFormat('Y-m-d', $fecha);
        if (!$fechaObj || $fechaObj->format('Y-m-d') !== $fecha) {
            $errores[] = 'Elige una fecha de mudanza válida.';
        } elseif ($fecha < date('Y-m-d')) {
            $errores[] = 'La fecha de mudanza no puede ser anterior a hoy.';
        }
        if (mb_strlen(trim($d['descripcion'] ?? '')) > 500) {
            $errores[] = 'La descripción no puede pasar de 500 caracteres.';
        }

        return $errores;
    }

    // Crea una solicitud a partir de una proforma vigente usando sp_crear_solicitud
    // y avisa por correo a la empresa; si el correo falla la solicitud igual queda creada
    public function crearSolicitud(int $idCliente, array $datos): array
    {
        $errores = $this->validarSolicitud($datos);
        if (!empty($errores)) {
            return ['exito' => false, 'errores' => $errores];
        }

        // Si la proforma ya se convirtio en solicitud de este cliente (doble clic o reenvio
        // del formulario), no es un error: se retorna la que ya existe
        $idProforma = (int) $datos['id_proforma'];
        $existente  = $this->solicitudModel->obtenerIdPorProforma($idCliente, $idProforma);
        if ($existente !== null) {
            return ['exito' => true, 'id_solicitud' => $existente, 'duplicada' => true];
        }

        $this->marcarProformasVencidas($idCliente);
        $descripcion = trim($datos['descripcion'] ?? '');

        try {
            $idSolicitud = $this->solicitudModel->crear(
                $idCliente,
                (int) $datos['id_proforma'],
                trim($datos['direccion_origen']),
                trim($datos['direccion_destino']),
                $datos['fecha_mudanza'],
                $descripcion !== '' ? $descripcion : null
            );
        } catch (PDOException $e) {
            // Las dos peticiones pudieron llegar casi juntas: si la otra ya la creo, se usa esa
            $existente = $this->solicitudModel->obtenerIdPorProforma($idCliente, $idProforma);
            if ($existente !== null) {
                return ['exito' => true, 'id_solicitud' => $existente, 'duplicada' => true];
            }
            return ['exito' => false, 'errores' => [$this->mensajeAmigable($e)]];
        }

        return [
            'exito'          => true,
            'id_solicitud'   => $idSolicitud,
            'correo_enviado' => $this->notificarNuevaSolicitud($idSolicitud),
        ];
    }

    // Envia a la empresa el correo "Nueva solicitud de mudanza #N"; retorna true si se envio
    private function notificarNuevaSolicitud(int $idSolicitud): bool
    {
        try {
            $datos = $this->solicitudModel->obtenerParaCorreoEmpresa($idSolicitud);
        } catch (PDOException $e) {
            error_log('No se pudieron leer los datos del correo de la solicitud #' . $idSolicitud);
            return false;
        }
        if (!$datos || empty($datos['correo_empresa'])) {
            return false;
        }

        $fecha = date('d/m/Y', strtotime((string) $datos['fecha_mudanza']));
        $descripcion = $datos['descripcion']
            ? '<p><strong>Descripción:</strong><br>' . nl2br(h($datos['descripcion'])) . '</p>'
            : '';
        $html = '<p>Hola ' . h($datos['nombre_comercial']) . ',</p>'
              . '<p>Recibiste una nueva solicitud de mudanza de <strong>' . h($datos['cliente']) . '</strong>.</p>'
              . '<p><strong>Fecha de la mudanza:</strong> ' . h($fecha) . '<br>'
              . '<strong>Ruta:</strong> ' . h($datos['zona_origen']) . ' a ' . h($datos['zona_destino']) . '<br>'
              . '<strong>Dirección de origen:</strong> ' . h($datos['direccion_origen']) . '<br>'
              . '<strong>Dirección de destino:</strong> ' . h($datos['direccion_destino']) . '<br>'
              . '<strong>Monto de la proforma:</strong> ' . h(colones($datos['monto_total'])) . '</p>'
              . $descripcion
              . '<p>Ingresa a tu panel de MudaConecta, en <em>Solicitudes</em>, para aceptarla o rechazarla.</p>';

        $enviado = Mailer::enviar(
            (string) $datos['correo_empresa'],
            'Nueva solicitud de mudanza #' . $idSolicitud,
            $html
        );
        if (!$enviado) {
            error_log('No se pudo enviar el correo de la solicitud #' . $idSolicitud . ' a la empresa.');
        }
        return $enviado;
    }

    // Retorna todas las solicitudes del cliente con empresa, ruta, monto y si ya fue calificada
    public function listarSolicitudes(int $idCliente): array
    {
        return $this->solicitudModel->listarPorCliente($idCliente);
    }

    // Indica si una solicitud se puede cancelar (solo pendiente o aceptada y antes de la fecha)
    public static function sePuedeCancelar(array $solicitud): bool
    {
        return in_array($solicitud['estado'], ['pendiente', 'aceptada'], true)
            && substr((string) $solicitud['fecha_mudanza'], 0, 10) >= date('Y-m-d');
    }

    // Cancela una solicitud del cliente y notifica a la empresa (RF-15)
    public function cancelarSolicitud(int $idCliente, int $idSolicitud): array
    {
        if ($idSolicitud <= 0) {
            return ['exito' => false, 'errores' => ['La solicitud indicada no es válida.']];
        }

        try {
            $this->pdo->beginTransaction();

            $solicitud = $this->solicitudModel->obtenerParaCancelar($idCliente, $idSolicitud);

            if (!$solicitud) {
                $this->pdo->rollBack();
                return ['exito' => false, 'errores' => ['No encontramos esa solicitud en tu cuenta.']];
            }
            if (!self::sePuedeCancelar($solicitud)) {
                $this->pdo->rollBack();
                return ['exito' => false, 'errores' => [
                    'Solo puedes cancelar solicitudes pendientes o aceptadas cuya fecha no haya pasado.',
                ]];
            }

            $this->solicitudModel->marcarCancelada($idSolicitud);
            $this->notificacionModel->crear(
                (int) $solicitud['id_usuario_empresa'],
                "El cliente canceló la solicitud de mudanza #$idSolicitud."
            );

            $this->pdo->commit();
            return ['exito' => true];
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['exito' => false, 'errores' => [$this->mensajeAmigable($e)]];
        }
    }

    /* =========================================================
     *  RF-17 / RF-18: calificacion y resena post-servicio
     * ========================================================= */

    // Retorna una solicitud completada y sin resena del cliente, o null si no se puede calificar
    public function obtenerSolicitudParaCalificar(int $idCliente, int $idSolicitud): ?array
    {
        return $this->solicitudModel->obtenerParaCalificar($idCliente, $idSolicitud);
    }

    // Retorna las solicitudes completadas del cliente que todavia no tienen resena
    public function listarPendientesDeCalificar(int $idCliente): array
    {
        return $this->solicitudModel->listarPendientesDeCalificar($idCliente);
    }

    // Retorna las resenas que el cliente ya escribio
    public function listarResenasCliente(int $idCliente): array
    {
        return $this->resenaModel->listarPorCliente($idCliente);
    }

    // Guarda la calificacion y resena de una solicitud completada y notifica a la empresa
    public function registrarResena(int $idCliente, array $datos): array
    {
        $idSolicitud  = (int) ($datos['id_solicitud'] ?? 0);
        $calificacion = (int) ($datos['calificacion'] ?? 0);
        $comentario   = trim($datos['comentario'] ?? '');

        $errores = [];
        if ($calificacion < 1 || $calificacion > 5) {
            $errores[] = 'Elige una calificación de 1 a 5 estrellas.';
        }
        if (mb_strlen($comentario) > 500) {
            $errores[] = 'El comentario no puede pasar de 500 caracteres.';
        }
        if (!empty($errores)) {
            return ['exito' => false, 'errores' => $errores];
        }

        $solicitud = $this->obtenerSolicitudParaCalificar($idCliente, $idSolicitud);
        if (!$solicitud) {
            return ['exito' => false, 'errores' => [
                'Solo puedes calificar mudanzas completadas que aún no tengan reseña.',
            ]];
        }

        try {
            $this->pdo->beginTransaction();

            $this->resenaModel->registrar(
                $idSolicitud,
                $idCliente,
                (int) $solicitud['id_empresa'],
                $calificacion,
                $comentario !== '' ? $comentario : null
            );
            $this->notificacionModel->crearParaEmpresa(
                (int) $solicitud['id_empresa'],
                "Recibiste una reseña de $calificacion estrellas por la solicitud #$idSolicitud."
            );

            $this->pdo->commit();
            return ['exito' => true];
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['exito' => false, 'errores' => [$this->mensajeAmigable($e)]];
        }
    }

    /* =========================================================
     *  Panel del cliente
     * ========================================================= */

    // Retorna los contadores que se muestran en el panel del cliente
    public function obtenerResumen(int $idCliente): array
    {
        $this->marcarProformasVencidas($idCliente);
        return [
            'proformas_vigentes'  => $this->proformaModel->contarVigentes($idCliente),
            'solicitudes_activas' => $this->solicitudModel->contarActivas($idCliente),
            'por_calificar'       => $this->solicitudModel->contarPorCalificar($idCliente),
        ];
    }

    // Retorna la proxima mudanza aceptada o pendiente del cliente, o null
    public function obtenerProximaMudanza(int $idCliente): ?array
    {
        return $this->solicitudModel->obtenerProximaMudanza($idCliente);
    }

    // Retorna las notificaciones mas recientes del usuario
    public function listarNotificaciones(int $idUsuario, int $limite = 8): array
    {
        return $this->notificacionModel->listar($idUsuario, $limite);
    }

    // Marca como leidas todas las notificaciones del usuario
    public function marcarNotificacionesLeidas(int $idUsuario): void
    {
        $this->notificacionModel->marcarLeidas($idUsuario);
    }

    /* =========================================================
     *  RF-25: contacto a soporte (envia correo, no guarda en BD)
     * ========================================================= */

    // Retorna el correo de un usuario para prellenar el formulario de contacto
    public function obtenerCorreoUsuario(int $idUsuario): string
    {
        $usuario = (new Usuario($this->pdo))->buscarPorId($idUsuario);
        return (string) ($usuario['correo'] ?? '');
    }

    // Valida y envia por correo el mensaje del formulario de contacto
    public function enviarContacto(array $datos): array
    {
        // Se quitan saltos de linea para evitar inyeccion de cabeceras en el correo
        $nombre  = trim(str_replace(["\r", "\n"], ' ', $datos['nombre'] ?? ''));
        $correo  = trim(str_replace(["\r", "\n"], '', $datos['correo'] ?? ''));
        $asunto  = trim(str_replace(["\r", "\n"], ' ', $datos['asunto'] ?? ''));
        $mensaje = trim($datos['mensaje'] ?? '');

        $errores = [];
        if ($nombre === '' || mb_strlen($nombre) > 100) {
            $errores[] = 'Escribe tu nombre (máximo 100 caracteres).';
        }
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            $errores[] = 'Escribe un correo válido para poder responderte.';
        }
        if ($asunto === '' || mb_strlen($asunto) > 120) {
            $errores[] = 'Escribe el asunto (máximo 120 caracteres).';
        }
        if (mb_strlen($mensaje) < 10 || mb_strlen($mensaje) > 2000) {
            $errores[] = 'El mensaje debe tener entre 10 y 2000 caracteres.';
        }
        if (!empty($errores)) {
            return ['exito' => false, 'errores' => $errores];
        }

        $html = '<p>Mensaje enviado desde el formulario de contacto de MudaConecta.</p>'
              . '<p><strong>Nombre:</strong> ' . h($nombre) . '<br>'
              . '<strong>Correo:</strong> ' . h($correo) . '<br>'
              . '<strong>Fecha:</strong> ' . date('d/m/Y H:i') . '</p>'
              . '<p>' . nl2br(h($mensaje)) . '</p>';

        $enviado = Mailer::enviar(self::correoSoporte(), '[Contacto] ' . $asunto, $html);

        if (!$enviado) {
            return ['exito' => false, 'errores' => [
                'No se pudo enviar el mensaje en este momento. Escríbenos directamente a '
                . self::CORREO_SOPORTE . '.',
            ]];
        }
        return ['exito' => true];
    }

    // Retorna el buzon que recibe el contacto: la cuenta de correo del proyecto si
    // config/mail.php existe; si no, el correo de soporte publicado en la pagina
    private static function correoSoporte(): string
    {
        $ruta = __DIR__ . '/../../config/mail.php';
        $cfg  = is_file($ruta) ? include $ruta : [];
        $correo = is_array($cfg) ? (string) ($cfg['usuario'] ?? '') : '';
        return filter_var($correo, FILTER_VALIDATE_EMAIL) ? $correo : self::CORREO_SOPORTE;
    }

    /* =========================================================
     *  Apoyo
     * ========================================================= */

    // Traduce los codigos THROW de los procedimientos almacenados a mensajes para el usuario
    private function mensajeAmigable(PDOException $e): string
    {
        $codigo = (int) ($e->errorInfo[1] ?? 0);
        $msg    = $e->getMessage();

        $mensajes = [
            50011 => 'Tu cuenta no está activa. Contacta a soporte.',
            50012 => 'La empresa no trabaja en la zona de origen que elegiste.',
            50013 => 'La empresa no tiene una tarifa para esa ruta. Prueba con otra empresa o ruta.',
            50014 => 'La empresa no trabaja en la zona de destino que elegiste.',
            50015 => 'Esa empresa no está disponible en este momento.',
            50020 => 'La fecha de mudanza no puede ser anterior a hoy.',
            50021 => 'Esa proforma ya no está vigente o no pertenece a tu cuenta.',
            2627  => 'Ese registro ya existe (por ejemplo, la mudanza ya fue calificada).',
            2601  => 'Ese registro ya existe (por ejemplo, la mudanza ya fue calificada).',
        ];

        if (isset($mensajes[$codigo])) {
            return $mensajes[$codigo];
        }
        // Respaldo por si el driver no llena errorInfo con el codigo nativo
        foreach ($mensajes as $num => $texto) {
            if (str_contains($msg, (string) $num)) {
                return $texto;
            }
        }
        return 'Ocurrió un error al procesar la solicitud. Intenta de nuevo.';
    }
}
