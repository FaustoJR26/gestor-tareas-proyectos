<?php
/**
 * Capa web (HTML con Bootstrap 5). Las pantallas llaman a los mismos servicios que los endpoints JSON;
 * aquí solo vive lo común: diseño, menú según permisos, avisos, protección CSRF y formatos.
 * Toda salida de datos pasa por e() (htmlspecialchars).
 */

/* ---------- Marca (docs/marca.md) ---------- */

const MARCA_NOMBRE = 'Trazo';
const MARCA_DESCRIPCION = 'Gestor de tareas por proyecto';
const MARCA_ESLOGAN = 'Cada tarea en su lugar. Cada cambio, con firma.';
const MARCA_PROPIEDAD = 'Propiedad de Silverpro · Programación III · ITLA';

/** Documento HTML hasta <body>: fuentes, Bootstrap, iconos, brand.css y favicon. Un solo lugar para todas las páginas. */
function web_head(string $titulo, string $claseBody = ''): void { ?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titulo) ?> · <?= e(MARCA_NOMBRE) ?></title>
<meta name="description" content="<?= e(MARCA_NOMBRE . ': ' . MARCA_DESCRIPCION . '. ' . MARCA_ESLOGAN) ?>">
<meta name="theme-color" content="#0E0E10">
<link rel="icon" href="favicon.svg" type="image/svg+xml">
<link rel="icon" href="favicon-32.png" sizes="32x32" type="image/png">
<link rel="apple-touch-icon" href="apple-touch-icon.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Manrope:wght@600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="assets/css/brand.css" rel="stylesheet">
</head>
<body<?= $claseBody !== '' ? ' class="' . e($claseBody) . '"' : '' ?>>
<?php }

/** Cierre del documento con el JavaScript de Bootstrap. */
function web_cierre(): void { ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php }

/** Logo de Trazo en línea (isotipo + nombre). $variante: 'claro' (para fondo claro) u 'oscuro' (para fondo oscuro). */
function web_logo(string $variante = 'claro', string $href = 'index.php'): string
{
    [$marco, $trazo] = $variante === 'oscuro' ? ['#C9CCD3', '#7FA6D1'] : ['#1C1C21', '#3A6EA5'];
    return '<a href="' . e($href) . '" class="trz-logo trz-logo--' . ($variante === 'oscuro' ? 'oscuro' : 'claro') . '" aria-label="' . e(MARCA_NOMBRE) . ', inicio">'
        . '<svg viewBox="0 0 64 64" aria-hidden="true" focusable="false">'
        . '<rect x="6" y="6" width="52" height="52" rx="14" fill="none" stroke="' . $marco . '" stroke-width="3"/>'
        . '<path d="M18 33.5 L27.5 43 L50 16" fill="none" stroke="' . $trazo . '" stroke-width="5.5" stroke-linecap="round" stroke-linejoin="round"/>'
        . '<path d="M50 16 L58.5 6.5" fill="none" stroke="' . $trazo . '" stroke-width="2" stroke-linecap="round" opacity=".55"/>'
        . '</svg><span class="trz-nombre">trazo</span></a>';
}

/** Marca de agua de Silverpro (decorativa: alt vacío, sin clics). Se controla con .watermark-silverpro en brand.css. */
function web_marca_agua(): string
{
    return '<img src="assets/img/brand/silverpro-oscuro.png" alt="" aria-hidden="true" class="watermark-silverpro">';
}

/** Firma del pie: logo de Silverpro pequeño y el texto de propiedad. $fondo: 'claro' u 'oscuro'. */
function web_firma(string $fondo = 'claro'): string
{
    $logo = $fondo === 'oscuro' ? 'silverpro-blanco.png' : 'silverpro-oscuro.png';
    return '<span class="trz-firma"><img src="assets/img/brand/' . $logo . '" alt="Silverpro">'
        . '<span>' . e(MARCA_PROPIEDAD) . '</span></span>';
}

/* ---------- Pantallas de acceso (entrar, registro, activación, recuperación) ---------- */

function cabecera(string $titulo): void {
    web_tomar_aviso();
    web_head($titulo, 'trz-acceso');
    ?>
<div class="container py-5" style="max-width: 460px;">
<p class="text-center mb-4"><?= web_logo('claro') ?></p>
<h1 class="h4 mb-4 text-center"><?= e($titulo) ?></h1>
<?php web_mostrar_avisos(); }

function pie(): void { ?>
<footer class="trz-pie text-center mt-5"><?= web_firma('claro') ?></footer>
</div>
<?= web_marca_agua() ?>
<?php web_cierre(); }

/* ---------- Sesión y permisos en las pantallas ---------- */

/** Usuario con sesión o redirección a la entrada. */
function web_usuario(): array
{
    $u = ses_usuario_actual();
    if ($u === null) {
        header('Location: entrar.php');
        exit;
    }
    return $u;
}

/**
 * Exige sesión y el permiso de la operación (PERM_OPERACIONES, el único lugar donde se declara el rol).
 * Sin permiso responde 403 con una página propia. Devuelve el usuario.
 */
function web_exigir(string $operacion): array
{
    $u = web_usuario();
    if (!perm_permite($u, $operacion)) {
        http_response_code(403);
        cabecera_panel('Sin permiso', $u);
        echo '<div class="alert alert-danger"><i class="bi bi-shield-lock me-2"></i>No tienes permiso para ver esta pantalla.</div>';
        pie_panel();
        exit;
    }
    return $u;
}

/* ---------- Protección CSRF ---------- */

/** Token ligado a la sesión: no se guarda en ningún lado y cambia en cada inicio de sesión. */
function web_csrf_token(): string
{
    return hash_hmac('sha256', 'formulario-web', (string)($_COOKIE['sesion'] ?? ''));
}

function web_csrf_campo(): string
{
    return '<input type="hidden" name="csrf" value="' . e(web_csrf_token()) . '">';
}

/** Para cada POST de una pantalla con sesión: si el token no coincide, no se hace nada. */
function web_post_valido(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST'
        && hash_equals(web_csrf_token(), entrada($_POST, 'csrf'));
}

/* ---------- Avisos después de una acción (patrón POST → redirección → GET) ---------- */

function web_redirigir(string $url, string $tipo = '', string $texto = ''): never
{
    if ($texto !== '') {
        setcookie('aviso', json_encode([$tipo, $texto], JSON_UNESCAPED_UNICODE),
            ['expires' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    }
    header('Location: ' . $url);
    exit;
}

/** Resultado de un servicio [código, datos] → aviso de éxito o de error y redirección. */
function web_resultado(string $url, int $codigo, array $datos): never
{
    $ok = $codigo >= 200 && $codigo < 300;
    web_redirigir($url, $ok ? 'success' : 'danger',
        (string)($datos[$ok ? 'mensaje' : 'error'] ?? ($ok ? 'Listo.' : 'No se pudo completar la acción.')));
}

/** Lee el aviso pendiente y borra la cookie. Se llama antes de enviar HTML (la cookie va en las cabeceras). */
function web_tomar_aviso(): ?array
{
    static $aviso = false;
    if ($aviso === false) {
        $aviso = null;
        $crudo = $_COOKIE['aviso'] ?? '';
        if (is_string($crudo) && $crudo !== '') {
            if (!headers_sent()) {
                setcookie('aviso', '', ['expires' => time() - 3600, 'path' => '/']);
            }
            $aviso = json_decode($crudo, true);
        }
    }
    return is_array($aviso) ? $aviso : null;
}

function web_mostrar_avisos(): void
{
    $aviso = web_tomar_aviso();
    if (!is_array($aviso) || count($aviso) !== 2) {
        return;
    }
    [$tipo, $texto] = $aviso;
    $tipo = in_array($tipo, ['success', 'danger', 'warning', 'info'], true) ? $tipo : 'info';
    $icono = ['success' => 'bi-check-circle', 'danger' => 'bi-exclamation-triangle',
              'warning' => 'bi-exclamation-circle', 'info' => 'bi-info-circle'][$tipo];
    echo '<div class="alert alert-' . $tipo . ' alert-dismissible fade show" role="alert">'
       . '<i class="bi ' . $icono . ' me-2"></i>' . e((string)$texto)
       . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button></div>';
}

/* ---------- Formatos ---------- */

function web_fecha(?string $fecha): string
{
    if ($fecha === null || $fecha === '') {
        return '—';
    }
    $d = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $fecha);
    return $d ? $d->format('d/m/Y H:i') : $fecha;
}

function web_bytes(int $n): string
{
    return $n < 1024 ? "$n B" : ($n < 1048576 ? round($n / 1024, 1) . ' KB' : round($n / 1048576, 1) . ' MB');
}

const WEB_ESTADOS_TAREA = [
    'pendiente'   => ['Pendiente', 'text-bg-secondary'],
    'en_progreso' => ['En progreso', 'text-bg-primary'],
    'en_revision' => ['En revisión', 'text-bg-warning'],
    'completada'  => ['Completada', 'text-bg-success'],
];

const WEB_ESTADOS_SOLICITUD = [
    'pendiente' => ['Pendiente', 'text-bg-warning'],
    'aprobada'  => ['Aprobada', 'text-bg-info'],
    'aplicada'  => ['Aprobada', 'text-bg-success'],
    'rechazada' => ['Rechazada', 'text-bg-danger'],
];

/** Insignia de un estado según una tabla [estado => [texto, clase]]. */
function web_insignia(array $tabla, string $estado): string
{
    [$texto, $clase] = $tabla[$estado] ?? [$estado, 'text-bg-light border'];
    return '<span class="badge ' . e($clase) . '">' . e($texto) . '</span>';
}

/* ---------- Diseño del panel ---------- */

/**
 * Barra de navegación con el menú según los permisos del usuario.
 * $activo: clave del enlace marcado.
 */
function cabecera_panel(string $titulo, array $usuario, string $activo = ''): void {
    $enlaces = [
        ['inicio', 'panel.php', 'bi-house-door', 'Inicio', 'sesion.consultar'],
        ['tareas', 'gestion_tareas.php', 'bi-check2-square', 'Tareas', 'tareas.listar'],
        ['solicitudes', 'gestion_solicitudes.php', 'bi-key', 'Solicitudes', 'solicitudes.listar'],
        ['documentos', 'gestion_documentos.php', 'bi-folder2-open', 'Documentos', 'documentos.listar'],
        ['notificaciones', 'mis_notificaciones.php', 'bi-bell', 'Notificaciones', 'notificaciones.listar'],
        ['reportes', 'ver_reportes.php', 'bi-bar-chart', 'Reportes', 'reportes.tareas'],
    ];
    $admin = [
        ['usuarios', 'gestion_usuarios.php', 'bi-people', 'Usuarios', 'usuarios.listar'],
        ['cola', 'ver_cola_correos.php', 'bi-envelope', 'Cola de correos', 'cola.consultar'],
        ['auditoria', 'historial_auditoria.php', 'bi-journal-text', 'Historial de auditoría', 'auditoria.consultar'],
    ];
    $enlaces = array_values(array_filter($enlaces, static fn(array $l): bool => perm_permite($usuario, $l[4])));
    $admin = array_values(array_filter($admin, static fn(array $l): bool => perm_permite($usuario, $l[4])));
    web_tomar_aviso();
    $adminActivo = in_array($activo, array_column($admin, 0), true);

    $sinLeer = 0;
    try {
        $st = db()->prepare('SELECT COUNT(*) FROM notificaciones WHERE usuario_id = ? AND leida = 0');
        $st->execute([(int)$usuario['id']]);
        $sinLeer = (int)$st->fetchColumn();
    } catch (Throwable $e) {
        error_log($e->getMessage());
    }
    web_head($titulo);
    ?>
<nav class="navbar navbar-expand-xl navbar-dark trz-navbar shadow-sm">
  <div class="container-xl">
    <span class="navbar-brand py-0"><?= web_logo('oscuro', 'panel.php') ?></span>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menu" aria-controls="menu" aria-expanded="false" aria-label="Abrir menú">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="menu">
      <ul class="navbar-nav me-auto">
        <?php foreach ($enlaces as [$clave, $url, $icono, $texto]): ?>
        <li class="nav-item">
          <a class="nav-link<?= $clave === $activo ? ' active' : '' ?>" href="<?= e($url) ?>"<?= $clave === $activo ? ' aria-current="page"' : '' ?>>
            <i class="bi <?= e($icono) ?> me-1"></i><?= e($texto) ?>
            <?php if ($clave === 'notificaciones' && $sinLeer > 0): ?><span class="badge rounded-pill text-bg-danger ms-1"><?= $sinLeer ?></span><?php endif; ?>
          </a>
        </li>
        <?php endforeach; ?>
        <?php if ($admin): ?>
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle<?= $adminActivo ? ' active' : '' ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="bi bi-shield-lock me-1"></i>Administración
          </a>
          <ul class="dropdown-menu">
            <?php foreach ($admin as [$clave, $url, $icono, $texto]): ?>
            <li><a class="dropdown-item<?= $clave === $activo ? ' active' : '' ?>" href="<?= e($url) ?>"><i class="bi <?= e($icono) ?> me-2"></i><?= e($texto) ?></a></li>
            <?php endforeach; ?>
          </ul>
        </li>
        <?php endif; ?>
      </ul>
      <ul class="navbar-nav">
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle<?= $activo === 'cuenta' ? ' active' : '' ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="bi bi-person-circle me-1"></i><span class="trz-usuario" title="<?= e($usuario['correo']) ?>"><?= e($usuario['correo']) ?></span>
            <span class="badge <?= $usuario['rol'] === 'administrador' ? 'text-bg-warning' : 'text-bg-secondary' ?> ms-1"><?= e($usuario['rol'] === 'administrador' ? 'Administrador' : 'Estándar') ?></span>
          </a>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="mi_cuenta.php"><i class="bi bi-gear me-2"></i>Mi cuenta</a></li>
            <li><hr class="dropdown-divider"></li>
            <li>
              <form method="post" action="salir.php" class="m-0">
                <button class="dropdown-item"><i class="bi bi-box-arrow-right me-2"></i>Salir</button>
              </form>
            </li>
          </ul>
        </li>
      </ul>
    </div>
  </div>
</nav>
<main class="container-xl py-4 trz-contenido">
<h1 class="h4 mb-4"><?= e($titulo) ?></h1>
<?php web_mostrar_avisos(); }

function pie_panel(): void { ?>
</main>
<footer class="trz-pie container-xl py-4 border-top d-flex flex-wrap justify-content-between align-items-center gap-2">
  <span><?= e(MARCA_NOMBRE) ?> · <?= e(MARCA_DESCRIPCION) ?> · <?= date('Y') ?></span>
  <?= web_firma('claro') ?>
</footer>
<?= web_marca_agua() ?>
<?php web_cierre(); }
