<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/tareas.php';
require_once __DIR__ . '/../src/sesion.php';
require_once __DIR__ . '/../src/perfil.php';

/**
 * Hallazgos de la revisión final:
 *  - la API JSON de tareas no comprobaba el dueño (un Estándar operaba tareas ajenas);
 *  - las tareas no se podían editar (título y descripción) y una descripción enorme no se validaba;
 *  - la sesión no vencía nunca;
 *  - el perfil no tenía nombre editable.
 */
final class RevisionFinalTest extends TestCase
{
    private PDO $db;
    private int $e1;
    private int $e2;
    private int $admin;

    protected function setUp(): void
    {
        $_ENV['DB_HOST'] = 'localhost';
        $_ENV['DB_NAME'] = 'gestor_tareas_test';
        $_ENV['DB_USER'] = 'root';
        $_ENV['DB_PASS'] = '';
        unset($_ENV['SESION_HORAS']);
        $this->db = db();
        $this->db->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['auditoria', 'notificaciones', 'preferencias_notificacion', 'correos_en_cola', 'documentos',
                  'tareas', 'permisos_usuario', 'solicitudes_permiso', 'sesiones', 'tokens', 'usuarios'] as $tabla) {
            $this->db->exec("TRUNCATE TABLE $tabla");
        }
        $this->db->exec('SET FOREIGN_KEY_CHECKS = 1');
        $this->e1 = $this->usuario('e1@test.com', 'estandar');
        $this->e2 = $this->usuario('e2@test.com', 'estandar');
        $this->admin = $this->usuario('admin@test.com', 'administrador');
    }

    protected function tearDown(): void
    {
        unset($_SERVER['HTTP_AUTHORIZATION'], $_ENV['SESION_HORAS']);
    }

    private function usuario(string $correo, string $rol): int
    {
        $this->db->prepare("INSERT INTO usuarios (correo, password_hash, rol, estado) VALUES (?, ?, ?, 'activo')")
                 ->execute([$correo, password_hash('Clave1234', PASSWORD_DEFAULT), $rol]);
        return (int)$this->db->lastInsertId();
    }

    private function error(callable $accion): ?Exception
    {
        try {
            $accion();
        } catch (TareaError | PerfilError $e) {
            return $e;
        }
        return null;
    }

    private function auditoria(string $accion): array
    {
        $st = $this->db->prepare('SELECT * FROM auditoria WHERE accion = ? ORDER BY id');
        $st->execute([$accion]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ---------- Tareas: cada Estándar solo accede a las suyas ----------

    public function test_el_estandar_no_accede_a_una_tarea_ajena_y_recibe_404(): void
    {
        $deE2 = tarea_crear($this->db, $this->e2, 'Tarea de E2');

        $e = $this->error(fn() => tarea_obtener_para($this->db, $deE2, $this->e1, 'estandar'));

        $this->assertInstanceOf(TareaError::class, $e);
        $this->assertSame(404, $e->getCode());
        $this->assertSame('La tarea no existe.', $e->getMessage(), 'Misma respuesta que una inexistente');
    }

    public function test_el_dueno_y_el_administrador_si_acceden(): void
    {
        $deE1 = tarea_crear($this->db, $this->e1, 'Tarea de E1');

        $this->assertSame($deE1, (int)tarea_obtener_para($this->db, $deE1, $this->e1, 'estandar')['id']);
        $this->assertSame($deE1, (int)tarea_obtener_para($this->db, $deE1, $this->admin, 'administrador')['id']);
    }

    public function test_una_tarea_inexistente_responde_404(): void
    {
        $e = $this->error(fn() => tarea_obtener_para($this->db, 999, $this->admin, 'administrador'));
        $this->assertSame(404, $e?->getCode());
    }

    // ---------- Tareas: edición de título y descripción ----------

    public function test_el_dueno_edita_titulo_y_descripcion_y_queda_en_la_auditoria(): void
    {
        $id = tarea_crear($this->db, $this->e1, 'Original', 'Desc');

        $t = tarea_editar($this->db, $id, $this->e1, 'estandar', '  Revisión final  ', 'Nueva descripción');

        $this->assertSame('Revisión final', $t['titulo']);
        $this->assertSame('Nueva descripción', $t['descripcion']);
        $this->assertSame('pendiente', $t['estado'], 'Editar no cambia el estado');
        $aud = $this->auditoria('tarea.editar');
        $this->assertCount(1, $aud);
        $this->assertStringContainsString('Original', $aud[0]['valor_anterior']);
        $this->assertStringContainsString('Revisión final', $aud[0]['valor_nuevo']);
    }

    public function test_el_estandar_no_edita_una_tarea_ajena_y_no_cambia_nada(): void
    {
        $id = tarea_crear($this->db, $this->e2, 'De E2');

        $e = $this->error(fn() => tarea_editar($this->db, $id, $this->e1, 'estandar', 'Hackeada', null));

        $this->assertSame(404, $e?->getCode());
        $this->assertSame('De E2', tarea_obtener($this->db, $id)['titulo']);
        $this->assertCount(0, $this->auditoria('tarea.editar'));
    }

    public function test_el_administrador_edita_cualquier_tarea(): void
    {
        $id = tarea_crear($this->db, $this->e2, 'De E2');
        $this->assertSame('Corregida', tarea_editar($this->db, $id, $this->admin, 'administrador', 'Corregida', null)['titulo']);
    }

    public static function textosInvalidos(): array
    {
        return [
            'título vacío'         => ['   ', null],
            'título de 191'        => [str_repeat('a', 191), null],
            'descripción de 5001'  => ['Válido', str_repeat('d', TAREA_MAX_DESCRIPCION + 1)],
        ];
    }

    #[DataProvider('textosInvalidos')]
    public function test_editar_con_textos_invalidos_responde_422_sin_cambios(string $titulo, ?string $desc): void
    {
        $id = tarea_crear($this->db, $this->e1, 'Original');

        $e = $this->error(fn() => tarea_editar($this->db, $id, $this->e1, 'estandar', $titulo, $desc));

        $this->assertSame(422, $e?->getCode());
        $this->assertSame('Original', tarea_obtener($this->db, $id)['titulo']);
    }

    public function test_crear_con_descripcion_demasiado_larga_responde_422_y_no_crea_nada(): void
    {
        $e = $this->error(fn() => tarea_crear($this->db, $this->e1, 'Título', str_repeat('d', 5001)));   // máximo 5000

        $this->assertSame(422, $e?->getCode());
        $this->assertSame(0, (int)$this->db->query('SELECT COUNT(*) FROM tareas')->fetchColumn());
    }

    public function test_CE_01_descripcion_en_arreglo_responde_422_y_no_borra_la_descripcion(): void
    {
        $id = tarea_crear($this->db, $this->e1, 'Original', 'Texto original');

        [$codigo, $json] = $this->endpoint('tarea_editar.php', $this->sesion($this->e1, '1 HOUR'),
            ['id' => (string)$id, 'titulo' => 'Otro', 'descripcion' => ['x']]);

        $this->assertSame(422, $codigo);
        $this->assertArrayHasKey('error', $json);
        $tarea = tarea_obtener($this->db, $id);
        $this->assertSame('Original', $tarea['titulo']);
        $this->assertSame('Texto original', $tarea['descripcion']);
    }

    public function test_editar_por_el_endpoint_conserva_la_descripcion_si_no_se_envia_y_la_borra_si_va_vacia(): void
    {
        $id = tarea_crear($this->db, $this->e1, 'Original', 'Texto original');
        $token = $this->sesion($this->e1, '1 HOUR');

        [$codigo] = $this->endpoint('tarea_editar.php', $token, ['id' => (string)$id, 'titulo' => 'Otro']);
        $this->assertSame(200, $codigo);
        $this->assertSame('Texto original', tarea_obtener($this->db, $id)['descripcion']);

        [$codigo] = $this->endpoint('tarea_editar.php', $token,
            ['id' => (string)$id, 'titulo' => 'Otro', 'descripcion' => '']);
        $this->assertSame(200, $codigo);
        $this->assertNull(tarea_obtener($this->db, $id)['descripcion']);
    }

    /** Ejecuta el endpoint real en otro proceso; devuelve [código HTTP, respuesta]. */
    private function endpoint(string $archivo, string $token, array $campos): array
    {
        $proceso = proc_open([PHP_BINARY, __DIR__ . '/fixtures/ejecutar_endpoint.php', $archivo, $token,
                              base64_encode(json_encode($campos))],
                             [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tuberias);
        $salida = (string)stream_get_contents($tuberias[1]);
        stream_get_contents($tuberias[2]);
        proc_close($proceso);
        [$codigo, $json] = explode('|', $salida, 2) + ['', ''];
        return [(int)$codigo, json_decode($json, true) ?? []];
    }

    // ---------- Sesión: vence ----------

    private function sesion(int $usuarioId, string $haceCuanto): string
    {
        $token = bin2hex(random_bytes(32));
        $this->db->prepare("INSERT INTO sesiones (usuario_id, token_hash, creada_en) VALUES (?, ?, NOW() - INTERVAL $haceCuanto)")
                 ->execute([$usuarioId, hash('sha256', $token)]);
        return $token;
    }

    public function test_una_sesion_reciente_es_valida(): void
    {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $this->sesion($this->e1, '1 HOUR');
        $this->assertSame($this->e1, (int)ses_usuario_actual()['id']);
    }

    public function test_una_sesion_vencida_ya_no_sirve(): void
    {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $this->sesion($this->e1, '13 HOUR');   // vence a las 12 h
        $this->assertNull(ses_usuario_actual());
    }

    public function test_la_duracion_se_configura_con_sesion_horas(): void
    {
        $_ENV['SESION_HORAS'] = '2';
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $this->sesion($this->e1, '3 HOUR');
        $this->assertNull(ses_usuario_actual());

        $_ENV['SESION_HORAS'] = 'no-es-numero';
        $this->assertSame(SES_VENCE_HORAS, ses_vence_horas(), 'Un valor inválido usa el predeterminado');
    }

    // ---------- Perfil: nombre ----------

    public function test_el_usuario_cambia_su_nombre_y_queda_en_la_auditoria(): void
    {
        $p = perfil_cambiar_nombre($this->db, $this->e1, "  José   Pérez \n");

        $this->assertSame('José Pérez', $p['nombre']);
        $this->assertArrayNotHasKey('password_hash', $p, 'El perfil nunca expone el hash');
        $aud = $this->auditoria('usuario.cambiar_nombre');
        $this->assertCount(1, $aud);
        $this->assertSame($this->e1, (int)$aud[0]['entidad_id']);
    }

    public function test_un_nombre_en_windows_1252_se_guarda_en_utf8(): void
    {
        $p = perfil_cambiar_nombre($this->db, $this->e1, "Jos\xE9");   // é en Windows-1252 (PowerShell 5.1)
        $this->assertSame('José', $p['nombre']);
    }

    public static function nombresInvalidos(): array
    {
        return ['vacío' => ['   '], 'de 101' => [str_repeat('n', 101)], 'con control' => ["Ana\x07"]];
    }

    #[DataProvider('nombresInvalidos')]
    public function test_un_nombre_invalido_responde_422_sin_cambios(string $nombre): void
    {
        $e = $this->error(fn() => perfil_cambiar_nombre($this->db, $this->e1, $nombre));

        $this->assertSame(422, $e?->getCode());
        $this->assertNull(perfil_obtener($this->db, $this->e1)['nombre']);
        $this->assertCount(0, $this->auditoria('usuario.cambiar_nombre'));
    }
}
