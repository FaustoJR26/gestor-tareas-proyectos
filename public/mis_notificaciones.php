<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/permisos.php';
require_once __DIR__ . '/../src/notificaciones.php';
require_once __DIR__ . '/../src/vista.php';

// Pantalla «Notificaciones»: avisos propios, leídos y no leídos, marcar como leídos y preferencia de correo.
$u = web_exigir('notificaciones.listar');
$db = db();
$uid = (int)$u['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!web_post_valido()) {
        web_redirigir('mis_notificaciones.php', 'danger', 'El formulario venció. Vuelve a intentarlo.');
    }
    $accion = entrada($_POST, 'accion');
    $operacion = ['leer' => 'notificaciones.marcar_leida', 'leer_todas' => 'notificaciones.marcar_leida',
                  'correo' => 'notificaciones.preferencias'][$accion] ?? null;
    if ($operacion === null || !perm_permite($u, $operacion)) {
        web_redirigir('mis_notificaciones.php', 'danger', 'Acción no permitida.');
    }
    try {
        if ($accion === 'leer') {
            $id = entrada($_POST, 'id');
            if (!ctype_digit($id)) {
                web_redirigir('mis_notificaciones.php', 'danger', 'Indica la notificación.');
            }
            notif_marcar_leida($db, $uid, (int)$id);
            $destino = entrada($_POST, 'ir');
            web_redirigir(preg_match('/^[a-z_]+\.php(\?id=\d+)?$/', $destino) ? $destino : 'mis_notificaciones.php');
        }
        if ($accion === 'leer_todas') {
            $n = 0;
            foreach (notif_listar($db, $uid, false) as $notif) {
                notif_marcar_leida($db, $uid, $notif['id']);
                $n++;
            }
            web_redirigir('mis_notificaciones.php', 'success', $n === 1 ? '1 notificación marcada como leída.' : "$n notificaciones marcadas como leídas.");
        }
        $activo = entrada($_POST, 'correo') === '1';
        notif_fijar_correo_activo($db, $uid, $activo);
        web_redirigir('mis_notificaciones.php', 'success', $activo ? 'Recibirás tus avisos también por correo.' : 'Ya no recibirás tus avisos por correo; siguen apareciendo aquí.');
    } catch (NotificacionError $e) {
        web_redirigir('mis_notificaciones.php', 'danger', $e->getMessage());
    } catch (Throwable $e) {
        error_log($e->getMessage());
        web_redirigir('mis_notificaciones.php', 'danger', 'No se pudo completar la acción. Intenta de nuevo.');
    }
}

$filtro = entrada($_GET, 'ver');
$filtro = in_array($filtro, ['no_leidas', 'leidas'], true) ? $filtro : 'todas';
$error = null;
$lista = [];
$correoActivo = true;
try {
    $lista = notif_listar($db, $uid, $filtro === 'todas' ? null : $filtro === 'leidas');
    $sinLeer = count(notif_listar($db, $uid, false));
    $correoActivo = notif_correo_activo($db, $uid);
} catch (Throwable $e) {
    error_log($e->getMessage());
    $error = 'No se pudieron cargar las notificaciones.';
    $sinLeer = 0;
}

/** A qué pantalla lleva cada tipo de aviso (los tipos los publica cada módulo). */
function destino_notificacion(array $n): string
{
    return match (true) {
        str_starts_with($n['tipo'], 'solicitud_') => 'gestion_solicitudes.php',
        str_starts_with($n['tipo'], 'tarea_') && $n['referencia_id'] !== null => 'tarea_detalle.php?id=' . $n['referencia_id'],
        default => 'mis_notificaciones.php',
    };
}

$iconos = ['solicitud_creada' => 'bi-key text-warning', 'solicitud_aprobada' => 'bi-check-circle text-success',
           'solicitud_rechazada' => 'bi-x-circle text-danger', 'tarea_en_revision' => 'bi-send text-primary'];

cabecera_panel('Notificaciones', $u, 'notificaciones');
?>
<div class="row g-4">
  <div class="col-12 col-lg-8">
    <div class="card tarjeta">
      <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
          <div class="btn-group" role="group" aria-label="Filtro">
            <a href="mis_notificaciones.php" class="btn btn-sm <?= $filtro === 'todas' ? 'btn-dark' : 'btn-outline-dark' ?>">Todas</a>
            <a href="mis_notificaciones.php?ver=no_leidas" class="btn btn-sm <?= $filtro === 'no_leidas' ? 'btn-dark' : 'btn-outline-dark' ?>">No leídas <span class="badge text-bg-danger"><?= $sinLeer ?></span></a>
            <a href="mis_notificaciones.php?ver=leidas" class="btn btn-sm <?= $filtro === 'leidas' ? 'btn-dark' : 'btn-outline-dark' ?>">Leídas</a>
          </div>
          <?php if ($sinLeer > 0): ?>
          <form method="post" class="m-0">
            <?= web_csrf_campo() ?>
            <input type="hidden" name="accion" value="leer_todas">
            <button class="btn btn-sm btn-outline-primary"><i class="bi bi-check2-all me-1"></i>Marcar todas como leídas</button>
          </form>
          <?php endif; ?>
        </div>

        <?php if ($error !== null): ?>
          <div class="alert alert-danger"><?= e($error) ?></div>
        <?php elseif (!$lista): ?>
          <div class="estado-vacio text-center"><i class="bi bi-bell-slash fs-1 d-block mb-2"></i>No hay notificaciones<?= $filtro === 'no_leidas' ? ' sin leer' : ($filtro === 'leidas' ? ' leídas' : '') ?>.</div>
        <?php else: ?>
          <div class="list-group list-group-flush">
          <?php foreach ($lista as $n): ?>
            <div class="list-group-item px-0 d-flex gap-3 align-items-start <?= $n['leida'] ? '' : 'bg-primary-subtle rounded px-2' ?>">
              <i class="bi <?= e($iconos[$n['tipo']] ?? 'bi-bell text-secondary') ?> fs-4"></i>
              <div class="flex-grow-1">
                <p class="mb-1 <?= $n['leida'] ? 'text-muted' : 'fw-semibold' ?>"><?= e($n['mensaje']) ?></p>
                <p class="small text-muted mb-0"><?= e(web_fecha($n['creada_en'])) ?><?= $n['leida'] ? ' · leída el ' . e(web_fecha($n['leida_en'])) : '' ?></p>
              </div>
              <div class="d-flex flex-column flex-sm-row gap-1">
                <?php $ir = destino_notificacion($n); ?>
                <?php if (!$n['leida']): ?>
                  <form method="post" class="m-0">
                    <?= web_csrf_campo() ?>
                    <input type="hidden" name="accion" value="leer">
                    <input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
                    <?php if ($ir !== 'mis_notificaciones.php'): ?>
                      <input type="hidden" name="ir" value="<?= e($ir) ?>">
                      <button class="btn btn-sm btn-primary text-nowrap">Abrir</button>
                    <?php else: ?>
                      <button class="btn btn-sm btn-outline-primary text-nowrap">Marcar leída</button>
                    <?php endif; ?>
                  </form>
                  <?php if ($ir !== 'mis_notificaciones.php'): ?>
                  <form method="post" class="m-0">
                    <?= web_csrf_campo() ?>
                    <input type="hidden" name="accion" value="leer">
                    <input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
                    <button class="btn btn-sm btn-outline-secondary text-nowrap" title="Marcar como leída"><i class="bi bi-check2"></i></button>
                  </form>
                  <?php endif; ?>
                <?php elseif ($ir !== 'mis_notificaciones.php'): ?>
                  <a href="<?= e($ir) ?>" class="btn btn-sm btn-outline-secondary text-nowrap">Ver</a>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-4">
    <div class="card tarjeta">
      <div class="card-body">
        <h2 class="h6 mb-3"><i class="bi bi-sliders me-1"></i>Canales</h2>
        <p class="mb-2"><i class="bi bi-app-indicator me-1"></i>Aviso en la aplicación: <span class="badge text-bg-success">siempre activo</span></p>
        <p class="mb-3"><i class="bi bi-envelope me-1"></i>Aviso por correo: <?= $correoActivo ? '<span class="badge text-bg-success">activo</span>' : '<span class="badge text-bg-secondary">desactivado</span>' ?></p>
        <form method="post" class="m-0">
          <?= web_csrf_campo() ?>
          <input type="hidden" name="accion" value="correo">
          <input type="hidden" name="correo" value="<?= $correoActivo ? '0' : '1' ?>">
          <button class="btn btn-sm <?= $correoActivo ? 'btn-outline-secondary' : 'btn-outline-success' ?> w-100"><?= $correoActivo ? 'Desactivar avisos por correo' : 'Activar avisos por correo' ?></button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php pie_panel();
