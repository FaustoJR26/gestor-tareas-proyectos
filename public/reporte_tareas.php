<?php
declare(strict_types=1);
require __DIR__ . '/../src/permisos.php';
require __DIR__ . '/../src/reportes_tareas.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    ses_responder(['error' => 'Método no permitido.'], 405);
}

try {
    $u = perm_exigir('reportes.tareas');
    // RF-REP-04: el alcance sale de la sesión; ningún parámetro elige otro usuario.
    ses_responder(rep_tareas(db(), (int)$u['id'], (string)$u['rol'],
        is_string($_GET['desde'] ?? null) ? $_GET['desde'] : null,
        is_string($_GET['hasta'] ?? null) ? $_GET['hasta'] : null));
} catch (ReporteError $e) {
    ses_responder(['error' => $e->getMessage()], $e->getCode());
} catch (Throwable $e) {
    error_log($e->getMessage());
    ses_responder(['error' => 'No se pudo procesar la solicitud.'], 500);
}
