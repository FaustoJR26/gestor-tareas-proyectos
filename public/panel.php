<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/permisos.php';
require_once __DIR__ . '/../src/notificaciones.php';
require_once __DIR__ . '/../src/vista.php';

$u = ses_usuario_actual();
if ($u === null) {
    header('Location: entrar.php');
    exit;
}

try {
    $sinLeer = count(notif_listar(db(), (int)$u['id'], false));
} catch (Throwable $e) {
    error_log($e->getMessage());
    $sinLeer = null;
}

cabecera_panel('Inicio', $u, 'inicio');
?>
<div class="row g-3">
  <div class="col-12 col-md-6 col-lg-4">
    <div class="card tarjeta h-100">
      <div class="card-body">
        <div class="d-flex align-items-center mb-2">
          <i class="bi bi-bell fs-4 text-primary me-2"></i>
          <h2 class="h6 mb-0">Notificaciones</h2>
        </div>
        <?php if ($sinLeer === null): ?>
          <p class="text-muted mb-0">No se pudieron cargar las notificaciones.</p>
        <?php elseif ($sinLeer === 0): ?>
          <p class="text-muted mb-0">No tienes notificaciones sin leer.</p>
        <?php else: ?>
          <p class="mb-0">Tienes <span class="badge text-bg-primary"><?= e((string)$sinLeer) ?></span> sin leer.</p>
        <?php endif; ?>
        <p class="small text-muted mt-2 mb-0">Consulta y marca tus avisos con <code>notificaciones.php</code> (ver README).</p>
      </div>
    </div>
  </div>
  <?php if (perm_permite($u, 'auditoria.consultar')): ?>
  <div class="col-12 col-md-6 col-lg-4">
    <div class="card tarjeta h-100">
      <div class="card-body">
        <div class="d-flex align-items-center mb-2">
          <i class="bi bi-journal-text fs-4 text-warning me-2"></i>
          <h2 class="h6 mb-0">Historial de auditoría</h2>
        </div>
        <p class="text-muted">Quién cambió qué y cuándo: solicitudes, documentos, usuarios y contraseñas.</p>
        <a href="historial_auditoria.php" class="btn btn-outline-dark btn-sm">Abrir historial</a>
      </div>
    </div>
  </div>
  <?php endif; ?>
</div>
<?php pie_panel();
