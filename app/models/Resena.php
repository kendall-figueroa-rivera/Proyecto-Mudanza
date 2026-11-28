<?php
/**
 * Archivo: Resena.php
 * Modulo: BD - Reseña
 * Responsable: Josué Azofeifa
 * Descripcion: Consultas y cambios de estado para moderación de reseñas.
 */

class Resena
{
    private PDO $pdo;

    // Recibe la conexión centralizada de la aplicación.
    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    // Lista las reseñas visibles y ocultas con su cliente y empresa.
    public function listarParaModeracion(): array
    {
        return $this->pdo->query(
            "SELECT r.id_resena, r.calificacion, r.comentario, r.fecha, r.estado,
                    u.nombre AS cliente, e.nombre_comercial AS empresa
             FROM resenas r
             INNER JOIN usuarios u ON u.id_usuario = r.id_cliente
             INNER JOIN empresas e ON e.id_empresa = r.id_empresa
             WHERE r.estado IN ('visible', 'oculta')
             ORDER BY r.fecha DESC, r.id_resena DESC"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    // Cambia el estado sin reabrir una reseña eliminada ni liberar su solicitud.
    public function cambiarEstadoModeracion(int $idResena, string $estado): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE resenas SET estado = :estado
             WHERE id_resena = :id AND estado IN ('visible', 'oculta') AND estado <> :nuevo"
        );

        $stmt->execute([
            ':estado' => $estado,
            ':id' => $idResena,
            ':nuevo' => $estado,
        ]);

        return $stmt->rowCount() > 0;
    }
}
