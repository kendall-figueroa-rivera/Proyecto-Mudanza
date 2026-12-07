<?php
/**
 * Archivo: Flota.php
 * Modulo: BD - Flota
 * Responsable: Santiago Correa
 * Descripcion: Consultas de vehículos y rutas asignables.
 */

class Flota
{
    private PDO $pdo;

    // Recibe la conexión PDO que usará el modelo
    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    // Retorna los vehículos activos de una empresa
    public function listar(int $idEmpresa): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT f.id_vehiculo, f.placa, f.tipo_vehiculo, f.capacidad_kg,
                    f.estado, f.id_tarifa, zo.nombre AS zona_origen,
                    zd.nombre AS zona_destino
             FROM flota f
             LEFT JOIN tarifas t ON t.id_tarifa = f.id_tarifa
             LEFT JOIN zonas_cobertura zo ON zo.id_zona = t.id_zona_origen
             LEFT JOIN zonas_cobertura zd ON zd.id_zona = t.id_zona_destino
             WHERE f.id_empresa = :empresa AND f.activo = 1
             ORDER BY f.placa"
        );
        $stmt->execute([':empresa' => $idEmpresa]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Retorna las rutas activas que puede asignar la empresa a sus vehículos
    public function listarRutas(int $idEmpresa): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT t.id_tarifa, zo.nombre AS zona_origen, zd.nombre AS zona_destino
             FROM tarifas t
             INNER JOIN zonas_cobertura zo ON zo.id_zona = t.id_zona_origen
             INNER JOIN zonas_cobertura zd ON zd.id_zona = t.id_zona_destino
             WHERE t.id_empresa = :empresa AND t.activo = 1
             ORDER BY zo.nombre, zd.nombre"
        );
        $stmt->execute([':empresa' => $idEmpresa]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Retorna un vehículo activo de una empresa o null si no existe
    public function obtener(int $idEmpresa, int $idVehiculo): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id_vehiculo, placa, tipo_vehiculo, capacidad_kg, estado, id_tarifa
             FROM flota
             WHERE id_vehiculo = :id AND id_empresa = :empresa AND activo = 1"
        );
        $stmt->execute([':id' => $idVehiculo, ':empresa' => $idEmpresa]);
        $vehiculo = $stmt->fetch(PDO::FETCH_ASSOC);
        return $vehiculo ?: null;
    }

    // Retorna el vehículo asociado a una placa o null si no existe
    public function obtenerPorPlaca(string $placa): ?array
    {
        $stmt = $this->pdo->prepare("SELECT id_vehiculo, id_empresa, activo FROM flota WHERE placa = :placa");
        $stmt->execute([':placa' => $placa]);
        $vehiculo = $stmt->fetch(PDO::FETCH_ASSOC);
        return $vehiculo ?: null;
    }

    // Reactiva un vehículo de la empresa y retorna la cantidad de filas actualizadas
    public function reactivar(int $idEmpresa, int $idVehiculo, array $datos): int
    {
        $stmt = $this->pdo->prepare(
            "UPDATE flota SET placa = :placa, tipo_vehiculo = :tipo, capacidad_kg = :capacidad,
                    estado = :estado, id_tarifa = :tarifa, activo = 1
             WHERE id_vehiculo = :id AND id_empresa = :empresa AND activo = 0"
        );
        $stmt->execute([
            ':placa' => $datos['placa'],
            ':tipo' => $datos['tipo'],
            ':capacidad' => $datos['capacidad'],
            ':estado' => $datos['estado'],
            ':tarifa' => $datos['tarifa'],
            ':id' => $idVehiculo,
            ':empresa' => $idEmpresa,
        ]);
        return $stmt->rowCount();
    }

    // Inserta un vehículo en la flota de una empresa
    public function crear(int $idEmpresa, array $datos): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO flota (id_empresa, placa, tipo_vehiculo, capacidad_kg, estado, id_tarifa)
             VALUES (:empresa, :placa, :tipo, :capacidad, :estado, :tarifa)"
        );
        $stmt->execute([
            ':empresa' => $idEmpresa,
            ':placa' => $datos['placa'],
            ':tipo' => $datos['tipo'],
            ':capacidad' => $datos['capacidad'],
            ':estado' => $datos['estado'],
            ':tarifa' => $datos['tarifa'],
        ]);
    }

    // Actualiza un vehículo activo perteneciente a la empresa
    public function actualizar(int $idEmpresa, int $idVehiculo, array $datos): int
    {
        $stmt = $this->pdo->prepare(
            "UPDATE flota
             SET placa = :placa, tipo_vehiculo = :tipo,
                 capacidad_kg = :capacidad, estado = :estado, id_tarifa = :tarifa
             WHERE id_vehiculo = :id AND id_empresa = :empresa AND activo = 1"
        );
        $stmt->execute([
            ':placa' => $datos['placa'],
            ':tipo' => $datos['tipo'],
            ':capacidad' => $datos['capacidad'],
            ':estado' => $datos['estado'],
            ':tarifa' => $datos['tarifa'],
            ':id' => $idVehiculo,
            ':empresa' => $idEmpresa,
        ]);
        return $stmt->rowCount();
    }

    // Desactiva lógicamente un vehículo perteneciente a la empresa
    public function desactivar(int $idEmpresa, int $idVehiculo): int
    {
        $stmt = $this->pdo->prepare(
            "UPDATE flota SET activo = 0
             WHERE id_vehiculo = :id AND id_empresa = :empresa AND activo = 1"
        );
        $stmt->execute([':id' => $idVehiculo, ':empresa' => $idEmpresa]);
        return $stmt->rowCount();
    }
}
