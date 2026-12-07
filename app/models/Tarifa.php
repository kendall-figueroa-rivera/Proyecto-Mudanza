<?php
/**
 * Archivo: Tarifa.php
 * Modulo: BD - Tarifa
 * Responsable: Santiago Correa
 * Descripcion: Consultas de rutas y tarifas activas.
 */

class Tarifa
{
    private PDO $pdo;

    // Recibe la conexión PDO que usará el modelo
    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    // Retorna las tarifas activas con sus zonas y monto estimado
    public function listar(int $idEmpresa): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT t.id_tarifa, zo.nombre AS zona_origen, zo.provincia AS provincia_origen,
                    zd.nombre AS zona_destino, zd.provincia AS provincia_destino,
                    t.distancia_km, t.precio_base, t.precio_por_km,
                    (t.precio_base + t.precio_por_km * t.distancia_km) AS monto_estimado
             FROM tarifas t
             INNER JOIN zonas_cobertura zo ON zo.id_zona = t.id_zona_origen
             INNER JOIN zonas_cobertura zd ON zd.id_zona = t.id_zona_destino
             WHERE t.id_empresa = :empresa AND t.activo = 1
             ORDER BY zo.nombre, zd.nombre"
        );
        $stmt->execute([':empresa' => $idEmpresa]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Retorna una ruta activa de la empresa o null si no existe
    public function obtener(int $idEmpresa, int $idTarifa): ?array
    {
        foreach ($this->listar($idEmpresa) as $tarifa) {
            if ((int) $tarifa['id_tarifa'] === $idTarifa) {
                return $tarifa;
            }
        }
        return null;
    }

    // Retorna las zonas de cobertura ordenadas por provincia y nombre
    public function listarZonas(): array
    {
        $stmt = $this->pdo->query(
            "SELECT id_zona, nombre, provincia, canton FROM zonas_cobertura ORDER BY provincia, nombre"
        );
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Indica si existe una zona con el identificador recibido
    public function zonaExiste(int $idZona): bool
    {
        $stmt = $this->pdo->prepare("SELECT 1 FROM zonas_cobertura WHERE id_zona = :id");
        $stmt->execute([':id' => $idZona]);
        return $stmt->fetchColumn() !== false;
    }

    // Crea o reactiva una ruta; retorna false si ya existe activa
    public function crearOReactivar(int $idEmpresa, array $datos): bool
    {
        try {
            $this->pdo->beginTransaction();
            $idOrigen = $datos['origen'];
            $idDestino = $datos['destino'];
            $this->asociarZona($idEmpresa, $idOrigen);
            $this->asociarZona($idEmpresa, $idDestino);

            $stmt = $this->pdo->prepare(
                "SELECT id_tarifa, activo FROM tarifas
                 WHERE id_empresa = :empresa AND id_zona_origen = :origen
                   AND id_zona_destino = :destino"
            );
            $stmt->execute([
                ':empresa' => $idEmpresa,
                ':origen' => $idOrigen,
                ':destino' => $idDestino,
            ]);
            $existente = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($existente && (int) $existente['activo'] === 1) {
                $this->pdo->rollBack();
                return false;
            }

            $parametros = [
                ':distancia' => $datos['distancia'],
                ':base' => $datos['base'],
                ':porkm' => $datos['precio_por_km'],
            ];
            if ($existente) {
                $stmt = $this->pdo->prepare(
                    "UPDATE tarifas
                     SET distancia_km = :distancia, precio_base = :base,
                         precio_por_km = :porkm, activo = 1
                     WHERE id_tarifa = :id AND id_empresa = :empresa"
                );
                $stmt->execute($parametros + [
                    ':id' => $existente['id_tarifa'],
                    ':empresa' => $idEmpresa,
                ]);
            } else {
                $stmt = $this->pdo->prepare(
                    "INSERT INTO tarifas (id_empresa, id_zona_origen, id_zona_destino,
                                          distancia_km, precio_base, precio_por_km)
                     VALUES (:empresa, :origen, :destino, :distancia, :base, :porkm)"
                );
                $stmt->execute($parametros + [
                    ':empresa' => $idEmpresa,
                    ':origen' => $idOrigen,
                    ':destino' => $idDestino,
                ]);
            }
            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // Actualiza precios y distancia de una ruta activa
    public function actualizar(int $idEmpresa, int $idTarifa, array $datos): int
    {
        $stmt = $this->pdo->prepare(
            "UPDATE tarifas
             SET distancia_km = :distancia, precio_base = :base, precio_por_km = :porkm
             WHERE id_tarifa = :id AND id_empresa = :empresa AND activo = 1"
        );
        $stmt->execute([
            ':distancia' => $datos['distancia'],
            ':base' => $datos['base'],
            ':porkm' => $datos['precio_por_km'],
            ':id' => $idTarifa,
            ':empresa' => $idEmpresa,
        ]);
        return $stmt->rowCount();
    }

    // Desactiva una ruta y desasigna sus vehículos dentro de una transacción
    public function desactivar(int $idEmpresa, int $idTarifa): void
    {
        try {
            $this->pdo->beginTransaction();
            $stmt = $this->pdo->prepare(
                "UPDATE tarifas SET activo = 0
                 WHERE id_tarifa = :id AND id_empresa = :empresa"
            );
            $stmt->execute([':id' => $idTarifa, ':empresa' => $idEmpresa]);
            $stmt = $this->pdo->prepare(
                "UPDATE flota SET id_tarifa = NULL
                 WHERE id_tarifa = :id AND id_empresa = :empresa"
            );
            $stmt->execute([':id' => $idTarifa, ':empresa' => $idEmpresa]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // Retorna la cantidad de rutas activas de una empresa
    public function contarActivas(int $idEmpresa): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM tarifas WHERE id_empresa = :empresa AND activo = 1"
        );
        $stmt->execute([':empresa' => $idEmpresa]);
        return (int) $stmt->fetchColumn();
    }

    // Asocia una zona del catálogo a la empresa si aún no está asociada
    private function asociarZona(int $idEmpresa, int $idZona): void
    {
        $stmt = $this->pdo->prepare(
            "IF NOT EXISTS (
                 SELECT 1 FROM empresa_zona
                 WHERE id_empresa = :empresa_lectura AND id_zona = :zona_lectura
             )
             INSERT INTO empresa_zona (id_empresa, id_zona)
             VALUES (:empresa_escritura, :zona_escritura)"
        );
        $stmt->execute([
            ':empresa_lectura' => $idEmpresa,
            ':zona_lectura' => $idZona,
            ':empresa_escritura' => $idEmpresa,
            ':zona_escritura' => $idZona,
        ]);
    }
}
