<?php
date_default_timezone_set('America/Santo_Domingo');
// RD-08 (hallazgo 1): los errores de PHP van al log, nunca a la respuesta (sin rutas ni trazas).
ini_set('display_errors', '0');
ini_set('log_errors', '1');
require_once __DIR__ . '/../config/database.php';

/**
 * RD-07 (hallazgo 1): lee un campo de $_POST / $_GET como texto.
 * Si falta devuelve $defecto; si no es texto (por ejemplo id[]=1) devuelve '' y el endpoint responde 422.
 */
function entrada(array $origen, string $clave, string $defecto = ''): string {
    if (!array_key_exists($clave, $origen)) {
        return $defecto;
    }
    return is_string($origen[$clave]) ? texto_utf8($origen[$clave]) : '';
}

/**
 * RD-07 (hallazgo 5): todo texto que viene del cliente llega a la base en UTF-8.
 * curl.exe desde PowerShell 5.1 o Git Bash envía Windows-1252 (ó = 0xF3); se convierte en vez de
 * dejar que MySQL falle con "Incorrect string value" (500).
 */
function texto_utf8(string $texto): string {
    return mb_check_encoding($texto, 'UTF-8') ? $texto : mb_convert_encoding($texto, 'UTF-8', 'Windows-1252');
}

function e(string $texto): string {
    return htmlspecialchars($texto, ENT_QUOTES, 'UTF-8');
}

function correoValido(string $correo): bool {
    return $correo !== '' && strlen($correo) <= 190
        && filter_var($correo, FILTER_VALIDATE_EMAIL) !== false;
}

function errorPassword(string $password): ?string {
    if (strlen($password) < 8) {
        return 'La contraseña debe tener al menos 8 caracteres.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return 'La contraseña debe incluir letras y números.';
    }
    return null;
}