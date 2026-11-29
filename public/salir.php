<?php
declare(strict_types=1);
require __DIR__ . '/../src/sesion.php';

// Cierra la sesión del panel web (solo POST) y vuelve a la pantalla de inicio de sesión.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        ses_cerrar();
    } catch (Throwable $e) {
        error_log($e->getMessage());
    }
}
header('Location: entrar.php');
exit;
