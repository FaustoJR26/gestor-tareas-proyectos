<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/permisos.php';
require_once __DIR__ . '/../src/reportes_tareas.php';
require_once __DIR__ . '/../src/vista.php';

// Pantalla «Reportes»: los dos reportes con agregación en SQL, filtrados por rango de fechas.
// El alcance sale de la sesión (RF-REP-04): el Estándar ve solo lo suyo, el Administrador todo.
$u = web_exigir('reportes.tareas');
$db = db();

$hoy = new DateTimeImmutable('today');
$desde = entrada($_GET, 'desde', $hoy->modify('first day of this month')->format('Y-m-d'));
$hasta = entrada($_GET, 'hasta', $hoy->format('Y-m-d'));

$error = null;
$repSol = $repTar = null;
try {
    if (perm_permite($u, 'reportes.solicitudes')) {
        $repSol = rep_solicitudes($db, (int)$u['id'], (string)$u['rol'], $desde, $hasta);
    }
    $repTar = rep_tareas($db, (int)$u['id'], (string)$u['rol'], $desde, $hasta);
} catch (ReporteError $e) {
    $error = $e->getMessage();
} catch (Throwable $e) {
    error_log($e->getMessage());
    $error = 'No se pudieron calcular los reportes.';
}

cabecera_panel('Reportes', $u, 'reportes');
?>
<div class="card tarjeta mb-4">
  <div class="card-body">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-6 col-md-3">
        <label class="form-label small" for="desde">Desde</label>
        <input type="date" id="desde" name="desde" class="form-control" value="<?= e($desde) ?>">
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label small" for="hasta">Hasta</label>
        <input type="date" id="hasta" name="hasta" class="form-control" value="<?= e($hasta) ?>">
      </div>
      <div class="col-12 col-md-3">
        <button class="btn btn-primary w-100"><i class="bi bi-funnel me-1"></i>Calcular</button>
      </div>
      <div class="col-12 col-md-3 small text-muted">
        El día «Hasta» se incluye completo. Alcance: <strong><?= $u['rol'] === 'administrador' ? 'todos los usuarios' : 'solo lo tuyo' ?></strong>.
      </div>
    </form>
  </div>
</div>

<?php if ($error !== null): ?>
  <div class="alert alert-danger"><i class="bi bi-exclamation-triangle me-1"></i><?= e($error) ?></div>
<?php else: ?>
<div class="row g-4">
  <?php if ($repTar !== null): ?>
  <div class="col-12">
    <div class="card tarjeta">
      <div class="card-body">
        <h2 class="h6 mb-1"><i class="bi bi-check2-square me-1"></i><?= e($repTar['reporte'] ?? 'Avance de tareas por usuario') ?></h2>
        <?php if (!empty($repTar['pregunta'])): ?><p class="small text-muted mb-3"><?= e($repTar['pregunta']) ?></p><?php endif; ?>
        <?php $filas = $repTar['filas'] ?? []; ?>
        <?php if (!$filas): ?>
          <div class="estado-vacio text-center py-4"><i class="bi bi-bar-chart fs-2 d-block mb-1"></i>No hay tareas creadas en este rango.</div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table align-middle mb-0">
              <thead class="table-light">
                <tr><th>Usuario</th><th class="text-end">Total</th><th class="text-end d-none d-md-table-cell">Pendientes</th><th class="text-end d-none d-md-table-cell">En progreso</th><th class="text-end d-none d-md-table-cell">En revisión</th><th class="text-end">Completadas</th><th style="min-width:140px">% completadas</th><th class="d-none d-sm-table-cell">Costo completado</th></tr>
              </thead>
              <tbody>
              <?php foreach ($filas as $f): $pct = (float)$f['porcentaje_completadas']; $costos = (array)$f['costo_completado']; ?>
                <tr>
                  <td class="small text-break"><?= e($f['usuario']) ?></td>
                  <td class="text-end"><?= (int)$f['total'] ?></td>
                  <td class="text-end d-none d-md-table-cell"><?= (int)$f['pendientes'] ?></td>
                  <td class="text-end d-none d-md-table-cell"><?= (int)$f['en_progreso'] ?></td>
                  <td class="text-end d-none d-md-table-cell"><?= (int)$f['en_revision'] ?></td>
                  <td class="text-end"><?= (int)$f['completadas'] ?></td>
                  <td>
                    <div class="progress" role="progressbar" aria-valuenow="<?= e((string)$pct) ?>" aria-valuemin="0" aria-valuemax="100" style="height: 1.1rem;">
                      <div class="progress-bar bg-success" style="width: <?= e((string)$pct) ?>%"><?= e((string)$pct) ?>%</div>
                    </div>
                  </td>
                  <td class="small d-none d-sm-table-cell"><?php if (!$costos): ?><span class="text-muted">—</span><?php else: foreach ($costos as $moneda => $total): ?><div><?= e(number_format((float)$total, 2) . ' ' . $moneda) ?></div><?php endforeach; endif; ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($repSol !== null): ?>
  <div class="col-12">
    <div class="card tarjeta">
      <div class="card-body">
        <h2 class="h6 mb-3"><i class="bi bi-key me-1"></i><?= e($repSol['reporte']) ?></h2>
        <?php if (!$repSol['filas']): ?>
          <div class="estado-vacio text-center py-4"><i class="bi bi-bar-chart fs-2 d-block mb-1"></i>No hay solicitudes en este rango.</div>
        <?php else: ?>
          <div class="row g-3 mb-3">
            <div class="col-6 col-md-3"><div class="border rounded p-3 text-center"><div class="cifra"><?= (int)$repSol['registros_resumidos'] ?></div><div class="small text-muted">Total</div></div></div>
            <?php foreach ($repSol['por_estado'] as $estado => $total): ?>
            <div class="col-6 col-md-3"><div class="border rounded p-3 text-center"><div class="cifra"><?= (int)$total ?></div><div class="small"><?= web_insignia(WEB_ESTADOS_SOLICITUD, (string)$estado) ?></div></div></div>
            <?php endforeach; ?>
          </div>
          <div class="table-responsive">
            <table class="table align-middle mb-0">
              <thead class="table-light"><tr><th>Mes</th><th>Estado</th><th class="text-end">Solicitudes</th></tr></thead>
              <tbody>
              <?php foreach ($repSol['filas'] as $f): ?>
                <tr><td><?= e($f['periodo']) ?></td><td><?= web_insignia(WEB_ESTADOS_SOLICITUD, $f['estado']) ?></td><td class="text-end"><?= (int)$f['total'] ?></td></tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php pie_panel();
