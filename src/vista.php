<?php
function cabecera(string $titulo): void { ?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titulo) ?> - Gestor de tareas</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5" style="max-width: 480px;">
<h1 class="h4 mb-4"><?= e($titulo) ?></h1>
<?php }

function pie(): void { ?>
</div>
</body>
</html>
<?php }

/**
 * Diseño del panel (Asignación 4): barra de navegación con el menú según los permisos del usuario.
 * $activo: clave del enlace marcado. Toda salida pasa por e() (htmlspecialchars).
 */
function cabecera_panel(string $titulo, array $usuario, string $activo = ''): void {
    $enlaces = [['inicio', 'panel.php', 'bi-house-door', 'Inicio', 'sesion.consultar']];
    if (perm_permite($usuario, 'auditoria.consultar')) {
        $enlaces[] = ['auditoria', 'historial_auditoria.php', 'bi-journal-text', 'Historial de auditoría', 'auditoria.consultar'];
    }
    ?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titulo) ?> - Gestor de tareas</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
  body { background: #f4f6f9; }
  .navbar-brand { font-weight: 600; letter-spacing: .2px; }
  .tarjeta { border: 0; border-radius: .75rem; box-shadow: 0 1px 3px rgba(16,24,40,.08); }
  .tabla-auditoria td, .tabla-auditoria th { vertical-align: middle; }
  .estado-vacio { padding: 3rem 1rem; color: #6c757d; }
  pre.valor { white-space: pre-wrap; word-break: break-word; margin: 0; font-size: .85rem; }
</style>
</head>
<body>
<nav class="navbar navbar-expand-md navbar-dark bg-dark shadow-sm">
  <div class="container-xl">
    <a class="navbar-brand" href="panel.php"><i class="bi bi-kanban me-2"></i>Gestor de tareas</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menu" aria-controls="menu" aria-expanded="false" aria-label="Abrir menú">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="menu">
      <ul class="navbar-nav me-auto">
        <?php foreach ($enlaces as [$clave, $url, $icono, $texto]): ?>
        <li class="nav-item">
          <a class="nav-link<?= $clave === $activo ? ' active' : '' ?>" href="<?= e($url) ?>"<?= $clave === $activo ? ' aria-current="page"' : '' ?>>
            <i class="bi <?= e($icono) ?> me-1"></i><?= e($texto) ?>
          </a>
        </li>
        <?php endforeach; ?>
      </ul>
      <div class="d-flex align-items-center gap-3">
        <span class="navbar-text small">
          <i class="bi bi-person-circle me-1"></i><?= e($usuario['correo']) ?>
          <span class="badge <?= $usuario['rol'] === 'administrador' ? 'text-bg-warning' : 'text-bg-secondary' ?> ms-1"><?= e($usuario['rol'] === 'administrador' ? 'Administrador' : 'Estándar') ?></span>
        </span>
        <form method="post" action="salir.php" class="m-0">
          <button class="btn btn-outline-light btn-sm"><i class="bi bi-box-arrow-right me-1"></i>Salir</button>
        </form>
      </div>
    </div>
  </div>
</nav>
<main class="container-xl py-4">
<h1 class="h4 mb-4"><?= e($titulo) ?></h1>
<?php }

function pie_panel(): void { ?>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php }
