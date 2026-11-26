<?php
declare(strict_types=1);
require __DIR__ . '/../src/permisos.php';
require __DIR__ . '/../src/notificaciones.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    ses_responder(['error' => 'Método no permitido.'], 405);
}

try {
    $u = perm_exigir('notificaciones.listar');                                   // RF-NOT-04

    $filtro = $_GET['leida'] ?? null;
    if ($filtro !== null && $filtro !== '0' && $filtro !== '1') {
        ses_responder(['error' => 'El filtro leida admite 0 o 1.'], 422);
    }
    $leida = $filtro === null ? null : $filtro === '1';

    $lista = notif_listar(db(), (int)$u['id'], $leida);
    $sinLeer = count(array_filter($lista, static fn(array $n): bool => !$n['leida']));
    ses_responder(['notificaciones' => $lista, 'total' => count($lista), 'sin_leer' => $sinLeer]);
} catch (NotificacionError $e) {
    ses_responder(['error' => $e->getMessage()], $e->getCode());
} catch (Throwable $e) {
    error_log($e->getMessage());
    ses_responder(['error' => 'No se pudo procesar la solicitud.'], 500);
}
