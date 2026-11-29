<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/permisos.php';
require_once __DIR__ . '/../src/cola.php';
require_once __DIR__ . '/../src/vista.php';

// Pantalla «Cola de correos» (solo Administrador): estado de cada correo, intentos y último error.
$u = web_exigir('cola.consultar');

const POR_PAGINA = 25;
$estado = entrada($_GET, 'estado');
$estado = in_array($estado, COLA_ESTADOS, true) ? $estado : '';
$pagina = max(1, (int)entrada($_GET, 'pagina', '1'));

$error = null;
$datos = ['max_intentos' => COLA_MAX_INTENTOS, 'resumen' => array_fill_keys(COLA_ESTADOS, 0), 'correos' => []];
try {
    $datos = cola_consultar(db(), $estado === '' ? null : $estado);
} catch (Throwable $e) {
    error_log($e->getMessage());
    $error = 'No se pudo consultar la cola.';
}
$total = count($datos['correos']);
$paginas = max(1, (int)ceil($total / POR_PAGINA));
$pagina = min($pagina, $paginas);
$correos = array_slice($datos['correos'], ($pagina - 1) * POR_PAGINA, POR_PAGINA);
$insignias = ['pendiente' => ['Pendiente', 'text-bg-warning'], 'enviado' => ['Enviado', 'text-bg-success'], 'fallido' => ['Fallido', 'text-bg-danger']];
$smtp = (string)env('SMTP_HOST', '') !== '';

cabecera_panel('Cola de correos', $u, 'cola');
?>
<?php if (!$smtp): ?>
  <div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-1"></i>No hay servidor de correo configurado (<code>SMTP_HOST</code> vacío): los correos se quedan pendientes. Ver la sección «Cómo funciona el correo» del README.</div>
<?php endif; ?>
<div class="row g-3 mb-4">
  <?php foreach ($insignias as $clave => [$texto, $clase]): ?>
  <div class="col-12 col-sm-4">
    <a href="ver_cola_correos.php?estado=<?= e($clave) ?>" class="card tarjeta text-decoration-none text-reset h-100<?= $estado === $clave ? ' border border-2 border-dark' : '' ?>">
      <div class="card-body d-flex justify-content-between align-items-center">
        <span><?= web_insignia($insignias, $clave) ?></span>
        <span class="cifra"><?= (int)($datos['resumen'][$clave] ?? 0) ?></span>
      </div>
    </a>
  </div>
  <?php endforeach; ?>
</div>

<div class="card tarjeta">
  <div class="card-body">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <span class="small text-muted"><?= $total ?> correo(s)<?= $estado !== '' ? ' con estado «' . e($insignias[$estado][0]) . '»' : '' ?>. Máximo de intentos por correo: <?= (int)$datos['max_intentos'] ?>. El servicio <code>correos</code> procesa la cola cada 30 segundos.</span>
      <?php if ($estado !== ''): ?><a href="ver_cola_correos.php" class="btn btn-sm btn-outline-secondary">Ver todos</a><?php endif; ?>
    </div>
    <?php if ($error !== null): ?>
      <div class="alert alert-danger"><?= e($error) ?></div>
    <?php elseif (!$correos): ?>
      <div class="estado-vacio text-center"><i class="bi bi-envelope-open fs-1 d-block mb-2"></i>No hay correos.</div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead class="table-light"><tr><th>#</th><th>Destinatario</th><th class="d-none d-md-table-cell">Asunto</th><th>Estado</th><th class="text-end">Intentos</th><th class="d-none d-lg-table-cell">Creado</th><th class="d-none d-lg-table-cell">Último error</th></tr></thead>
          <tbody>
          <?php foreach ($correos as $c): ?>
            <tr>
              <td class="text-muted"><?= (int)$c['id'] ?></td>
              <td class="small text-break"><?= e($c['destinatario']) ?></td>
              <td class="d-none d-md-table-cell small"><?= e($c['asunto']) ?></td>
              <td><?= web_insignia($insignias, $c['estado']) ?><?php if ($c['enviado_en']): ?><div class="small text-muted"><?= e(web_fecha($c['enviado_en'])) ?></div><?php endif; ?></td>
              <td class="text-end"><?= (int)$c['intentos'] ?></td>
              <td class="d-none d-lg-table-cell small text-muted"><?= e(web_fecha($c['creado_en'])) ?></td>
              <td class="d-none d-lg-table-cell small text-danger text-break"><?= e((string)($c['ultimo_error'] ?? '')) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if ($paginas > 1): ?>
      <nav class="mt-3" aria-label="Páginas">
        <ul class="pagination pagination-sm flex-wrap mb-0">
          <?php for ($p = 1; $p <= $paginas; $p++): ?>
            <li class="page-item<?= $p === $pagina ? ' active' : '' ?>"><a class="page-link" href="ver_cola_correos.php?<?= e(http_build_query(array_filter(['estado' => $estado, 'pagina' => $p]))) ?>"><?= $p ?></a></li>
          <?php endfor; ?>
        </ul>
      </nav>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
<?php pie_panel();
