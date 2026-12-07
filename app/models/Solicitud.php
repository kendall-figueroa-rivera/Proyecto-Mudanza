<?php
/**
 * Archivo: Solicitud.php
 * Modulo: BD - Solicitud
 * Responsable: Esteban Montero
 * Descripcion: Acceso a datos de la tabla solicitudes desde el lado del
 *              cliente: creacion con sp_crear_solicitud, consulta,
 *              cancelacion y solicitudes listas para calificar.
 */

class Solicitud
{
    private PDO $pdo;

    // Recibe la conexion PDO compartida de config/database.php
    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    // Crea una solicitud con sp_crear_solicitud y retorna su id
    public function crear(int $idCliente, int $idProforma, string $origen, string $destino, string $fecha, ?string $descripcion): int
    {
        $stmt = $this->pdo->prepare(
            "EXEC sp_crear_solicitud
                @id_cliente = :cliente,
                @id_proforma = :proforma,
                @direccion_origen = :origen,
                @direccion_destino = :destino,
                @fecha_mudanza = :fecha,
                @descripcion = :descripcion"
        );
        $stmt->execute([
            ':cliente'     => $idCliente,
            ':proforma'    => $idProforma,
            ':origen'      => $origen,
            ':destino'     => $destino,
            ':fecha'       => $fecha,
            ':descripcion' => $descripcion,
        ]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        return (int) ($fila['id_solicitud'] ?? 0);
    }

    // Retorna el id de la solicitud que el cliente ya creo con esa proforma, o null si no hay
    public function obtenerIdPorProforma(int $idCliente, int $idProforma): ?int
    {
        $stmt = $this->pdo->prepare(
            "SELECT id_solicitud FROM solicitudes WHERE id_cliente = :cliente AND id_proforma = :proforma"
        );
        $stmt->execute([':cliente' => $idCliente, ':proforma' => $idProforma]);
        $id = $stmt->fetchColumn();
        return $id !== false ? (int) $id : null;
    }

    // Retorna los datos para avisar por correo a la empresa de una solicitud nueva, o null
    public function obtenerParaCorreoEmpresa(int $idSolicitud): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT s.id_solicitud, s.fecha_mudanza, s.direccion_origen, s.direccion_destino,
                    s.descripcion, p.monto_total, e.nombre_comercial,
                    ue.correo AS correo_empresa, uc.nombre AS cliente,
                    zo.nombre AS zona_origen, zd.nombre AS zona_destino
             FROM solicitudes s
             INNER JOIN proformas p ON p.id_proforma = s.id_proforma
             INNER JOIN empresas e ON e.id_empresa = p.id_empresa
             INNER JOIN usuarios ue ON ue.id_usuario = e.id_usuario
             INNER JOIN usuarios uc ON uc.id_usuario = s.id_cliente
             INNER JOIN zonas_cobertura zo ON zo.id_zona = p.id_zona_origen
             INNER JOIN zonas_cobertura zd ON zd.id_zona = p.id_zona_destino
             WHERE s.id_solicitud = :id"
        );
        $stmt->execute([':id' => $idSolicitud]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        return $fila ?: null;
    }

    // Retorna todas las solicitudes del cliente con empresa, ruta, monto y su resena si existe
    public function listarPorCliente(int $idCliente): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT s.id_solicitud, s.estado, s.fecha_mudanza, s.fecha_creacion,
                    s.direccion_origen, s.direccion_destino, s.descripcion,
                    s.motivo_respuesta, p.monto_total, p.id_proforma,
                    e.nombre_comercial, e.telefono AS telefono_empresa,
                    zo.nombre AS zona_origen, zd.nombre AS zona_destino,
                    r.id_resena
             FROM solicitudes s
             INNER JOIN proformas p ON p.id_proforma = s.id_proforma
             INNER JOIN empresas e ON e.id_empresa = p.id_empresa
             INNER JOIN zonas_cobertura zo ON zo.id_zona = p.id_zona_origen
             INNER JOIN zonas_cobertura zd ON zd.id_zona = p.id_zona_destino
             LEFT JOIN resenas r ON r.id_solicitud = s.id_solicitud
             WHERE s.id_cliente = :cliente
             ORDER BY s.fecha_creacion DESC"
        );
        $stmt->execute([':cliente' => $idCliente]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Retorna estado, fecha y usuario de la empresa de una solicitud del cliente, o null
    public function obtenerParaCancelar(int $idCliente, int $idSolicitud): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT s.estado, s.fecha_mudanza, e.id_usuario AS id_usuario_empresa
             FROM solicitudes s
             INNER JOIN proformas p ON p.id_proforma = s.id_proforma
             INNER JOIN empresas e ON e.id_empresa = p.id_empresa
             WHERE s.id_solicitud = :id AND s.id_cliente = :cliente"
        );
        $stmt->execute([':id' => $idSolicitud, ':cliente' => $idCliente]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        return $fila ?: null;
    }

    // Cambia el estado de una solicitud a cancelada
    public function marcarCancelada(int $idSolicitud): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE solicitudes SET estado = 'cancelada' WHERE id_solicitud = :id"
        );
        $stmt->execute([':id' => $idSolicitud]);
    }

    // Retorna una solicitud completada y sin resena del cliente, o null si no se puede calificar
    public function obtenerParaCalificar(int $idCliente, int $idSolicitud): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT s.id_solicitud, s.fecha_mudanza, p.id_empresa, e.nombre_comercial,
                    zo.nombre AS zona_origen, zd.nombre AS zona_destino
             FROM solicitudes s
             INNER JOIN proformas p ON p.id_proforma = s.id_proforma
             INNER JOIN empresas e ON e.id_empresa = p.id_empresa
             INNER JOIN zonas_cobertura zo ON zo.id_zona = p.id_zona_origen
             INNER JOIN zonas_cobertura zd ON zd.id_zona = p.id_zona_destino
             LEFT JOIN resenas r ON r.id_solicitud = s.id_solicitud
             WHERE s.id_solicitud = :id
               AND s.id_cliente = :cliente
               AND s.estado = 'completada'
               AND r.id_resena IS NULL"
        );
        $stmt->execute([':id' => $idSolicitud, ':cliente' => $idCliente]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        return $fila ?: null;
    }

    // Retorna las solicitudes completadas del cliente que todavia no tienen resena
    public function listarPendientesDeCalificar(int $idCliente): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT s.id_solicitud, s.fecha_mudanza, e.nombre_comercial,
                    zo.nombre AS zona_origen, zd.nombre AS zona_destino
             FROM solicitudes s
             INNER JOIN proformas p ON p.id_proforma = s.id_proforma
             INNER JOIN empresas e ON e.id_empresa = p.id_empresa
             INNER JOIN zonas_cobertura zo ON zo.id_zona = p.id_zona_origen
             INNER JOIN zonas_cobertura zd ON zd.id_zona = p.id_zona_destino
             LEFT JOIN resenas r ON r.id_solicitud = s.id_solicitud
             WHERE s.id_cliente = :cliente AND s.estado = 'completada' AND r.id_resena IS NULL
             ORDER BY s.fecha_mudanza DESC"
        );
        $stmt->execute([':cliente' => $idCliente]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Cuenta las solicitudes pendientes o aceptadas del cliente
    public function contarActivas(int $idCliente): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM solicitudes
             WHERE id_cliente = :cliente AND estado IN ('pendiente', 'aceptada')"
        );
        $stmt->execute([':cliente' => $idCliente]);
        return (int) $stmt->fetchColumn();
    }

    // Cuenta las solicitudes completadas del cliente que no tienen resena
    public function contarPorCalificar(int $idCliente): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM solicitudes s
             LEFT JOIN resenas r ON r.id_solicitud = s.id_solicitud
             WHERE s.id_cliente = :cliente AND s.estado = 'completada' AND r.id_resena IS NULL"
        );
        $stmt->execute([':cliente' => $idCliente]);
        return (int) $stmt->fetchColumn();
    }

    // Retorna la proxima mudanza pendiente o aceptada del cliente, o null
    public function obtenerProximaMudanza(int $idCliente): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT TOP 1 s.id_solicitud, s.fecha_mudanza, s.estado, e.nombre_comercial,
                    zo.nombre AS zona_origen, zd.nombre AS zona_destino
             FROM solicitudes s
             INNER JOIN proformas p ON p.id_proforma = s.id_proforma
             INNER JOIN empresas e ON e.id_empresa = p.id_empresa
             INNER JOIN zonas_cobertura zo ON zo.id_zona = p.id_zona_origen
             INNER JOIN zonas_cobertura zd ON zd.id_zona = p.id_zona_destino
             WHERE s.id_cliente = :cliente
               AND s.estado IN ('pendiente', 'aceptada')
               AND s.fecha_mudanza >= CAST(GETDATE() AS DATE)
             ORDER BY s.fecha_mudanza"
        );
        $stmt->execute([':cliente' => $idCliente]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        return $fila ?: null;
    }
}
