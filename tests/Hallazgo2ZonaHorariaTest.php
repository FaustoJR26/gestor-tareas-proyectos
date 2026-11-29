<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/helpers.php';

/**
 * Hallazgo 2 (Asignación 3): MySQL guardaba las fechas en UTC y PHP trabaja en America/Santo_Domingo,
 * así que el filtro de fechas de los reportes contaba en el día siguiente lo creado desde las 20:00 (RD-11).
 */
final class Hallazgo2ZonaHorariaTest extends TestCase
{
    private PDO $db;

    protected function setUp(): void
    {
        // La conexión de la aplicación (db()) apuntando a la base de pruebas
        $_ENV['DB_HOST'] = 'localhost';
        $_ENV['DB_NAME'] = 'gestor_tareas_test';
        $_ENV['DB_USER'] = 'root';
        $_ENV['DB_PASS'] = '';
        $this->db = db();
    }

    public function test_hallazgo2_la_conexion_de_la_aplicacion_usa_la_zona_horaria_de_php(): void
    {
        // Preparar
        $zonaPhp = (new DateTimeImmutable())->format('P');   // -04:00 en America/Santo_Domingo

        // Actuar
        $zonaMysql = $this->db->query('SELECT @@session.time_zone')->fetchColumn();

        // Verificar: la sesión de MySQL fija la misma zona que PHP, sin depender de la del servidor
        // (en Docker el servidor está en UTC; en XAMPP usa la de Windows)
        $this->assertSame($zonaPhp, $zonaMysql);
    }
}
