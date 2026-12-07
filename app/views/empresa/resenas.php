<?php
/**
 * Vista: resenas.php
 * Modulo: Empresa
 * Responsable: Santiago Correa
 * Descripcion: Muestra las reseñas visibles recibidas y el promedio.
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

$resenas = $controlador->listarResenas((int) $empresa['id_empresa']);
$resumen = $controlador->obtenerResumen((int) $empresa['id_empresa']);
$paginaActual = 'resenas';
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Reseñas — MudaConecta</title>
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
  <h1>Reseñas recibidas</h1>
  <p class="intro">Opiniones visibles de clientes que completaron una mudanza.</p>
  <section class="panel mb-4">
    <div class="estrellas" aria-label="Calificación <?= number_format($resumen['promedio'], 1) ?> de 5">
      <?= str_repeat('★', (int) round($resumen['promedio'])) ?><span class="vacias"><?= str_repeat('★', 5 - (int) round($resumen['promedio'])) ?></span>
      <span class="texto-suave"><?= number_format($resumen['promedio'], 1) ?> de 5 (<?= $resumen['total_resenas'] ?> reseñas)</span>
    </div>
  </section>
  <?php if (!$resenas): ?>
    <div class="vacio"><p>Todavía no tienes reseñas visibles.</p></div>
  <?php else: ?>
    <section class="panel">
      <?php foreach ($resenas as $resena): ?>
        <article class="resena">
          <div class="d-flex justify-content-between flex-wrap gap-2">
            <span class="autor"><?= h($resena['cliente']) ?></span>
            <span class="estrellas" aria-label="<?= (int) $resena['calificacion'] ?> de 5">
              <?= str_repeat('★', (int) $resena['calificacion']) ?><span class="vacias"><?= str_repeat('★', 5 - (int) $resena['calificacion']) ?></span>
            </span>
          </div>
          <?php if ($resena['comentario']): ?><p class="mb-1 mt-2"><?= nl2br(h($resena['comentario'])) ?></p><?php endif; ?>
          <time class="texto-suave small"><?= date('d/m/Y', strtotime($resena['fecha'])) ?></time>
        </article>
      <?php endforeach; ?>
    </section>
  <?php endif; ?>
</main>
<footer class="pie"><div class="container"><span>MudaConecta</span></div></footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
