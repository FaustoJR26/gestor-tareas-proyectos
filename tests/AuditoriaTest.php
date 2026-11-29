<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/auditoria.php';
require_once __DIR__ . '/../src/solicitudes.php';
require_once __DIR__ . '/../src/documentos.php';
require_once __DIR__ . '/../src/admin.php';
require_once __DIR__ . '/../src/recuperacion.php';

/**
 * Asignación 4: historial de auditoría (RF-AUD-01 a 07).
 * Los servicios de usuarios y contraseñas usan db(); aquí db() apunta a la base de pruebas.
 */
final class AuditoriaTest extends TestCase
{
    private PDO $db;
    private int $admin;
    private int $estandar;

    protected function setUp(): void
    {
        $_ENV['DB_HOST'] = 'localhost';
        $_ENV['DB_NAME'] = 'gestor_tareas_test';
        $_ENV['DB_USER'] = 'root';
        $_ENV['DB_PASS'] = '';
        $this->db = db();
        $this->db->exec('SET FOREIGN_KEY_CHECKS = 0');
        // TRUNCATE no dispara los triggers de borrado: solo se usa aquí, en la base de pruebas.
        foreach (['auditoria', 'notificaciones', 'preferencias_notificacion', 'correos_en_cola', 'documentos',
                  'tareas', 'permisos_usuario', 'solicitudes_permiso', 'sesiones', 'tokens', 'usuarios'] as $tabla) {
            $this->db->exec("TRUNCATE TABLE $tabla");
        }
        $this->db->exec('SET FOREIGN_KEY_CHECKS = 1');
        $this->admin = $this->crearUsuario('admin@test.com', 'administrador');
        $this->estandar = $this->crearUsuario('estandar@test.com', 'estandar');
    }

    private function crearUsuario(string $correo, string $rol): int
    {
        $this->db->prepare("INSERT INTO usuarios (correo, password_hash, rol, estado)
                            VALUES (?, ?, ?, 'activo')")
                 ->execute([$correo, password_hash('Clave1234', PASSWORD_DEFAULT), $rol]);
        return (int)$this->db->lastInsertId();
    }

    /** Registros de auditoría con los JSON decodificados, del más antiguo al más nuevo. */
    private function registros(?string $accion = null): array
    {
        $sql = 'SELECT * FROM auditoria' . ($accion ? ' WHERE accion = ?' : '') . ' ORDER BY id';
        $st = $this->db->prepare($sql);
        $st->execute($accion ? [$accion] : []);
        return array_map(static function (array $r): array {
            $r['crudo_anterior'] = $r['valor_anterior'];
            $r['crudo_nuevo'] = $r['valor_nuevo'];
            $r['valor_anterior'] = json_decode($r['valor_anterior'], true);
            $r['valor_nuevo'] = json_decode($r['valor_nuevo'], true);
            return $r;
        }, $st->fetchAll(PDO::FETCH_ASSOC));
    }

    /** RF-AUD-01: usuario, acción, entidad, identificador, fecha y hora (hora local, RD-11). */
    private function verificarCabecera(array $r, int $actor, string $correo, string $accion, string $entidad, int $id): void
    {
        $this->assertSame($actor, (int)$r['usuario_id']);
        $this->assertSame($correo, $r['usuario_correo']);
        $this->assertSame($accion, $r['accion']);
        $this->assertSame($entidad, $r['entidad']);
        $this->assertSame($id, (int)$r['entidad_id']);
        $fecha = new DateTimeImmutable($r['creado_en']);
        $this->assertLessThan(120, abs($fecha->getTimestamp() - time()), 'creado_en debe estar en la hora local');
        $this->assertIsArray($r['valor_anterior']);
        $this->assertIsArray($r['valor_nuevo']);
    }

    private function codigoEnviadoA(string $correo): string
    {
        $st = $this->db->prepare('SELECT cuerpo FROM correos_en_cola WHERE destinatario = ? ORDER BY id DESC LIMIT 1');
        $st->execute([$correo]);
        preg_match('/\b[a-f0-9]{64}\b/', (string)$st->fetchColumn(), $m);
        return $m[0];
    }

    // ---------- RF-AUD-02 ----------

    public function test_rf_aud_02_aprobar_una_solicitud_registra_quien_que_y_cuando(): void
    {
        // Preparar
        $sol = sol_crear($this->db, $this->estandar, 'eliminar_tareas');

        // Actuar
        sol_aprobar($this->db, $sol, $this->admin);

        // Verificar
        $r = $this->registros('solicitud.aprobar');
        $this->assertCount(1, $r);
        $this->verificarCabecera($r[0], $this->admin, 'admin@test.com', 'solicitud.aprobar', 'solicitud_permiso', $sol);
        $this->assertSame(['estado' => 'pendiente', 'permiso' => 'eliminar_tareas', 'solicitante_id' => $this->estandar],
                          $r[0]['valor_anterior']);
        $this->assertSame(['estado' => 'aplicada', 'permiso' => 'eliminar_tareas', 'solicitante_id' => $this->estandar,
                           'resuelto_por' => $this->admin], $r[0]['valor_nuevo']);
    }

    public function test_rf_aud_02_rechazar_una_solicitud_registra_el_motivo(): void
    {
        // Preparar
        $sol = sol_crear($this->db, $this->estandar, 'eliminar_tareas');

        // Actuar
        sol_rechazar($this->db, $sol, $this->admin, 'No procede');

        // Verificar
        $r = $this->registros('solicitud.rechazar');
        $this->assertCount(1, $r);
        $this->verificarCabecera($r[0], $this->admin, 'admin@test.com', 'solicitud.rechazar', 'solicitud_permiso', $sol);
        $this->assertSame('pendiente', $r[0]['valor_anterior']['estado']);
        $this->assertSame(['estado' => 'rechazada', 'permiso' => 'eliminar_tareas', 'solicitante_id' => $this->estandar,
                           'resuelto_por' => $this->admin, 'motivo_rechazo' => 'No procede'], $r[0]['valor_nuevo']);
    }

    // ---------- RF-AUD-03 ----------

    private function subirDocumento(): array
    {
        $_ENV['DOCS_DIR'] = sys_get_temp_dir() . '/gestor_docs_prueba';
        $tmp = tempnam(sys_get_temp_dir(), 'doc');
        file_put_contents($tmp, 'Contenido de prueba');
        return doc_subir($this->db, $this->estandar,
            ['name' => 'acta.txt', 'tmp_name' => $tmp, 'size' => filesize($tmp), 'error' => UPLOAD_ERR_OK], 'rename');
    }

    public function test_rf_aud_03_subir_un_documento_genera_registro(): void
    {
        // Preparar y actuar
        $doc = $this->subirDocumento();

        // Verificar
        $r = $this->registros('documento.subir');
        $this->assertCount(1, $r);
        $this->verificarCabecera($r[0], $this->estandar, 'estandar@test.com', 'documento.subir', 'documento', (int)$doc['id']);
        $this->assertSame([], $r[0]['valor_anterior']);                  // no existía
        $this->assertSame('{}', $r[0]['crudo_anterior']);
        $this->assertSame(['nombre' => 'acta.txt', 'tipo' => 'text/plain', 'tamano' => 19, 'subido_por' => $this->estandar],
                          $r[0]['valor_nuevo']);
    }

    public function test_rf_aud_03_eliminar_un_documento_genera_registro(): void
    {
        // Preparar
        $doc = $this->subirDocumento();

        // Actuar
        doc_eliminar($this->db, $this->estandar, 'estandar', (int)$doc['id']);

        // Verificar
        $r = $this->registros('documento.eliminar');
        $this->assertCount(1, $r);
        $this->verificarCabecera($r[0], $this->estandar, 'estandar@test.com', 'documento.eliminar', 'documento', (int)$doc['id']);
        $this->assertSame(['nombre' => 'acta.txt', 'subido_por' => $this->estandar, 'eliminado_en' => null],
                          $r[0]['valor_anterior']);
        $this->assertSame('acta.txt', $r[0]['valor_nuevo']['nombre']);
        $this->assertNotNull($r[0]['valor_nuevo']['eliminado_en']);
    }

    // ---------- RF-AUD-04 ----------

    public function test_rf_aud_04_cambio_de_rol_muestra_el_valor_anterior_y_el_nuevo(): void
    {
        // Actuar
        [$codigo] = adm_cambiar_rol($this->admin, $this->estandar, 'administrador');

        // Verificar
        $this->assertSame(200, $codigo);
        $r = $this->registros('usuario.cambiar_rol');
        $this->assertCount(1, $r);
        $this->verificarCabecera($r[0], $this->admin, 'admin@test.com', 'usuario.cambiar_rol', 'usuario', $this->estandar);
        $this->assertSame(['rol' => 'estandar'], $r[0]['valor_anterior']);
        $this->assertSame(['rol' => 'administrador'], $r[0]['valor_nuevo']);
    }

    public function test_rf_aud_04_desactivar_y_reactivar_un_usuario_generan_registros(): void
    {
        // Actuar
        adm_cambiar_estado($this->admin, $this->estandar, 'desactivar');
        adm_cambiar_estado($this->admin, $this->estandar, 'reactivar');

        // Verificar
        $des = $this->registros('usuario.desactivar');
        $rea = $this->registros('usuario.reactivar');
        $this->assertCount(1, $des);
        $this->assertCount(1, $rea);
        $this->verificarCabecera($des[0], $this->admin, 'admin@test.com', 'usuario.desactivar', 'usuario', $this->estandar);
        $this->assertSame(['estado' => 'activo'], $des[0]['valor_anterior']);
        $this->assertSame(['estado' => 'desactivado', 'sesiones_cerradas' => true], $des[0]['valor_nuevo']);
        $this->verificarCabecera($rea[0], $this->admin, 'admin@test.com', 'usuario.reactivar', 'usuario', $this->estandar);
        $this->assertSame(['estado' => 'desactivado'], $rea[0]['valor_anterior']);
        $this->assertSame(['estado' => 'activo'], $rea[0]['valor_nuevo']);
    }

    public function test_rf_aud_04_un_cambio_rechazado_no_genera_registro(): void
    {
        // Actuar: el Administrador intenta desactivarse a sí mismo (409)
        [$codigo] = adm_cambiar_estado($this->admin, $this->admin, 'desactivar');

        // Verificar
        $this->assertSame(409, $codigo);
        $this->assertSame([], $this->registros());
    }

    // ---------- RF-AUD-05 ----------

    public function test_rf_aud_05_restablecimiento_iniciado_por_un_administrador(): void
    {
        // Preparar: el usuario tiene una sesión abierta
        $this->db->prepare('INSERT INTO sesiones (usuario_id, token_hash) VALUES (?, ?)')
                 ->execute([$this->estandar, str_repeat('a', 64)]);

        // Actuar: el Administrador restablece; luego el usuario define la nueva con el código
        [$codigo] = rec_forzar($this->admin, $this->estandar);
        $enviado = $this->codigoEnviadoA('estandar@test.com');
        [$codigo2] = rec_restablecer($enviado, 'Nueva12345');

        // Verificar
        $this->assertSame([200, 200], [$codigo, $codigo2]);
        $r = $this->registros('usuario.restablecer_contrasena');
        $this->assertCount(2, $r);
        $this->verificarCabecera($r[0], $this->admin, 'admin@test.com', 'usuario.restablecer_contrasena', 'usuario', $this->estandar);
        $this->assertSame(['intentos_fallidos' => 0, 'bloqueado_hasta' => null, 'sesiones_abiertas' => 1], $r[0]['valor_anterior']);
        $this->assertSame('administrador', $r[0]['valor_nuevo']['iniciado_por']);
        $this->assertSame(0, $r[0]['valor_nuevo']['sesiones_abiertas']);
        $this->verificarCabecera($r[1], $this->estandar, 'estandar@test.com', 'usuario.restablecer_contrasena', 'usuario', $this->estandar);
        $this->assertSame('administrador', $r[1]['valor_nuevo']['iniciado_por']);
        // Nunca la contraseña, su hash ni el código
        $hash = $this->db->query("SELECT password_hash FROM usuarios WHERE id = {$this->estandar}")->fetchColumn();
        foreach ($r as $fila) {
            foreach ([$fila['crudo_anterior'], $fila['crudo_nuevo']] as $json) {
                $this->assertStringNotContainsString('Nueva12345', $json);
                $this->assertStringNotContainsString($enviado, $json);
                $this->assertStringNotContainsString(hash('sha256', $enviado), $json);
                $this->assertStringNotContainsString($hash, $json);
            }
        }
    }

    public function test_rf_aud_05_restablecimiento_iniciado_por_el_propio_usuario(): void
    {
        // Preparar: el usuario pide el código y lo usa
        rec_solicitar('estandar@test.com');
        $enviado = $this->codigoEnviadoA('estandar@test.com');

        // Actuar
        [$codigo] = rec_restablecer($enviado, 'Propia12345');

        // Verificar
        $this->assertSame(200, $codigo);
        $r = $this->registros('usuario.restablecer_contrasena');
        $this->assertCount(1, $r);
        $this->verificarCabecera($r[0], $this->estandar, 'estandar@test.com', 'usuario.restablecer_contrasena', 'usuario', $this->estandar);
        $this->assertSame(['intentos_fallidos' => 0, 'bloqueado_hasta' => null, 'sesiones_abiertas' => 0], $r[0]['valor_anterior']);
        $this->assertSame('propio_usuario', $r[0]['valor_nuevo']['iniciado_por']);
        $this->assertStringNotContainsString('Propia12345', $r[0]['crudo_nuevo']);
        $this->assertStringNotContainsString($enviado, $r[0]['crudo_nuevo']);
    }

    public function test_rf_aud_05_el_filtro_central_quita_contrasenas_hashes_codigos_y_tokens(): void
    {
        // Preparar
        $valores = ['rol' => 'estandar', 'password' => 'x', 'password_hash' => 'y', 'codigo' => 'z',
                    'token_hash' => 'w', 'Contraseña' => 'v', 'detalle' => ['codigo_recuperacion' => 'u', 'estado' => 'activo']];

        // Actuar
        $limpio = aud_sin_sensibles($valores);

        // Verificar
        $this->assertSame(['rol' => 'estandar', 'detalle' => ['estado' => 'activo']], $limpio);
    }

    // ---------- RF-AUD-06 ----------

    public function test_rf_aud_06_ninguna_operacion_expuesta_modifica_o_borra_el_historial(): void
    {
        // Preparar: un registro real
        $sol = sol_crear($this->db, $this->estandar, 'eliminar_tareas');
        sol_aprobar($this->db, $sol, $this->admin);

        // Actuar 1: buscar en el código de la aplicación cualquier escritura sobre auditoria que no sea INSERT
        $infractores = [];
        foreach (array_merge(glob(__DIR__ . '/../src/*.php'), glob(__DIR__ . '/../public/*.php'), glob(__DIR__ . '/../bin/*.php')) as $archivo) {
            if (preg_match('/\b(UPDATE|DELETE\s+FROM|TRUNCATE(\s+TABLE)?|REPLACE\s+INTO|DROP\s+TABLE)\s+`?auditoria\b/i', file_get_contents($archivo))) {
                $infractores[] = basename($archivo);
            }
        }
        // Actuar 2: las únicas operaciones registradas sobre el historial
        preg_match_all("/'(auditoria\.[a-z_]+)'/", file_get_contents(__DIR__ . '/../src/permisos.php'), $ops);

        // Verificar
        $this->assertSame([], $infractores);
        $this->assertSame(['auditoria.consultar'], $ops[1]);
        $this->assertSame([], array_filter(get_class_methods(AuditoriaMysql::class), fn($m) => $m !== '__construct' && $m !== 'registrar'));
    }

    public function test_rf_aud_06_la_base_rechaza_modificar_o_borrar_un_registro(): void
    {
        // Preparar
        $sol = sol_crear($this->db, $this->estandar, 'eliminar_tareas');
        sol_aprobar($this->db, $sol, $this->admin);
        $antes = $this->registros();

        // Actuar y verificar: los triggers lo impiden aunque se escriba la consulta a mano
        foreach (["UPDATE auditoria SET accion = 'otra'", 'DELETE FROM auditoria'] as $sql) {
            try {
                $this->db->exec($sql);
                $this->fail("Se permitió: $sql");
            } catch (PDOException $e) {
                $this->assertSame('45000', $e->getCode());
            }
        }
        $this->assertEquals($antes, $this->registros());
    }

    // ---------- RF-AUD-07 ----------

    public function test_rf_aud_07_un_estandar_no_consulta_el_historial(): void
    {
        // Preparar
        $sol = sol_crear($this->db, $this->estandar, 'eliminar_tareas');
        sol_aprobar($this->db, $sol, $this->admin);

        // Actuar: el servicio llamado directamente (RD-06) con el rol de un Estándar
        try {
            aud_consultar($this->db, 'estandar', []);
            $this->fail('Un Estándar consultó el historial.');
        } catch (AuditoriaError $e) {
            $error = $e;
        }

        // Verificar: rechazo en el servicio y en el registro único de permisos del endpoint
        $this->assertSame(403, $error->getCode());
        $this->assertMatchesRegularExpression("/'auditoria\.consultar'\s*=>\s*'administrador'/",
                                              file_get_contents(__DIR__ . '/../src/permisos.php'));
        $this->assertStringContainsString("perm_exigir('auditoria.consultar')", file_get_contents(__DIR__ . '/../public/auditoria.php'));
    }

    /** Inserta un registro con fecha fija (INSERT sí está permitido). */
    private function registroEn(int $usuario, string $entidad, string $fecha): void
    {
        $this->db->prepare("INSERT INTO auditoria (usuario_id, usuario_correo, accion, entidad, entidad_id, valor_anterior, valor_nuevo, creado_en)
                            VALUES (?, 'x@test.com', 'prueba.filtro', ?, 1, '{}', '{}', ?)")
                 ->execute([$usuario, $entidad, $fecha]);
    }

    public function test_rf_aud_07_filtra_por_usuario_por_entidad_y_por_rango(): void
    {
        // Preparar
        $this->registroEn($this->admin, 'usuario', '2026-03-10 10:00:00');
        $this->registroEn($this->admin, 'documento', '2026-03-20 10:00:00');
        $this->registroEn($this->estandar, 'documento', '2026-04-05 10:00:00');

        // Actuar
        $porUsuario = aud_consultar($this->db, 'administrador', ['usuario_id' => (string)$this->estandar]);
        $porEntidad = aud_consultar($this->db, 'administrador', ['entidad' => 'documento']);
        $porRango = aud_consultar($this->db, 'administrador', ['desde' => '2026-03-01', 'hasta' => '2026-03-31']);
        $todo = aud_consultar($this->db, 'administrador', []);

        // Verificar: resultados distintos y correctos
        $this->assertSame([1, 2, 2, 3], [$porUsuario['total'], $porEntidad['total'], $porRango['total'], $todo['total']]);
        $this->assertSame([$this->estandar], array_column($porUsuario['registros'], 'usuario_id'));
        $this->assertSame(['documento', 'documento'], array_column($porEntidad['registros'], 'entidad'));
        $this->assertSame(['2026-03-20 10:00:00', '2026-03-10 10:00:00'], array_column($porRango['registros'], 'creado_en'));
    }

    public function test_rf_aud_07_el_ultimo_dia_del_rango_queda_incluido(): void
    {
        // Preparar
        $this->registroEn($this->admin, 'usuario', '2026-03-31 23:59:59');
        $this->registroEn($this->admin, 'usuario', '2026-04-01 00:00:00');

        // Actuar
        $r = aud_consultar($this->db, 'administrador', ['desde' => '2026-03-31', 'hasta' => '2026-03-31']);

        // Verificar
        $this->assertSame(['2026-03-31 23:59:59'], array_column($r['registros'], 'creado_en'));
    }

    public function test_rf_aud_07_pagina_los_resultados(): void
    {
        // Preparar: 25 registros
        for ($i = 1; $i <= 25; $i++) {
            $this->registroEn($this->admin, 'usuario', sprintf('2026-03-01 10:%02d:00', $i));
        }

        // Actuar
        $p1 = aud_consultar($this->db, 'administrador', ['por_pagina' => '10', 'pagina' => '1']);
        $p3 = aud_consultar($this->db, 'administrador', ['por_pagina' => '10', 'pagina' => '3']);

        // Verificar
        $this->assertSame([25, 3, 10, 5], [$p1['total'], $p1['paginas'], count($p1['registros']), count($p3['registros'])]);
        $this->assertSame('2026-03-01 10:25:00', $p1['registros'][0]['creado_en']);
    }

    public static function filtrosInvalidos(): array
    {
        return [
            'fecha mal formada'  => [['desde' => '01/03/2026']],
            'fecha imposible'    => [['hasta' => '2026-02-30']],
            'rango invertido'    => [['desde' => '2026-04-01', 'hasta' => '2026-03-01']],
            'usuario no numérico'=> [['usuario_id' => 'abc']],
            'usuario cero'       => [['usuario_id' => '0']],
            'entidad con espacio'=> [['entidad' => "usuario' OR 1=1"]],
            'página cero'        => [['pagina' => '0']],
            'por página enorme'  => [['por_pagina' => '5000']],
        ];
    }

    #[DataProvider('filtrosInvalidos')]
    public function test_rf_aud_07_un_filtro_invalido_se_rechaza_de_forma_controlada(array $filtros): void
    {
        // Actuar y verificar: 422 con un mensaje propio (sin trazas ni SQL)
        try {
            aud_consultar($this->db, 'administrador', $filtros);
            $this->fail('Se aceptó un filtro inválido.');
        } catch (AuditoriaError $e) {
            $this->assertSame(422, $e->getCode());
            $this->assertStringNotContainsString('SQL', $e->getMessage());
        }
    }

    // ---------- Atomicidad ----------

    public function test_atomicidad_sin_transaccion_no_se_puede_registrar(): void
    {
        // Actuar y verificar
        $this->expectException(LogicException::class);
        aud_registro($this->db)->registrar($this->admin, 'usuario.cambiar_rol', 'usuario', 1, [], []);
    }

    public function test_atomicidad_si_el_registro_falla_el_cambio_no_queda(): void
    {
        // Preparar: un actor que no existe hace fallar el registro de auditoría
        $actorInexistente = 999999;

        // Actuar
        try {
            adm_cambiar_rol($actorInexistente, $this->estandar, 'administrador');
            $this->fail('El cambio se aceptó sin registro.');
        } catch (LogicException $e) {
        }

        // Verificar: el rol no cambió y no hay registro
        $rol = $this->db->query("SELECT rol FROM usuarios WHERE id = {$this->estandar}")->fetchColumn();
        $this->assertSame('estandar', $rol);
        $this->assertSame([], $this->registros());
    }
}
