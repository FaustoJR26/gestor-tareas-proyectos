<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/admin.php';
require_once __DIR__ . '/../src/usuarios.php';

/**
 * Pantalla «Usuarios» de la interfaz web: alta directa de cuentas por un Administrador
 * (adm_crear_usuario) y activación de cuentas pendientes (adm_activar_pendiente).
 * Ambas quedan en el historial de auditoría, en la misma transacción que el cambio.
 */
final class UsuariosWebTest extends TestCase
{
    private PDO $db;
    private int $admin;

    protected function setUp(): void
    {
        $_ENV['DB_HOST'] = 'localhost';
        $_ENV['DB_NAME'] = 'gestor_tareas_test';
        $_ENV['DB_USER'] = 'root';
        $_ENV['DB_PASS'] = '';
        $this->db = db();
        $this->db->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['auditoria', 'notificaciones', 'preferencias_notificacion', 'correos_en_cola', 'documentos',
                  'tareas', 'permisos_usuario', 'solicitudes_permiso', 'sesiones', 'tokens', 'usuarios'] as $tabla) {
            $this->db->exec("TRUNCATE TABLE $tabla");
        }
        $this->db->exec('SET FOREIGN_KEY_CHECKS = 1');
        $this->db->prepare("INSERT INTO usuarios (correo, password_hash, rol, estado) VALUES (?, ?, 'administrador', 'activo')")
                 ->execute(['admin@test.com', password_hash('Clave1234', PASSWORD_DEFAULT)]);
        $this->admin = (int)$this->db->lastInsertId();
    }

    private function usuario(string $correo): array|false
    {
        $st = $this->db->prepare('SELECT * FROM usuarios WHERE correo = ?');
        $st->execute([$correo]);
        return $st->fetch(PDO::FETCH_ASSOC);
    }

    private function auditoria(string $accion): array
    {
        $st = $this->db->prepare('SELECT * FROM auditoria WHERE accion = ? ORDER BY id');
        $st->execute([$accion]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function roles(): array
    {
        return ['estándar' => ['estandar'], 'administrador' => ['administrador']];
    }

    #[DataProvider('roles')]
    public function test_el_administrador_crea_una_cuenta_activa_con_el_rol_elegido(string $rol): void
    {
        // Actuar
        [$codigo, $datos] = adm_crear_usuario($this->admin, '  Nuevo@Test.com ', 'Prueba123', $rol);

        // Verificar: activa, con el rol pedido, y puede iniciar sesión
        $this->assertSame(201, $codigo);
        $u = $this->usuario('nuevo@test.com');
        $this->assertSame($rol, $u['rol']);
        $this->assertSame('activo', $u['estado']);
        $this->assertSame($datos['id'], (int)$u['id']);
        $this->assertTrue(password_verify('Prueba123', $u['password_hash']));
        [$codigoLogin] = ses_iniciar('nuevo@test.com', 'Prueba123');
        $this->assertSame(200, $codigoLogin);
    }

    public function test_crear_una_cuenta_queda_en_el_historial_sin_la_contrasena(): void
    {
        // Actuar
        [, $datos] = adm_crear_usuario($this->admin, 'nuevo@test.com', 'Prueba123', 'administrador');

        // Verificar
        $r = $this->auditoria('usuario.crear');
        $this->assertCount(1, $r);
        $this->assertSame($this->admin, (int)$r[0]['usuario_id']);
        $this->assertSame('usuario', $r[0]['entidad']);
        $this->assertSame($datos['id'], (int)$r[0]['entidad_id']);
        $this->assertSame([], json_decode($r[0]['valor_anterior'], true));
        $this->assertEquals(['correo' => 'nuevo@test.com', 'rol' => 'administrador', 'estado' => 'activo'],
            json_decode($r[0]['valor_nuevo'], true));
        $this->assertStringNotContainsString('Prueba123', $r[0]['valor_nuevo']);
        $this->assertStringNotContainsString('$2y$', $r[0]['valor_nuevo']);
    }

    public static function entradasInvalidas(): array
    {
        return [
            'correo inválido'        => ['no-es-correo', 'Prueba123', 'estandar', 422],
            'contraseña corta'       => ['nuevo@test.com', 'ab1', 'estandar', 422],
            'contraseña sin números' => ['nuevo@test.com', 'SoloLetras', 'estandar', 422],
            'rol inexistente'        => ['nuevo@test.com', 'Prueba123', 'superusuario', 422],
            'correo repetido'        => ['admin@test.com', 'Prueba123', 'estandar', 409],
        ];
    }

    #[DataProvider('entradasInvalidas')]
    public function test_una_entrada_invalida_no_crea_nada(string $correo, string $password, string $rol, int $esperado): void
    {
        // Actuar
        [$codigo, $datos] = adm_crear_usuario($this->admin, $correo, $password, $rol);

        // Verificar
        $this->assertSame($esperado, $codigo);
        $this->assertArrayHasKey('error', $datos);
        $this->assertSame(1, (int)$this->db->query('SELECT COUNT(*) FROM usuarios')->fetchColumn());
        $this->assertSame([], $this->auditoria('usuario.crear'));
    }

    public function test_el_administrador_activa_una_cuenta_pendiente(): void
    {
        // Preparar: registro normal, que deja la cuenta pendiente y un enlace de activación
        registrarUsuario('pendiente@test.com', 'Prueba123');
        $id = (int)$this->usuario('pendiente@test.com')['id'];

        // Actuar
        [$codigo] = adm_activar_pendiente($this->admin, $id);

        // Verificar: activa, el enlace anterior ya no sirve y queda auditado
        $this->assertSame(200, $codigo);
        $this->assertSame('activo', $this->usuario('pendiente@test.com')['estado']);
        $this->assertSame(0, (int)$this->db->query("SELECT COUNT(*) FROM tokens WHERE tipo = 'activacion' AND usado = 0")->fetchColumn());
        $r = $this->auditoria('usuario.activar');
        $this->assertCount(1, $r);
        $this->assertSame(['estado' => 'pendiente'], json_decode($r[0]['valor_anterior'], true));
        $this->assertSame(['estado' => 'activo'], json_decode($r[0]['valor_nuevo'], true));
    }

    public function test_activar_una_cuenta_que_no_esta_pendiente_responde_409_sin_registro(): void
    {
        // Actuar
        [$codigo] = adm_activar_pendiente($this->admin, $this->admin);
        [$codigoNoExiste] = adm_activar_pendiente($this->admin, 9999);

        // Verificar
        $this->assertSame(409, $codigo);
        $this->assertSame(404, $codigoNoExiste);
        $this->assertSame([], $this->auditoria('usuario.activar'));
    }

    public function test_crear_y_activar_usuarios_es_solo_para_administradores(): void
    {
        $estandar = ['id' => 2, 'correo' => 'e@test.com', 'rol' => 'estandar'];
        $admin = ['id' => 1, 'correo' => 'a@test.com', 'rol' => 'administrador'];
        foreach (['usuarios.crear', 'usuarios.activar'] as $op) {
            $this->assertSame('administrador', PERM_OPERACIONES[$op]);
            $this->assertFalse(perm_permite($estandar, $op));
            $this->assertTrue(perm_permite($admin, $op));
        }
    }
}
