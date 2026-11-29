<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/sesion.php';
require_once __DIR__ . '/../src/vista.php';

// Raíz: con sesión, al panel (como antes); sin sesión, la página de inicio pública de la marca.
try {
    if (ses_usuario_actual() !== null) {
        header('Location: panel.php');
        exit;
    }
} catch (Throwable $e) {
    error_log($e->getMessage());   // si la base no responde, se muestra igual la página pública
}

$caracteristicas = [
    ['bi-kanban', 'Proyectos y tareas', 'Cada tarea avanza por un flujo claro: pendiente, en progreso, en revisión y completada, con costo y conversión de moneda.'],
    ['bi-people', 'Roles y permisos', 'Administradores y usuarios estándar. Los permisos especiales se piden y se aprueban dentro de la aplicación.'],
    ['bi-bell', 'Notificaciones', 'Avisos en la aplicación y por correo cuando algo te necesita. Tú decides si quieres recibir el correo.'],
    ['bi-bar-chart-line', 'Reportes', 'Avance por usuario y solicitudes por mes, calculados en la base de datos y filtrados por fechas.'],
    ['bi-journal-check', 'Historial de auditoría', 'Quién cambió qué y cuándo, con el valor anterior y el nuevo. Un registro que no se puede editar ni borrar.'],
    ['bi-shield-lock', 'Seguridad', 'Sesiones con token, bloqueo por intentos fallidos, recuperación con código y ninguna contraseña en el historial.'],
];
$columnas = [
    ['Pendiente', 3, 'var(--trz-plata-oscura)'],
    ['En progreso', 2, 'var(--trz-acento-claro)'],
    ['En revisión', 1, 'var(--trz-alerta)'],
    ['Completada', 2, 'var(--trz-exito)'],
];

web_head(MARCA_DESCRIPCION, 'trz-landing');
?>
<a class="visually-hidden-focusable position-absolute top-0 start-0 m-2 btn btn-light" href="#contenido">Saltar al contenido</a>
<header class="sticky-top">
  <nav class="navbar navbar-expand-lg navbar-dark py-3" aria-label="Principal">
    <div class="container">
      <?= web_logo('oscuro', 'index.php') ?>
      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menuLanding" aria-controls="menuLanding" aria-expanded="false" aria-label="Abrir menú">
        <span class="navbar-toggler-icon"></span>
      </button>
      <div class="collapse navbar-collapse" id="menuLanding">
        <ul class="navbar-nav mx-auto">
          <li class="nav-item"><a class="nav-link" href="#caracteristicas">Características</a></li>
          <li class="nav-item"><a class="nav-link" href="#como-funciona">Cómo funciona</a></li>
          <li class="nav-item"><a class="nav-link" href="#beneficios">Beneficios</a></li>
        </ul>
        <div class="d-flex gap-2 mt-3 mt-lg-0">
          <a href="entrar.php" class="btn btn-outline-light">Iniciar sesión</a>
          <a href="registro.php" class="btn btn-plata">Registrarse</a>
        </div>
      </div>
    </div>
  </nav>
</header>

<main id="contenido">
  <section class="trz-hero py-5">
    <div class="container py-lg-5">
      <div class="row align-items-center g-5">
        <div class="col-12 col-lg-6">
          <span class="trz-etiqueta trz-aparecer"><?= e(MARCA_DESCRIPCION) ?></span>
          <h1 class="display-4 mt-3 mb-3 trz-aparecer d1">Tus proyectos, <span>trazo a trazo.</span></h1>
          <p class="lead mb-4 trz-aparecer d2"><?= e(MARCA_ESLOGAN) ?> Organiza el trabajo del equipo, aprueba permisos y revisa quién hizo cada cambio, todo en un mismo lugar.</p>
          <div class="d-flex flex-wrap gap-2 trz-aparecer d3">
            <a href="registro.php" class="btn btn-plata btn-lg px-4">Crear mi cuenta</a>
            <a href="entrar.php" class="btn btn-outline-light btn-lg px-4"><i class="bi bi-box-arrow-in-right me-1"></i>Iniciar sesión</a>
          </div>
        </div>
        <div class="col-12 col-lg-6 trz-aparecer d2">
          <div class="trz-mockup" role="img" aria-label="Vista previa del tablero de tareas con cuatro columnas: pendiente, en progreso, en revisión y completada">
            <div class="trz-mockup__barra" aria-hidden="true">
              <i></i><i></i><i></i>
              <span class="ms-2 small" style="color: var(--trz-plata)">Tablero · Proyecto final</span>
            </div>
            <div class="trz-mockup__columnas" aria-hidden="true">
              <?php foreach ($columnas as $i => [$nombre, $fichas, $color]): ?>
              <div class="trz-mockup__col">
                <h6><span><?= e($nombre) ?></span><span><?= $fichas ?></span></h6>
                <?php for ($f = 0; $f < $fichas; $f++): ?>
                <div class="trz-ficha<?= $i === 2 && $f === 0 ? ' activa' : '' ?>">
                  <b></b><b class="corta"></b>
                  <em style="background: <?= e($color) ?>"></em>
                </div>
                <?php endfor; ?>
              </div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <section id="caracteristicas" class="py-5">
    <div class="container py-lg-4">
      <div class="text-center mb-5">
        <p class="trz-sobretitulo mb-2">Características</p>
        <h2 class="trz-seccion-titulo">Todo lo que tu proyecto necesita</h2>
      </div>
      <div class="row g-4">
        <?php foreach ($caracteristicas as [$icono, $titulo, $texto]): ?>
        <div class="col-12 col-md-6 col-lg-4">
          <article class="trz-caracteristica">
            <div class="icono"><i class="bi <?= e($icono) ?>" aria-hidden="true"></i></div>
            <h3 class="h5"><?= e($titulo) ?></h3>
            <p class="text-body-secondary mb-0"><?= e($texto) ?></p>
          </article>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <section id="como-funciona" class="py-5 bg-white">
    <div class="container py-lg-4">
      <div class="row g-5 align-items-center">
        <div class="col-12 col-lg-5">
          <p class="trz-sobretitulo mb-2">Cómo funciona</p>
          <h2 class="trz-seccion-titulo mb-3">De la idea a «completada» en tres pasos</h2>
          <p class="text-body-secondary mb-0">Sin configuraciones complicadas: entras, creas y avanzas. El historial se escribe solo.</p>
        </div>
        <div class="col-12 col-lg-7">
          <ol class="list-unstyled trz-pasos mb-0">
            <li class="trz-paso mb-4">
              <h3 class="h5 mb-1">Crea tu cuenta</h3>
              <p class="text-body-secondary mb-0">Regístrate y activa la cuenta con el enlace que llega a tu correo. Un Administrador también puede crearla por ti.</p>
            </li>
            <li class="trz-paso mb-4">
              <h3 class="h5 mb-1">Organiza tus tareas</h3>
              <p class="text-body-secondary mb-0">Crea tareas, súbeles documentos, asígnales un costo y muévelas por el flujo hasta enviarlas a revisión.</p>
            </li>
            <li class="trz-paso">
              <h3 class="h5 mb-1">Revisa y mide</h3>
              <p class="text-body-secondary mb-0">El Administrador aprueba, consulta los reportes y ve en el historial cada cambio con su firma.</p>
            </li>
          </ol>
        </div>
      </div>
    </div>
  </section>

  <section id="beneficios" class="py-5">
    <div class="container py-lg-4">
      <div class="row g-4 text-center">
        <div class="col-6 col-lg-3"><div class="trz-cifra-grande">4</div><p class="text-body-secondary mb-0">estados claros por tarea</p></div>
        <div class="col-6 col-lg-3"><div class="trz-cifra-grande">2</div><p class="text-body-secondary mb-0">canales de aviso: aplicación y correo</p></div>
        <div class="col-6 col-lg-3"><div class="trz-cifra-grande">100%</div><p class="text-body-secondary mb-0">de los cambios sensibles en el historial</p></div>
        <div class="col-6 col-lg-3"><div class="trz-cifra-grande">0</div><p class="text-body-secondary mb-0">contraseñas guardadas en el historial</p></div>
      </div>

      <div class="trz-cta p-4 p-lg-5 mt-5 text-center">
        <h2 class="trz-seccion-titulo mb-2">Empieza a trazar tu proyecto hoy</h2>
        <p class="mb-4" style="color: var(--trz-plata)">Crea tu cuenta en un minuto y lleva tus tareas con orden desde el primer día.</p>
        <div class="d-flex flex-wrap justify-content-center gap-2">
          <a href="registro.php" class="btn btn-plata btn-lg px-4">Registrarse</a>
          <a href="entrar.php" class="btn btn-outline-light btn-lg px-4">Ya tengo cuenta</a>
        </div>
      </div>
    </div>
  </section>
</main>

<footer class="trz-pie trz-pie--oscuro py-5">
  <div class="container">
    <div class="row g-4 align-items-center">
      <div class="col-12 col-md-4">
        <?= web_logo('oscuro', 'index.php') ?>
        <p class="small mt-2 mb-0"><?= e(MARCA_ESLOGAN) ?></p>
      </div>
      <div class="col-12 col-md-4">
        <ul class="list-inline mb-0 small">
          <li class="list-inline-item"><a href="#caracteristicas">Características</a></li>
          <li class="list-inline-item"><a href="#como-funciona">Cómo funciona</a></li>
          <li class="list-inline-item"><a href="entrar.php">Iniciar sesión</a></li>
          <li class="list-inline-item"><a href="registro.php">Registrarse</a></li>
        </ul>
      </div>
      <div class="col-12 col-md-4 text-md-end small">
        <div class="mb-2"><?= web_firma('oscuro') ?></div>
        <span>© <?= date('Y') ?> <?= e(MARCA_NOMBRE) ?></span>
      </div>
    </div>
  </div>
</footer>
<?= web_marca_agua() ?>
<?php web_cierre();
