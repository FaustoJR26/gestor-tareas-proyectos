<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/permisos.php';
require_once __DIR__ . '/../src/solicitudes.php';
require_once __DIR__ . '/../src/admin.php';
require_once __DIR__ . '/../src/vista.php';

// Pantalla «Solicitudes de permiso»: el usuario pide un permiso; el Administrador aprueba o rechaza.
$u = web_exigir('solicitudes.listar');
$db = db();
$esAdmin = $u['rol'] === 'administrador';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!web_post_valido()) {
        web_redirigir('gestion_solicitudes.php', 'danger', 'El formulario venció. Vuelve a intentarlo.');
    }
    $accion = entrada($_POST, 'accion');
    $operacion = ['crear' => 'solicitudes.crear', 'aprobar' => 'solicitudes.aprobar', 'rechazar' => 'solicitudes.rechazar'][$accion] ?? null;
    if ($operacion === null || !perm_permite($u, $operacion)) {
        web_redirigir('gestion_solicitudes.php', 'danger', 'Acción no permitida.');
    }
    try {
        if ($accion === 'crear') {
            $id = sol_crear($db, (int)$u['id'], entrada($_POST, 'permiso'));
            web_redirigir('gestion_solicitudes.php', 'success', "Solicitud #$id enviada. Un Administrador la revisará.");
        }
        $id = entrada($_POST, 'id');
        if (!ctype_digit($id)) {
            web_redirigir('gestion_solicitudes.php', 'danger', 'Indica la solicitud.');
        }
        if ($accion === 'aprobar') {
            sol_aprobar($db, (int)$id, (int)$u['id']);
            web_redirigir('gestion_solicitudes.php', 'success', "Solicitud #$id aprobada: el permiso ya está aplicado.");
        }
        sol_rechazar($db, (int)$id, (int)$u['id'], entrada($_POST, 'motivo'));
        web_redirigir('gestion_solicitudes.php', 'success', "Solicitud #$id rechazada.");
    } catch (SolicitudError $e) {
        web_redirigir('gestion_solicitudes.php', 'danger', $e->getMessage());
    } catch (Throwable $e) {
        error_log($e->getMessage());
        web_redirigir('gestion_solicitudes.php', 'danger', 'No se pudo completar la acción. Intenta de nuevo.');
    }
}

$error = null;
$propias = $pendientes = [];
$correos = [];
$tienePermiso = false;
try {
    $propias = array_reverse(sol_listar_de_usuario($db, (int)$u['id']));
    $tienePermiso = usuario_tiene_permiso($db, (int)$u['id'], 'eliminar_tareas');
    if ($esAdmin) {
        $pendientes = sol_listar_pendientes($db);
        $correos = array_column(adm_listar(), 'correo', 'id');
    }
} catch (Throwable $e) {
    error_log($e->getMessage());
    $error = 'No se pudieron cargar las solicitudes.';
}
$tienePendiente = in_array('pendiente', array_column($propias, 'estado'), true);

cabecera_panel('Solicitudes de permiso', $u, 'solicitudes');
if ($error !== null) {
    echo '<div class="alert alert-danger">' . e($error) . '</div>';
}
?>
<div class="row g-4">
  <div class="col-12 col-lg-4">
    <div class="card tarjeta">
      <div class="card-body">
        <h2 class="h6 mb-3"><i class="bi bi-key me-1"></i>Pedir un permiso</h2>
        <?php if ($tienePermiso): ?>
          <div class="alert alert-success mb-0"><i class="bi bi-check-circle me-1"></i>Ya tienes el permiso <code>eliminar_tareas</code>.</div>
        <?php elseif ($tienePendiente): ?>
          <div class="alert alert-info mb-0"><i class="bi bi-hourglass-split me-1"></i>Ya tienes una solicitud pendiente. Espera la respuesta de un Administrador.</div>
        <?php else: ?>
          <form method="post">
            <?= web_csrf_campo() ?>
            <input type="hidden" name="accion" value="crear">
            <div class="mb-3">
              <label class="form-label" for="permiso">Permiso</label>
              <select id="permiso" name="permiso" class="form-select">
                <?php foreach (SOL_PERMISOS_VALIDOS as $p): ?>
                  <option value="<?= e($p) ?>"><?= e($p === 'eliminar_tareas' ? 'Eliminar tareas' : $p) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <button class="btn btn-primary w-100"><i class="bi bi-send me-1"></i>Enviar solicitud</button>
          </form>
          <?php if ($esAdmin): ?><p class="small text-muted mt-2 mb-0">Tu solicitud la debe resolver otro Administrador.</p><?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-8">
    <?php if ($esAdmin): ?>
    <div class="card tarjeta mb-4">
      <div class="card-body">
        <h2 class="h6 mb-3"><i class="bi bi-inboxes me-1"></i>Pendientes de resolver <span class="badge text-bg-warning"><?= count($pendientes) ?></span></h2>
        <?php if (!$pendientes): ?>
          <div class="estado-vacio text-center py-4"><i class="bi bi-check2-circle fs-2 d-block mb-1"></i>No hay solicitudes pendientes.</div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table align-middle mb-0">
              <thead class="table-light"><tr><th>#</th><th>Solicitante</th><th>Permiso</th><th class="d-none d-md-table-cell">Fecha</th><th class="text-end">Resolver</th></tr></thead>
              <tbody>
              <?php foreach ($pendientes as $s): $propia = (int)$s['solicitante_id'] === (int)$u['id']; ?>
                <tr>
                  <td class="text-muted"><?= (int)$s['id'] ?></td>
                  <td class="small"><?= e($correos[$s['solicitante_id']] ?? '#' . $s['solicitante_id']) ?></td>
                  <td><code><?= e($s['permiso']) ?></code></td>
                  <td class="d-none d-md-table-cell small text-muted"><?= e(web_fecha($s['creada_en'])) ?></td>
                  <td class="text-end">
                    <?php if ($propia): ?>
                      <span class="small text-muted">Es tuya: la resuelve otro Administrador</span>
                    <?php else: ?>
                      <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                        <form method="post" class="m-0">
                          <?= web_csrf_campo() ?>
                          <input type="hidden" name="accion" value="aprobar">
                          <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                          <button class="btn btn-sm btn-success"><i class="bi bi-check-lg me-1"></i>Aprobar</button>
                        </form>
                        <button class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#rechazar" data-id="<?= (int)$s['id'] ?>"><i class="bi bi-x-lg me-1"></i>Rechazar</button>
                      </div>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <div class="card tarjeta">
      <div class="card-body">
        <h2 class="h6 mb-3"><i class="bi bi-list-check me-1"></i>Mis solicitudes</h2>
        <?php if (!$propias): ?>
          <div class="estado-vacio text-center py-4"><i class="bi bi-inbox fs-2 d-block mb-1"></i>No has hecho solicitudes.</div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table align-middle mb-0">
              <thead class="table-light"><tr><th>#</th><th>Permiso</th><th>Estado</th><th class="d-none d-md-table-cell">Pedida</th><th>Detalle</th></tr></thead>
              <tbody>
              <?php foreach ($propias as $s): ?>
                <tr>
                  <td class="text-muted"><?= (int)$s['id'] ?></td>
                  <td><code><?= e($s['permiso']) ?></code></td>
                  <td><?= web_insignia(WEB_ESTADOS_SOLICITUD, $s['estado']) ?></td>
                  <td class="d-none d-md-table-cell small text-muted"><?= e(web_fecha($s['creada_en'])) ?></td>
                  <td class="small"><?= $s['estado'] === 'rechazada' && $s['motivo_rechazo'] ? e('Motivo: ' . $s['motivo_rechazo']) : ($s['resuelto_en'] ? e('Resuelta el ' . web_fecha($s['resuelto_en'])) : '<span class="text-muted">En espera</span>') ?></td>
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

<?php if ($esAdmin): ?>
<div class="modal fade" id="rechazar" tabindex="-1" aria-labelledby="rechazarTitulo" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <?= web_csrf_campo() ?>
      <input type="hidden" name="accion" value="rechazar">
      <input type="hidden" name="id" id="rechazarId" value="">
      <div class="modal-header">
        <h2 class="modal-title h5" id="rechazarTitulo">Rechazar solicitud <span id="rechazarNumero"></span></h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body">
        <label class="form-label" for="motivo">Motivo (lo verá el solicitante)</label>
        <textarea id="motivo" name="motivo" class="form-control" rows="3" maxlength="255" required></textarea>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button class="btn btn-danger">Rechazar</button>
      </div>
    </form>
  </div>
</div>
<script>
document.getElementById('rechazar').addEventListener('show.bs.modal', function (ev) {
  var id = ev.relatedTarget.getAttribute('data-id');
  document.getElementById('rechazarId').value = id;
  document.getElementById('rechazarNumero').textContent = '#' + id;
});
</script>
<?php endif; ?>
<?php pie_panel();
