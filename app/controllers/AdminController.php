<?php
/**
 * Archivo: AdminController.php
 * Modulo: Administrador
 * Responsable: Josué Azofeifa
 * Descripcion: Gestiona empresas, usuarios, reseñas y zonas.
 */

require_once __DIR__ . '/../models/Usuario.php';
require_once __DIR__ . '/../models/Resena.php';
require_once __DIR__ . '/../services/Mailer.php';
require_once __DIR__ . '/AuthController.php';

// Escapa texto para imprimirlo de forma segura dentro del HTML.
if (!function_exists('h')) {
    function h($valor): string
    {
        return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

class AdminController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    // Redirige al login si la persona no tiene una sesión de administrador.
    public static function exigirAdministrador(PDO $pdo): int
    {
        return AuthController::exigirSesion($pdo, '../auth/login.php', 'administrador');
    }

    // Genera una vez por sesión el token que protege los formularios POST.
    public static function tokenCsrf(): string
    {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf'];
    }

    // Compara el token del formulario con el token de la sesión.
    public static function validarCsrf(?string $token): bool
    {
        return is_string($token)
            && hash_equals($_SESSION['csrf'] ?? '', $token);
    }

    public static function guardarAviso(string $tipo, string $texto): void
    {
        $_SESSION['aviso'] = [
            'tipo' => $tipo,
            'texto' => $texto,
        ];
    }

    // Retorna y borra el mensaje pendiente, si existe.
    public static function tomarAviso(): ?array
    {
        $aviso = $_SESSION['aviso'] ?? null;
        unset($_SESSION['aviso']);

        return $aviso;
    }

    // Lista empresas, su estado y los datos de contacto de su propietario.
    public function listarEmpresas(): array
    {
        $stmt = $this->pdo->query(
            "SELECT e.id_empresa, e.nombre_comercial, e.identificacion,
                    e.estado, e.fecha_registro, e.motivo_rechazo,
                    u.nombre AS nombre_propietario,
                    u.correo, u.telefono
             FROM empresas e
             INNER JOIN usuarios u ON u.id_usuario = e.id_usuario
             ORDER BY
                CASE e.estado
                    WHEN 'pendiente' THEN 1
                    WHEN 'activa' THEN 2
                    WHEN 'suspendida' THEN 3
                    WHEN 'rechazada' THEN 4
                    ELSE 5
                END,
                e.fecha_registro DESC"
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Aprueba una empresa pendiente mediante el procedimiento almacenado.
    public function aprobarEmpresa(int $idEmpresa, int $idAdmin): array
    {
        try {
            $stmt = $this->pdo->prepare(
                "EXEC sp_revisar_empresa
                    @id_empresa = :id_empresa,
                    @id_admin = :id_admin,
                    @decision = :decision,
                    @motivo = :motivo"
            );

            $stmt->execute([
                ':id_empresa' => $idEmpresa,
                ':id_admin' => $idAdmin,
                ':decision' => 'activa',
                ':motivo' => null,
            ]);

            return ['exito' => true, 'errores' => []];
        } catch (PDOException $e) {
            return [
                'exito' => false,
                'errores' => [$this->mensajeAmigable($e)],
            ];
        }
    }

    // Registra el rechazo de una empresa pendiente y avisa a su propietario.
    public function rechazarEmpresa(int $idEmpresa, int $idAdmin, string $motivo): array
    {
        $motivo = trim($motivo);

        if ($idEmpresa <= 0) {
            return ['exito' => false, 'errores' => ['La empresa indicada no es válida.']];
        }

        if ($motivo === '' || mb_strlen($motivo, 'UTF-8') > 255) {
            return [
                'exito' => false,
                'errores' => ['Indica un motivo de rechazo de hasta 255 caracteres.'],
            ];
        }

        try {
            $stmt = $this->pdo->prepare(
                "SELECT u.correo
                 FROM empresas e
                 INNER JOIN usuarios u ON u.id_usuario = e.id_usuario
                 WHERE e.id_empresa = :empresa"
            );
            $stmt->execute([':empresa' => $idEmpresa]);
            $correo = $stmt->fetchColumn();
            $stmt->closeCursor();

            $stmt = $this->pdo->prepare(
                "EXEC dbo.sp_revisar_empresa
                    @id_empresa = :empresa,
                    @id_admin = :admin,
                    @decision = 'rechazada',
                    @motivo = :motivo"
            );
            $stmt->execute([
                ':empresa' => $idEmpresa,
                ':admin' => $idAdmin,
                ':motivo' => $motivo,
            ]);
            $stmt->closeCursor();
        } catch (PDOException $e) {
            $mensaje = (int) ($e->errorInfo[1] ?? 0) === 50053
                ? 'La empresa no existe o ya fue revisada.'
                : $this->mensajeAmigable($e);

            return ['exito' => false, 'errores' => [$mensaje]];
        }

        $correoEnviado = false;

        if (is_string($correo)) {
            try {
                $correoEnviado = Mailer::enviar(
                    $correo,
                    'Resultado de la revisión de tu empresa en MudaConecta',
                    '<p>Tu empresa fue rechazada.</p><p>Motivo: ' . nl2br(h($motivo)) . '</p>'
                );
            } catch (Throwable $e) {
                error_log('No se pudo enviar el correo de rechazo de empresa.');
            }
        }

        return [
            'exito' => true,
            'errores' => [],
            'correo_enviado' => $correoEnviado,
        ];
    }

    // Suspende una empresa activa y registra al administrador.
    public function suspenderEmpresa(int $idEmpresa): array
    {
        try {
            $idAdmin = self::exigirAdministrador($this->pdo);

            $stmt = $this->pdo->prepare(
                "EXEC dbo.sp_suspender_empresa
                    @id_empresa = :id_empresa,
                    @id_admin = :id_admin"
            );

            $stmt->execute([
                ':id_empresa' => $idEmpresa,
                ':id_admin' => $idAdmin,
            ]);

            return ['exito' => true, 'errores' => []];
        } catch (PDOException $e) {
            return [
                'exito' => false,
                'errores' => [$this->mensajeAmigable($e)],
            ];
        }
    }

    // Reactiva una empresa suspendida cuyo propietario sigue activo.
    public function reactivarEmpresa(int $idEmpresa, int $idAdmin): array
    {
        try {
            $stmt = $this->pdo->prepare(
                "UPDATE e
                 SET estado = 'activa',
                     id_admin_revision = :admin,
                     fecha_revision = GETDATE()
                 FROM empresas e
                 INNER JOIN usuarios u ON u.id_usuario = e.id_usuario
                 WHERE e.id_empresa = :empresa
                   AND e.estado = 'suspendida'
                   AND u.activo = 1"
            );
            $stmt->execute([
                ':admin' => $idAdmin,
                ':empresa' => $idEmpresa,
            ]);

            return $this->resultadoCambio(
                $stmt->rowCount() > 0,
                'La empresa debe estar suspendida y su propietario debe tener una cuenta activa.'
            );
        } catch (PDOException $e) {
            return ['exito' => false, 'errores' => [$this->mensajeAmigable($e)]];
        }
    }

    // Lista las cuentas para la gestión administrativa.
    public function listarUsuarios(): array
    {
        return (new Usuario($this->pdo))->listarParaAdministracion();
    }

    // Desactiva una cuenta de cliente o empresa.
    public function desactivarUsuario(int $idUsuario): array
    {
        try {
            return $this->resultadoCambio(
                (new Usuario($this->pdo))->desactivarCuenta($idUsuario),
                'La cuenta no existe, ya está inactiva o es de administración.'
            );
        } catch (PDOException $e) {
            return ['exito' => false, 'errores' => [$this->mensajeAmigable($e)]];
        }
    }

    // Restablece el acceso de una cuenta inactiva de cliente o empresa.
    public function reactivarUsuario(int $idUsuario, int $idAdmin): array
    {
        try {
            return $this->resultadoCambio(
                (new Usuario($this->pdo))->reactivarCuenta($idUsuario, $idAdmin),
                'La cuenta no existe, ya está activa o es de administración.'
            );
        } catch (PDOException $e) {
            return ['exito' => false, 'errores' => [$this->mensajeAmigable($e)]];
        }
    }

    // Lista las reseñas que el administrador puede moderar.
    public function listarResenas(): array
    {
        return (new Resena($this->pdo))->listarParaModeracion();
    }

    // Convierte la acción del formulario en un estado válido de la reseña.
    public function moderarResena(int $idResena, string $accion): array
    {
        $estados = [
            'ocultar' => 'oculta',
            'mostrar' => 'visible',
            'eliminar' => 'eliminada',
        ];
        $estado = $estados[$accion] ?? null;

        if ($idResena <= 0 || $estado === null) {
            return ['exito' => false, 'errores' => ['La acción indicada no es válida.']];
        }

        try {
            return $this->resultadoCambio(
                (new Resena($this->pdo))->cambiarEstadoModeracion($idResena, $estado),
                'La reseña ya cambió de estado o fue eliminada.'
            );
        } catch (PDOException $e) {
            return ['exito' => false, 'errores' => [$this->mensajeAmigable($e)]];
        }
    }

    // Devuelve el resultado en el formato que usan los avisos del panel.
    private function resultadoCambio(bool $cambio, string $error): array
    {
        return [
            'exito' => $cambio,
            'errores' => $cambio ? [] : [$error],
        ];
    }

    // Retira la empresa del directorio y registra quién realizó la acción.
    public function retirarEmpresa(int $idEmpresa, int $idAdmin): array
    {
        if ($idEmpresa <= 0) {
            return ['exito' => false, 'errores' => ['La empresa indicada no es válida.']];
        }

        try {
            $stmt = $this->pdo->prepare(
                "UPDATE empresas
                 SET estado = 'inactiva',
                     id_admin_revision = :admin,
                     fecha_revision = GETDATE()
                 WHERE id_empresa = :empresa
                   AND estado <> 'inactiva'"
            );

            $stmt->execute([
                ':admin' => $idAdmin,
                ':empresa' => $idEmpresa,
            ]);

            return $this->resultadoCambio(
                $stmt->rowCount() > 0,
                'La empresa no existe o ya fue retirada.'
            );
        } catch (PDOException $e) {
            return ['exito' => false, 'errores' => [$this->mensajeAmigable($e)]];
        }
    }

    // Lista las zonas ordenadas por provincia, cantón y nombre.
    public function listarZonas(): array
    {
        $stmt = $this->pdo->query(
            "SELECT id_zona, nombre, provincia, canton
             FROM zonas_cobertura
             ORDER BY provincia, canton, nombre"
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Localiza una zona por su identificador.
    public function obtenerZona(int $idZona): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id_zona, nombre, provincia, canton
             FROM zonas_cobertura
             WHERE id_zona = :id_zona"
        );
        $stmt->execute([':id_zona' => $idZona]);

        $zona = $stmt->fetch(PDO::FETCH_ASSOC);

        return $zona ?: null;
    }

    private function validarZona(array $datos): array
    {
        $zona = [
            'nombre' => trim($datos['nombre'] ?? ''),
            'provincia' => trim($datos['provincia'] ?? ''),
            'canton' => trim($datos['canton'] ?? ''),
        ];
        $errores = [];

        if ($zona['nombre'] === '' || mb_strlen($zona['nombre']) > 100) {
            $errores[] = 'Escribe el nombre de la zona (máximo 100 caracteres).';
        }

        if ($zona['provincia'] === '' || mb_strlen($zona['provincia']) > 100) {
            $errores[] = 'Escribe la provincia (máximo 100 caracteres).';
        }

        if (mb_strlen($zona['canton']) > 100) {
            $errores[] = 'El cantón no puede pasar de 100 caracteres.';
        }

        return [
            'datos' => $zona,
            'errores' => $errores,
        ];
    }

    // Crea una zona nueva en el catálogo.
    public function crearZona(array $datos): array
    {
        $validacion = $this->validarZona($datos);

        if ($validacion['errores']) {
            return ['exito' => false, 'errores' => $validacion['errores']];
        }

        try {
            $stmt = $this->pdo->prepare(
                "INSERT INTO zonas_cobertura (nombre, provincia, canton)
                 VALUES (:nombre, :provincia, :canton)"
            );
            $stmt->execute([
                ':nombre' => $validacion['datos']['nombre'],
                ':provincia' => $validacion['datos']['provincia'],
                ':canton' => $validacion['datos']['canton'] !== ''
                    ? $validacion['datos']['canton']
                    : null,
            ]);

            return ['exito' => true, 'errores' => []];
        } catch (PDOException $e) {
            return [
                'exito' => false,
                'errores' => [$this->mensajeAmigable($e)],
            ];
        }
    }

    public function actualizarZona(int $idZona, array $datos): array
    {
        $validacion = $this->validarZona($datos);

        if ($validacion['errores']) {
            return ['exito' => false, 'errores' => $validacion['errores']];
        }

        try {
            $stmt = $this->pdo->prepare(
                "UPDATE zonas_cobertura
                 SET nombre = :nombre,
                     provincia = :provincia,
                     canton = :canton
                 WHERE id_zona = :id_zona"
            );
            $stmt->execute([
                ':nombre' => $validacion['datos']['nombre'],
                ':provincia' => $validacion['datos']['provincia'],
                ':canton' => $validacion['datos']['canton'] !== ''
                    ? $validacion['datos']['canton']
                    : null,
                ':id_zona' => $idZona,
            ]);

            if ($stmt->rowCount() === 0 && !$this->obtenerZona($idZona)) {
                return [
                    'exito' => false,
                    'errores' => ['La zona que intentas modificar no existe.'],
                ];
            }

            return ['exito' => true, 'errores' => []];
        } catch (PDOException $e) {
            return [
                'exito' => false,
                'errores' => [$this->mensajeAmigable($e)],
            ];
        }
    }

    // Elimina una zona si no está relacionada con empresas o tarifas.
    public function eliminarZona(int $idZona): array
    {
        try {
            $stmt = $this->pdo->prepare(
                "DELETE FROM zonas_cobertura
                 WHERE id_zona = :id_zona"
            );
            $stmt->execute([':id_zona' => $idZona]);

            if ($stmt->rowCount() === 0) {
                return [
                    'exito' => false,
                    'errores' => ['La zona no existe o ya fue eliminada.'],
                ];
            }

            return ['exito' => true, 'errores' => []];
        } catch (PDOException $e) {
            return [
                'exito' => false,
                'errores' => [$this->mensajeAmigable($e)],
            ];
        }
    }

    // Traduce errores frecuentes de SQL Server a mensajes claros.
    private function mensajeAmigable(PDOException $e): string
    {
        $codigoSql = (int) ($e->errorInfo[1] ?? 0);

        if ($codigoSql === 2601 || $codigoSql === 2627) {
            return 'Ya existe una zona con ese nombre en esa provincia.';
        }

        if ($codigoSql === 547) {
            return 'No se puede eliminar esa zona porque está asociada a empresas o tarifas.';
        }

        if ($codigoSql === 50054) {
            return 'Solo un administrador activo puede suspender empresas.';
        }

        if ($codigoSql === 50055) {
            return 'La empresa no existe o no está activa.';
        }

        return 'Lo sentimos, no se pudo completar la solicitud. Revisa los datos y vuelve a intentarlo.';
    }
}