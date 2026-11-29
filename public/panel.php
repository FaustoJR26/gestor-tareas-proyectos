<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/permisos.php';
require_once __DIR__ . '/../src/tareas.php';
require_once __DIR__ . '/../src/documentos.php';
require_once __DIR__ . '/../src/notificaciones.php';
require_once __DIR__ . '/../src/vista.php';

// Inicio (dashboard): resumen de lo que el usuario puede ver y accesos a cada pantalla.
$u = web_usuario();
$db = db();
$uid = (int)$u['id'];
$esAdmin = $u['rol'] === 'administrador';

$resumen = null;
try {
    $tareas = tarea_listar($db, $uid, (string)$u['rol']);
    $resumen = [
        'tareas' => array_count_values(array_column($tareas, 'estado')),
        'total_tareas' => count($tareas),
        'sin_leer' => count(notif_listar($db, $uid, false)),
        'documentos' => count(doc_listar($db, $uid, (string)$u['rol'])),
        'pendientes' => $esAdmin ? count(sol_listar_pendientes($db)) : count(array_filter(sol_listar_de_usuario($db, $uid),
            static fn(array $s): bool => $s['estado'] === 'pendiente')),
        'permiso' => usuario_tiene_permiso($db, $uid, 'eliminar_tareas'),
        'recientes' => array_slice(array_reverse($tareas), 0, 5),
    ];
} catch (Throwable $e) {
    error_log($e->getMessage());
}

cabecera_panel('Inicio', $u, 'inicio');
if ($resumen === null): ?>
  <div class="alert alert-danger">No se pudo cargar el resumen. Intenta de nuevo.</div>
<?php else: ?>
<div class="row g-3 mb-4">
  <?php
  $tarjetas = [
      ['tareas.listar', 'gestion_tareas.php', 'bi-check2-square', 'text-primary', $resumen['total_tareas'], $esAdmin ? 'Tareas en total' : 'Mis tareas'],
      ['tareas.listar', 'gestion_tareas.php?estado=en_revision', 'bi-hourglass-split', 'text-warning', (int)($resumen['tareas']['en_revision'] ?? 0), 'En revisión'],
      ['notificaciones.listar', 'mis_notificaciones.php?ver=no_leidas', 'bi-bell', 'text-danger', $resumen['sin_leer'], 'Notificaciones sin leer'],
      ['solicitudes.listar', 'gestion_solicitudes.php', 'bi-key', 'text-info', $resumen['pendientes'], $esAdmin ? 'Solicitudes por resolver' : 'Solicitudes pendientes'],
      ['documentos.listar', 'gestion_documentos.php', 'bi-folder2-open', 'text-success', $resumen['documentos'], 'Documentos'],
  ];
  foreach ($tarjetas as [$op, $url, $icono, $color, $cifra, $texto]):
      if (!perm_permite($u, $op)) { continue; } ?>
  <div class="col-6 col-md-4 col-xl">
    <a href="<?= e($url) ?>" class="card tarjeta h-100 text-decoration-none text-reset">
      <div class="card-body">
        <i class="bi <?= e($icono) ?> fs-4 <?= e($color) ?>"></i>
        <div class="cifra mt-2"><?= (int)$cifra ?></div>
        <div class="small text-muted"><?= e($texto) ?></div>
      </div>
    </a>
  </div>
  <?php endforeach; ?>
</div>

<div class="row g-4">
  <div class="col-12 col-lg-7">
    <div class="card tarjeta h-100">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h2 class="h6 mb-0"><i class="bi bi-clock-history me-1"></i>Tareas recientes</h2>
          <a href="gestion_tareas.php" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg me-1"></i>Nueva tarea</a>
        </div>
        <?php if (!$resumen['recientes']): ?>
          <div class="estado-vacio text-center py-4"><i class="bi bi-inbox fs-2 d-block mb-1"></i>Todavía no hay tareas.</div>
        <?php else: ?>
          <div class="list-group list-group-flush">
          <?php foreach ($resumen['recientes'] as $t): ?>
            <a href="tarea_detalle.php?id=<?= (int)$t['id'] ?>" class="list-group-item list-group-item-action px-0 d-flex justify-content-between align-items-center gap-2">
              <span class="text-truncate"><span class="text-muted">#<?= (int)$t['id'] ?></span> <?= e($t['titulo']) ?></span>
              <?= web_insignia(WEB_ESTADOS_TAREA, $t['estado']) ?>
            </a>
          <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <div class="col-12 col-lg-5">
    <div class="card tarjeta h-100">
      <div class="card-body">
        <h2 class="h6 mb-3"><i class="bi bi-lightning me-1"></i>Accesos rápidos</h2>
        <div class="d-grid gap-2">
          <a href="gestion_documentos.php" class="btn btn-outline-dark text-start"><i class="bi bi-cloud-upload me-2"></i>Subir un documento</a>
          <a href="ver_reportes.php" class="btn btn-outline-dark text-start"><i class="bi bi-bar-chart me-2"></i>Ver reportes</a>
          <?php if (!$resumen['permiso']): ?>
            <a href="gestion_solicitudes.php" class="btn btn-outline-dark text-start"><i class="bi bi-key me-2"></i>Pedir permiso para eliminar tareas</a>
          <?php endif; ?>
          <?php if (perm_permite($u, 'usuarios.crear')): ?>
            <a href="gestion_usuarios.php" class="btn btn-outline-warning text-start text-dark"><i class="bi bi-person-plus me-2"></i>Crear un usuario</a>
          <?php endif; ?>
          <?php if (perm_permite($u, 'auditoria.consultar')): ?>
            <a href="historial_auditoria.php" class="btn btn-outline-warning text-start text-dark"><i class="bi bi-journal-text me-2"></i>Historial de auditoría</a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>
<?php endif;
pie_panel();
