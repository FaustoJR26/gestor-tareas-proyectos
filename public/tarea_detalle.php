<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/permisos.php';
require_once __DIR__ . '/../src/tareas.php';
require_once __DIR__ . '/../src/cambio.php';
require_once __DIR__ . '/../src/vista.php';

// Pantalla de una tarea: datos, cambio de estado (según la máquina de estados), costo, conversión y eliminación.
$u = web_exigir('tareas.ver');
$db = db();
$id = entrada($_GET, 'id');
$aqui = 'tarea_detalle.php?id=' . (ctype_digit($id) ? $id : '0');

/** El Estándar solo trabaja con sus tareas; el Administrador con todas (igual que la lista). */
function cargar_tarea(PDO $db, string $id, array $u): ?array
{
    if (!ctype_digit($id)) {
        return null;
    }
    try {
        $t = tarea_obtener($db, (int)$id);
    } catch (TareaError) {
        return null;
    }
    return ($u['rol'] === 'administrador' || (int)$t['creado_por'] === (int)$u['id']) ? $t : null;
}

$tarea = cargar_tarea($db, $id, $u);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!web_post_valido()) {
        web_redirigir($aqui, 'danger', 'El formulario venció. Vuelve a intentarlo.');
    }
    if ($tarea === null) {
        web_redirigir('gestion_tareas.php', 'danger', 'La tarea no existe.');
    }
    $accion = entrada($_POST, 'accion');
    $operacion = ['estado' => 'tareas.cambiar_estado', 'editar' => 'tareas.editar', 'costo' => 'tareas.costo', 'eliminar' => 'tareas.eliminar'][$accion] ?? null;
    if ($operacion === null || !perm_permite($u, $operacion)) {
        web_redirigir($aqui, 'danger', 'Acción no permitida.');
    }
    try {
        if ($accion === 'estado') {
            $t = tarea_mover($db, (int)$tarea['id'], entrada($_POST, 'estado'), (string)$u['rol'], (int)$u['id']);
            web_redirigir($aqui, 'success', 'Estado actualizado a «' . (WEB_ESTADOS_TAREA[$t['estado']][0] ?? $t['estado']) . '».');
        }
        if ($accion === 'editar') {
            if (!is_string($_POST['descripcion'] ?? null)) {
                throw new TareaError('La descripción debe ser texto.', 422);   // CE-01: descripcion[]=x no la borra
            }
            $desc = trim(entrada($_POST, 'descripcion'));
            tarea_editar($db, (int)$tarea['id'], (int)$u['id'], (string)$u['rol'], entrada($_POST, 'titulo'), $desc === '' ? null : $desc);
            web_redirigir($aqui, 'success', 'Tarea actualizada.');
        }
        if ($accion === 'costo') {
            tarea_fijar_costo($db, (int)$tarea['id'], str_replace(',', '.', trim(entrada($_POST, 'costo'))), entrada($_POST, 'moneda', 'USD'));
            web_redirigir($aqui, 'success', 'Costo guardado.');
        }
        tarea_eliminar($db, (int)$u['id'], (int)$tarea['id']);
        web_redirigir('gestion_tareas.php', 'success', 'Tarea #' . (int)$tarea['id'] . ' eliminada.');
    } catch (TareaError $e) {
        web_redirigir($aqui, 'danger', $e->getMessage());
    } catch (Throwable $e) {
        error_log($e->getMessage());
        web_redirigir($aqui, 'danger', 'No se pudo completar la acción. Intenta de nuevo.');
    }
}

if ($tarea === null) {
    http_response_code(404);
    cabecera_panel('Tarea no encontrada', $u, 'tareas');
    echo '<div class="alert alert-warning">La tarea no existe o no tienes acceso a ella.</div>'
       . '<a href="gestion_tareas.php" class="btn btn-outline-dark"><i class="bi bi-arrow-left me-1"></i>Volver a tareas</a>';
    pie_panel();
    exit;
}

// Transiciones que este usuario puede ejecutar desde el estado actual (se leen de la máquina de estados).
$siguientes = [];
foreach (TAREA_TRANSICIONES[$tarea['estado']] ?? [] as $hacia => $quien) {
    if ($quien !== 'administrador' || $u['rol'] === 'administrador') {
        $siguientes[] = $hacia;
    }
}
$puedeEliminar = usuario_tiene_permiso($db, (int)$u['id'], 'eliminar_tareas');

// Conversión de moneda (ExchangeRate-API) a pedido.
$destino = strtoupper(trim(entrada($_GET, 'convertir')));
$conversion = null;
$avisoConversion = null;
if ($destino !== '') {
    if ($tarea['costo'] === null) {
        $avisoConversion = 'La tarea no tiene costo registrado.';
    } elseif (!preg_match('/^[A-Z]{3}$/', $destino)) {
        $avisoConversion = 'Usa un código de moneda de 3 letras, por ejemplo DOP.';
    } else {
        try {
            $tasa = cambio_tasa((string)$tarea['moneda'], $destino);
            $conversion = ['moneda' => $destino, 'tasa' => $tasa, 'valor' => round((float)$tarea['costo'] * $tasa, 2)];
        } catch (Throwable $e) {
            $avisoConversion = $e instanceof CambioError ? $e->getMessage() : 'No se pudo consultar la tasa de cambio.';
            if (!$e instanceof CambioError) {
                error_log($e->getMessage());
            }
        }
    }
}

$botones = [
    'en_progreso' => ['btn-primary', 'bi-play-fill', 'Pasar a En progreso'],
    'en_revision' => ['btn-warning', 'bi-send', 'Enviar a revisión'],
    'completada'  => ['btn-success', 'bi-check2-all', 'Completar'],
];
if ($tarea['estado'] === 'en_revision') {
    $botones['en_progreso'] = ['btn-outline-secondary', 'bi-arrow-counterclockwise', 'Devolver a En progreso'];
}

cabecera_panel('Tarea #' . (int)$tarea['id'], $u, 'tareas');
?>
<a href="gestion_tareas.php" class="btn btn-link px-0 mb-3"><i class="bi bi-arrow-left me-1"></i>Volver a tareas</a>
<div class="row g-4">
  <div class="col-12 col-lg-7">
    <div class="card tarjeta">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
          <h2 class="h5 mb-0"><?= e($tarea['titulo']) ?></h2>
          <?= web_insignia(WEB_ESTADOS_TAREA, $tarea['estado']) ?>
        </div>
        <p class="text-muted small mb-3">Creada el <?= e(web_fecha($tarea['creado_en'])) ?></p>
        <p class="mb-4"><?= $tarea['descripcion'] !== null && $tarea['descripcion'] !== '' ? nl2br(e($tarea['descripcion'])) : '<span class="text-muted">Sin descripción.</span>' ?></p>

        <?php if (perm_permite($u, 'tareas.editar')): ?>
        <details class="mb-4">
          <summary class="small"><i class="bi bi-pencil me-1"></i>Editar título y descripción</summary>
          <form method="post" class="mt-3">
            <?= web_csrf_campo() ?>
            <input type="hidden" name="accion" value="editar">
            <div class="mb-2">
              <label class="form-label small" for="titulo">Título</label>
              <input type="text" id="titulo" name="titulo" class="form-control" maxlength="190" required value="<?= e($tarea['titulo']) ?>">
            </div>
            <div class="mb-2">
              <label class="form-label small" for="descripcion">Descripción</label>
              <textarea id="descripcion" name="descripcion" class="form-control" rows="3" maxlength="<?= TAREA_MAX_DESCRIPCION ?>"><?= e((string)($tarea['descripcion'] ?? '')) ?></textarea>
            </div>
            <button class="btn btn-outline-primary btn-sm">Guardar cambios</button>
          </form>
        </details>
        <?php endif; ?>

        <h3 class="h6">Avance</h3>
        <div class="d-flex flex-wrap align-items-center gap-2 mb-4">
          <?php $pasos = array_keys(WEB_ESTADOS_TAREA); $actual = array_search($tarea['estado'], $pasos, true);
          foreach ($pasos as $i => $paso): ?>
            <span class="badge rounded-pill <?= $i < $actual ? 'text-bg-success' : ($i === $actual ? 'text-bg-dark' : 'text-bg-light border') ?>"><?= e(WEB_ESTADOS_TAREA[$paso][0]) ?></span>
            <?php if ($i < count($pasos) - 1): ?><i class="bi bi-chevron-right text-muted small"></i><?php endif; ?>
          <?php endforeach; ?>
        </div>

        <?php if (perm_permite($u, 'tareas.cambiar_estado')): ?>
          <?php if ($siguientes): ?>
            <div class="d-flex flex-wrap gap-2">
              <?php foreach ($siguientes as $hacia): [$clase, $icono, $texto] = $botones[$hacia] ?? ['btn-outline-dark', 'bi-arrow-right', $hacia]; ?>
                <form method="post" class="m-0">
                  <?= web_csrf_campo() ?>
                  <input type="hidden" name="accion" value="estado">
                  <input type="hidden" name="estado" value="<?= e($hacia) ?>">
                  <button class="btn <?= e($clase) ?>"><i class="bi <?= e($icono) ?> me-1"></i><?= e($texto) ?></button>
                </form>
              <?php endforeach; ?>
            </div>
          <?php elseif ($tarea['estado'] === 'completada'): ?>
            <div class="alert alert-success mb-0"><i class="bi bi-check-circle me-1"></i>La tarea está completada. Una tarea completada no se reabre.</div>
          <?php else: ?>
            <div class="alert alert-info mb-0"><i class="bi bi-hourglass-split me-1"></i>La tarea está en revisión. Un Administrador debe completarla o devolverla.</div>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-5">
    <div class="card tarjeta mb-4">
      <div class="card-body">
        <h2 class="h6 mb-3"><i class="bi bi-cash-coin me-1"></i>Costo</h2>
        <p class="cifra mb-3"><?= $tarea['costo'] === null ? '<span class="text-muted fs-6">Sin costo registrado</span>' : e(number_format((float)$tarea['costo'], 2) . ' ' . $tarea['moneda']) ?></p>
        <?php if (perm_permite($u, 'tareas.costo')): ?>
        <form method="post" class="row g-2 mb-3">
          <?= web_csrf_campo() ?>
          <input type="hidden" name="accion" value="costo">
          <div class="col-7">
            <label class="form-label small" for="costo">Monto</label>
            <input type="number" step="0.01" min="0" id="costo" name="costo" class="form-control" value="<?= e((string)($tarea['costo'] ?? '')) ?>" required>
          </div>
          <div class="col-5">
            <label class="form-label small" for="moneda">Moneda</label>
            <input type="text" id="moneda" name="moneda" class="form-control text-uppercase" maxlength="3" value="<?= e((string)$tarea['moneda']) ?>" required>
          </div>
          <div class="col-12"><button class="btn btn-outline-primary w-100">Guardar costo</button></div>
        </form>
        <?php endif; ?>
        <form method="get" class="row g-2 align-items-end">
          <input type="hidden" name="id" value="<?= (int)$tarea['id'] ?>">
          <div class="col-7">
            <label class="form-label small" for="convertir">Convertir a</label>
            <input type="text" id="convertir" name="convertir" class="form-control text-uppercase" maxlength="3" placeholder="DOP" value="<?= e($destino) ?>">
          </div>
          <div class="col-5"><button class="btn btn-outline-secondary w-100"><i class="bi bi-currency-exchange me-1"></i>Convertir</button></div>
        </form>
        <?php if ($conversion !== null): ?>
          <div class="alert alert-info mt-3 mb-0">
            <strong><?= e(number_format($conversion['valor'], 2) . ' ' . $conversion['moneda']) ?></strong>
            <span class="small d-block">Tasa 1 <?= e((string)$tarea['moneda']) ?> = <?= e((string)$conversion['tasa']) ?> <?= e($conversion['moneda']) ?></span>
          </div>
        <?php elseif ($avisoConversion !== null): ?>
          <div class="alert alert-warning mt-3 mb-0"><?= e($avisoConversion) ?></div>
        <?php endif; ?>
      </div>
    </div>

    <?php if (perm_permite($u, 'tareas.eliminar')): ?>
    <div class="card tarjeta border-danger-subtle">
      <div class="card-body">
        <h2 class="h6 mb-2 text-danger"><i class="bi bi-trash me-1"></i>Eliminar tarea</h2>
        <?php if ($puedeEliminar): ?>
          <form method="post" class="m-0" onsubmit="return confirm('¿Eliminar esta tarea? No se puede deshacer.');">
            <?= web_csrf_campo() ?>
            <input type="hidden" name="accion" value="eliminar">
            <button class="btn btn-outline-danger w-100">Eliminar</button>
          </form>
        <?php else: ?>
          <p class="small text-muted mb-2">Necesitas el permiso <code>eliminar_tareas</code>. Pídelo a un Administrador.</p>
          <a href="gestion_solicitudes.php" class="btn btn-outline-secondary btn-sm">Solicitar permiso</a>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php pie_panel();
