<?php
declare(strict_types=1);
require __DIR__ . '/../src/permisos.php';
require __DIR__ . '/../src/cola.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    ses_responder(['error' => 'Método no permitido.'], 405);
}

try {
    perm_exigir('cola.consultar');                                                // RF-NOT-11: solo Administrador

    $estado = $_GET['estado'] ?? null;
    if ($estado !== null && !in_array($estado, COLA_ESTADOS, true)) {
        ses_responder(['error' => 'El filtro estado admite: ' . implode(', ', COLA_ESTADOS) . '.'], 422);
    }
    ses_responder(cola_consultar(db(), $estado));
} catch (Throwable $e) {
    error_log($e->getMessage());
    ses_responder(['error' => 'No se pudo procesar la solicitud.'], 500);
}
