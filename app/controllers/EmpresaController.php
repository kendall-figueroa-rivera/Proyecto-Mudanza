<?php
/**
 * Archivo: EmpresaController.php
 * Modulo: Empresa
 * Responsable: Santiago Correa Fallas
 * Descripcion: Controla el perfil de la empresa (consulta y edicion), el CRUD
 *              de la flota de vehiculos y el de rutas y tarifas. Las zonas de
 *              las rutas se eligen del catalogo que administra el admin. La
 *              eliminacion de vehiculos y rutas es logica: se marca activo = 0.
 */

if (!function_exists('h')) {
    // Escapa texto para imprimirlo de forma segura dentro del HTML
    function h($valor): string
    {
        return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

require_once __DIR__ . '/../models/Empresa.php';
require_once __DIR__ . '/../models/Flota.php';
require_once __DIR__ . '/../models/Tarifa.php';

class EmpresaController
{
    // Nombre visible de cada estado de vehiculo
    public const ESTADOS_VEHICULO = [
        'disponible'    => 'Disponible',
        'en_servicio'   => 'En servicio',
        'mantenimiento' => 'En mantenimiento',
    ];

    public const ESTADOS_SOLICITUD = [
        'pendiente'  => 'Pendiente',
        'aceptada'   => 'Aceptada',
        'rechazada'  => 'Rechazada',
        'completada' => 'Completada',
        'cancelada'  => 'Cancelada',
    ];

    private Empresa $empresaModel;
    private Flota $flotaModel;
    private Tarifa $tarifaModel;

    // Inicializa los modelos del módulo con la conexión compartida
    public function __construct(PDO $pdo)
    {
        $this->empresaModel = new Empresa($pdo);
        $this->flotaModel = new Flota($pdo);
        $this->tarifaModel = new Tarifa($pdo);
    }

    /* =========================================================
     *  Sesion, seguridad y mensajes
     * ========================================================= */

    // Redirige al login si no hay una sesion de empresa activa; retorna el id del usuario
    public static function exigirEmpresa(): int
    {
        if (!isset($_SESSION['id_usuario']) || ($_SESSION['rol'] ?? '') !== 'empresa') {
            header('Location: ../auth/login.php');
            exit;
        }
        return (int) $_SESSION['id_usuario'];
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
        return is_string($token) && !empty($_SESSION['csrf'])
            && hash_equals($_SESSION['csrf'], $token);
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
     *  Perfil de la empresa
     * ========================================================= */

    // Retorna la empresa del usuario con sesion iniciada (o null si no tiene)
    public function obtenerEmpresaPorUsuario(int $idUsuario): ?array
    {
        return $this->empresaModel->obtenerPorUsuario($idUsuario);
    }

    // Valida los datos del formulario de perfil; retorna la lista de errores
    private function validarPerfil(array $d): array
    {
        $errores   = [];
        $nombre    = trim($d['nombre_comercial'] ?? '');
        $telefono  = trim($d['telefono'] ?? '');
        $direccion = trim($d['direccion'] ?? '');

        if ($nombre === '' || mb_strlen($nombre) > 150) {
            $errores[] = 'Escribe el nombre comercial (máximo 150 caracteres).';
        }
        if ($telefono !== '' && !preg_match('/^[0-9+\-\s]{8,20}$/', $telefono)) {
            $errores[] = 'El teléfono solo puede tener números, espacios, + y guiones (8 a 20 caracteres).';
        }
        if (mb_strlen($direccion) > 255) {
            $errores[] = 'La dirección no puede pasar de 255 caracteres.';
        }
        if (mb_strlen(trim($d['descripcion'] ?? '')) > 500) {
            $errores[] = 'La descripción no puede pasar de 500 caracteres.';
        }

        return $errores;
    }

    // Actualiza el perfil de la empresa del usuario con los datos del formulario
    public function actualizarPerfil(int $idUsuario, array $datos): array
    {
        $errores = $this->validarPerfil($datos);
        if (!empty($errores)) {
            return ['exito' => false, 'errores' => $errores];
        }

        $telefono    = trim($datos['telefono'] ?? '');
        $direccion   = trim($datos['direccion'] ?? '');
        $descripcion = trim($datos['descripcion'] ?? '');

        try {
            $this->empresaModel->actualizarPerfil($idUsuario, [
                'nombre_comercial' => trim($datos['nombre_comercial']),
                'telefono' => $telefono !== '' ? $telefono : null,
                'direccion' => $direccion !== '' ? $direccion : null,
                'descripcion' => $descripcion !== '' ? $descripcion : null,
            ]);
            return ['exito' => true];
        } catch (PDOException $e) {
            return ['exito' => false, 'errores' => [$this->mensajeAmigable($e)]];
        }
    }

    /* =========================================================
     *  Flota de vehiculos
     * ========================================================= */

    // Retorna los vehiculos activos de la empresa ordenados por placa
    public function listarFlota(int $idEmpresa): array
    {
        return $this->flotaModel->listar($idEmpresa);
    }

    // Retorna las rutas (tarifas activas) de la empresa para asignarlas a un vehiculo
    public function listarRutasEmpresa(int $idEmpresa): array
    {
        return $this->flotaModel->listarRutas($idEmpresa);
    }

    // Retorna el id de tarifa validado (debe ser de la empresa) o null si no se eligio ruta
    private function resolverRuta(int $idEmpresa, array $datos): ?int
    {
        $idTarifa = (int) ($datos['id_tarifa'] ?? 0);
        if ($idTarifa <= 0) {
            return null;
        }
        foreach ($this->listarRutasEmpresa($idEmpresa) as $ruta) {
            if ((int) $ruta['id_tarifa'] === $idTarifa) {
                return $idTarifa;
            }
        }
        return null;
    }

    // Retorna un vehiculo activo de la empresa (o null si no existe o no es suyo)
    public function obtenerVehiculo(int $idEmpresa, int $idVehiculo): ?array
    {
        return $this->flotaModel->obtener($idEmpresa, $idVehiculo);
    }

    // Valida los datos del formulario de vehiculo; retorna la lista de errores
    private function validarVehiculo(array $d): array
    {
        $errores   = [];
        $placa     = trim($d['placa'] ?? '');
        $tipo      = trim($d['tipo_vehiculo'] ?? '');
        $capacidad = str_replace(',', '.', trim($d['capacidad_kg'] ?? ''));
        $estado    = $d['estado'] ?? '';

        if (!preg_match('/^[A-Za-z0-9\-]{3,15}$/', $placa)) {
            $errores[] = 'La placa debe tener entre 3 y 15 letras, números o guiones.';
        }
        if ($tipo === '' || mb_strlen($tipo) > 50) {
            $errores[] = 'Escribe el tipo de vehículo (máximo 50 caracteres).';
        }
        if (!is_numeric($capacidad) || (float) $capacidad <= 0 || (float) $capacidad >= 100000000) {
            $errores[] = 'La capacidad en kg debe ser un número mayor que cero y menor que 100.000.000.';
        }
        if (!isset(self::ESTADOS_VEHICULO[$estado])) {
            $errores[] = 'Elige un estado de vehículo válido.';
        }

        return $errores;
    }

    // Agrega un vehiculo a la flota de la empresa
    public function agregarVehiculo(int $idEmpresa, array $datos): array
    {
        $errores = $this->validarVehiculo($datos);
        if (!empty($errores)) {
            return ['exito' => false, 'errores' => $errores];
        }

        try {
            $placa = strtoupper(trim($datos['placa']));
            $existente = $this->flotaModel->obtenerPorPlaca($placa);
            if ($existente && (int) $existente['activo'] === 1) {
                return ['exito' => false, 'errores' => [
                    (int) $existente['id_empresa'] === $idEmpresa
                        ? 'Ya tienes un vehículo registrado con esa placa.'
                        : 'Esa placa ya está registrada por otra empresa.',
                ]];
            }
            if ($existente && (int) $existente['id_empresa'] !== $idEmpresa) {
                return ['exito' => false, 'errores' => [
                    'Esa placa estuvo registrada por otra empresa. Contacta a soporte para liberarla.',
                ]];
            }

            $valores = [
                'placa' => $placa,
                'tipo' => trim($datos['tipo_vehiculo']),
                'capacidad' => str_replace(',', '.', trim($datos['capacidad_kg'])),
                'estado' => $datos['estado'],
                'tarifa' => $this->resolverRuta($idEmpresa, $datos),
            ];
            if ($existente) {
                if ($this->flotaModel->reactivar($idEmpresa, (int) $existente['id_vehiculo'], $valores) !== 1) {
                    return ['exito' => false, 'errores' => ['No se pudo reactivar el vehículo. Intenta de nuevo.']];
                }
            } else {
                $this->flotaModel->crear($idEmpresa, $valores);
            }
            return ['exito' => true];
        } catch (PDOException $e) {
            return ['exito' => false, 'errores' => [$this->mensajeAmigable($e)]];
        }
    }

    // Edita un vehiculo activo que pertenece a la empresa
    public function editarVehiculo(int $idEmpresa, int $idVehiculo, array $datos): array
    {
        $errores = $this->validarVehiculo($datos);
        if ($idVehiculo <= 0) {
            $errores[] = 'El vehículo indicado no es válido.';
        }
        if (!empty($errores)) {
            return ['exito' => false, 'errores' => $errores];
        }

        try {
            $actualizados = $this->flotaModel->actualizar($idEmpresa, $idVehiculo, [
                'placa' => strtoupper(trim($datos['placa'])),
                'tipo' => trim($datos['tipo_vehiculo']),
                'capacidad' => str_replace(',', '.', trim($datos['capacidad_kg'])),
                'estado' => $datos['estado'],
                'tarifa' => $this->resolverRuta($idEmpresa, $datos),
            ]);
            if ($actualizados === 0) {
                return ['exito' => false, 'errores' => ['No encontramos ese vehículo en tu flota.']];
            }
            return ['exito' => true];
        } catch (PDOException $e) {
            return ['exito' => false, 'errores' => [$this->mensajeAmigable($e)]];
        }
    }

    // Elimina logicamente un vehiculo (activo = 0); no permite hacerlo si esta en servicio
    public function eliminarVehiculo(int $idEmpresa, int $idVehiculo): array
    {
        if ($idVehiculo <= 0) {
            return ['exito' => false, 'errores' => ['El vehículo indicado no es válido.']];
        }

        $vehiculo = $this->obtenerVehiculo($idEmpresa, $idVehiculo);
        if (!$vehiculo) {
            return ['exito' => false, 'errores' => ['No encontramos ese vehículo en tu flota.']];
        }
        if ($vehiculo['estado'] === 'en_servicio') {
            return ['exito' => false, 'errores' => ['No puedes eliminar un vehículo que está en servicio.']];
        }

        try {
            $this->flotaModel->desactivar($idEmpresa, $idVehiculo);
            return ['exito' => true];
        } catch (PDOException $e) {
            return ['exito' => false, 'errores' => [$this->mensajeAmigable($e)]];
        }
    }

    /* =========================================================
     *  Rutas y tarifas
     * ========================================================= */

    // Retorna las rutas activas de la empresa con sus zonas y precios
    public function listarTarifas(int $idEmpresa): array
    {
        return $this->tarifaModel->listar($idEmpresa);
    }

    // Retorna una ruta activa de la empresa (o null si no existe o no es suya)
    public function obtenerTarifa(int $idEmpresa, int $idTarifa): ?array
    {
        return $this->tarifaModel->obtener($idEmpresa, $idTarifa);
    }

    // Convierte un texto numerico a float, o null si no es valido. Acepta solo digitos
    // con un separador decimal opcional (punto o coma) y hasta 2 decimales, para que
    // "50.000" (punto de miles) se rechace en vez de guardarse como 50
    private function numero(?string $valor): ?float
    {
        $valor = trim($valor ?? '');
        if (!preg_match('/^(\d+([.,]\d{1,2})?|[.,]\d{1,2})$/', $valor)) {
            return null;
        }
        return (float) str_replace(',', '.', $valor);
    }

    // Valida los precios y la distancia de una ruta; retorna la lista de errores
    private function validarPrecios(array $d): array
    {
        $errores   = [];
        $distancia = $this->numero($d['distancia_km'] ?? '');
        $base      = $this->numero($d['precio_base'] ?? '');
        $porKm     = $this->numero($d['precio_por_km'] ?? '');

        $formato = 'solo con números, sin puntos de miles y con máximo 2 decimales (ej. 45000 o 45000,50).';

        if ($distancia === null) {
            $errores[] = 'Escribe la distancia ' . $formato;
        } elseif ($distancia <= 0 || $distancia >= 1000000) {
            $errores[] = 'La distancia debe ser mayor que cero.';
        }
        if ($base === null) {
            $errores[] = 'Escribe la tarifa base ' . $formato;
        } elseif ($base >= 100000000) {
            $errores[] = 'La tarifa base es demasiado alta.';
        }
        if ($porKm === null) {
            $errores[] = 'Escribe el precio por km ' . $formato;
        } elseif ($porKm >= 100000000) {
            $errores[] = 'El precio por km es demasiado alto.';
        }
        if ($base !== null && $porKm !== null && $base + $porKm <= 0) {
            $errores[] = 'La tarifa base y el precio por km no pueden ser ambos cero.';
        }
        return $errores;
    }

    // Retorna las zonas del catálogo de cobertura
    public function listarZonas(): array
    {
        return $this->tarifaModel->listarZonas();
    }

    // Indica si la zona indicada existe en el catálogo
    private function zonaExiste(int $idZona): bool
    {
        return $this->tarifaModel->zonaExiste($idZona);
    }

    // Crea una ruta nueva (o reactiva una eliminada con el mismo origen y destino)
    public function agregarTarifa(int $idEmpresa, array $datos): array
    {
        $errores   = $this->validarPrecios($datos);
        $idOrigen  = (int) ($datos['zona_origen'] ?? 0);
        $idDestino = (int) ($datos['zona_destino'] ?? 0);

        if ($idOrigen <= 0 || !$this->zonaExiste($idOrigen)) {
            $errores[] = 'Elige la zona de origen de la lista.';
        }
        if ($idDestino <= 0 || !$this->zonaExiste($idDestino)) {
            $errores[] = 'Elige la zona de destino de la lista.';
        }
        if (!empty($errores)) {
            return ['exito' => false, 'errores' => $errores];
        }

        try {
            $agregada = $this->tarifaModel->crearOReactivar($idEmpresa, [
                'origen' => $idOrigen,
                'destino' => $idDestino,
                'distancia' => $this->numero($datos['distancia_km']),
                'base' => $this->numero($datos['precio_base']),
                'precio_por_km' => $this->numero($datos['precio_por_km']),
            ]);
            if (!$agregada) {
                return ['exito' => false, 'errores' => ['Ya tienes una ruta con ese origen y destino.']];
            }
            return ['exito' => true];
        } catch (PDOException $e) {
            return ['exito' => false, 'errores' => ['Ocurrió un error al guardar la ruta. Intenta de nuevo.']];
        }
    }

    // Edita la distancia y los precios de una ruta activa de la empresa
    public function editarTarifa(int $idEmpresa, int $idTarifa, array $datos): array
    {
        $errores = $this->validarPrecios($datos);
        if ($idTarifa <= 0) {
            $errores[] = 'La ruta indicada no es válida.';
        }
        if (!empty($errores)) {
            return ['exito' => false, 'errores' => $errores];
        }

        try {
            $actualizadas = $this->tarifaModel->actualizar($idEmpresa, $idTarifa, [
                'distancia' => $this->numero($datos['distancia_km']),
                'base' => $this->numero($datos['precio_base']),
                'precio_por_km' => $this->numero($datos['precio_por_km']),
            ]);
            if ($actualizadas === 0) {
                return ['exito' => false, 'errores' => ['No encontramos esa ruta.']];
            }
            return ['exito' => true];
        } catch (PDOException $e) {
            return ['exito' => false, 'errores' => ['Ocurrió un error al guardar la ruta. Intenta de nuevo.']];
        }
    }

    // Elimina logicamente una ruta (activo = 0) y la desasigna de los vehiculos
    public function eliminarTarifa(int $idEmpresa, int $idTarifa): array
    {
        if ($idTarifa <= 0 || !$this->obtenerTarifa($idEmpresa, $idTarifa)) {
            return ['exito' => false, 'errores' => ['No encontramos esa ruta.']];
        }

        try {
            $this->tarifaModel->desactivar($idEmpresa, $idTarifa);
            return ['exito' => true];
        } catch (PDOException $e) {
            return ['exito' => false, 'errores' => ['Ocurrió un error al eliminar la ruta. Intenta de nuevo.']];
        }
    }

        /* =========================================================
         *  Solicitudes recibidas
         * ========================================================= */

        // Retorna las solicitudes de una empresa, opcionalmente filtradas por estado
        public function listarSolicitudes(int $idEmpresa, ?string $estado = null): array
        {
            return $this->empresaModel->listarSolicitudes($idEmpresa, $estado);
        }

        // Responde una solicitud mediante el procedimiento almacenado de la base
        public function responderSolicitud(int $idEmpresa, int $idSolicitud, string $respuesta, ?string $motivo): array
        {
            if (!in_array($respuesta, ['aceptada', 'rechazada'], true)) {
                return ['exito' => false, 'errores' => ['La respuesta indicada no es válida.']];
            }
            if ($idSolicitud <= 0) {
                return ['exito' => false, 'errores' => ['La solicitud indicada no es válida.']];
            }
            $motivo = $motivo !== null ? trim($motivo) : '';
            if ($respuesta === 'rechazada' && $motivo === '') {
                return ['exito' => false, 'errores' => ['Escribe el motivo para rechazar la solicitud.']];
            }
            if (mb_strlen($motivo) > 255) {
                return ['exito' => false, 'errores' => ['El motivo no puede superar los 255 caracteres.']];
            }

            try {
                $solicitud = $this->empresaModel->obtenerSolicitudParaNotificacion($idEmpresa, $idSolicitud);
                if (!$solicitud) {
                    return ['exito' => false, 'errores' => ['La solicitud no existe o no pertenece a tu empresa.']];
                }
                $motivo = $motivo !== '' ? $motivo : null;
                $this->empresaModel->responderSolicitud($idEmpresa, $idSolicitud, $respuesta, $motivo);
                $correoEnviado = $this->notificarSolicitud($solicitud, $respuesta, $motivo);
                return [
                    'exito' => true,
                    'aviso' => $correoEnviado ? null : 'La solicitud se actualizó, pero no se pudo enviar el correo al cliente.',
                ];
            } catch (PDOException $e) {
                return ['exito' => false, 'errores' => [$this->mensajeSolicitud($e)]];
            }
        }

        // Marca como completada una solicitud aceptada de la empresa
        public function completarSolicitud(int $idEmpresa, int $idSolicitud): array
        {
            if ($idSolicitud <= 0) {
                return ['exito' => false, 'errores' => ['La solicitud indicada no es válida.']];
            }

            try {
                $solicitud = $this->empresaModel->obtenerSolicitudParaNotificacion($idEmpresa, $idSolicitud);
                if (!$solicitud) {
                    return ['exito' => false, 'errores' => ['La solicitud no existe o no pertenece a tu empresa.']];
                }
                $this->empresaModel->completarSolicitud($idEmpresa, $idSolicitud);
                $correoEnviado = $this->notificarSolicitud($solicitud, 'completada');
                return [
                    'exito' => true,
                    'aviso' => $correoEnviado ? null : 'La solicitud se actualizó, pero no se pudo enviar el correo al cliente.',
                ];
            } catch (PDOException $e) {
                return ['exito' => false, 'errores' => [$this->mensajeSolicitud($e)]];
            }
        }

        // Retorna el resumen de indicadores que se muestra en el panel de empresa
        public function obtenerResumen(int $idEmpresa): array
        {
            $solicitudes = $this->empresaModel->contarSolicitudesPorEstado($idEmpresa);
            $resumen = [
                'pendientes' => $solicitudes['pendiente'] ?? 0,
                'aceptadas' => $solicitudes['aceptada'] ?? 0,
                'vehiculos' => count($this->flotaModel->listar($idEmpresa)),
                'rutas' => $this->tarifaModel->contarActivas($idEmpresa),
            ];
            $calificacion = $this->empresaModel->obtenerCalificacionPromedio($idEmpresa);

            return [
                'pendientes'    => (int) $resumen['pendientes'],
                'aceptadas'     => (int) $resumen['aceptadas'],
                'vehiculos'     => (int) ($resumen['vehiculos'] ?? 0),
                'rutas'         => (int) ($resumen['rutas'] ?? 0),
                'promedio'      => (float) ($calificacion['promedio'] ?? 0),
                'total_resenas' => (int) ($calificacion['total_resenas'] ?? 0),
            ];
        }

        // Retorna las reseñas visibles de una empresa y su promedio
        public function listarResenas(int $idEmpresa): array
        {
            return $this->empresaModel->listarResenas($idEmpresa);
        }

    // Notifica al cliente después de actualizar el estado de su solicitud
    private function notificarSolicitud(array $solicitud, string $estado, ?string $motivo = null): bool
    {
        $rutaMailer = __DIR__ . '/../services/Mailer.php';
        if (is_file($rutaMailer)) {
            require_once $rutaMailer;
        }
        if (!class_exists('Mailer')) {
            error_log('Mailer no está disponible para notificar la solicitud #' . (int) $solicitud['id_solicitud']);
            return false;
        }
        if (empty($solicitud['correo_cliente'])) {
            error_log('La solicitud #' . (int) $solicitud['id_solicitud'] . ' no tiene correo de cliente.');
            return false;
        }

        $estados = [
            'aceptada' => 'aceptada',
            'rechazada' => 'rechazada',
            'completada' => 'completada',
        ];
        $estadoVisible = $estados[$estado] ?? $estado;
        $idSolicitud = (int) $solicitud['id_solicitud'];
        $cliente = htmlspecialchars((string) $solicitud['cliente'], ENT_QUOTES, 'UTF-8');
        $fecha = htmlspecialchars(date('d/m/Y', strtotime($solicitud['fecha_mudanza'])), ENT_QUOTES, 'UTF-8');
        $origen = htmlspecialchars((string) $solicitud['direccion_origen'], ENT_QUOTES, 'UTF-8');
        $destino = htmlspecialchars((string) $solicitud['direccion_destino'], ENT_QUOTES, 'UTF-8');
        $motivoHtml = $motivo !== null
            ? '<p><strong>Motivo:</strong> ' . nl2br(htmlspecialchars($motivo, ENT_QUOTES, 'UTF-8')) . '</p>'
            : '';
        $html = '<p>Hola ' . $cliente . ',</p>'
            . '<p>El estado de tu solicitud de mudanza #' . $idSolicitud . ' cambió a <strong>'
            . htmlspecialchars($estadoVisible, ENT_QUOTES, 'UTF-8') . '</strong>.</p>'
            . '<p><strong>Fecha:</strong> ' . $fecha . '<br><strong>Origen:</strong> ' . $origen
            . '<br><strong>Destino:</strong> ' . $destino . '</p>' . $motivoHtml;

        try {
            $enviado = Mailer::enviar(
                (string) $solicitud['correo_cliente'],
                'Actualización de tu solicitud de mudanza #' . $idSolicitud,
                $html
            );
        } catch (Throwable) {
            error_log('Mailer lanzó una excepción al notificar la solicitud #' . $idSolicitud);
            return false;
        }

        if (!$enviado) {
            error_log('Mailer no pudo enviar el correo de la solicitud #' . $idSolicitud);
        }
        return $enviado;
    }

    /* =========================================================
     *  Apoyo
     * ========================================================= */

    // Traduce los errores de la base de datos a mensajes para el usuario
    private function mensajeAmigable(PDOException $e): string
    {
        $codigo = (int) ($e->errorInfo[1] ?? 0);
        $msg    = $e->getMessage();

        if ($codigo === 2627 || $codigo === 2601 || str_contains($msg, 'UNIQUE')) {
            return 'Ya existe un vehículo registrado con esa placa.';
        }
        return 'Ocurrió un error al procesar la solicitud. Intenta de nuevo.';
    }

    // Traduce errores de los procedimientos de solicitudes a mensajes entendibles
    private function mensajeSolicitud(PDOException $e): string
    {
        $mensaje = $e->getMessage();
        if (str_contains($mensaje, 'no existe') || str_contains($mensaje, 'no pertenece')) {
            return 'La solicitud no existe, no pertenece a tu empresa o ya fue respondida.';
        }
        return 'Ocurrió un error al actualizar la solicitud. Intenta de nuevo.';
    }
}
