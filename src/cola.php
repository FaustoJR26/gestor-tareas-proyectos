<?php
require_once __DIR__ . '/helpers.php';

/** Encola un correo usando la conexión indicada (permite hacerlo dentro de una transacción). */
function cola_encolar(PDO $db, string $destinatario, string $asunto, string $cuerpo): void {
    $st = $db->prepare(
        'INSERT INTO correos_en_cola (destinatario, asunto, cuerpo) VALUES (?, ?, ?)'
    );
    $st->execute([$destinatario, $asunto, $cuerpo]);
}

function encolarCorreo(string $destinatario, string $asunto, string $cuerpo): void {
    cola_encolar(db(), $destinatario, $asunto, $cuerpo);
}
