<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/permisos.php';
require_once __DIR__ . '/../src/documentos.php';
require_once __DIR__ . '/../src/admin.php';
require_once __DIR__ . '/../src/vista.php';

// Pantalla «Documentos»: subir, listar, descargar y eliminar (eliminación lógica).
$u = web_exigir('documentos.listar');
$db = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!web_post_valido()) {
        web_redirigir('gestion_documentos.php', 'danger', 'El formulario venció o el archivo supera el tamaño permitido.');
    }
    $accion = entrada($_POST, 'accion');
    $operacion = ['subir' => 'documentos.subir', 'eliminar' => 'documentos.eliminar'][$accion] ?? null;
    if ($operacion === null || !perm_permite($u, $operacion)) {
        web_redirigir('gestion_documentos.php', 'danger', 'Acción no permitida.');
    }
    try {
        if ($accion === 'subir') {
            $doc = doc_subir($db, (int)$u['id'], $_FILES['archivo'] ?? null);
            web_redirigir('gestion_documentos.php', 'success', 'Documento «' . $doc['nombre'] . '» subido.');
        }
        $id = entrada($_POST, 'id');
        if (!ctype_digit($id)) {
            web_redirigir('gestion_documentos.php', 'danger', 'Indica el documento.');
        }
        doc_eliminar($db, (int)$u['id'], (string)$u['rol'], (int)$id);
        web_redirigir('gestion_documentos.php', 'success', 'Documento eliminado.');
    } catch (DocumentoError $e) {
        web_redirigir('gestion_documentos.php', 'danger', $e->getMessage());
    } catch (Throwable $e) {
        error_log($e->getMessage());
        web_redirigir('gestion_documentos.php', 'danger', 'No se pudo completar la acción. Intenta de nuevo.');
    }
}

$error = null;
$documentos = [];
$correos = [];
try {
    $documentos = array_reverse(doc_listar($db, (int)$u['id'], (string)$u['rol']));
    if ($u['rol'] === 'administrador') {
        $correos = array_column(adm_listar(), 'correo', 'id');
    }
} catch (Throwable $e) {
    error_log($e->getMessage());
    $error = 'No se pudieron cargar los documentos.';
}

/** Icono según el tipo MIME. */
function icono_documento(string $tipo): string
{
    return match (true) {
        str_contains($tipo, 'pdf') => 'bi-file-earmark-pdf text-danger',
        str_starts_with($tipo, 'image/') => 'bi-file-earmark-image text-success',
        str_contains($tipo, 'word') => 'bi-file-earmark-word text-primary',
        str_contains($tipo, 'sheet') || str_contains($tipo, 'excel') => 'bi-file-earmark-spreadsheet text-success',
        default => 'bi-file-earmark-text text-secondary',
    };
}

cabecera_panel('Documentos', $u, 'documentos');
?>
<div class="row g-4">
  <?php if (perm_permite($u, 'documentos.subir')): ?>
  <div class="col-12 col-lg-4">
    <div class="card tarjeta">
      <div class="card-body">
        <h2 class="h6 mb-3"><i class="bi bi-cloud-upload me-1"></i>Subir documento</h2>
        <form method="post" enctype="multipart/form-data">
          <?= web_csrf_campo() ?>
          <input type="hidden" name="accion" value="subir">
          <div class="mb-3">
            <label class="form-label" for="archivo">Archivo</label>
            <input type="file" id="archivo" name="archivo" class="form-control" required>
          </div>
          <button class="btn btn-primary w-100"><i class="bi bi-upload me-1"></i>Subir</button>
        </form>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <div class="col-12 col-lg-8">
    <div class="card tarjeta">
      <div class="card-body">
        <h2 class="h6 mb-3"><?= $u['rol'] === 'administrador' ? 'Todos los documentos' : 'Mis documentos' ?> <span class="badge text-bg-light border"><?= count($documentos) ?></span></h2>
        <?php if ($error !== null): ?>
          <div class="alert alert-danger"><?= e($error) ?></div>
        <?php elseif (!$documentos): ?>
          <div class="estado-vacio text-center"><i class="bi bi-folder2-open fs-1 d-block mb-2"></i>No hay documentos todavía.</div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <thead class="table-light">
                <tr><th>Nombre</th><?php if ($correos): ?><th class="d-none d-md-table-cell">Subido por</th><?php endif; ?><th class="d-none d-sm-table-cell">Tamaño</th><th class="d-none d-md-table-cell">Fecha</th><th class="text-end">Acciones</th></tr>
              </thead>
              <tbody>
              <?php foreach ($documentos as $d): ?>
                <tr>
                  <td class="text-break"><i class="bi <?= e(icono_documento((string)$d['tipo'])) ?> me-2"></i><?= e($d['nombre']) ?></td>
                  <?php if ($correos): ?><td class="d-none d-md-table-cell small"><?= e($correos[$d['subido_por']] ?? '#' . $d['subido_por']) ?></td><?php endif; ?>
                  <td class="d-none d-sm-table-cell small text-muted"><?= e(web_bytes((int)$d['tamano'])) ?></td>
                  <td class="d-none d-md-table-cell small text-muted"><?= e(web_fecha($d['subido_en'])) ?></td>
                  <td class="text-end text-nowrap">
                    <?php if (perm_permite($u, 'documentos.descargar')): ?>
                      <a href="documento_descargar.php?id=<?= (int)$d['id'] ?>" class="btn btn-sm btn-outline-primary" title="Descargar"><i class="bi bi-download"></i></a>
                    <?php endif; ?>
                    <?php if (perm_permite($u, 'documentos.eliminar')): ?>
                      <form method="post" class="d-inline m-0" onsubmit="return confirm('¿Eliminar este documento?');">
                        <?= web_csrf_campo() ?>
                        <input type="hidden" name="accion" value="eliminar">
                        <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                        <button class="btn btn-sm btn-outline-danger" title="Eliminar"><i class="bi bi-trash"></i></button>
                      </form>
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
  </div>
</div>
<?php pie_panel();
