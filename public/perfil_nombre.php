<?php
declare(strict_types=1);
require __DIR__ . '/../src/permisos.php';
require __DIR__ . '/../src/perfil.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    ses_responder(['error' => 'Método no permitido.'], 405);
}

try {
    $u = perm_exigir('perfil.cambiar_nombre');
    $perfil = perfil_cambiar_nombre(db(), (int)$u['id'], entrada($_POST, 'nombre'));
    ses_responder(['mensaje' => 'Nombre actualizado.', 'perfil' => $perfil]);
} catch (PerfilError $e) {
    ses_responder(['error' => $e->getMessage()], $e->getCode());
} catch (Throwable $e) {
    error_log($e->getMessage());
    ses_responder(['error' => 'No se pudo procesar la solicitud.'], 500);
}
