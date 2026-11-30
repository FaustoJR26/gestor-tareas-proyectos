<?php
declare(strict_types=1);

require_once __DIR__ . '/sesion.php';

/**
 * ÚNICO lugar donde se declara qué rol exige cada operación.
 * Valores: 'autenticado' (cualquier usuario con sesión) o 'administrador'.
 * Las operaciones públicas (registro, activación, login) no exigen sesión.
 * Una operación que no esté aquí se trata como solo-administrador.
 */
const PERM_OPERACIONES = [
    'sesion.consultar'     => 'autenticado',
    'usuarios.listar'      => 'administrador',
    'usuarios.cambiar_rol' => 'administrador',
    'usuarios.desactivar'  => 'administrador',
    'usuarios.reactivar'   => 'administrador',
    'usuarios.forzar_reset'    => 'administrador',
    'usuarios.crear'           => 'administrador',   // pantalla «Usuarios»: alta directa con rol
    'usuarios.activar'         => 'administrador',   // pantalla «Usuarios»: activar una cuenta pendiente
    'sesion.cambiar_password'  => 'autenticado',
    'solicitudes.crear'     => 'autenticado',
    'solicitudes.listar'    => 'autenticado',
    'solicitudes.aprobar'   => 'administrador',
    'solicitudes.rechazar'  => 'administrador',
    'tareas.eliminar'       => 'autenticado',
     'tareas.crear'          => 'autenticado',
    'tareas.listar'         => 'autenticado',
    'tareas.ver'            => 'autenticado',
    'tareas.cambiar_estado' => 'autenticado',
    'tareas.editar'         => 'autenticado',   // título y descripción; solo el dueño o un Administrador
    'perfil.cambiar_nombre' => 'autenticado',
        'tareas.costo'          => 'autenticado',
        'documentos.subir'      => 'autenticado',
    'documentos.listar'     => 'autenticado',
    'documentos.descargar'  => 'autenticado',
    'documentos.eliminar'   => 'autenticado',
    'notificaciones.listar'       => 'autenticado',
    'notificaciones.marcar_leida' => 'autenticado',
    'notificaciones.preferencias' => 'autenticado',
    'cola.consultar'              => 'administrador',
    'reportes.solicitudes'        => 'autenticado',
    'reportes.tareas'             => 'autenticado',
    'auditoria.consultar'         => 'administrador',   // RF-AUD-07 (única operación sobre el historial)
];

/** Se llama al inicio de cada operación protegida. Rechaza en el servidor. */
function perm_exigir(string $operacion): array
{
    $exigido = PERM_OPERACIONES[$operacion] ?? 'administrador';

    $u = ses_usuario_actual();
    if ($u === null) {
        ses_responder(['error' => SES_MSG_INVALIDA], 401);
    }
    if (!perm_permite($u, $operacion)) {
        ses_responder(['error' => 'No tienes permiso para realizar esta operación.'], 403);
    }
    return $u;
}

/** Lo mismo que perm_exigir, sin responder: para las vistas HTML (menú y pantallas). */
function perm_permite(?array $u, string $operacion): bool
{
    if ($u === null) {
        return false;
    }
    $exigido = PERM_OPERACIONES[$operacion] ?? 'administrador';
    return $exigido !== 'administrador' || $u['rol'] === 'administrador';
}