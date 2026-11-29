<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/permisos.php';
require_once __DIR__ . '/../src/recuperacion.php';
require_once __DIR__ . '/../src/vista.php';

// Pantalla «Mi cuenta»: datos de la sesión y cambio de la propia contraseña.
$u = web_exigir('sesion.consultar');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!web_post_valido()) {
        web_redirigir('mi_cuenta.php', 'danger', 'El formulario venció. Vuelve a intentarlo.');
    }
    if (!perm_permite($u, 'sesion.cambiar_password')) {
        web_redirigir('mi_cuenta.php', 'danger', 'Acción no permitida.');
    }
    $nueva = entrada($_POST, 'nueva');
    if ($nueva !== entrada($_POST, 'confirmar')) {
        web_redirigir('mi_cuenta.php', 'danger', 'La contraseña nueva y su confirmación no coinciden.');
    }
    try {
        [$codigo, $datos] = rec_cambiar_propia((int)$u['id'], entrada($_POST, 'actual'), $nueva);
        if ($codigo === 200) {
            // El servicio cierra todas las sesiones del usuario: se vuelve a entrar con la contraseña nueva.
            web_redirigir('entrar.php', 'success', (string)$datos['mensaje']);
        }
        web_resultado('mi_cuenta.php', $codigo, $datos);
    } catch (Throwable $e) {
        error_log($e->getMessage());
        web_redirigir('mi_cuenta.php', 'danger', 'No se pudo cambiar la contraseña. Intenta de nuevo.');
    }
}

cabecera_panel('Mi cuenta', $u, 'cuenta');
?>
<div class="row g-4">
  <div class="col-12 col-lg-5">
    <div class="card tarjeta">
      <div class="card-body">
        <h2 class="h6 mb-3"><i class="bi bi-person-circle me-1"></i>Datos</h2>
        <dl class="row mb-0">
          <dt class="col-4">Correo</dt><dd class="col-8 text-break"><?= e($u['correo']) ?></dd>
          <dt class="col-4">Rol</dt><dd class="col-8"><?= $u['rol'] === 'administrador' ? '<span class="badge text-bg-warning">Administrador</span>' : '<span class="badge text-bg-secondary">Estándar</span>' ?></dd>
          <dt class="col-4">Estado</dt><dd class="col-8"><span class="badge text-bg-success">Activo</span></dd>
        </dl>
        <hr>
        <a href="mis_notificaciones.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-sliders me-1"></i>Preferencias de notificación</a>
      </div>
    </div>
  </div>
  <div class="col-12 col-lg-7">
    <div class="card tarjeta">
      <div class="card-body">
        <h2 class="h6 mb-3"><i class="bi bi-shield-lock me-1"></i>Cambiar contraseña</h2>
        <form method="post">
          <?= web_csrf_campo() ?>
          <div class="mb-3">
            <label class="form-label" for="actual">Contraseña actual</label>
            <input type="password" id="actual" name="actual" class="form-control" required autocomplete="current-password">
          </div>
          <div class="row g-3 mb-3">
            <div class="col-12 col-md-6">
              <label class="form-label" for="nueva">Contraseña nueva</label>
              <input type="password" id="nueva" name="nueva" class="form-control" minlength="8" required autocomplete="new-password">
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label" for="confirmar">Repite la contraseña nueva</label>
              <input type="password" id="confirmar" name="confirmar" class="form-control" minlength="8" required autocomplete="new-password">
            </div>
          </div>
          <div class="form-text mb-3">Mínimo 8 caracteres, con letras y números. Al cambiarla se cierran todas tus sesiones.</div>
          <button class="btn btn-primary">Cambiar contraseña</button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php pie_panel();
