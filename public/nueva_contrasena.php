<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/recuperacion.php';
require_once __DIR__ . '/../src/vista.php';

// Recuperación de contraseña por la web (paso 2): el código recibido por correo y la contraseña nueva.
// Sirve también para el restablecimiento que inicia un Administrador.
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (entrada($_POST, 'password') !== entrada($_POST, 'confirmar')) {
        $error = 'La contraseña nueva y su confirmación no coinciden.';
    } else {
        try {
            [$codigo, $datos] = rec_restablecer(entrada($_POST, 'codigo'), entrada($_POST, 'password'));
            if ($codigo === 200) {
                web_redirigir('entrar.php', 'success', 'Contraseña actualizada. Ya puedes iniciar sesión.');
            }
            $error = (string)($datos['error'] ?? 'No se pudo restablecer la contraseña.');
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $error = 'No se pudo restablecer la contraseña. Intenta de nuevo.';
        }
    }
}

cabecera('Definir contraseña nueva');
?>
<div class="card shadow-sm border-0">
  <div class="card-body p-4">
    <?php if ($error !== null): ?>
      <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
    <?php endif; ?>
    <form method="post" novalidate>
      <div class="mb-3">
        <label class="form-label" for="codigo">Código recibido por correo</label>
        <input type="text" id="codigo" name="codigo" class="form-control font-monospace" value="<?= e(trim(entrada($_POST, 'codigo'))) ?>" required autocomplete="one-time-code">
      </div>
      <div class="mb-3">
        <label class="form-label" for="password">Contraseña nueva</label>
        <input type="password" id="password" name="password" class="form-control" required autocomplete="new-password">
        <div class="form-text">Mínimo 8 caracteres, con letras y números.</div>
      </div>
      <div class="mb-3">
        <label class="form-label" for="confirmar">Repite la contraseña nueva</label>
        <input type="password" id="confirmar" name="confirmar" class="form-control" required autocomplete="new-password">
      </div>
      <button class="btn btn-primary w-100">Guardar contraseña</button>
    </form>
  </div>
</div>
<p class="text-center small mt-3 mb-0"><a href="olvide_contrasena.php">Pedir otro código</a> · <a href="entrar.php">Volver a entrar</a></p>
<?php pie();
