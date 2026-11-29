<?php
// Hallazgo 1: reproduce lo que hacía un endpoint al recibir id[]=1.
// Se ejecuta en un proceso aparte con display_errors=1, como el contenedor original.
require __DIR__ . '/../../src/helpers.php';

$_POST = ['id' => ['1']];
$id = (string)$_POST['id'];   // conversión de arreglo a texto: provoca un Warning
echo 'fin';
