<?php
require_once __DIR__ . '/../src/usuarios.php';
require_once __DIR__ . '/../src/vista.php';

$mensaje = null;
$ok = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$ok, $mensaje] = registrarUsuario(entrada($_POST, 'correo'), entrada($_POST, 'password'));
}

cabecera('Crear cuenta');
if ($mensaje) {
    echo '<div class="alert alert-' . ($ok ? 'success' : 'danger') . '">' . e($mensaje) . '</div>';
}
?>
<div class="card"><div class="card-body p-4">
<form method="post" novalidate>
  <div class="mb-3">
    <label class="form-label" for="correo">Correo</label>
    <input type="email" id="correo" name="correo" class="form-control" value="<?= e(entrada($_POST, 'correo')) ?>">
  </div>
  <div class="mb-3">
    <label class="form-label" for="password">Contraseña</label>
    <input type="password" id="password" name="password" class="form-control">
    <div class="form-text">Mínimo 8 caracteres, con letras y números.</div>
  </div>
  <button class="btn btn-primary w-100">Registrarme</button>
</form>
</div></div>
<p class="text-center small mt-3 mb-0">¿Ya tienes cuenta? <a href="entrar.php">Inicia sesión</a></p>
<?php pie();