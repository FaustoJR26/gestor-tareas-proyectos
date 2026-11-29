<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/permisos.php';
require_once __DIR__ . '/../src/vista.php';

// Inicio de sesión para el panel web. Usa el mismo servicio y la misma cookie que login.php.
if (ses_usuario_actual() !== null) {
    header('Location: panel.php');
    exit;
}

$error = null;
$correo = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $correo = entrada($_POST, 'correo');
    try {
        [$codigo, $datos] = ses_iniciar($correo, entrada($_POST, 'password'));
        if ($codigo === 200) {
            header('Location: panel.php');
            exit;
        }
        $error = (string)($datos['error'] ?? 'No se pudo iniciar sesión.');
    } catch (Throwable $e) {
        error_log($e->getMessage());
        $error = 'No se pudo iniciar sesión. Intenta de nuevo.';
    }
}

cabecera('Iniciar sesión');
?>
<div class="card shadow-sm border-0">
  <div class="card-body p-4">
    <?php if ($error !== null): ?>
      <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
    <?php endif; ?>
    <form method="post" novalidate>
      <div class="mb-3">
        <label class="form-label" for="correo">Correo</label>
        <input type="email" id="correo" name="correo" class="form-control" value="<?= e($correo) ?>" required autofocus>
      </div>
      <div class="mb-3">
        <label class="form-label" for="password">Contraseña</label>
        <input type="password" id="password" name="password" class="form-control" required>
      </div>
      <button class="btn btn-primary w-100">Entrar</button>
    </form>
  </div>
</div>
<p class="text-center small mt-3 mb-0"><a href="registro.php">Crear cuenta</a> · <a href="olvide_contrasena.php">¿Olvidaste tu contraseña?</a> · <a href="reenviar.php">Reenviar activación</a></p>
<?php pie();
