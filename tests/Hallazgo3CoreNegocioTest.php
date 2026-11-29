<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/notificaciones.php';

/**
 * Hallazgo 3 (Asignación 3): el Core (notificaciones y reportes) contenía código del módulo de
 * negocio Tareas, y el negocio no podía publicar un evento nuevo sin modificar el Core (RD-03).
 */
final class Hallazgo3CoreNegocioTest extends TestCase
{
    private PDO $db;

    protected function setUp(): void
    {
        $this->db = new PDO(
            'mysql:host=localhost;dbname=gestor_tareas_test;charset=utf8mb4',
            'root',
            '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $this->db->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['notificaciones', 'preferencias_notificacion', 'correos_en_cola', 'usuarios'] as $tabla) {
            $this->db->exec("TRUNCATE TABLE $tabla");
        }
        $this->db->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    public function test_hallazgo3_los_archivos_del_core_no_mencionan_el_modulo_de_negocio(): void
    {
        // Preparar: piezas del Core construidas en la Práctica 5
        $core = ['src/notificaciones.php', 'src/reportes.php', 'src/cola.php'];

        // Actuar
        $menciones = [];
        foreach ($core as $archivo) {
            foreach (file(__DIR__ . '/../' . $archivo) as $n => $linea) {
                if (preg_match('/tarea/i', $linea)) {
                    $menciones[] = "$archivo:" . ($n + 1);
                }
            }
        }

        // Verificar
        $this->assertSame([], $menciones);
    }

    public function test_hallazgo3_un_modulo_publica_un_tipo_de_aviso_propio_sin_tocar_el_core(): void
    {
        // Preparar: un Administrador activo
        $this->db->exec("INSERT INTO usuarios (correo, password_hash, rol, estado)
                         VALUES ('admin@test.com', 'hash-de-prueba', 'administrador', 'activo')");
        $admin = (int)$this->db->lastInsertId();

        // Actuar: el negocio emite un tipo que el Core no conoce
        notif_emitir($this->db, [$admin], 'tarea_completada', 'La tarea #7 se completó.', 7, 'Tarea completada');

        // Verificar: el aviso queda guardado con su tipo
        $lista = notif_listar($this->db, $admin);
        $this->assertCount(1, $lista);
        $this->assertSame('tarea_completada', $lista[0]['tipo']);
    }
}
