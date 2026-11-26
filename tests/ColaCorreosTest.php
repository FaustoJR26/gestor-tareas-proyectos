<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/cola.php';
require_once __DIR__ . '/../src/solicitudes.php';

/**
 * Criterios CC-01 a CC-07 de docs/criterios-notificaciones-reportes.md (RF-NOT-08 a 13).
 * El envío real se sustituye por funciones que registran las llamadas o fallan a propósito.
 */
final class ColaCorreosTest extends TestCase
{
    private PDO $db;
    private int $admin;
    private int $estandar;
    /** @var array<int, array> correos que la función de envío recibió */
    private array $enviados = [];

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
        $this->estandar = $this->crearUsuario('estandar@test.com', 'estandar');
        $this->enviados = [];
    }

    private function crearUsuario(string $correo, string $rol): int
    {
        $this->db->prepare("INSERT INTO usuarios (correo, password_hash, rol, estado)
                            VALUES (?, 'hash-de-prueba', ?, 'activo')")
                 ->execute([$correo, $rol]);
        return (int)$this->db->lastInsertId();
    }

    private function encolar(string $destinatario = 'x@test.com'): int
    {
        cola_encolar($this->db, $destinatario, 'Asunto', 'Cuerpo');
        return (int)$this->db->lastInsertId();
    }

    private function correo(int $id): array
    {
        $st = $this->db->prepare('SELECT * FROM correos_en_cola WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch(PDO::FETCH_ASSOC);
    }

    private function envioCorrecto(): callable
    {
        return function (array $c): void { $this->enviados[] = $c; };
    }

    private function envioQueFalla(string $mensaje = 'SMTP Error: Could not connect to SMTP host.'): callable
    {
        return function (array $c) use ($mensaje): void {
            $this->enviados[] = $c;
            throw new RuntimeException($mensaje);
        };
    }

    private function contar(string $tabla): int
    {
        return (int)$this->db->query("SELECT COUNT(*) FROM $tabla")->fetchColumn();
    }

    // ---------- RF-NOT-08 (CC-01) ----------

    public function test_rf_not_08_la_operacion_encola_sin_enviar(): void
    {
        $solId = sol_crear($this->db, $this->estandar, 'eliminar_tareas');

        $this->assertGreaterThan(0, $solId);
        $c = $this->db->query("SELECT estado, intentos, enviado_en, ultimo_intento_en FROM correos_en_cola")
                      ->fetchAll(PDO::FETCH_ASSOC);
        $this->assertCount(1, $c);
        $this->assertSame(['estado' => 'pendiente', 'intentos' => 0, 'enviado_en' => null, 'ultimo_intento_en' => null],
                          ['estado' => $c[0]['estado'], 'intentos' => (int)$c[0]['intentos'],
                           'enviado_en' => $c[0]['enviado_en'], 'ultimo_intento_en' => $c[0]['ultimo_intento_en']]);
        $this->assertSame([], $this->enviados);
    }

    public function test_rf_not_08_la_operacion_no_carga_el_enviador(): void
    {
        foreach (['src/solicitudes.php', 'src/notificaciones.php', 'src/cola.php', 'src/usuarios.php', 'src/recuperacion.php'] as $archivo) {
            $codigo = file_get_contents(__DIR__ . '/../' . $archivo);
            $this->assertStringNotContainsString('PHPMailer', $codigo, $archivo);
        }
    }

    // ---------- RF-NOT-09 (CC-02) ----------

    public function test_rf_not_09_el_procesador_envia_los_pendientes_sin_repetir_la_operacion(): void
    {
        sol_crear($this->db, $this->estandar, 'eliminar_tareas');
        $otro = $this->encolar('otro@test.com');
        $solicitudes = $this->contar('solicitudes_permiso');
        $notificaciones = $this->contar('notificaciones');

        $r = cola_procesar($this->db, $this->envioCorrecto());

        $this->assertSame(2, $r['enviados']);
        $this->assertCount(2, $this->enviados);
        $this->assertSame(['admin@test.com', 'otro@test.com'], array_column($this->enviados, 'destinatario'));
        $this->assertSame('enviado', $this->correo($otro)['estado']);
        $this->assertNotNull($this->correo($otro)['enviado_en']);
        $this->assertSame($solicitudes, $this->contar('solicitudes_permiso'));
        $this->assertSame($notificaciones, $this->contar('notificaciones'));
    }

    // ---------- RF-NOT-10 (CC-03) ----------

    public function test_rf_not_10_tras_el_maximo_de_intentos_queda_fallido_con_su_error(): void
    {
        $this->assertSame(3, COLA_MAX_INTENTOS);
        $id = $this->encolar();
        $esperado = [1 => 'pendiente', 2 => 'pendiente', 3 => 'fallido'];

        foreach ($esperado as $intento => $estado) {
            cola_procesar($this->db, $this->envioQueFalla("Fallo $intento"));
            $c = $this->correo($id);
            $this->assertSame($estado, $c['estado'], "intento $intento");
            $this->assertSame($intento, (int)$c['intentos']);
            $this->assertSame("Fallo $intento", $c['ultimo_error']);
            $this->assertNotNull($c['ultimo_intento_en']);
            $this->assertNull($c['enviado_en']);
            $this->assertNull($c['reclamado_en']);
        }
    }

    public function test_rf_not_10_un_correo_fallido_no_se_reintenta_ni_se_borra(): void
    {
        $id = $this->encolar();
        for ($i = 0; $i < COLA_MAX_INTENTOS; $i++) {
            cola_procesar($this->db, $this->envioQueFalla());
        }
        $this->enviados = [];

        $r = cola_procesar($this->db, $this->envioCorrecto());
        cola_procesar($this->db, $this->envioCorrecto());

        $c = $this->correo($id);
        $this->assertSame(0, $r['enviados']);
        $this->assertSame([], $this->enviados);
        $this->assertSame('fallido', $c['estado']);
        $this->assertSame(COLA_MAX_INTENTOS, (int)$c['intentos']);
        $this->assertSame(1, $this->contar('correos_en_cola'));
    }

    public function test_rf_not_10_si_un_reintento_sale_bien_queda_enviado(): void
    {
        $id = $this->encolar();
        cola_procesar($this->db, $this->envioQueFalla('Timeout'));

        cola_procesar($this->db, $this->envioCorrecto());

        $c = $this->correo($id);
        $this->assertSame('enviado', $c['estado']);
        $this->assertSame(2, (int)$c['intentos']);
        $this->assertSame('Timeout', $c['ultimo_error']);   // queda el rastro del fallo anterior
        $this->assertNotNull($c['enviado_en']);
    }

    // ---------- RF-NOT-11 (CC-04, CC-05) ----------

    public function test_rf_not_11_la_consulta_muestra_que_paso_con_cada_correo(): void
    {
        $pendiente = $this->encolar('p@test.com');
        $enviado = $this->encolar('e@test.com');
        $fallido = $this->encolar('f@test.com');
        cola_procesar($this->db, $this->envioCorrecto(), $enviado);
        for ($i = 0; $i < COLA_MAX_INTENTOS; $i++) {
            cola_procesar($this->db, $this->envioQueFalla('Connection refused'), $fallido);
        }

        $r = cola_consultar($this->db);

        $this->assertSame(3, $r['max_intentos']);
        $this->assertSame(['pendiente' => 1, 'enviado' => 1, 'fallido' => 1], $r['resumen']);
        $porId = array_column($r['correos'], null, 'id');
        $campos = ['id', 'destinatario', 'asunto', 'estado', 'intentos', 'creado_en',
                   'ultimo_intento_en', 'enviado_en', 'ultimo_error'];
        foreach ($porId as $c) {
            $this->assertSame($campos, array_keys($c));
        }
        $this->assertSame(['pendiente', 0], [$porId[$pendiente]['estado'], $porId[$pendiente]['intentos']]);
        $this->assertSame('enviado', $porId[$enviado]['estado']);
        $this->assertNotNull($porId[$enviado]['enviado_en']);
        $this->assertSame(['fallido', 3, 'Connection refused'],
            [$porId[$fallido]['estado'], $porId[$fallido]['intentos'], $porId[$fallido]['ultimo_error']]);

        $soloFallidos = cola_consultar($this->db, 'fallido')['correos'];
        $this->assertSame([$fallido], array_column($soloFallidos, 'id'));
    }

    public function test_rf_not_11_la_consulta_no_expone_el_cuerpo(): void
    {
        cola_encolar($this->db, 'x@test.com', 'Activa tu cuenta', 'http://localhost/activar.php?token=SECRETO');

        $json = json_encode(cola_consultar($this->db));

        $this->assertStringNotContainsString('SECRETO', $json);
        $this->assertStringNotContainsString('cuerpo', $json);
    }

    public function test_rf_not_11_la_consulta_es_solo_para_administrador(): void
    {
        $permisos = file_get_contents(__DIR__ . '/../src/permisos.php');
        $this->assertMatchesRegularExpression("/'cola\.consultar'\s*=>\s*'administrador'/", $permisos);
        $codigo = file_get_contents(__DIR__ . '/../public/correos_cola.php');
        $this->assertStringContainsString("perm_exigir('cola.consultar')", $codigo);
    }

    // ---------- RF-NOT-12 (CC-06) ----------

    public function test_rf_not_12_procesar_dos_veces_no_duplica_envios(): void
    {
        $ids = [$this->encolar('a@test.com'), $this->encolar('b@test.com'), $this->encolar('c@test.com')];

        $primera = cola_procesar($this->db, $this->envioCorrecto());
        $antes = array_map(fn($id) => $this->correo($id), $ids);
        $segunda = cola_procesar($this->db, $this->envioCorrecto());

        $this->assertSame(3, $primera['enviados']);
        $this->assertSame(0, $segunda['enviados']);
        $this->assertCount(3, $this->enviados);
        $this->assertSame($antes, array_map(fn($id) => $this->correo($id), $ids));
        foreach ($antes as $c) {
            $this->assertSame(1, (int)$c['intentos']);
        }
    }

    public function test_rf_not_12_un_correo_tomado_por_otro_proceso_se_omite(): void
    {
        $id = $this->encolar();
        // Otro procesador lo reclamó hace un momento y todavía lo está enviando.
        $this->db->prepare('UPDATE correos_en_cola SET reclamado_en = NOW(), intentos = 1 WHERE id = ?')->execute([$id]);

        $r = cola_procesar($this->db, $this->envioCorrecto());

        $this->assertSame(0, $r['enviados']);
        $this->assertSame([], $this->enviados);
        $this->assertSame(1, (int)$this->correo($id)['intentos']);
    }

    public function test_rf_not_12_un_reclamo_abandonado_se_recupera(): void
    {
        $id = $this->encolar();
        // Un procesador murió a mitad de envío hace más de COLA_RECLAMO_MIN minutos.
        $this->db->prepare('UPDATE correos_en_cola SET reclamado_en = NOW() - INTERVAL ? MINUTE, intentos = 1 WHERE id = ?')
                 ->execute([COLA_RECLAMO_MIN + 1, $id]);

        cola_procesar($this->db, $this->envioCorrecto());

        $this->assertSame('enviado', $this->correo($id)['estado']);
        $this->assertSame(2, (int)$this->correo($id)['intentos']);
    }

    // ---------- RF-NOT-13 (CC-07) ----------

    public function test_rf_not_13_env_example_no_trae_credenciales_smtp(): void
    {
        $vars = [];
        foreach (file(__DIR__ . '/../.env.example', FILE_IGNORE_NEW_LINES) as $linea) {
            if (str_contains($linea, '=')) {
                [$k, $v] = explode('=', $linea, 2);
                $vars[trim($k)] = trim($v);
            }
        }
        foreach (['SMTP_HOST', 'SMTP_USER', 'SMTP_PASS', 'SMTP_FROM'] as $clave) {
            $this->assertArrayHasKey($clave, $vars);
            $this->assertSame('', $vars[$clave], "$clave debe ir vacío en .env.example");
        }
    }

    public function test_rf_not_13_el_enviador_lee_las_credenciales_de_variables_de_entorno(): void
    {
        $codigo = file_get_contents(__DIR__ . '/../bin/enviar_correos.php');
        $this->assertMatchesRegularExpression("/\\\$host = \(string\)env\('SMTP_HOST'/", $codigo);
        $this->assertMatchesRegularExpression("/->Username = \(string\)env\('SMTP_USER'/", $codigo);
        $this->assertMatchesRegularExpression("/->Password = \(string\)env\('SMTP_PASS'/", $codigo);
        $this->assertMatchesRegularExpression("/->Port = \\\$puerto/", $codigo);
        $this->assertMatchesRegularExpression("/\\\$puerto = \(int\)env\('SMTP_PORT'/", $codigo);
        // Ni usuario, ni contraseña, ni servidor escritos a mano.
        $this->assertDoesNotMatchRegularExpression('/->(Username|Password|Host)\s*=\s*[\'"]/', $codigo);
        $this->assertDoesNotMatchRegularExpression('/env\(\'SMTP_(USER|PASS|HOST)\',\s*\'[^\']+\'\)/', $codigo);
    }
}
