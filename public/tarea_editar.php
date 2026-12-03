<?php
declare(strict_types=1);
require __DIR__ . '/../src/permisos.php';
require __DIR__ . '/../src/tareas.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    ses_responder(['error' => 'Método no permitido.'], 405);
}

try {
    $u = perm_exigir('tareas.editar');
    $id = entrada($_POST, 'id');
    if (!ctype_digit($id)) {
        ses_responder(['error' => 'Indica el id de la tarea.'], 422);
    }
    if (isset($_POST['descripcion']) && !is_string($_POST['descripcion'])) {
        ses_responder(['error' => 'La descripción debe ser texto.'], 422);   // CE-01: descripcion[]=x no la borra
    }
    // Sin el campo descripcion se conserva la actual; enviado vacío la borra.
    $actual = tarea_obtener_para(db(), (int)$id, (int)$u['id'], (string)$u['rol']);
    $desc = array_key_exists('descripcion', $_POST) ? entrada($_POST, 'descripcion') : $actual['descripcion'];
    $tarea = tarea_editar(db(), (int)$id, (int)$u['id'], (string)$u['rol'], entrada($_POST, 'titulo'),
                          $desc === '' ? null : $desc);
    ses_responder(['mensaje' => 'Tarea actualizada.', 'tarea' => $tarea]);
} catch (TareaError $e) {
    ses_responder(['error' => $e->getMessage()], $e->getCode());
} catch (Throwable $e) {
    error_log($e->getMessage());
    ses_responder(['error' => 'No se pudo procesar la solicitud.'], 500);
}
