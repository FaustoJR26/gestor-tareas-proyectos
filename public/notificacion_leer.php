<?php
declare(strict_types=1);
require __DIR__ . '/../src/permisos.php';
require __DIR__ . '/../src/notificaciones.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    ses_responder(['error' => 'Método no permitido.'], 405);
}

try {
    $u = perm_exigir('notificaciones.marcar_leida');                             // RF-NOT-05
    $id = (string)($_POST['id'] ?? '');
    if (!ctype_digit($id)) {
        ses_responder(['error' => 'Indica el id de la notificación.'], 422);
    }
    notif_marcar_leida(db(), (int)$u['id'], (int)$id);
    ses_responder(['mensaje' => 'Notificación marcada como leída.', 'id' => (int)$id, 'leida' => true]);
} catch (NotificacionError $e) {
    ses_responder(['error' => $e->getMessage()], $e->getCode());
} catch (Throwable $e) {
    error_log($e->getMessage());
    ses_responder(['error' => 'No se pudo procesar la solicitud.'], 500);
}
