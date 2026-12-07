<?php
/**
 * Archivo: Notificacion.php
 * Modulo: BD - Notificacion
 * Responsable: Esteban Montero
 * Descripcion: Acceso a datos de la tabla notificaciones (avisos internos
 *              que se muestran en los paneles).
 */

class Notificacion
{
    private PDO $pdo;

    // Recibe la conexion PDO compartida de config/database.php
    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    // Guarda una notificacion para un usuario
    public function crear(int $idUsuario, string $mensaje): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO notificaciones (id_usuario, mensaje) VALUES (:usuario, :mensaje)"
        );
        $stmt->execute([':usuario' => $idUsuario, ':mensaje' => $mensaje]);
    }

    // Guarda una notificacion para el usuario dueno de una empresa
    public function crearParaEmpresa(int $idEmpresa, string $mensaje): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO notificaciones (id_usuario, mensaje)
             SELECT id_usuario, :mensaje FROM empresas WHERE id_empresa = :empresa"
        );
        $stmt->execute([':mensaje' => $mensaje, ':empresa' => $idEmpresa]);
    }

    // Retorna las notificaciones mas recientes del usuario (maximo 50)
    public function listar(int $idUsuario, int $limite = 8): array
    {
        $limite = max(1, min($limite, 50));
        $stmt = $this->pdo->prepare(
            "SELECT TOP ($limite) id_notificacion, mensaje, leida, fecha
             FROM notificaciones
             WHERE id_usuario = :usuario
             ORDER BY fecha DESC"
        );
        $stmt->execute([':usuario' => $idUsuario]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Marca como leidas todas las notificaciones del usuario
    public function marcarLeidas(int $idUsuario): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE notificaciones SET leida = 1 WHERE id_usuario = :usuario AND leida = 0"
        );
        $stmt->execute([':usuario' => $idUsuario]);
    }
}
