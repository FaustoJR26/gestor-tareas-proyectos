<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/permisos.php';
require_once __DIR__ . '/../src/auditoria.php';

// RF-AUD-07: consulta del historial (solo lectura; no existe ningún endpoint que lo modifique o borre).
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    ses_responder(['error' => 'Método no permitido.'], 405);
}

try {
    $u = perm_exigir('auditoria.consultar');                                     // RD-06: 401 / 403
    $filtros = [];
    foreach (['usuario_id', 'entidad', 'desde', 'hasta', 'pagina', 'por_pagina'] as $campo) {
        $filtros[$campo] = entrada($_GET, $campo);
    }
    ses_responder(aud_consultar(db(), (string)$u['rol'], $filtros));
} catch (AuditoriaError $e) {
    ses_responder(['error' => $e->getMessage()], $e->getCode());                 // RD-07: rechazo controlado
} catch (Throwable $e) {
    error_log($e->getMessage());
    ses_responder(['error' => 'No se pudo procesar la solicitud.'], 500);
}
