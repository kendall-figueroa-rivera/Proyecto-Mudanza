<?php
/**
 * Vista: solicitudes.php
 * Modulo: Empresa
 * Responsable: Santiago Correa
 * Descripcion: Gestiona las solicitudes recibidas por una empresa.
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

$idEmpresa = (int) $empresa['id_empresa'];
$errores = [];
$estadoFiltro = $_GET['estado'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    $idSolicitud = (int) ($_POST['id_solicitud'] ?? 0);

    if (!EmpresaController::validarCsrf($_POST['csrf'] ?? null)) {
        $errores[] = 'La sesión del formulario expiró. Vuelve a intentarlo.';
    } elseif ($accion === 'responder') {
        $respuesta = $_POST['respuesta'] ?? '';
        $motivo = trim($_POST['motivo'] ?? '');
        $resultado = $controlador->responderSolicitud($idEmpresa, $idSolicitud, $respuesta, $motivo !== '' ? $motivo : null);
        if ($resultado['exito']) {
            EmpresaController::guardarAviso(
                $resultado['aviso'] ? 'warning' : 'success',
                $resultado['aviso'] ?? ('Solicitud #' . $idSolicitud . ($respuesta === 'aceptada' ? ' aceptada.' : ' rechazada.'))
            );
            header('Location: solicitudes.php');
            exit;
        }
        $errores = $resultado['errores'];
    } elseif ($accion === 'completar') {
        $resultado = $controlador->completarSolicitud($idEmpresa, $idSolicitud);
        if ($resultado['exito']) {
            EmpresaController::guardarAviso(
                $resultado['aviso'] ? 'warning' : 'success',
                $resultado['aviso'] ?? ('Solicitud #' . $idSolicitud . ' marcada como completada.')
            );
            header('Location: solicitudes.php');
            exit;
        }
        $errores = $resultado['errores'];
    }
}

$filtroValido = array_key_exists($estadoFiltro, EmpresaController::ESTADOS_SOLICITUD);
$solicitudes = $controlador->listarSolicitudes($idEmpresa, $filtroValido ? $estadoFiltro : null);
$aviso = EmpresaController::tomarAviso();
$csrf = EmpresaController::tokenCsrf();
$paginaActual = 'solicitudes';
$colones = static fn($valor): string => '₡' . number_format((float) $valor, 2, ',', '.');
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Solicitudes — MudaConecta</title>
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
  <?php if ($aviso): ?><div class="alert alert-<?= h($aviso['tipo']) ?>"><?= h($aviso['texto']) ?></div><?php endif; ?>
  <?php if ($errores): ?>
    <div class="alert alert-danger"><?php foreach ($errores as $error): ?><?= h($error) ?><br><?php endforeach; ?></div>
  <?php endif; ?>

  <div class="d-flex justify-content-between align-items-end flex-wrap gap-3 mb-4">
    <div>
      <h1>Solicitudes recibidas</h1>
      <p class="intro mb-0">Revisa y responde las solicitudes de mudanza de tus clientes.</p>
    </div>
    <form method="GET" id="filtroSolicitudes" class="d-flex align-items-center gap-2">
      <label class="form-label mb-0" for="estado">Filtrar</label>
      <select class="form-select" id="estado" name="estado">
        <option value="">Todas</option>
        <?php foreach (EmpresaController::ESTADOS_SOLICITUD as $clave => $texto): ?>
          <option value="<?= h($clave) ?>" <?= $estadoFiltro === $clave ? 'selected' : '' ?>><?= h($texto) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-sm btn-contorno" type="submit">Aplicar</button>
    </form>
  </div>

  <?php if (!$solicitudes): ?>
    <div class="vacio"><p>No hay solicitudes para mostrar.</p></div>
  <?php else: ?>
    <?php foreach ($solicitudes as $solicitud): ?>
      <?php $estado = $solicitud['estado']; ?>
      <article class="boleto <?= h($estado) ?>" id="solicitud-<?= (int) $solicitud['id_solicitud'] ?>">
        <div class="row g-4">
          <div class="col-lg-8">
            <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
              <span class="meta">Solicitud #<?= (int) $solicitud['id_solicitud'] ?></span>
              <span class="estado <?= h($estado) ?>"><?= h(EmpresaController::ESTADOS_SOLICITUD[$estado] ?? $estado) ?></span>
            </div>
            <div class="empresa mb-2"><?= h($solicitud['cliente']) ?></div>
            <dl class="row small mb-0">
              <dt class="col-sm-3">Teléfono</dt><dd class="col-sm-9"><?= h($solicitud['telefono_cliente'] ?: 'No indicado') ?></dd>
              <dt class="col-sm-3">Fecha</dt><dd class="col-sm-9"><?= date('d/m/Y', strtotime($solicitud['fecha_mudanza'])) ?></dd>
              <dt class="col-sm-3">Ruta</dt><dd class="col-sm-9"><?= h($solicitud['zona_origen']) ?> a <?= h($solicitud['zona_destino']) ?></dd>
              <dt class="col-sm-3">Origen</dt><dd class="col-sm-9"><?= h($solicitud['direccion_origen']) ?></dd>
              <dt class="col-sm-3">Destino</dt><dd class="col-sm-9"><?= h($solicitud['direccion_destino']) ?></dd>
              <?php if ($solicitud['descripcion']): ?><dt class="col-sm-3">Descripción</dt><dd class="col-sm-9"><?= nl2br(h($solicitud['descripcion'])) ?></dd><?php endif; ?>
              <?php if ($solicitud['motivo_respuesta'] !== null && $solicitud['motivo_respuesta'] !== ''): ?><dt class="col-sm-3">Respuesta</dt><dd class="col-sm-9"><?= h($solicitud['motivo_respuesta']) ?></dd><?php endif; ?>
            </dl>
          </div>
          <div class="col-lg-4 text-lg-end">
            <div class="monto mb-3"><?= h($colones($solicitud['monto_total'])) ?></div>
            <?php if ($estado === 'pendiente'): ?>
              <div class="d-flex justify-content-lg-end gap-2 flex-wrap">
                <form method="POST" action="solicitudes.php">
                  <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                  <input type="hidden" name="accion" value="responder">
                  <input type="hidden" name="respuesta" value="aceptada">
                  <input type="hidden" name="id_solicitud" value="<?= (int) $solicitud['id_solicitud'] ?>">
                  <button class="btn btn-sm btn-mostaza" type="submit">Aceptar</button>
                </form>
                <form method="POST" action="solicitudes.php">
                  <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                  <input type="hidden" name="accion" value="responder">
                  <input type="hidden" name="respuesta" value="rechazada">
                  <input type="hidden" name="id_solicitud" value="<?= (int) $solicitud['id_solicitud'] ?>">
                  <label class="form-label" for="motivo-<?= (int) $solicitud['id_solicitud'] ?>">Motivo del rechazo</label>
                  <input class="form-control form-control-sm mb-2" type="text"
                         id="motivo-<?= (int) $solicitud['id_solicitud'] ?>" name="motivo"
                         maxlength="255" required placeholder="Motivo obligatorio">
                  <button class="btn btn-sm btn-peligro" type="submit">Rechazar</button>
                </form>
              </div>
            <?php elseif ($estado === 'aceptada'): ?>
              <form method="POST" action="solicitudes.php">
                <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                <input type="hidden" name="accion" value="completar">
                <input type="hidden" name="id_solicitud" value="<?= (int) $solicitud['id_solicitud'] ?>">
                <button class="btn btn-sm btn-mostaza" type="submit">Marcar como completada</button>
              </form>
            <?php endif; ?>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>
</main>
<footer class="pie"><div class="container"><span>MudaConecta</span></div></footer>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="../../../public/assets/js/empresa.js"></script>
</body>
</html>
