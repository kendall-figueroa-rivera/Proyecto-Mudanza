<?php
/**
 * Vista: dashboard.php
 * Modulo: Empresa
 * Responsable: Santiago Correa
 * Descripcion: Resumen de actividad de la empresa.
 */

session_start();
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../controllers/EmpresaController.php';

$idUsuario = EmpresaController::exigirEmpresa($pdo);
$controlador = new EmpresaController($pdo);
$empresa = $controlador->obtenerEmpresaPorUsuario($idUsuario);

if (!$empresa) {
    EmpresaController::guardarAviso('danger', 'Tu usuario no tiene una empresa asociada.');
    header('Location: perfil.php');
    exit;
}

$resumen = $controlador->obtenerResumen((int) $empresa['id_empresa']);
$paginaActual = 'dashboard';
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Panel de empresa — MudaConecta</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Big+Shoulders+Display:wght@700;900&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="../../../public/assets/css/estilos.css">
  <link rel="stylesheet" href="../../../public/assets/css/cliente.css">
</head>
<body>
<?php require __DIR__ . '/../partials/nav_empresa.php'; ?>
<main class="container">
  <h1>Panel de <?= h($empresa['nombre_comercial']) ?></h1>
  <p class="intro">Consulta rápidamente la actividad de tu empresa.</p>
  <div class="row g-3 mb-5">
    <div class="col-6 col-lg-3"><a class="contador" href="solicitudes.php?estado=pendiente"><span class="numero"><?= $resumen['pendientes'] ?></span><span class="etiqueta d-block">Pendientes</span></a></div>
    <div class="col-6 col-lg-3"><a class="contador" href="solicitudes.php?estado=aceptada"><span class="numero"><?= $resumen['aceptadas'] ?></span><span class="etiqueta d-block">Aceptadas</span></a></div>
    <div class="col-6 col-lg-3"><a class="contador" href="flota.php"><span class="numero"><?= $resumen['vehiculos'] ?></span><span class="etiqueta d-block">Vehículos activos</span></a></div>
    <div class="col-6 col-lg-3"><a class="contador" href="tarifas.php"><span class="numero"><?= $resumen['rutas'] ?></span><span class="etiqueta d-block">Rutas activas</span></a></div>
  </div>
  <section class="panel">
    <h2>Calificación promedio</h2>
    <div class="estrellas">
      <?= str_repeat('★', (int) round($resumen['promedio'])) ?><span class="vacias"><?= str_repeat('★', 5 - (int) round($resumen['promedio'])) ?></span>
      <span class="texto-suave"><?= number_format($resumen['promedio'], 1) ?> de 5 (<?= $resumen['total_resenas'] ?> reseñas)</span>
    </div>
  </section>
</main>
<footer class="pie"><div class="container"><span>MudaConecta</span></div></footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
