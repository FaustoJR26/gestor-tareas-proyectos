<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/notificaciones.php';
require_once __DIR__ . '/../src/solicitudes.php';
require_once __DIR__ . '/../src/tareas.php';

/**
 * Criterios CN-01 a CN-11 de docs/criterios-notificaciones-reportes.md (RF-NOT-01 a 07).
 * CN-00 (401 sin sesión) se comprueba contra los endpoints; aquí se verifica que las
 * operaciones estén declaradas en PERM_OPERACIONES.
 */
final class NotificacionesTest extends TestCase
{
    private PDO $db;
    private int $a1;
    private int $a2;
    private int $a3Inactivo;
    private int $e1;
    private int $e2;

    protected function setUp(): void
    {
        $this->db = new PDO(
            'mysql:host=localhost;dbname=gestor_tareas_test;charset=utf8mb4',
            'root',
            '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $this->db->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['notificaciones', 'preferencias_notificacion', 'correos_en_cola', 'tareas',
                  'permisos_usuario', 'solicitudes_permiso', 'sesiones', 'tokens', 'usuarios'] as $tabla) {
            $this->db->exec("TRUNCATE TABLE $tabla");
        }
        $this->db->exec('SET FOREIGN_KEY_CHECKS = 1');

        $this->a1 = $this->crearUsuario('a1@test.com', 'administrador');
        $this->a2 = $this->crearUsuario('a2@test.com', 'administrador');
        $this->a3Inactivo = $this->crearUsuario('a3@test.com', 'administrador', 'desactivado');
        $this->e1 = $this->crearUsuario('e1@test.com', 'estandar');
        $this->e2 = $this->crearUsuario('e2@test.com', 'estandar');
    }

    private function crearUsuario(string $correo, string $rol, string $estado = 'activo'): int
    {
        $this->db->prepare("INSERT INTO usuarios (correo, password_hash, rol, estado)
                            VALUES (?, 'hash-de-prueba', ?, ?)")
                 ->execute([$correo, $rol, $estado]);
        return (int)$this->db->lastInsertId();
    }

    private function notificaciones(int $usuarioId): array
    {
        return notif_listar($this->db, $usuarioId);
    }

    private function correosPara(string $correo): int
    {
        $st = $this->db->prepare('SELECT COUNT(*) FROM correos_en_cola WHERE destinatario = ?');
        $st->execute([$correo]);
        return (int)$st->fetchColumn();
    }

    private function totalNotificaciones(): int
    {
        return (int)$this->db->query('SELECT COUNT(*) FROM notificaciones')->fetchColumn();
    }

    private function totalCorreos(): int
    {
        return (int)$this->db->query('SELECT COUNT(*) FROM correos_en_cola')->fetchColumn();
    }

    /** Lleva una tarea nueva de $usuarioId hasta en_progreso. */
    private function tareaEnProgreso(int $usuarioId, string $titulo = 'Informe mensual'): int
    {
        $id = tarea_crear($this->db, $usuarioId, $titulo);
        tarea_mover($this->db, $id, 'en_progreso', 'estandar', $usuarioId);
        return $id;
    }

    // ---------- CN-00 (RD-06) ----------

    public function test_cn00_las_operaciones_de_notificaciones_exigen_sesion(): void
    {
        $permisos = file_get_contents(__DIR__ . '/../src/permisos.php');
        foreach (['notificaciones.listar', 'notificaciones.marcar_leida', 'notificaciones.preferencias'] as $op) {
            $this->assertMatchesRegularExpression("/'" . preg_quote($op, '/') . "'\s*=>\s*'autenticado'/", $permisos);
        }
        foreach (['notificaciones.php' => 'notificaciones.listar',
                  'notificacion_leer.php' => 'notificaciones.marcar_leida',
                  'notificaciones_preferencias.php' => 'notificaciones.preferencias'] as $archivo => $op) {
            $codigo = file_get_contents(__DIR__ . "/../public/$archivo");
            $this->assertStringContainsString("perm_exigir('$op')", $codigo, $archivo);
        }
    }

    // ---------- CN-01, CN-02 (RF-NOT-01) ----------

    public function test_cn01_crear_solicitud_notifica_solo_a_los_administradores_activos(): void
    {
        $solId = sol_crear($this->db, $this->e1, 'eliminar_tareas');

        foreach ([$this->a1, $this->a2] as $admin) {
            $lista = $this->notificaciones($admin);
            $this->assertCount(1, $lista);
            $this->assertSame('solicitud_creada', $lista[0]['tipo']);
            $this->assertFalse($lista[0]['leida']);
            $this->assertSame($solId, $lista[0]['referencia_id']);
            $this->assertStringContainsString("#$solId", $lista[0]['mensaje']);
            $this->assertStringContainsString('e1@test.com', $lista[0]['mensaje']);
        }
        foreach ([$this->e1, $this->e2, $this->a3Inactivo] as $otro) {
            $this->assertCount(0, $this->notificaciones($otro));
        }
    }

    public function test_cn02_el_administrador_que_crea_una_solicitud_no_se_notifica_a_si_mismo(): void
    {
        sol_crear($this->db, $this->a1, 'eliminar_tareas');

        $this->assertCount(0, $this->notificaciones($this->a1));
        $this->assertCount(1, $this->notificaciones($this->a2));
    }

    // ---------- CN-03, CN-04, CN-05 (RF-NOT-02) ----------

    public function test_cn03_aprobar_notifica_al_solicitante_que_fue_aprobada(): void
    {
        $solId = sol_crear($this->db, $this->e1, 'eliminar_tareas');
        $antesA1 = count($this->notificaciones($this->a1));
        $antesA2 = count($this->notificaciones($this->a2));

        sol_aprobar($this->db, $solId, $this->a1);

        $lista = $this->notificaciones($this->e1);
        $this->assertCount(1, $lista);
        $this->assertSame('solicitud_aprobada', $lista[0]['tipo']);
        $this->assertFalse($lista[0]['leida']);
        $this->assertStringContainsString('aprobada', $lista[0]['mensaje']);
        $this->assertStringContainsString("#$solId", $lista[0]['mensaje']);
        $this->assertCount(0, $this->notificaciones($this->e2));
        $this->assertCount($antesA1, $this->notificaciones($this->a1));
        $this->assertCount($antesA2, $this->notificaciones($this->a2));
    }

    public function test_cn04_rechazar_notifica_al_solicitante_con_el_motivo(): void
    {
        $solId = sol_crear($this->db, $this->e1, 'eliminar_tareas');

        sol_rechazar($this->db, $solId, $this->a1, 'No procede');

        $lista = $this->notificaciones($this->e1);
        $this->assertCount(1, $lista);
        $this->assertSame('solicitud_rechazada', $lista[0]['tipo']);
        $this->assertStringContainsString('rechazada', $lista[0]['mensaje']);
        $this->assertStringContainsString('No procede', $lista[0]['mensaje']);
        $this->assertCount(0, $this->notificaciones($this->e2));
    }

    public function test_cn05_una_resolucion_rechazada_no_notifica_ni_encola(): void
    {
        $solId = sol_crear($this->db, $this->e1, 'eliminar_tareas');
        sol_aprobar($this->db, $solId, $this->a1);
        $notifAntes = $this->totalNotificaciones();
        $correosAntes = $this->totalCorreos();

        foreach ([
            fn() => sol_aprobar($this->db, $solId, $this->a1),             // 409
            fn() => sol_rechazar($this->db, $solId, $this->a1, ''),        // 422
            fn() => sol_rechazar($this->db, $solId, $this->a1, 'Tarde'),   // 409
        ] as $accion) {
            try {
                $accion();
                $this->fail('Se esperaba un rechazo.');
            } catch (SolicitudError $e) {
                $this->assertContains($e->getCode(), [409, 422]);
            }
        }
        $this->assertSame($notifAntes, $this->totalNotificaciones());
        $this->assertSame($correosAntes, $this->totalCorreos());
    }

    public function test_cn05_crear_una_solicitud_invalida_no_notifica(): void
    {
        try {
            sol_crear($this->db, $this->e1, 'permiso_inexistente');
            $this->fail('Se esperaba 422.');
        } catch (SolicitudError $e) {
            $this->assertSame(422, $e->getCode());
        }
        $this->assertSame(0, $this->totalNotificaciones());
        $this->assertSame(0, $this->totalCorreos());
    }

    // ---------- CN-06 (RF-NOT-03) ----------

    public function test_cn06_tarea_en_revision_notifica_a_los_administradores_activos(): void
    {
        $tareaId = $this->tareaEnProgreso($this->e1, 'Informe mensual');
        $this->assertSame(0, $this->totalNotificaciones());

        tarea_mover($this->db, $tareaId, 'en_revision', 'estandar', $this->e1);

        foreach ([$this->a1, $this->a2] as $admin) {
            $lista = $this->notificaciones($admin);
            $this->assertCount(1, $lista);
            $this->assertSame('tarea_en_revision', $lista[0]['tipo']);
            $this->assertSame($tareaId, $lista[0]['referencia_id']);
            $this->assertStringContainsString("#$tareaId", $lista[0]['mensaje']);
            $this->assertStringContainsString('Informe mensual', $lista[0]['mensaje']);
        }
        foreach ([$this->e1, $this->e2, $this->a3Inactivo] as $otro) {
            $this->assertCount(0, $this->notificaciones($otro));
        }
    }

    public function test_cn06_el_administrador_que_mueve_la_tarea_no_se_notifica_a_si_mismo(): void
    {
        $tareaId = $this->tareaEnProgreso($this->e1);

        tarea_mover($this->db, $tareaId, 'en_revision', 'administrador', $this->a1);

        $this->assertCount(0, $this->notificaciones($this->a1));
        $this->assertCount(1, $this->notificaciones($this->a2));
    }

    public function test_cn06_una_transicion_rechazada_no_notifica(): void
    {
        $tareaId = tarea_crear($this->db, $this->e1, 'Tarea nueva');

        try {
            tarea_mover($this->db, $tareaId, 'en_revision', 'estandar', $this->e1);   // pendiente → en_revision
            $this->fail('Se esperaba 409.');
        } catch (TareaError $e) {
            $this->assertSame(409, $e->getCode());
        }
        $this->assertSame(0, $this->totalNotificaciones());
        $this->assertSame(0, $this->totalCorreos());
    }

    public function test_cn06_otros_cambios_de_estado_no_notifican(): void
    {
        $this->tareaEnProgreso($this->e1);   // pendiente → en_progreso

        $this->assertSame(0, $this->totalNotificaciones());
    }

    // ---------- CN-07 (RF-NOT-04) ----------

    public function test_cn07_cada_usuario_ve_solo_las_suyas_y_distingue_leidas(): void
    {
        $s1 = sol_crear($this->db, $this->e1, 'eliminar_tareas');
        $s2 = sol_crear($this->db, $this->e1, 'eliminar_tareas');
        $s3 = sol_crear($this->db, $this->e2, 'eliminar_tareas');
        sol_aprobar($this->db, $s1, $this->a1);
        sol_rechazar($this->db, $s2, $this->a1, 'No procede');
        sol_aprobar($this->db, $s3, $this->a1);

        $deE1 = $this->notificaciones($this->e1);
        $this->assertCount(2, $deE1);
        notif_marcar_leida($this->db, $this->e1, $deE1[0]['id']);

        $deE1 = $this->notificaciones($this->e1);
        $idsE2 = array_column($this->notificaciones($this->e2), 'id');
        $this->assertCount(2, $deE1);
        $this->assertSame([], array_intersect(array_column($deE1, 'id'), $idsE2));
        $this->assertSame(1, count(array_filter($deE1, fn($n) => $n['leida'])));

        $noLeidas = notif_listar($this->db, $this->e1, false);
        $leidas = notif_listar($this->db, $this->e1, true);
        $this->assertCount(1, $noLeidas);
        $this->assertFalse($noLeidas[0]['leida']);
        $this->assertCount(1, $leidas);
        $this->assertTrue($leidas[0]['leida']);
    }

    public function test_cn07_un_administrador_tampoco_ve_las_de_otros(): void
    {
        $s = sol_crear($this->db, $this->e1, 'eliminar_tareas');
        sol_aprobar($this->db, $s, $this->a1);

        $tipos = array_column($this->notificaciones($this->a1), 'tipo');
        $this->assertSame(['solicitud_creada'], $tipos);
    }

    // ---------- CN-08, CN-09 (RF-NOT-05) ----------

    public function test_cn08_marcar_una_propia_como_leida_es_idempotente(): void
    {
        $s = sol_crear($this->db, $this->e1, 'eliminar_tareas');
        sol_aprobar($this->db, $s, $this->a1);
        $id = $this->notificaciones($this->e1)[0]['id'];

        notif_marcar_leida($this->db, $this->e1, $id);
        $primera = $this->notificaciones($this->e1)[0];
        notif_marcar_leida($this->db, $this->e1, $id);
        $segunda = $this->notificaciones($this->e1)[0];

        $this->assertTrue($primera['leida']);
        $this->assertNotNull($primera['leida_en']);
        $this->assertSame($primera, $segunda);
    }

    public function test_cn09_marcar_la_de_otro_usuario_se_rechaza_y_no_cambia(): void
    {
        $s = sol_crear($this->db, $this->e1, 'eliminar_tareas');
        sol_aprobar($this->db, $s, $this->a1);
        $id = $this->notificaciones($this->e1)[0]['id'];

        foreach ([$this->e2, $this->a1] as $otro) {
            try {
                notif_marcar_leida($this->db, $otro, $id);
                $this->fail('Se esperaba un rechazo.');
            } catch (NotificacionError $e) {
                $this->assertSame(404, $e->getCode());
            }
        }
        $this->assertFalse($this->notificaciones($this->e1)[0]['leida']);
    }

    public function test_cn09_un_id_inexistente_responde_404(): void
    {
        $this->expectException(NotificacionError::class);
        $this->expectExceptionCode(404);
        notif_marcar_leida($this->db, $this->e1, 999999);
    }

    // ---------- CN-10 (RF-NOT-06) ----------

    public function test_cn10_cada_notificacion_llega_tambien_por_correo(): void
    {
        $s = sol_crear($this->db, $this->e1, 'eliminar_tareas');
        $this->assertSame(1, $this->correosPara('a1@test.com'));
        $this->assertSame(1, $this->correosPara('a2@test.com'));
        $this->assertSame(0, $this->correosPara('a3@test.com'));
        $this->assertSame(0, $this->correosPara('e1@test.com'));
        $this->assertSame(0, $this->correosPara('e2@test.com'));

        sol_aprobar($this->db, $s, $this->a1);
        $this->assertSame(1, $this->correosPara('e1@test.com'));

        $s2 = sol_crear($this->db, $this->e1, 'eliminar_tareas');
        sol_rechazar($this->db, $s2, $this->a1, 'No procede');
        $this->assertSame(2, $this->correosPara('e1@test.com'));

        $t = $this->tareaEnProgreso($this->e1);
        tarea_mover($this->db, $t, 'en_revision', 'estandar', $this->e1);
        $this->assertSame(3, $this->correosPara('a1@test.com'));

        // Un correo por notificación, pendiente, con el contenido de la notificación.
        $this->assertSame($this->totalNotificaciones(), $this->totalCorreos());
        $st = $this->db->prepare("SELECT estado, asunto, cuerpo FROM correos_en_cola
                                  WHERE destinatario = 'e1@test.com' ORDER BY id");
        $st->execute();
        $correos = $st->fetchAll(PDO::FETCH_ASSOC);
        $this->assertSame('pendiente', $correos[1]['estado']);
        $this->assertStringContainsString('rechazada', $correos[1]['asunto']);
        $this->assertStringContainsString('No procede', $correos[1]['cuerpo']);
    }

    // ---------- CN-11 (RF-NOT-07) ----------

    public function test_cn11_con_el_correo_desactivado_queda_la_interna_y_no_se_encola_correo(): void
    {
        $this->assertTrue(notif_correo_activo($this->db, $this->a2));
        notif_fijar_correo_activo($this->db, $this->a2, false);
        $this->assertFalse(notif_correo_activo($this->db, $this->a2));

        sol_crear($this->db, $this->e1, 'eliminar_tareas');

        $this->assertCount(1, $this->notificaciones($this->a2));
        $this->assertSame(0, $this->correosPara('a2@test.com'));
        $this->assertSame(1, $this->correosPara('a1@test.com'));
    }

    public function test_cn11_al_reactivar_el_correo_vuelve_a_encolarse(): void
    {
        notif_fijar_correo_activo($this->db, $this->a2, false);
        sol_crear($this->db, $this->e1, 'eliminar_tareas');
        notif_fijar_correo_activo($this->db, $this->a2, true);
        sol_crear($this->db, $this->e1, 'eliminar_tareas');

        $this->assertCount(2, $this->notificaciones($this->a2));
        $this->assertSame(1, $this->correosPara('a2@test.com'));
    }
}
