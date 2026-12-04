<?php
/**
 * Archivo: Usuario.php
 * Modulo: BD - Usuario
 * Responsable: Kendall Figueroa
 * Descripcion: Acceso a datos de usuarios para autenticación,
 *              gestión de cuentas y administración.
 */

class Usuario
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    // Busca los datos necesarios para validar el inicio de sesión.
    public function buscarParaLogin(string $correo): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT u.id_usuario, u.nombre, u.password_hash, u.activo, r.nombre AS rol
             FROM usuarios u
             INNER JOIN roles r ON r.id_rol = u.id_rol
             WHERE u.correo = :correo"
        );
        $stmt->execute([':correo' => $correo]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);

        return $fila ?: null;
    }

    // Busca un usuario por correo sin recuperar su contraseña.
    public function buscarPorCorreo(string $correo): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id_usuario, nombre, correo, activo
             FROM usuarios
             WHERE correo = :correo"
        );
        $stmt->execute([':correo' => $correo]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);

        return $fila ?: null;
    }

    /**
     * Registra la cuenta y, si corresponde, crea su perfil de empresa
     * con estado pendiente. Ambas operaciones se hacen en una transacción.
     */
    public function registrarCuenta(int $idRol, array $datos, string $hash): int
    {
        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare(
                "EXEC sp_registrar_usuario
                    @id_rol = :id_rol,
                    @nombre = :nombre,
                    @correo = :correo,
                    @password_hash = :password_hash,
                    @telefono = :telefono"
            );
            $stmt->execute([
                ':id_rol'        => $idRol,
                ':nombre'        => $datos['nombre'],
                ':correo'        => $datos['correo'],
                ':password_hash' => $hash,
                ':telefono'      => ($datos['telefono'] ?? '') !== '' ? $datos['telefono'] : null,
            ]);
            $fila = $stmt->fetch(PDO::FETCH_ASSOC);
            $idUsuario = (int) $fila['id_usuario'];

            if ($datos['tipo_cuenta'] === 'empresa') {
                $stmtEmpresa = $this->pdo->prepare(
                    "INSERT INTO empresas (id_usuario, nombre_comercial, identificacion, estado)
                     VALUES (:id_usuario, :nombre_comercial, :identificacion, 'pendiente')"
                );
                $stmtEmpresa->execute([
                    ':id_usuario'       => $idUsuario,
                    ':nombre_comercial' => $datos['nombre_comercial'],
                    ':identificacion'   => $datos['identificacion'],
                ]);
            }

            $this->pdo->commit();

            return $idUsuario;
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    // Busca un usuario por ID junto con su rol y el estado de su cuenta.
    public function buscarPorId(int $idUsuario): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT u.id_usuario, u.nombre, u.correo, u.telefono, u.fecha_registro, u.activo,
                    r.nombre AS rol
             FROM usuarios u
             INNER JOIN roles r ON r.id_rol = u.id_rol
             WHERE u.id_usuario = :id"
        );
        $stmt->execute([':id' => $idUsuario]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);

        return $fila ?: null;
    }

    // Lista las cuentas con su rol y estado, sin incluir credenciales.
    public function listarParaAdministracion(): array
    {
        return $this->pdo->query(
            "SELECT u.id_usuario, u.nombre, u.correo, u.telefono, u.fecha_registro,
                    u.activo, r.nombre AS rol
             FROM usuarios u
             INNER JOIN roles r ON r.id_rol = u.id_rol
             ORDER BY u.fecha_registro DESC, u.id_usuario DESC"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    // Desactiva la cuenta y retira su empresa del directorio en una sola transacción.
    public function desactivarCuenta(int $idUsuario): bool
    {
        $this->pdo->beginTransaction();

        try {
            $stmt = $this->pdo->prepare(
                "UPDATE usuarios SET activo = 0
                 WHERE id_usuario = :id AND activo = 1
                   AND id_rol IN (
                       SELECT id_rol FROM roles WHERE nombre IN ('cliente', 'empresa')
                   )"
            );
            $stmt->execute([':id' => $idUsuario]);
            $cambio = $stmt->rowCount() > 0;

            if ($cambio) {
                $stmt = $this->pdo->prepare(
                    "UPDATE empresas SET estado = 'inactiva'
                     WHERE id_usuario = :id AND estado <> 'inactiva'"
                );
                $stmt->execute([':id' => $idUsuario]);
            }

            $this->pdo->commit();

            return $cambio;
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    // Restablece el acceso a una cuenta inactiva de cliente o empresa.
    public function reactivarCuenta(int $idUsuario, int $idAdmin): bool
    {
        $this->pdo->beginTransaction();

        try {
            $stmt = $this->pdo->prepare(
                "SELECT u.id_usuario
                 FROM usuarios u WITH (UPDLOCK, HOLDLOCK)
                 INNER JOIN roles r ON r.id_rol = u.id_rol
                 WHERE u.id_usuario = :id
                   AND u.activo = 0
                   AND r.nombre IN ('cliente', 'empresa')"
            );
            $stmt->execute([':id' => $idUsuario]);
            $puedeReactivar = $stmt->fetchColumn() !== false;
            $stmt->closeCursor();

            if ($puedeReactivar) {
                $stmt = $this->pdo->prepare(
                    "EXEC dbo.sp_cambiar_estado_usuario
                        @id_usuario = :id_usuario,
                        @id_admin = :id_admin,
                        @activo = 1"
                );
                $stmt->execute([
                    ':id_usuario' => $idUsuario,
                    ':id_admin'   => $idAdmin,
                ]);
                $stmt->closeCursor();
            }

            $this->pdo->commit();

            return $puedeReactivar;
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    // Retorna el hash de la contraseña de un usuario activo.
    public function obtenerHash(int $idUsuario): ?string
    {
        $stmt = $this->pdo->prepare(
            "SELECT password_hash FROM usuarios
             WHERE id_usuario = :id AND activo = 1"
        );
        $stmt->execute([':id' => $idUsuario]);
        $hash = $stmt->fetchColumn();

        return $hash === false ? null : (string) $hash;
    }

    // Actualiza el nombre y el teléfono del usuario.
    public function actualizarPerfil(int $idUsuario, string $nombre, ?string $telefono): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE usuarios
             SET nombre = :nombre, telefono = :telefono
             WHERE id_usuario = :id"
        );
        $stmt->execute([
            ':nombre'   => $nombre,
            ':telefono' => $telefono,
            ':id'       => $idUsuario,
        ]);
    }

    // Guarda el nuevo hash de la contraseña.
    public function actualizarContrasena(int $idUsuario, string $hash): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE usuarios SET password_hash = :hash WHERE id_usuario = :id"
        );
        $stmt->execute([':hash' => $hash, ':id' => $idUsuario]);
    }
}