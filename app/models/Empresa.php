<?php
/**
 * Archivo: Empresa.php
 * Modulo: BD - Empresa
 * Responsable: Santiago Correa
 * Descripcion: Consultas de empresas y solicitudes recibidas.
 */

class Empresa
{
    private PDO $pdo;

    // Recibe la conexión PDO que usará el modelo
    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    // Retorna la empresa asociada a un usuario o null si no existe
    public function obtenerPorUsuario(int $idUsuario): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id_empresa, nombre_comercial, identificacion, telefono,
                    direccion, descripcion, estado, fecha_registro
             FROM empresas WHERE id_usuario = :usuario"
        );
        $stmt->execute([':usuario' => $idUsuario]);
        $empresa = $stmt->fetch(PDO::FETCH_ASSOC);
        return $empresa ?: null;
    }

    // Actualiza los datos editables del perfil de empresa
    public function actualizarPerfil(int $idUsuario, array $datos): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE empresas
             SET nombre_comercial = :nombre, telefono = :telefono,
                 direccion = :direccion, descripcion = :descripcion
             WHERE id_usuario = :usuario"
        );
        $stmt->execute([
            ':nombre' => $datos['nombre_comercial'],
            ':telefono' => $datos['telefono'],
            ':direccion' => $datos['direccion'],
            ':descripcion' => $datos['descripcion'],
            ':usuario' => $idUsuario,
        ]);
    }

    // Retorna solicitudes de una empresa ordenadas con las pendientes primero
    public function listarSolicitudes(int $idEmpresa, ?string $estado = null): array
    {
        $sql = "SELECT s.id_solicitud, s.estado, s.fecha_mudanza, s.fecha_creacion,
                       s.direccion_origen, s.direccion_destino, s.descripcion,
                       s.motivo_respuesta, p.monto_total,
                       u.nombre AS cliente, u.telefono AS telefono_cliente,
                       u.correo AS correo_cliente,
                       zo.nombre AS zona_origen, zd.nombre AS zona_destino
                FROM solicitudes s
                INNER JOIN proformas p ON p.id_proforma = s.id_proforma
                INNER JOIN usuarios u ON u.id_usuario = s.id_cliente
                INNER JOIN zonas_cobertura zo ON zo.id_zona = p.id_zona_origen
                INNER JOIN zonas_cobertura zd ON zd.id_zona = p.id_zona_destino
                WHERE p.id_empresa = :empresa";
        $params = [':empresa' => $idEmpresa];
        if ($estado !== null) {
            $sql .= " AND s.estado = :estado";
            $params[':estado'] = $estado;
        }
        $sql .= " ORDER BY CASE WHEN s.estado = 'pendiente' THEN 0 ELSE 1 END,
                           s.fecha_mudanza, s.id_solicitud";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Retorna los datos necesarios para notificar al cliente de una solicitud
    public function obtenerSolicitudParaNotificacion(int $idEmpresa, int $idSolicitud): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT s.id_solicitud, s.fecha_mudanza, s.direccion_origen,
                    s.direccion_destino, s.descripcion, u.nombre AS cliente,
                    u.correo AS correo_cliente
             FROM solicitudes s
             INNER JOIN proformas p ON p.id_proforma = s.id_proforma
             INNER JOIN usuarios u ON u.id_usuario = s.id_cliente
             WHERE p.id_empresa = :empresa AND s.id_solicitud = :solicitud"
        );
        $stmt->execute([':empresa' => $idEmpresa, ':solicitud' => $idSolicitud]);
        $solicitud = $stmt->fetch(PDO::FETCH_ASSOC);
        return $solicitud ?: null;
    }

    // Ejecuta el procedimiento almacenado que responde una solicitud
    public function responderSolicitud(int $idEmpresa, int $idSolicitud, string $respuesta, ?string $motivo): void
    {
        $stmt = $this->pdo->prepare(
            "EXEC sp_responder_solicitud
                @id_solicitud = :solicitud,
                @id_empresa = :empresa,
                @respuesta = :respuesta,
                @motivo = :motivo"
        );
        $stmt->execute([
            ':solicitud' => $idSolicitud,
            ':empresa' => $idEmpresa,
            ':respuesta' => $respuesta,
            ':motivo' => $motivo,
        ]);
    }

    // Ejecuta el procedimiento almacenado que completa una solicitud
    public function completarSolicitud(int $idEmpresa, int $idSolicitud): void
    {
        $stmt = $this->pdo->prepare(
            "EXEC sp_completar_solicitud
                @id_solicitud = :solicitud,
                @id_empresa = :empresa"
        );
        $stmt->execute([':solicitud' => $idSolicitud, ':empresa' => $idEmpresa]);
    }

    // Cuenta las solicitudes de una empresa agrupadas por estado
    public function contarSolicitudesPorEstado(int $idEmpresa): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT s.estado, COUNT(*) AS total
             FROM solicitudes s
             INNER JOIN proformas p ON p.id_proforma = s.id_proforma
             WHERE p.id_empresa = :empresa
             GROUP BY s.estado"
        );
        $stmt->execute([':empresa' => $idEmpresa]);
        $conteos = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            $conteos[$fila['estado']] = (int) $fila['total'];
        }
        return $conteos;
    }

    // Retorna la calificación promedio y la cantidad de reseñas de una empresa
    public function obtenerCalificacionPromedio(int $idEmpresa): array
    {
        $stmt = $this->pdo->prepare(
            "EXEC sp_calcular_calificacion_promedio @id_empresa = :empresa"
        );
        $stmt->execute([':empresa' => $idEmpresa]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: ['promedio' => 0, 'total_resenas' => 0];
    }

    // Retorna las reseñas visibles de una empresa
    public function listarResenas(int $idEmpresa): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT r.calificacion, r.comentario, r.fecha, u.nombre AS cliente
             FROM resenas r
             INNER JOIN usuarios u ON u.id_usuario = r.id_cliente
             WHERE r.id_empresa = :empresa AND r.estado = 'visible'
             ORDER BY r.fecha DESC, r.id_resena DESC"
        );
        $stmt->execute([':empresa' => $idEmpresa]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
