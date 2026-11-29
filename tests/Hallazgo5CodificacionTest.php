<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/solicitudes.php';

/**
 * Hallazgo 5 (Asignación 3): un texto que no es UTF-8 válido (por ejemplo "Revisión" enviado desde
 * PowerShell 5.1 o Git Bash en Windows-1252) llegaba a MySQL y provocaba un 500 sin controlar (RD-07).
 * Al rechazar una solicitud con ese motivo, el solicitante no recibía el aviso (RF-NOT-02).
 */
final class Hallazgo5CodificacionTest extends TestCase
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
        foreach (['notificaciones', 'preferencias_notificacion', 'correos_en_cola', 'permisos_usuario',
                  'solicitudes_permiso', 'usuarios'] as $tabla) {
            $this->db->exec("TRUNCATE TABLE $tabla");
        }
        $this->db->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    private function crearUsuario(string $correo, string $rol): int
    {
        $this->db->prepare("INSERT INTO usuarios (correo, password_hash, rol, estado)
                            VALUES (?, 'hash-de-prueba', ?, 'activo')")->execute([$correo, $rol]);
        return (int)$this->db->lastInsertId();
    }

    public function test_hallazgo5_rechazar_con_motivo_en_windows_1252_guarda_el_motivo_y_avisa(): void
    {
        // Preparar: el motivo llega como lo envía curl.exe desde PowerShell 5.1 (ó = byte 0xF3)
        $estandar = $this->crearUsuario('estandar@test.com', 'estandar');
        $admin = $this->crearUsuario('admin@test.com', 'administrador');
        $solicitud = sol_crear($this->db, $estandar, 'eliminar_tareas');
        $peticion = ['id' => (string)$solicitud, 'motivo' => "Falta justificaci\xF3n"];

        // Actuar: lo mismo que hace public/solicitud_rechazar.php
        sol_rechazar($this->db, $solicitud, $admin, entrada($peticion, 'motivo'));

        // Verificar: el motivo queda en UTF-8 y el solicitante recibe el aviso con ese motivo
        $motivo = $this->db->query("SELECT motivo_rechazo FROM solicitudes_permiso WHERE id = $solicitud")->fetchColumn();
        $this->assertSame('Falta justificación', $motivo);
        $aviso = notif_listar($this->db, $estandar)[0];
        $this->assertSame('solicitud_rechazada', $aviso['tipo']);
        $this->assertStringContainsString('Falta justificación', $aviso['mensaje']);
    }
}
