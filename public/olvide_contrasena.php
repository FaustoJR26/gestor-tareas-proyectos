<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/recuperacion.php';
require_once __DIR__ . '/../src/vista.php';

// Recuperación de contraseña por la web (paso 1): pide el correo y deja el código en la cola de correos.
// La respuesta es siempre la misma, exista o no la cuenta (no revela qué correos están registrados).
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $correo = trim(mb_strtolower(entrada($_POST, 'correo')));
    if (!correoValido($correo)) {
        web_redirigir('olvide_contrasena.php', 'danger', 'Escribe un correo válido.');
    }
    try {
        rec_solicitar($correo);
    } catch (Throwable $e) {
        error_log($e->getMessage());
    }
    web_redirigir('nueva_contrasena.php', 'info', REC_MSG_SOLICITUD);
}

cabecera('¿Olvidaste tu contraseña?');
?>
<div class="card shadow-sm border-0">
  <div class="card-body p-4">
    <p class="text-muted">Escribe el correo de tu cuenta. Te enviaremos un código para definir una contraseña nueva.</p>
    <form method="post" novalidate>
      <div class="mb-3">
        <label class="form-label" for="correo">Correo</label>
        <input type="email" id="correo" name="correo" class="form-control" required autofocus>
      </div>
      <button class="btn btn-primary w-100">Enviar código</button>
    </form>
  </div>
</div>
<p class="text-center small mt-3 mb-0"><a href="nueva_contrasena.php">Ya tengo un código</a> · <a href="entrar.php">Volver a entrar</a></p>
<?php pie();
