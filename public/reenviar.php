<?php
require_once __DIR__ . '/../src/usuarios.php';
require_once __DIR__ . '/../src/vista.php';

$enviado = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    reenviarActivacion(entrada($_POST, 'correo'));
    $enviado = true;
}

cabecera('Reenviar enlace de activación');
if ($enviado) {
    echo '<div class="alert alert-info">Si el correo corresponde a una cuenta pendiente, recibirás un nuevo enlace.</div>';
}
?>
<div class="card"><div class="card-body p-4">
<form method="post" novalidate>
  <div class="mb-3">
    <label class="form-label" for="correo">Correo</label>
    <input type="email" id="correo" name="correo" class="form-control">
  </div>
  <button class="btn btn-primary w-100">Reenviar enlace</button>
</form>
</div></div>
<p class="text-center small mt-3 mb-0"><a href="entrar.php">Volver a entrar</a></p>
<?php pie();