<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/reportes.php';
require_once __DIR__ . '/../src/reportes_tareas.php';   // hallazgo 3: reporte del negocio fuera del Core

/**
 * Criterios CR-01 a CR-05 de docs/criterios-notificaciones-reportes.md (RF-REP-01 a 05).
 * Los datos se insertan con fechas fijas: marzo y abril de 2026.
 */
final class ReportesTest extends TestCase
{
    private PDO $db;
    private int $admin;
    private int $e1;
    private int $e2;

    private const MARZO = ['2026-03-01', '2026-03-31'];
    private const ABRIL = ['2026-04-01', '2026-04-30'];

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

        $this->admin = $this->crearUsuario('admin@test.com', 'administrador');
        $this->e1 = $this->crearUsuario('e1@test.com', 'estandar');
        $this->e2 = $this->crearUsuario('e2@test.com', 'estandar');
    }

    private function crearUsuario(string $correo, string $rol): int
    {
        $this->db->prepare("INSERT INTO usuarios (correo, password_hash, rol, estado)
                            VALUES (?, 'hash-de-prueba', ?, 'activo')")
                 ->execute([$correo, $rol]);
        return (int)$this->db->lastInsertId();
    }

    private function solicitud(int $usuario, string $estado, string $fecha): void
    {
        $this->db->prepare("INSERT INTO solicitudes_permiso (solicitante_id, permiso, estado, creada_en)
                            VALUES (?, 'eliminar_tareas', ?, ?)")
                 ->execute([$usuario, $estado, $fecha]);
    }

    private function tarea(int $usuario, string $estado, string $fecha, ?float $costo = null, string $moneda = 'USD'): void
    {
        $this->db->prepare('INSERT INTO tareas (titulo, estado, creado_por, creado_en, costo, moneda)
                            VALUES (?, ?, ?, ?, ?, ?)')
                 ->execute(["Tarea $estado", $estado, $usuario, $fecha, $costo, $moneda]);
    }

    /** CR-01: 6 solicitudes en marzo (3 pendientes, 2 aplicadas, 1 rechazada); 2 en abril. */
    private function datosSolicitudes(): void
    {
        $this->solicitud($this->e1, 'pendiente', '2026-03-02 09:00:00');
        $this->solicitud($this->e1, 'pendiente', '2026-03-10 09:00:00');
        $this->solicitud($this->e2, 'pendiente', '2026-03-11 09:00:00');
        $this->solicitud($this->e1, 'aplicada', '2026-03-12 09:00:00');
        $this->solicitud($this->e2, 'aplicada', '2026-03-20 09:00:00');
        $this->solicitud($this->e1, 'rechazada', '2026-03-31 23:59:59');   // último instante del rango
        $this->solicitud($this->e1, 'pendiente', '2026-04-01 00:00:00');   // primer instante del mes siguiente
        $this->solicitud($this->e2, 'rechazada', '2026-04-15 12:00:00');
    }

    /** CR-02: en marzo E1 crea 4 tareas (2 completadas, 1 en revisión, 1 pendiente) y E2 2 (ninguna completada). */
    private function datosTareas(): void
    {
        $this->tarea($this->e1, 'completada', '2026-03-03 10:00:00', 100.00, 'USD');
        $this->tarea($this->e1, 'completada', '2026-03-04 10:00:00', 5000.00, 'DOP');
        $this->tarea($this->e1, 'en_revision', '2026-03-05 10:00:00', 999.00, 'USD');   // no completada: no suma costo
        $this->tarea($this->e1, 'pendiente', '2026-03-31 23:00:00');
        $this->tarea($this->e2, 'en_progreso', '2026-03-06 10:00:00');
        $this->tarea($this->e2, 'pendiente', '2026-03-07 10:00:00');
        $this->tarea($this->e1, 'completada', '2026-04-02 10:00:00', 50.00, 'USD');
        $this->tarea($this->e2, 'completada', '2026-04-03 10:00:00');
        $this->tarea($this->e2, 'en_revision', '2026-04-04 10:00:00');
    }

    private function filaDe(array $reporte, string $correo): ?array
    {
        foreach ($reporte['filas'] as $f) {
            if ($f['usuario'] === $correo) {
                return $f;
            }
        }
        return null;
    }

    // ---------- CR-01 (RF-REP-01) ----------

    public function test_cr01_solicitudes_agrupadas_por_mes_y_estado(): void
    {
        $this->datosSolicitudes();

        $r = rep_solicitudes($this->db, $this->admin, 'administrador', ...self::MARZO);

        $this->assertSame([
            ['periodo' => '2026-03', 'estado' => 'pendiente', 'total' => 3],
            ['periodo' => '2026-03', 'estado' => 'aplicada', 'total' => 2],
            ['periodo' => '2026-03', 'estado' => 'rechazada', 'total' => 1],
        ], $r['filas']);
        $this->assertSame(['pendiente' => 3, 'aplicada' => 2, 'rechazada' => 1], $r['por_estado']);
        $this->assertSame(6, $r['registros_resumidos']);
    }

    public function test_cr01_ninguna_fila_trae_datos_de_registros_individuales(): void
    {
        $this->datosSolicitudes();

        $r = rep_solicitudes($this->db, $this->admin, 'administrador', '2026-01-01', '2026-12-31');

        foreach ($r['filas'] as $fila) {
            $this->assertSame(['periodo', 'estado', 'total'], array_keys($fila));
        }
        $json = json_encode($r);
        foreach (['solicitante_id', '"permiso"', 'eliminar_tareas', 'resuelto_por', '"id"'] as $campo) {
            $this->assertStringNotContainsString($campo, $json);
        }
    }

    public function test_cr01_varios_meses_dan_una_fila_por_mes_y_estado(): void
    {
        $this->datosSolicitudes();

        $r = rep_solicitudes($this->db, $this->admin, 'administrador', '2026-03-01', '2026-04-30');

        $this->assertSame(8, $r['registros_resumidos']);
        $this->assertSame(['2026-03', '2026-03', '2026-03', '2026-04', '2026-04'], array_column($r['filas'], 'periodo'));
        $this->assertSame(8, array_sum(array_column($r['filas'], 'total')));
    }

    // ---------- CR-02 (RF-REP-02) ----------

    public function test_cr02_tasa_de_finalizacion_por_usuario(): void
    {
        $this->datosTareas();

        $r = rep_tareas($this->db, $this->admin, 'administrador', ...self::MARZO);

        $this->assertCount(2, $r['filas']);
        $this->assertSame(6, $r['registros_resumidos']);
        $e1 = $this->filaDe($r, 'e1@test.com');
        $e2 = $this->filaDe($r, 'e2@test.com');
        $this->assertSame([4, 2, 1, 1, 0, 50.0], [$e1['total'], $e1['completadas'], $e1['en_revision'],
                                                  $e1['pendientes'], $e1['en_progreso'], $e1['porcentaje_completadas']]);
        $this->assertSame([2, 0, 0, 1, 1, 0.0], [$e2['total'], $e2['completadas'], $e2['en_revision'],
                                                 $e2['pendientes'], $e2['en_progreso'], $e2['porcentaje_completadas']]);
        $this->assertNotEmpty($r['pregunta']);
    }

    public function test_cr02_costo_completado_se_suma_por_moneda_y_solo_de_completadas(): void
    {
        $this->datosTareas();
        $this->tarea($this->e1, 'completada', '2026-03-08 10:00:00', 25.50, 'USD');

        $r = rep_tareas($this->db, $this->admin, 'administrador', ...self::MARZO);

        $e1 = $this->filaDe($r, 'e1@test.com');
        $this->assertEquals((object)['DOP' => 5000.0, 'USD' => 125.5], $e1['costo_completado']);
        $this->assertEquals(new stdClass(), $this->filaDe($r, 'e2@test.com')['costo_completado']);
        $this->assertStringContainsString('"costo_completado":{}', json_encode($r));
    }

    public function test_cr02_el_porcentaje_se_redondea_a_un_decimal(): void
    {
        $this->tarea($this->e1, 'completada', '2026-03-01 10:00:00');
        $this->tarea($this->e1, 'pendiente', '2026-03-01 10:00:00');
        $this->tarea($this->e1, 'pendiente', '2026-03-01 10:00:00');

        $r = rep_tareas($this->db, $this->e1, 'estandar', ...self::MARZO);

        $this->assertSame(33.3, $r['filas'][0]['porcentaje_completadas']);
    }

    // ---------- CR-03 (RF-REP-03) ----------

    public function test_cr03_ambos_reportes_tienen_menos_filas_que_registros(): void
    {
        $this->datosSolicitudes();
        $this->datosTareas();

        $sol = rep_solicitudes($this->db, $this->admin, 'administrador', ...self::MARZO);
        $tar = rep_tareas($this->db, $this->admin, 'administrador', ...self::MARZO);

        $contar = fn(string $sql) => (int)$this->db->query($sql)->fetchColumn();
        $regSol = $contar("SELECT COUNT(*) FROM solicitudes_permiso WHERE creada_en BETWEEN '2026-03-01' AND '2026-03-31 23:59:59'");
        $regTar = $contar("SELECT COUNT(*) FROM tareas WHERE creado_en BETWEEN '2026-03-01' AND '2026-03-31 23:59:59'");

        $this->assertSame($regSol, $sol['registros_resumidos']);
        $this->assertSame($regTar, $tar['registros_resumidos']);
        $this->assertLessThan($regSol, count($sol['filas']));
        $this->assertLessThan($regTar, count($tar['filas']));
    }

    public function test_cr03_la_agregacion_se_hace_en_sql(): void
    {
        // Hallazgo 3: el reporte del negocio se movió a src/reportes_tareas.php
        $codigo = file_get_contents(__DIR__ . '/../src/reportes.php')
                . file_get_contents(__DIR__ . '/../src/reportes_tareas.php');
        $this->assertSame(4, substr_count($codigo, 'GROUP BY'));   // 2 por reporte
        $this->assertStringContainsString('COUNT(*)', $codigo);
        $this->assertStringContainsString('SUM(t.costo)', $codigo);
        $this->assertStringNotContainsString('SELECT *', $codigo);
    }

    // ---------- CR-04 (RF-REP-04) ----------

    public function test_cr04_un_estandar_solo_ve_sus_solicitudes(): void
    {
        $this->datosSolicitudes();

        $r = rep_solicitudes($this->db, $this->e1, 'estandar', ...self::MARZO);

        // De E1 en marzo: 2 pendientes, 1 aplicada, 1 rechazada.
        $this->assertSame(['pendiente' => 2, 'aplicada' => 1, 'rechazada' => 1], $r['por_estado']);
        $this->assertSame(4, $r['registros_resumidos']);
        $this->assertSame('solo tus solicitudes', $r['alcance']);
    }

    public function test_cr04_un_estandar_solo_ve_su_fila_de_tareas(): void
    {
        $this->datosTareas();

        $r = rep_tareas($this->db, $this->e2, 'estandar', ...self::MARZO);

        $this->assertCount(1, $r['filas']);
        $this->assertSame('e2@test.com', $r['filas'][0]['usuario']);
        $this->assertSame(2, $r['registros_resumidos']);
        $this->assertStringNotContainsString('e1@test.com', json_encode($r));
    }

    public function test_cr04_el_administrador_ve_a_todos(): void
    {
        $this->datosSolicitudes();
        $this->datosTareas();

        $sol = rep_solicitudes($this->db, $this->admin, 'administrador', ...self::MARZO);
        $tar = rep_tareas($this->db, $this->admin, 'administrador', ...self::MARZO);

        $this->assertSame(6, $sol['registros_resumidos']);
        $this->assertSame(['e1@test.com', 'e2@test.com'], array_column($tar['filas'], 'usuario'));
    }

    public function test_cr04_ningun_parametro_permite_elegir_otro_usuario(): void
    {
        foreach (['reporte_solicitudes.php', 'reporte_tareas.php'] as $archivo) {
            $codigo = file_get_contents(__DIR__ . "/../public/$archivo");
            $this->assertStringContainsString("(int)\$u['id'], (string)\$u['rol']", $codigo, $archivo);
            preg_match_all("/\\\$_(GET|POST|REQUEST)\['(\w+)'\]/", $codigo, $m);
            $this->assertSame(['desde', 'hasta'], array_values(array_unique($m[2])), $archivo);
        }
    }

    // ---------- CR-05 (RF-REP-05) ----------

    public function test_cr05_dos_rangos_distintos_dan_resultados_distintos(): void
    {
        $this->datosSolicitudes();
        $this->datosTareas();

        $solMarzo = rep_solicitudes($this->db, $this->admin, 'administrador', ...self::MARZO);
        $solAbril = rep_solicitudes($this->db, $this->admin, 'administrador', ...self::ABRIL);
        $tarMarzo = rep_tareas($this->db, $this->admin, 'administrador', ...self::MARZO);
        $tarAbril = rep_tareas($this->db, $this->admin, 'administrador', ...self::ABRIL);

        $this->assertNotEquals($solMarzo['filas'], $solAbril['filas']);
        $this->assertSame(['pendiente' => 1, 'rechazada' => 1], $solAbril['por_estado']);
        $this->assertSame(['2026-04'], array_values(array_unique(array_column($solAbril['filas'], 'periodo'))));

        $this->assertNotEquals($tarMarzo['filas'], $tarAbril['filas']);
        $this->assertSame(3, $tarAbril['registros_resumidos']);
        $this->assertSame(100.0, $this->filaDe($tarAbril, 'e1@test.com')['porcentaje_completadas']);
        $this->assertSame(50.0, $this->filaDe($tarAbril, 'e2@test.com')['porcentaje_completadas']);
    }

    public function test_cr05_los_extremos_del_rango_estan_incluidos(): void
    {
        $this->datosSolicitudes();

        $ultimoDia = rep_solicitudes($this->db, $this->admin, 'administrador', '2026-03-31', '2026-03-31');
        $primerDia = rep_solicitudes($this->db, $this->admin, 'administrador', '2026-04-01', '2026-04-01');

        $this->assertSame(['rechazada' => 1], $ultimoDia['por_estado']);   // 23:59:59 entra
        $this->assertSame(['pendiente' => 1], $primerDia['por_estado']);   // 00:00:00 entra
    }

    public function test_cr05_un_rango_sin_registros_devuelve_vacio(): void
    {
        $this->datosSolicitudes();
        $this->datosTareas();

        $sol = rep_solicitudes($this->db, $this->admin, 'administrador', '2025-01-01', '2025-01-31');
        $tar = rep_tareas($this->db, $this->admin, 'administrador', '2025-01-01', '2025-01-31');

        $this->assertSame([[], [], 0], [$sol['filas'], $sol['por_estado'], $sol['registros_resumidos']]);
        $this->assertSame([[], 0], [$tar['filas'], $tar['registros_resumidos']]);
    }

    public static function rangosInvalidos(): array
    {
        return [
            'sin desde'        => [null, '2026-03-31'],
            'sin hasta'        => ['2026-03-01', null],
            'vacías'           => ['', ''],
            'formato dd/mm'    => ['01/03/2026', '31/03/2026'],
            'fecha imposible'  => ['2026-02-30', '2026-03-31'],
            'mes 13'           => ['2026-13-01', '2026-13-31'],
            'desde > hasta'    => ['2026-04-01', '2026-03-01'],
            'con hora'         => ['2026-03-01 00:00', '2026-03-31'],
            'inyección'        => ["2026-03-01' OR '1'='1", '2026-03-31'],
        ];
    }

    #[DataProvider('rangosInvalidos')]
    public function test_cr05_un_rango_invalido_responde_422(?string $desde, ?string $hasta): void
    {
        foreach (['rep_solicitudes', 'rep_tareas'] as $reporte) {
            try {
                $reporte($this->db, $this->admin, 'administrador', $desde, $hasta);
                $this->fail("$reporte aceptó el rango");
            } catch (ReporteError $e) {
                $this->assertSame(422, $e->getCode());
            }
        }
    }

    // ---------- Sesión (RD-06) ----------

    public function test_los_reportes_exigen_sesion(): void
    {
        $permisos = file_get_contents(__DIR__ . '/../src/permisos.php');
        foreach (['reporte_solicitudes.php' => 'reportes.solicitudes', 'reporte_tareas.php' => 'reportes.tareas'] as $archivo => $op) {
            $this->assertMatchesRegularExpression("/'" . preg_quote($op, '/') . "'\s*=>\s*'autenticado'/", $permisos);
            $this->assertStringContainsString("perm_exigir('$op')", file_get_contents(__DIR__ . "/../public/$archivo"));
        }
    }
}
