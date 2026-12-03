<?php
// Ejecuta un endpoint de public/ en un proceso aparte contra la base de pruebas.
// Argumentos: archivo, token, JSON con los campos POST. Imprime "código|respuesta".
require __DIR__ . '/../../config/env.php';
$_ENV['DB_HOST'] = 'localhost';
$_ENV['DB_NAME'] = 'gestor_tareas_test';
$_ENV['DB_USER'] = 'root';
$_ENV['DB_PASS'] = '';
[, $archivo, $token, $campos] = $argv;
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTP_AUTHORIZATION'] = "Bearer $token";
$_POST = json_decode(base64_decode($campos), true);
ob_start(static fn(string $salida): string => http_response_code() . '|' . $salida);
require __DIR__ . '/../../public/' . basename($archivo);
