<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/permisos.php';
require_once __DIR__ . '/../src/admin.php';
require_once __DIR__ . '/../src/auditoria.php';
require_once __DIR__ . '/../src/vista.php';

// RF-AUD-07: pantalla del historial. Solo Administrador (RD-06): sin sesión se redirige y un
// Estándar recibe 403, aunque escriba la dirección a mano. Solo lectura (RF-AUD-06).
$u = ses_usuario_actual();
if ($u === null) {
    header('Location: entrar.php');
    exit;
}
if (!perm_permite($u, 'auditoria.consultar')) {
    http_response_code(403);
    cabecera_panel('Sin permiso', $u);
    echo '<div class="alert alert-danger"><i class="bi bi-shield-lock me-2"></i>No tienes permiso para ver el historial de auditoría.</div>';
    pie_panel();
    exit;
}

const ACCIONES = [
    'solicitud.aprobar'              => ['Aprobar solicitud', 'text-bg-success', 'bi-check-circle'],
    'solicitud.rechazar'             => ['Rechazar solicitud', 'text-bg-danger', 'bi-x-circle'],
    'documento.subir'                => ['Subir documento', 'text-bg-primary', 'bi-upload'],
    'documento.eliminar'             => ['Eliminar documento', 'text-bg-dark', 'bi-trash'],
    'usuario.cambiar_rol'            => ['Cambiar rol', 'text-bg-info', 'bi-person-gear'],
    'usuario.desactivar'             => ['Desactivar usuario', 'text-bg-warning', 'bi-person-slash'],
    'usuario.reactivar'              => ['Reactivar usuario', 'text-bg-success', 'bi-person-check'],
    'usuario.restablecer_contrasena' => ['Restablecer contraseña', 'text-bg-secondary', 'bi-key'],
    'usuario.crear'                  => ['Crear usuario', 'text-bg-primary', 'bi-person-plus'],
    'usuario.activar'                => ['Activar cuenta', 'text-bg-success', 'bi-person-check'],
    'tarea.cambiar_estado'           => ['Cambiar estado de tarea', 'text-bg-light border', 'bi-arrow-left-right'],
];
const ENTIDADES = ['solicitud_permiso' => 'Solicitud de permiso', 'documento' => 'Documento',
                   'usuario' => 'Usuario', 'tarea' => 'Tarea'];

$filtros = [];
foreach (['usuario_id', 'entidad', 'desde', 'hasta', 'pagina'] as $campo) {
    $filtros[$campo] = entrada($_GET, $campo);
}

$error = null;
$resultado = null;
$usuarios = [];
$entidades = ENTIDADES;
try {
    $usuarios = adm_listar();
    foreach (aud_entidades(db()) as $ent) {
        $entidades[$ent] ??= $ent;
    }
    $resultado = aud_consultar(db(), (string)$u['rol'], $filtros);
} catch (AuditoriaError $e) {
    $error = $e->getMessage();                                                   // RD-07: mensaje propio
} catch (Throwable $e) {
    error_log($e->getMessage());                                                 // RD-08: sin trazas
    $error = 'No se pudo cargar el historial. Intenta de nuevo.';
}

function enlace_pagina(array $filtros, int $pagina): string
{
    return 'historial_auditoria.php?' . http_build_query(array_merge(array_filter($filtros, 'strlen'), ['pagina' => $pagina]));
}

function fecha_legible(string $fecha): string
{
    $d = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $fecha);
    return $d ? $d->format('d/m/Y H:i:s') : $fecha;
}

cabecera_panel('Historial de auditoría', $u, 'auditoria');
?>
<div class="card tarjeta mb-4">
  <div class="card-body">
    <form method="get" class="row g-3 align-items-end" novalidate>
      <div class="col-12 col-md-6 col-lg-3">
        <label class="form-label" for="usuario_id"><i class="bi bi-person me-1"></i>Usuario que actuó</label>
        <select class="form-select" id="usuario_id" name="usuario_id">
          <option value="">Todos</option>
          <?php foreach ($usuarios as $usr): ?>
            <option value="<?= e((string)$usr['id']) ?>"<?= (string)$usr['id'] === $filtros['usuario_id'] ? ' selected' : '' ?>>
              <?= e($usr['correo']) ?> (#<?= e((string)$usr['id']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-6 col-lg-3">
        <label class="form-label" for="entidad"><i class="bi bi-diagram-3 me-1"></i>Entidad</label>
        <select class="form-select" id="entidad" name="entidad">
          <option value="">Todas</option>
          <?php foreach ($entidades as $clave => $texto): ?>
            <option value="<?= e((string)$clave) ?>"<?= (string)$clave === $filtros['entidad'] ? ' selected' : '' ?>><?= e($texto) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-lg-2">
        <label class="form-label" for="desde"><i class="bi bi-calendar-event me-1"></i>Desde</label>
        <input type="date" class="form-control" id="desde" name="desde" value="<?= e($filtros['desde']) ?>">
      </div>
      <div class="col-6 col-lg-2">
        <label class="form-label" for="hasta"><i class="bi bi-calendar-check me-1"></i>Hasta</label>
        <input type="date" class="form-control" id="hasta" name="hasta" value="<?= e($filtros['hasta']) ?>">
      </div>
      <div class="col-12 col-lg-2 d-flex gap-2">
        <button class="btn btn-primary flex-fill"><i class="bi bi-funnel me-1"></i>Filtrar</button>
        <a class="btn btn-outline-secondary flex-fill" href="historial_auditoria.php"><i class="bi bi-x-lg me-1"></i>Limpiar</a>
      </div>
    </form>
    <p class="form-text mb-0 mt-2">El rango incluye el día «Hasta» completo. El historial es de solo lectura: nadie puede modificarlo ni borrarlo.</p>
  </div>
</div>

<?php if ($error !== null): ?>
  <div class="alert alert-danger d-flex align-items-center" role="alert">
    <i class="bi bi-exclamation-triangle-fill me-2"></i><div><?= e($error) ?></div>
  </div>
<?php elseif ($resultado['registros'] === []): ?>
  <div class="card tarjeta">
    <div class="card-body text-center estado-vacio">
      <i class="bi bi-search display-6 d-block mb-2"></i>
      <p class="mb-1 fw-semibold">Sin resultados para estos filtros</p>
      <p class="small mb-0">Prueba con otro usuario, otra entidad o un rango de fechas más amplio.</p>
    </div>
  </div>
<?php else: ?>
  <div class="card tarjeta">
    <div class="card-body p-0">
      <div class="d-flex justify-content-between align-items-center px-3 pt-3">
        <span class="small text-muted"><?= e((string)$resultado['total']) ?> registro(s) · página <?= e((string)$resultado['pagina']) ?> de <?= e((string)$resultado['paginas']) ?></span>
      </div>
      <div class="table-responsive">
        <table class="table table-hover tabla-auditoria mb-0 mt-2">
          <thead class="table-light">
            <tr><th>Fecha y hora</th><th>Usuario</th><th>Acción</th><th>Entidad</th><th class="text-end">Cambios</th></tr>
          </thead>
          <tbody>
          <?php foreach ($resultado['registros'] as $r):
              [$texto, $clase, $icono] = ACCIONES[$r['accion']] ?? [$r['accion'], 'text-bg-light border', 'bi-dot'];
              $cambios = json_encode(['anterior' => $r['valor_anterior'], 'nuevo' => $r['valor_nuevo'],
                                      'titulo' => $texto . ' · ' . ($entidades[$r['entidad']] ?? $r['entidad']) . ' #' . $r['entidad_id']],
                                     JSON_UNESCAPED_UNICODE); ?>
            <tr>
              <td class="text-nowrap"><?= e(fecha_legible($r['creado_en'])) ?></td>
              <td><?= e($r['usuario_correo']) ?> <span class="text-muted small">#<?= e((string)$r['usuario_id']) ?></span></td>
              <td><span class="badge <?= e($clase) ?>"><i class="bi <?= e($icono) ?> me-1"></i><?= e($texto) ?></span></td>
              <td><?= e($entidades[$r['entidad']] ?? $r['entidad']) ?> <span class="text-muted">#<?= e((string)$r['entidad_id']) ?></span></td>
              <td class="text-end">
                <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modal-cambios"
                        data-cambios="<?= e((string)$cambios) ?>"><i class="bi bi-eye me-1"></i>Ver cambios</button>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <?php if ($resultado['paginas'] > 1): ?>
  <nav class="mt-3" aria-label="Páginas del historial">
    <ul class="pagination pagination-sm justify-content-center flex-wrap">
      <li class="page-item<?= $resultado['pagina'] <= 1 ? ' disabled' : '' ?>">
        <a class="page-link" href="<?= e(enlace_pagina($filtros, max(1, $resultado['pagina'] - 1))) ?>">Anterior</a>
      </li>
      <?php for ($p = max(1, $resultado['pagina'] - 2); $p <= min($resultado['paginas'], $resultado['pagina'] + 2); $p++): ?>
        <li class="page-item<?= $p === $resultado['pagina'] ? ' active' : '' ?>">
          <a class="page-link" href="<?= e(enlace_pagina($filtros, $p)) ?>"><?= e((string)$p) ?></a>
        </li>
      <?php endfor; ?>
      <li class="page-item<?= $resultado['pagina'] >= $resultado['paginas'] ? ' disabled' : '' ?>">
        <a class="page-link" href="<?= e(enlace_pagina($filtros, min($resultado['paginas'], $resultado['pagina'] + 1))) ?>">Siguiente</a>
      </li>
    </ul>
  </nav>
  <?php endif; ?>
<?php endif; ?>

<div class="modal fade" id="modal-cambios" tabindex="-1" aria-labelledby="modal-cambios-titulo" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title h5" id="modal-cambios-titulo">Cambios</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body">
        <div class="table-responsive">
          <table class="table table-sm table-bordered mb-2">
            <thead class="table-light"><tr><th style="width:24%">Campo</th><th>Valor anterior</th><th>Valor nuevo</th></tr></thead>
            <tbody id="modal-cambios-filas"></tbody>
          </table>
        </div>
        <p class="small text-muted mb-0"><span class="badge text-bg-warning">resaltado</span> = el valor cambió. «—» = el campo no existía.</p>
      </div>
    </div>
  </div>
</div>
<script>
// Construye la comparación con textContent: el contenido del historial nunca se interpreta como HTML.
document.getElementById('modal-cambios').addEventListener('show.bs.modal', function (ev) {
  var datos = JSON.parse(ev.relatedTarget.getAttribute('data-cambios'));
  var ant = datos.anterior || {}, nue = datos.nuevo || {};
  document.getElementById('modal-cambios-titulo').textContent = datos.titulo;
  var cuerpo = document.getElementById('modal-cambios-filas');
  cuerpo.replaceChildren();
  var campos = Array.from(new Set(Object.keys(ant).concat(Object.keys(nue))));
  function texto(obj, campo) {
    if (!(campo in obj)) return '—';
    var v = obj[campo];
    return (v !== null && typeof v === 'object') ? JSON.stringify(v, null, 2) : String(v);
  }
  if (campos.length === 0) {
    var fila = cuerpo.insertRow(), celda = fila.insertCell();
    celda.colSpan = 3; celda.className = 'text-center text-muted'; celda.textContent = 'Sin datos';
    return;
  }
  campos.forEach(function (campo) {
    var a = texto(ant, campo), n = texto(nue, campo);
    var fila = cuerpo.insertRow();
    if (a !== n) fila.className = 'table-warning';
    var c = fila.insertCell(); c.className = 'fw-semibold'; c.textContent = campo;
    [a, n].forEach(function (v) {
      var celda = fila.insertCell(), pre = document.createElement('pre');
      pre.className = 'valor'; pre.textContent = v; celda.appendChild(pre);
    });
  });
});
</script>
<?php pie_panel();
