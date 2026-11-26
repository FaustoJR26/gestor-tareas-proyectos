<?php
declare(strict_types=1);
require __DIR__ . '/../src/permisos.php';
require __DIR__ . '/../src/notificaciones.php';

$metodo = $_SERVER['REQUEST_METHOD'];
if ($metodo !== 'GET' && $metodo !== 'POST') {
    ses_responder(['error' => 'Método no permitido.'], 405);
}

try {
    $u = perm_exigir('notificaciones.preferencias');                             // RF-NOT-07
    $usuarioId = (int)$u['id'];

    if ($metodo === 'POST') {
        $correo = (string)($_POST['correo'] ?? '');
        if ($correo !== '0' && $correo !== '1') {
            ses_responder(['error' => 'Indica correo=0 para desactivar o correo=1 para activar.'], 422);
        }
        notif_fijar_correo_activo(db(), $usuarioId, $correo === '1');
    }

    ses_responder([
        'canal_interno' => true,
        'canal_correo'  => notif_correo_activo(db(), $usuarioId),
    ]);
} catch (NotificacionError $e) {
    ses_responder(['error' => $e->getMessage()], $e->getCode());
} catch (Throwable $e) {
    error_log($e->getMessage());
    ses_responder(['error' => 'No se pudo procesar la solicitud.'], 500);
}
