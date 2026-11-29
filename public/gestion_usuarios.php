<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/permisos.php';
require_once __DIR__ . '/../src/admin.php';
require_once __DIR__ . '/../src/recuperacion.php';
require_once __DIR__ . '/../src/vista.php';

// Pantalla «Usuarios» (solo Administrador): crear cuentas con rol, cambiar rol, activar, desactivar,
// reactivar y forzar el restablecimiento de contraseña. Cada cambio queda en el historial de auditoría.
$u = web_exigir('usuarios.listar');
$yo = (int)$u['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!web_post_valido()) {
        web_redirigir('gestion_usuarios.php', 'danger', 'El formulario venció. Vuelve a intentarlo.');
    }
    $accion = entrada($_POST, 'accion');
    $operacion = [
        'crear' => 'usuarios.crear', 'rol' => 'usuarios.cambiar_rol', 'activar' => 'usuarios.activar',
        'desactivar' => 'usuarios.desactivar', 'reactivar' => 'usuarios.reactivar', 'reset' => 'usuarios.forzar_reset',
    ][$accion] ?? null;
    if ($operacion === null || !perm_permite($u, $operacion)) {
        web_redirigir('gestion_usuarios.php', 'danger', 'Acción no permitida.');
    }
    try {
        if ($accion === 'crear') {
            [$codigo, $datos] = adm_crear_usuario($yo, entrada($_POST, 'correo'), entrada($_POST, 'password'), entrada($_POST, 'rol'));
            if ($codigo === 201) {
                $datos['mensaje'] = 'Usuario ' . trim(mb_strtolower(entrada($_POST, 'correo'))) . ' creado como '
                    . (entrada($_POST, 'rol') === 'administrador' ? 'Administrador' : 'Estándar') . '. Ya puede iniciar sesión.';
            }
            web_resultado('gestion_usuarios.php', $codigo, $datos);
        }
        $id = entrada($_POST, 'id');
        if (!ctype_digit($id)) {
            web_redirigir('gestion_usuarios.php', 'danger', 'Indica el usuario.');
        }
        [$codigo, $datos] = match ($accion) {
            'rol' => adm_cambiar_rol($yo, (int)$id, entrada($_POST, 'rol')),
            'activar' => adm_activar_pendiente($yo, (int)$id),
            'reset' => rec_forzar($yo, (int)$id),
            default => adm_cambiar_estado($yo, (int)$id, $accion),
        };
        web_resultado('gestion_usuarios.php', $codigo, $datos);
    } catch (Throwable $e) {
        error_log($e->getMessage());
        web_redirigir('gestion_usuarios.php', 'danger', 'No se pudo completar la acción. Intenta de nuevo.');
    }
}

$error = null;
$usuarios = [];
try {
    $usuarios = adm_listar();
} catch (Throwable $e) {
    error_log($e->getMessage());
    $error = 'No se pudieron cargar los usuarios.';
}
$buscar = trim(entrada($_GET, 'buscar'));
$visibles = array_values(array_filter($usuarios,
    static fn(array $x): bool => $buscar === '' || str_contains($x['correo'], mb_strtolower($buscar))));
$estados = ['activo' => ['Activo', 'text-bg-success'], 'pendiente' => ['Pendiente', 'text-bg-warning'],
            'desactivado' => ['Desactivado', 'text-bg-secondary']];
$roles = ['administrador' => ['Administrador', 'text-bg-warning'], 'estandar' => ['Estándar', 'text-bg-light border']];

cabecera_panel('Usuarios', $u, 'usuarios');
?>
<div class="row g-4">
  <div class="col-12 col-lg-4">
    <div class="card tarjeta">
      <div class="card-body">
        <h2 class="h6 mb-3"><i class="bi bi-person-plus me-1"></i>Nuevo usuario</h2>
        <form method="post">
          <?= web_csrf_campo() ?>
          <input type="hidden" name="accion" value="crear">
          <div class="mb-3">
            <label class="form-label" for="correo">Correo</label>
            <input type="email" id="correo" name="correo" class="form-control" required>
          </div>
          <div class="mb-3">
            <label class="form-label" for="password">Contraseña inicial</label>
            <input type="password" id="password" name="password" class="form-control" minlength="8" required autocomplete="new-password">
            <div class="form-text">Mínimo 8 caracteres, con letras y números.</div>
          </div>
          <div class="mb-3">
            <label class="form-label d-block">Rol</label>
            <div class="form-check form-check-inline">
              <input class="form-check-input" type="radio" name="rol" id="rolEstandar" value="estandar" checked>
              <label class="form-check-label" for="rolEstandar">Estándar</label>
            </div>
            <div class="form-check form-check-inline">
              <input class="form-check-input" type="radio" name="rol" id="rolAdmin" value="administrador">
              <label class="form-check-label" for="rolAdmin">Administrador</label>
            </div>
          </div>
          <button class="btn btn-primary w-100"><i class="bi bi-check2 me-1"></i>Crear usuario</button>
          <p class="small text-muted mt-2 mb-0">La cuenta queda activa de inmediato, sin enlace de activación.</p>
        </form>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-8">
    <div class="card tarjeta">
      <div class="card-body">
        <form method="get" class="d-flex gap-2 mb-3">
          <input type="search" name="buscar" class="form-control" placeholder="Buscar por correo" value="<?= e($buscar) ?>">
          <button class="btn btn-outline-dark"><i class="bi bi-search"></i></button>
        </form>
        <?php if ($error !== null): ?>
          <div class="alert alert-danger"><?= e($error) ?></div>
        <?php elseif (!$visibles): ?>
          <div class="estado-vacio text-center"><i class="bi bi-people fs-1 d-block mb-2"></i>No hay usuarios que coincidan.</div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table align-middle mb-0">
              <thead class="table-light"><tr><th>Correo</th><th>Rol</th><th>Estado</th><th class="d-none d-md-table-cell">Alta</th><th class="text-end">Acciones</th></tr></thead>
              <tbody>
              <?php foreach ($visibles as $x): $soyYo = (int)$x['id'] === $yo; ?>
                <tr>
                  <td class="small text-break"><?= e($x['correo']) ?><?= $soyYo ? ' <span class="badge text-bg-dark">tú</span>' : '' ?></td>
                  <td><?= web_insignia($roles, $x['rol']) ?></td>
                  <td><?= web_insignia($estados, $x['estado']) ?></td>
                  <td class="d-none d-md-table-cell small text-muted"><?= e(web_fecha($x['creado_en'])) ?></td>
                  <td class="text-end">
                    <div class="dropdown">
                      <button class="btn btn-sm btn-outline-dark dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false">Acciones</button>
                      <ul class="dropdown-menu dropdown-menu-end">
                        <?php
                        $acciones = [];
                        $acciones[] = $x['rol'] === 'administrador'
                            ? ['rol', 'estandar', 'bi-person', 'Hacer Estándar', '']
                            : ['rol', 'administrador', 'bi-shield-lock', 'Hacer Administrador', ''];
                        if ($x['estado'] === 'pendiente') {
                            $acciones[] = ['activar', '', 'bi-person-check', 'Activar cuenta', ''];
                        } elseif ($x['estado'] === 'activo' && !$soyYo) {
                            $acciones[] = ['desactivar', '', 'bi-person-slash', 'Desactivar', '¿Desactivar a este usuario? Se cerrarán sus sesiones.'];
                        } elseif ($x['estado'] === 'desactivado') {
                            $acciones[] = ['reactivar', '', 'bi-person-check', 'Reactivar', ''];
                        }
                        if (!$soyYo) {
                            $acciones[] = ['reset', '', 'bi-key', 'Restablecer contraseña', 'Su contraseña actual dejará de servir y recibirá un código por correo. ¿Continuar?'];
                        }
                        foreach ($acciones as [$accion, $rol, $icono, $texto, $confirmar]): ?>
                          <li>
                            <form method="post" class="m-0"<?= $confirmar !== '' ? ' onsubmit="return confirm(' . e(json_encode($confirmar, JSON_UNESCAPED_UNICODE)) . ');"' : '' ?>>
                              <?= web_csrf_campo() ?>
                              <input type="hidden" name="accion" value="<?= e($accion) ?>">
                              <input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
                              <?php if ($rol !== ''): ?><input type="hidden" name="rol" value="<?= e($rol) ?>"><?php endif; ?>
                              <button class="dropdown-item"><i class="bi <?= e($icono) ?> me-2"></i><?= e($texto) ?></button>
                            </form>
                          </li>
                        <?php endforeach; ?>
                      </ul>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
<?php pie_panel();
