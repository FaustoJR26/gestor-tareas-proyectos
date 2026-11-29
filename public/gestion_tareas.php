<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/permisos.php';
require_once __DIR__ . '/../src/tareas.php';
require_once __DIR__ . '/../src/admin.php';
require_once __DIR__ . '/../src/vista.php';

// Pantalla «Tareas»: lista (el Estándar ve las suyas, el Administrador todas) y alta de tareas.
$u = web_exigir('tareas.listar');
$db = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!web_post_valido()) {
        web_redirigir('gestion_tareas.php', 'danger', 'El formulario venció. Vuelve a intentarlo.');
    }
    if (!perm_permite($u, 'tareas.crear')) {
        web_redirigir('gestion_tareas.php', 'danger', 'No tienes permiso para crear tareas.');
    }
    try {
        $descripcion = trim(entrada($_POST, 'descripcion'));
        $id = tarea_crear($db, (int)$u['id'], entrada($_POST, 'titulo'), $descripcion === '' ? null : $descripcion);
        web_redirigir('tarea_detalle.php?id=' . $id, 'success', "Tarea #$id creada.");
    } catch (TareaError $e) {
        web_redirigir('gestion_tareas.php', 'danger', $e->getMessage());
    } catch (Throwable $e) {
        error_log($e->getMessage());
        web_redirigir('gestion_tareas.php', 'danger', 'No se pudo crear la tarea. Intenta de nuevo.');
    }
}

$filtro = entrada($_GET, 'estado');
if (!isset(WEB_ESTADOS_TAREA[$filtro])) {
    $filtro = '';
}
$tareas = [];
$correos = [];
$error = null;
try {
    $tareas = tarea_listar($db, (int)$u['id'], (string)$u['rol']);
    if ($u['rol'] === 'administrador') {
        $correos = array_column(adm_listar(), 'correo', 'id');
    }
} catch (Throwable $e) {
    error_log($e->getMessage());
    $error = 'No se pudieron cargar las tareas.';
}
$conteo = array_count_values(array_column($tareas, 'estado'));
$visibles = array_reverse(array_values(array_filter($tareas,
    static fn(array $t): bool => $filtro === '' || $t['estado'] === $filtro)));

cabecera_panel('Tareas', $u, 'tareas');
?>
<div class="row g-4">
  <div class="col-12 col-lg-4">
    <div class="card tarjeta">
      <div class="card-body">
        <h2 class="h6 mb-3"><i class="bi bi-plus-circle me-1"></i>Nueva tarea</h2>
        <form method="post">
          <?= web_csrf_campo() ?>
          <div class="mb-3">
            <label class="form-label" for="titulo">Título</label>
            <input type="text" id="titulo" name="titulo" class="form-control" maxlength="190" required>
          </div>
          <div class="mb-3">
            <label class="form-label" for="descripcion">Descripción <span class="text-muted small">(opcional)</span></label>
            <textarea id="descripcion" name="descripcion" class="form-control" rows="3"></textarea>
          </div>
          <button class="btn btn-primary w-100"><i class="bi bi-check2 me-1"></i>Crear tarea</button>
        </form>
      </div>
    </div>
    <div class="card tarjeta mt-3">
      <div class="card-body small text-muted">
        <p class="mb-1"><strong>Flujo:</strong> Pendiente → En progreso → En revisión → Completada.</p>
        <p class="mb-0">Solo un Administrador completa una tarea en revisión o la devuelve a En progreso.</p>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-8">
    <div class="card tarjeta">
      <div class="card-body">
        <div class="d-flex flex-wrap gap-2 mb-3">
          <a href="gestion_tareas.php" class="btn btn-sm <?= $filtro === '' ? 'btn-dark' : 'btn-outline-dark' ?>">Todas <span class="badge text-bg-light"><?= count($tareas) ?></span></a>
          <?php foreach (WEB_ESTADOS_TAREA as $clave => [$texto]): ?>
            <a href="gestion_tareas.php?estado=<?= e($clave) ?>" class="btn btn-sm <?= $filtro === $clave ? 'btn-dark' : 'btn-outline-dark' ?>"><?= e($texto) ?> <span class="badge text-bg-light"><?= (int)($conteo[$clave] ?? 0) ?></span></a>
          <?php endforeach; ?>
        </div>

        <?php if ($error !== null): ?>
          <div class="alert alert-danger"><?= e($error) ?></div>
        <?php elseif (!$visibles): ?>
          <div class="estado-vacio text-center">
            <i class="bi bi-inbox fs-1 d-block mb-2"></i>
            <?= $tareas ? 'No hay tareas en este estado.' : 'Todavía no hay tareas. Crea la primera con el formulario.' ?>
          </div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <thead class="table-light">
                <tr>
                  <th>#</th><th>Título</th><th>Estado</th>
                  <?php if ($correos): ?><th class="d-none d-md-table-cell">Creada por</th><?php endif; ?>
                  <th class="d-none d-sm-table-cell">Costo</th><th class="d-none d-md-table-cell">Creada</th><th></th>
                </tr>
              </thead>
              <tbody>
              <?php foreach ($visibles as $t): ?>
                <tr>
                  <td class="text-muted"><?= (int)$t['id'] ?></td>
                  <td><a href="tarea_detalle.php?id=<?= (int)$t['id'] ?>" class="text-decoration-none fw-semibold"><?= e($t['titulo']) ?></a></td>
                  <td><?= web_insignia(WEB_ESTADOS_TAREA, $t['estado']) ?></td>
                  <?php if ($correos): ?><td class="d-none d-md-table-cell small"><?= e($correos[$t['creado_por']] ?? '#' . $t['creado_por']) ?></td><?php endif; ?>
                  <td class="d-none d-sm-table-cell"><?= $t['costo'] === null ? '<span class="text-muted">—</span>' : e(number_format((float)$t['costo'], 2) . ' ' . $t['moneda']) ?></td>
                  <td class="d-none d-md-table-cell small text-muted"><?= e(web_fecha($t['creado_en'])) ?></td>
                  <td class="text-end"><a href="tarea_detalle.php?id=<?= (int)$t['id'] ?>" class="btn btn-sm btn-outline-primary">Abrir</a></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
<?php pie_panel();
