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

    /* =========================================================
     *  Directorio publico y busqueda (agregado por Esteban Montero)
     * ========================================================= */

    // Busca empresas activas por nombre, zona de origen/destino (texto) y calificacion minima
    public function buscarActivas(string $nombre, string $origen, string $destino, int $minimo): array
    {
        $sql = "SELECT e.id_empresa, e.nombre_comercial, e.descripcion, e.telefono,
                       ISNULL(r.promedio, 0) AS promedio, ISNULL(r.total, 0) AS total_resenas,
                       z.zonas
                FROM empresas e
                OUTER APPLY (
                    SELECT CAST(AVG(CAST(calificacion AS DECIMAL(4,2))) AS DECIMAL(3,2)) AS promedio,
                           COUNT(*) AS total
                    FROM resenas
                    WHERE id_empresa = e.id_empresa AND estado = 'visible'
                ) r
                OUTER APPLY (
                    SELECT STRING_AGG(zc.nombre, ', ') AS zonas
                    FROM empresa_zona ez
                    INNER JOIN zonas_cobertura zc ON zc.id_zona = ez.id_zona
                    WHERE ez.id_empresa = e.id_empresa
                ) z
                WHERE e.estado = 'activa'";
        $params = [];

        if ($nombre !== '') {
            $sql .= " AND e.nombre_comercial LIKE :nombre";
            $params[':nombre'] = '%' . $nombre . '%';
        }
        // Cada filtro de zona usa parametros con nombre distinto (sqlsrv no permite repetirlos)
        foreach (['origen' => $origen, 'destino' => $destino] as $clave => $texto) {
            if ($texto === '') {
                continue;
            }
            $sql .= " AND EXISTS (
                        SELECT 1 FROM empresa_zona ez2
                        INNER JOIN zonas_cobertura z2 ON z2.id_zona = ez2.id_zona
                        WHERE ez2.id_empresa = e.id_empresa
                          AND (z2.nombre LIKE :{$clave}_n OR z2.provincia LIKE :{$clave}_p
                               OR z2.canton LIKE :{$clave}_c))";
            $params[":{$clave}_n"] = '%' . $texto . '%';
            $params[":{$clave}_p"] = '%' . $texto . '%';
            $params[":{$clave}_c"] = '%' . $texto . '%';
        }
        if ($minimo >= 1 && $minimo <= 5) {
            $sql .= " AND ISNULL(r.promedio, 0) >= :minimo";
            $params[':minimo'] = $minimo;
        }
        $sql .= " ORDER BY ISNULL(r.promedio, 0) DESC, e.nombre_comercial";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Busca empresas activas con tarifa para una ruta exacta, ordenadas por precio o calificacion
    public function buscarPorRuta(int $idZonaOrigen, int $idZonaDestino, string $orden): array
    {
        $ordenSql = $orden === 'calificacion'
            ? 'ISNULL(r.promedio, 0) DESC, monto_estimado'
            : 'monto_estimado, ISNULL(r.promedio, 0) DESC';

        $stmt = $this->pdo->prepare(
            "SELECT e.id_empresa, e.nombre_comercial, e.descripcion,
                    t.distancia_km, t.precio_base, t.precio_por_km,
                    (t.precio_base + t.precio_por_km * t.distancia_km) AS monto_estimado,
                    ISNULL(r.promedio, 0) AS promedio, ISNULL(r.total, 0) AS total_resenas
             FROM tarifas t
             INNER JOIN empresas e ON e.id_empresa = t.id_empresa
             OUTER APPLY (
                 SELECT CAST(AVG(CAST(calificacion AS DECIMAL(4,2))) AS DECIMAL(3,2)) AS promedio,
                        COUNT(*) AS total
                 FROM resenas
                 WHERE id_empresa = e.id_empresa AND estado = 'visible'
             ) r
             WHERE t.activo = 1
               AND e.estado = 'activa'
               AND t.id_zona_origen = :origen
               AND t.id_zona_destino = :destino
             ORDER BY $ordenSql"
        );
        $stmt->execute([':origen' => $idZonaOrigen, ':destino' => $idZonaDestino]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Retorna los datos publicos de una empresa activa, o null si no existe o no esta activa
    public function obtenerActiva(int $idEmpresa): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT e.id_empresa, e.nombre_comercial, e.descripcion, e.telefono,
                    e.direccion, e.fecha_registro, u.correo
             FROM empresas e
             INNER JOIN usuarios u ON u.id_usuario = e.id_usuario
             WHERE e.id_empresa = :id AND e.estado = 'activa'"
        );
        $stmt->execute([':id' => $idEmpresa]);
        $empresa = $stmt->fetch(PDO::FETCH_ASSOC);
        return $empresa ?: null;
    }

    // Retorna las zonas donde trabaja una empresa
    public function listarZonasDeEmpresa(int $idEmpresa): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT z.id_zona, z.nombre, z.provincia, z.canton
             FROM empresa_zona ez
             INNER JOIN zonas_cobertura z ON z.id_zona = ez.id_zona
             WHERE ez.id_empresa = :id
             ORDER BY z.provincia, z.nombre"
        );
        $stmt->execute([':id' => $idEmpresa]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Retorna las rutas con tarifa activa de una empresa y su precio estimado
    public function listarTarifasPublicas(int $idEmpresa): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT t.id_zona_origen, t.id_zona_destino,
                    zo.nombre AS zona_origen, zd.nombre AS zona_destino,
                    t.distancia_km, t.precio_base, t.precio_por_km,
                    (t.precio_base + t.precio_por_km * t.distancia_km) AS monto_estimado
             FROM tarifas t
             INNER JOIN zonas_cobertura zo ON zo.id_zona = t.id_zona_origen
             INNER JOIN zonas_cobertura zd ON zd.id_zona = t.id_zona_destino
             WHERE t.id_empresa = :id AND t.activo = 1
             ORDER BY zo.nombre, zd.nombre"
        );
        $stmt->execute([':id' => $idEmpresa]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Retorna id y nombre de las empresas activas para el selector de la proforma
    public function listarActivas(): array
    {
        return $this->pdo->query(
            "SELECT id_empresa, nombre_comercial
             FROM empresas
             WHERE estado = 'activa'
             ORDER BY nombre_comercial"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    // Retorna las rutas (origen y destino) con tarifa activa de las empresas activas,
    // solo entre zonas que la empresa cubre, que son las que sp_generar_proforma acepta
    public function listarRutasActivas(): array
    {
        return $this->pdo->query(
            "SELECT t.id_empresa, t.id_zona_origen, t.id_zona_destino
             FROM tarifas t
             INNER JOIN empresas e ON e.id_empresa = t.id_empresa
             WHERE t.activo = 1
               AND e.estado = 'activa'
               AND EXISTS (SELECT 1 FROM empresa_zona ez
                           WHERE ez.id_empresa = t.id_empresa AND ez.id_zona = t.id_zona_origen)
               AND EXISTS (SELECT 1 FROM empresa_zona ez
                           WHERE ez.id_empresa = t.id_empresa AND ez.id_zona = t.id_zona_destino)"
        )->fetchAll(PDO::FETCH_ASSOC);
    }
}
