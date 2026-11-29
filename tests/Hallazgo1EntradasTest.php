<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/helpers.php';

/**
 * Hallazgo 1 (Asignación 3): una entrada en forma de arreglo (id[]=1) mostraba un Warning con la
 * ruta del servidor y dejaba la respuesta con código 200 (RD-08, RD-07, CN-09).
 */
final class Hallazgo1EntradasTest extends TestCase
{
    public function test_hallazgo1_un_error_de_php_no_se_muestra_en_la_respuesta(): void
    {
        // Preparar: un proceso que carga la aplicación con display_errors=1 y provoca un Warning
        $php = escapeshellarg(PHP_BINARY);
        $script = escapeshellarg(__DIR__ . '/fixtures/hallazgo1_entrada_arreglo.php');

        // Actuar: stdout es lo que llega al navegador; stderr va al log (no se lee)
        $proceso = proc_open("$php -d display_errors=1 -d html_errors=1 $script",
                             [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tuberias);
        $salida = (string)stream_get_contents($tuberias[1]);
        stream_get_contents($tuberias[2]);
        proc_close($proceso);

        // Verificar: solo sale lo que el script imprime; ni el Warning ni la ruta del archivo
        $this->assertSame('fin', trim($salida));
        $this->assertStringNotContainsString('Warning', $salida);
        $this->assertStringNotContainsString('hallazgo1_entrada_arreglo.php', $salida);
    }

    public function test_hallazgo1_entrada_en_arreglo_se_lee_como_texto_vacio(): void
    {
        // Preparar
        $peticion = ['id' => ['1'], 'motivo' => 'No procede'];

        // Actuar
        $id = entrada($peticion, 'id');
        $motivo = entrada($peticion, 'motivo');
        $moneda = entrada($peticion, 'moneda', 'USD');

        // Verificar: el arreglo se trata como entrada vacía (el endpoint responde 422)
        $this->assertSame('', $id);
        $this->assertSame('No procede', $motivo);
        $this->assertSame('USD', $moneda);
    }

    public function test_hallazgo1_ningun_endpoint_convierte_la_entrada_sin_validarla(): void
    {
        // Preparar
        $archivos = glob(__DIR__ . '/../public/*.php');

        // Actuar: buscar conversiones directas de $_POST / $_GET a texto
        $infractores = [];
        foreach ($archivos as $archivo) {
            if (preg_match('/\(string\)\s*\(?\s*\$_(POST|GET|REQUEST)\[/', file_get_contents($archivo))) {
                $infractores[] = basename($archivo);
            }
        }

        // Verificar
        $this->assertSame([], $infractores, 'Usa entrada() de src/helpers.php');
    }
}
