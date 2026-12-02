<?php
/**
 * Archivo: Proforma.php
 * Modulo: BD - Proforma
 * Responsable: Esteban Montero
 * Descripcion: Acceso a datos de la tabla proformas: generacion con
 *              sp_generar_proforma, vencimiento automatico y consultas
 *              del cliente.
 */

class Proforma
{
    private PDO $pdo;

    // Recibe la conexion PDO compartida de config/database.php
    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    // Genera una proforma con sp_generar_proforma y retorna su id
    public function generar(int $idCliente, int $idEmpresa, int $idZonaOrigen, int $idZonaDestino): int
    {
        $stmt = $this->pdo->prepare(
            "EXEC sp_generar_proforma
                @id_cliente = :cliente,
                @id_empresa = :empresa,
                @id_zona_origen = :origen,
                @id_zona_destino = :destino"
        );
        $stmt->execute([
            ':cliente' => $idCliente,
            ':empresa' => $idEmpresa,
            ':origen'  => $idZonaOrigen,
            ':destino' => $idZonaDestino,
        ]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        return (int) ($fila['id_proforma'] ?? 0);
    }

    // Marca como vencidas las proformas vigentes del cliente que pasaron su plazo
    public function marcarVencidas(int $idCliente, int $dias): void
    {
        // Los dias van escritos en el SQL porque SQL Server no opera DATEADD con texto;
        // es seguro porque siempre llega como entero desde una constante del controlador
        $dias = (int) $dias;
        $stmt = $this->pdo->prepare(
            "UPDATE proformas
             SET estado = 'vencida'
             WHERE id_cliente = :cliente
               AND estado = 'vigente'
               AND fecha_generacion < DATEADD(DAY, -$dias, GETDATE())"
        );
        $stmt->execute([':cliente' => $idCliente]);
    }

    // Retorna una proforma del cliente con empresa, zonas y tarifa, o null si no existe
    public function obtener(int $idCliente, int $idProforma, int $dias): ?array
    {
        $dias = (int) $dias;
        $stmt = $this->pdo->prepare(
            "SELECT p.id_proforma, p.id_empresa, p.distancia_km, p.monto_total, p.estado,
                    p.fecha_generacion, e.nombre_comercial,
                    zo.nombre AS zona_origen, zo.provincia AS provincia_origen,
                    zd.nombre AS zona_destino, zd.provincia AS provincia_destino,
                    t.precio_base, t.precio_por_km,
                    DATEADD(DAY, $dias, p.fecha_generacion) AS fecha_vence,
                    s.id_solicitud
             FROM proformas p
             INNER JOIN empresas e ON e.id_empresa = p.id_empresa
             INNER JOIN zonas_cobertura zo ON zo.id_zona = p.id_zona_origen
             INNER JOIN zonas_cobertura zd ON zd.id_zona = p.id_zona_destino
             INNER JOIN tarifas t ON t.id_tarifa = p.id_tarifa
             LEFT JOIN solicitudes s ON s.id_proforma = p.id_proforma
             WHERE p.id_proforma = :id AND p.id_cliente = :cliente"
        );
        $stmt->execute([':id' => $idProforma, ':cliente' => $idCliente]);
        $proforma = $stmt->fetch(PDO::FETCH_ASSOC);
        return $proforma ?: null;
    }

    // Retorna el historial de proformas del cliente; si se indica estado, filtra por el
    public function listarPorCliente(int $idCliente, int $dias, ?string $estado = null): array
    {
        $dias = (int) $dias;
        $sql = "SELECT p.id_proforma, p.monto_total, p.estado, p.fecha_generacion,
                       p.distancia_km, e.nombre_comercial,
                       zo.nombre AS zona_origen, zd.nombre AS zona_destino,
                       DATEADD(DAY, $dias, p.fecha_generacion) AS fecha_vence,
                       s.id_solicitud
                FROM proformas p
                INNER JOIN empresas e ON e.id_empresa = p.id_empresa
                INNER JOIN zonas_cobertura zo ON zo.id_zona = p.id_zona_origen
                INNER JOIN zonas_cobertura zd ON zd.id_zona = p.id_zona_destino
                LEFT JOIN solicitudes s ON s.id_proforma = p.id_proforma
                WHERE p.id_cliente = :cliente";
        $params = [':cliente' => $idCliente];

        if ($estado !== null) {
            $sql .= " AND p.estado = :estado";
            $params[':estado'] = $estado;
        }
        $sql .= " ORDER BY p.fecha_generacion DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Cuenta las proformas vigentes del cliente
    public function contarVigentes(int $idCliente): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM proformas WHERE id_cliente = :cliente AND estado = 'vigente'"
        );
        $stmt->execute([':cliente' => $idCliente]);
        return (int) $stmt->fetchColumn();
    }
}
