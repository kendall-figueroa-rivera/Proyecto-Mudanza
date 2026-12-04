<?php
/**
 * Archivo: resenas.php
 * Modulo: Administrador
 * Responsable: Josué Azofeifa
 * Descripcion: Consulta y moderación de reseñas.
 */

session_start();

require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../controllers/AdminController.php';

AdminController::exigirAdministrador($pdo);
$admin = new AdminController($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf'] ?? null;
    $accion = $_POST['accion'] ?? '';
    $idResena = filter_var($_POST['id_resena'] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);

    if (
        empty($_SESSION['csrf'])
        || !is_string($token)
        || !AdminController::validarCsrf($token)
        || $idResena === false
        || !in_array($accion, ['ocultar', 'mostrar', 'eliminar'], true)
    ) {
        AdminController::guardarAviso('danger', 'La solicitud no es válida. Inténtalo de nuevo.');
    } else {
        $resultado = $admin->moderarResena($idResena, $accion);

        AdminController::guardarAviso(
            $resultado['exito'] ? 'success' : 'danger',
            $resultado['exito']
                ? 'La reseña se actualizó correctamente.'
                : implode(' ', $resultado['errores'])
        );
    }

    header('Location: resenas.php');
    exit;
}

$resenas = $admin->listarResenas();
$aviso = AdminController::tomarAviso();
$csrf = AdminController::tokenCsrf();
$paginaActual = 'resenas';
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Reseñas — Administración</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Big+Shoulders+Display:wght@700;900&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="../../../public/assets/css/estilos.css">
  <link rel="stylesheet" href="../../../public/assets/css/cliente.css">
</head>
<body>

<?php require __DIR__ . '/../partials/nav_admin.php'; ?>

<main class="container">
  <h1>Reseñas</h1>
  <p class="intro">Consulta las valoraciones de los clientes y gestiona su visibilidad.</p>

  <?php if ($aviso): ?>
    <div class="alert alert-<?= h($aviso['tipo']) ?> alert-dismissible fade show" role="alert">
      <?= h($aviso['texto']) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
  <?php endif; ?>

  <section class="panel">
    <?php if (empty($resenas)): ?>
      <p class="mb-0">No hay reseñas para moderar.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table align-middle">
          <thead>
            <tr>
              <th scope="col">Empresa</th>
              <th scope="col">Cliente</th>
              <th scope="col">Calificación</th>
              <th scope="col">Comentario</th>
              <th scope="col">Estado</th>
              <th scope="col">Fecha</th>
              <th scope="col">Acciones</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($resenas as $resena): ?>
              <?php $visible = $resena['estado'] === 'visible'; ?>
              <tr>
                <td><?= h($resena['empresa']) ?></td>
                <td><?= h($resena['cliente']) ?></td>
                <td><?= (int) $resena['calificacion'] ?>/5</td>
                <td class="text-break"><?= h($resena['comentario'] ?? 'Sin comentario') ?></td>
                <td>
                  <span class="badge <?= $visible ? 'text-bg-success' : 'text-bg-secondary' ?>">
                    <?= $visible ? 'Visible' : 'Oculta' ?>
                  </span>
                </td>
                <td><?= h(date('d/m/Y', strtotime($resena['fecha']))) ?></td>
                <td>
                  <form method="POST" action="resenas.php" class="d-flex flex-wrap gap-2">
                    <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                    <input type="hidden" name="id_resena" value="<?= (int) $resena['id_resena'] ?>">

                    <button class="btn btn-sm btn-contorno" type="submit"
                            name="accion" value="<?= $visible ? 'ocultar' : 'mostrar' ?>">
                      <?= $visible ? 'Ocultar' : 'Mostrar' ?>
                    </button>

                    <button class="btn btn-sm btn-peligro" type="submit"
                            name="accion" value="eliminar"
                            data-confirmar="¿Eliminar esta reseña?">
                      Eliminar
                    </button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</main>

<footer class="pie">
  <div class="container">
    <span>MudaConecta</span>
  </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="../../../public/assets/js/admin.js" defer></script>
</body>
</html>