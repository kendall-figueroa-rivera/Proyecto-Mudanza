<?php
/**
 * Archivo: usuarios.php
 * Modulo: Administrador
 * Responsable: Josué Azofeifa
 * Descripcion: Consulta, desactivación y reactivación de cuentas.
 */

session_start();

require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../controllers/AdminController.php';

$idAdmin = AdminController::exigirAdministrador($pdo);
$admin = new AdminController($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf'] ?? null;
    $accion = $_POST['accion'] ?? '';
    $idUsuario = filter_var($_POST['id_usuario'] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);

    if (
        empty($_SESSION['csrf'])
        || !is_string($token)
        || !AdminController::validarCsrf($token)
        || $idUsuario === false
        || !in_array($accion, ['desactivar', 'reactivar'], true)
    ) {
        AdminController::guardarAviso('danger', 'La solicitud no es válida. Inténtalo de nuevo.');
    } else {
        if ($accion === 'reactivar') {
            $resultado = $admin->reactivarUsuario($idUsuario, $idAdmin);
            $mensajeExito = 'La cuenta fue reactivada correctamente.';
        } else {
            $resultado = $admin->desactivarUsuario($idUsuario);
            $mensajeExito = 'La cuenta fue desactivada correctamente.';
        }

        AdminController::guardarAviso(
            $resultado['exito'] ? 'success' : 'danger',
            $resultado['exito'] ? $mensajeExito : implode(' ', $resultado['errores'])
        );
    }

    header('Location: usuarios.php');
    exit;
}

$usuarios = $admin->listarUsuarios();
$aviso = AdminController::tomarAviso();
$csrf = AdminController::tokenCsrf();
$paginaActual = 'usuarios';

$roles = [
    'administrador' => 'Administrador',
    'cliente' => 'Cliente',
    'empresa' => 'Empresa',
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Usuarios — Administración</title>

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
  <h1>Usuarios</h1>
  <p class="intro">Consulta las cuentas registradas y gestiona su estado.</p>

  <?php if ($aviso): ?>
    <div class="alert alert-<?= h($aviso['tipo']) ?> alert-dismissible fade show" role="alert">
      <?= h($aviso['texto']) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
  <?php endif; ?>

  <section class="panel">
    <?php if (empty($usuarios)): ?>
      <p class="mb-0">Todavía no hay usuarios registrados.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table align-middle">
          <thead>
            <tr>
              <th scope="col">Nombre</th>
              <th scope="col">Contacto</th>
              <th scope="col">Rol</th>
              <th scope="col">Estado</th>
              <th scope="col">Registro</th>
              <th scope="col">Acciones</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($usuarios as $usuario): ?>
              <?php
              $activo = (bool) $usuario['activo'];
              $puedeGestionar = in_array($usuario['rol'], ['cliente', 'empresa'], true);
              ?>
              <tr>
                <td><?= h($usuario['nombre']) ?></td>
                <td>
                  <div><?= h($usuario['correo']) ?></div>
                  <small><?= h($usuario['telefono']) ?></small>
                </td>
                <td><?= h($roles[$usuario['rol']] ?? $usuario['rol']) ?></td>
                <td>
                  <span class="badge <?= $activo ? 'text-bg-success' : 'text-bg-secondary' ?>">
                    <?= $activo ? 'Activa' : 'Inactiva' ?>
                  </span>
                </td>
                <td><?= h(date('d/m/Y', strtotime($usuario['fecha_registro']))) ?></td>
                <td>
                  <?php if ($puedeGestionar): ?>
                    <form method="POST" action="usuarios.php">
                      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                      <input type="hidden" name="id_usuario" value="<?= (int) $usuario['id_usuario'] ?>">

                      <?php if ($activo): ?>
                        <button class="btn btn-sm btn-peligro" type="submit"
                                name="accion" value="desactivar"
                                data-confirmar="¿Desactivar esta cuenta?">
                          Desactivar
                        </button>
                      <?php else: ?>
                        <button class="btn btn-sm btn-mostaza" type="submit"
                                name="accion" value="reactivar">
                          Reactivar
                        </button>
                      <?php endif; ?>
                    </form>
                  <?php else: ?>
                    <span class="text-muted">Sin acciones disponibles</span>
                  <?php endif; ?>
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