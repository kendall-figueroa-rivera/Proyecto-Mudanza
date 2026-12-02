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

    /* Consultas del cliente y del perfil publico (Esteban Montero) */

    // Retorna promedio y total de resenas visibles con sp_calcular_calificacion_promedio
    public function calcularPromedio(int $idEmpresa): array
    {
        $stmt = $this->pdo->prepare("EXEC sp_calcular_calificacion_promedio @id_empresa = :id");
        $stmt->execute([':id' => $idEmpresa]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        return [
            'promedio'      => (float) ($fila['promedio'] ?? 0),
            'total_resenas' => (int) ($fila['total_resenas'] ?? 0),
        ];
    }

    // Retorna las resenas visibles de una empresa, de la mas reciente a la mas antigua
    public function listarVisiblesPorEmpresa(int $idEmpresa): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT r.calificacion, r.comentario, r.fecha, u.nombre AS cliente
             FROM resenas r
             INNER JOIN usuarios u ON u.id_usuario = r.id_cliente
             WHERE r.id_empresa = :id AND r.estado = 'visible'
             ORDER BY r.fecha DESC"
        );
        $stmt->execute([':id' => $idEmpresa]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Retorna las resenas que escribio el cliente (sin las eliminadas por moderacion)
    public function listarPorCliente(int $idCliente): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT r.calificacion, r.comentario, r.fecha, r.estado, e.nombre_comercial
             FROM resenas r
             INNER JOIN empresas e ON e.id_empresa = r.id_empresa
             WHERE r.id_cliente = :cliente AND r.estado <> 'eliminada'
             ORDER BY r.fecha DESC"
        );
        $stmt->execute([':cliente' => $idCliente]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Guarda la resena de una solicitud completada
    public function registrar(int $idSolicitud, int $idCliente, int $idEmpresa, int $calificacion, ?string $comentario): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO resenas (id_solicitud, id_cliente, id_empresa, calificacion, comentario)
             VALUES (:solicitud, :cliente, :empresa, :calificacion, :comentario)"
        );
        $stmt->execute([
            ':solicitud'    => $idSolicitud,
            ':cliente'      => $idCliente,
            ':empresa'      => $idEmpresa,
            ':calificacion' => $calificacion,
            ':comentario'   => $comentario,
        ]);
    }
}
