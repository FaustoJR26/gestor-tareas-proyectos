<?php
declare(strict_types=1);
require __DIR__ . '/../src/permisos.php';
require __DIR__ . '/../src/tareas.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    ses_responder(['error' => 'Método no permitido.'], 405);
}

try {
    $u = perm_exigir('tareas.eliminar');
    $id = entrada($_POST, 'id');
    if (!ctype_digit($id)) {
        ses_responder(['error' => 'Indica el id de la tarea.'], 422);
    }
    tarea_obtener_para(db(), (int)$id, (int)$u['id'], (string)$u['rol']);   // 404 si es ajena
    tarea_eliminar(db(), (int)$u['id'], (int)$id);
    ses_responder(['mensaje' => 'Tarea eliminada.']);
} catch (TareaError $e) {
    ses_responder(['error' => $e->getMessage()], $e->getCode());
} catch (Throwable $e) {
    error_log($e->getMessage());
    ses_responder(['error' => 'No se pudo procesar la solicitud.'], 500);
}