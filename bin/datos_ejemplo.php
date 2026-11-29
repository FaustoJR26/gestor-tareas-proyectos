<?php
declare(strict_types=1);

/**
 * Datos de ejemplo (seed) para ver la aplicación funcionando, en especial el historial de auditoría.
 *
 * Uso (con el proyecto levantado):
 *   docker compose exec app php bin/datos_ejemplo.php
 *
 * Crea (si no existen) cuatro usuarios de prueba con la contraseña Demo12345:
 *   demo-admin@ejemplo.test  (Administrador)
 *   demo-ana@ejemplo.test    (Estándar)
 *   demo-beto@ejemplo.test   (Estándar, sobre él se cambian rol y estado)
 *   demo-carla@ejemplo.test  (Estándar, sobre ella se restablece la contraseña)
 *
 * Los eventos se provocan llamando a los endpoints reales por HTTP, así que cada uno pasa por la
 * misma lógica, la misma transacción y la misma auditoría que una petición normal. Lo único que
 * se hace por SQL es lo que el README también hace a mano: leer el enlace de activación y los
 * códigos de la cola de correos, y dar el rol de Administrador al primer usuario.
 *
 * Se puede ejecutar varias veces: no duplica usuarios y cada ejecución agrega eventos nuevos.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/helpers.php';

const DEMO_BASE = 'http://localhost';
const DEMO_CLAVE = 'Demo12345';
const DEMO_ADMIN = 'demo-admin@ejemplo.test';
const DEMO_ANA = 'demo-ana@ejemplo.test';
const DEMO_BETO = 'demo-beto@ejemplo.test';
const DEMO_CARLA = 'demo-carla@ejemplo.test';

/** Petición HTTP al propio contenedor. Devuelve [código, cuerpo decodificado]. */
function demo_http(string $metodo, string $ruta, array $campos = [], ?string $token = null): array
{
    $c = curl_init(DEMO_BASE . '/' . $ruta);
    $cabeceras = $token !== null ? ['Authorization: Bearer ' . $token] : [];
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $cabeceras]);
    if ($metodo === 'POST') {
        curl_setopt($c, CURLOPT_POST, true);
        curl_setopt($c, CURLOPT_POSTFIELDS, $campos);
    }
    $cuerpo = (string)curl_exec($c);
    $codigo = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
    curl_close($c);
    return [$codigo, json_decode($cuerpo, true) ?? ['crudo' => $cuerpo]];
}

/** Busca el primer campo "id" en la respuesta. */
function demo_id(array $datos): ?int
{
    if (isset($datos['id']) && is_int($datos['id'])) {
        return $datos['id'];
    }
    foreach ($datos as $v) {
        if (is_array($v) && ($id = demo_id($v)) !== null) {
            return $id;
        }
    }
    return null;
}

function demo_paso(string $texto, int $codigo, int $esperado = 200): void
{
    $marca = ($codigo === $esperado || ($esperado === 200 && $codigo === 201)) ? 'OK   ' : 'AVISO';
    echo "  [$marca] $texto → HTTP $codigo\n";
}

/** Último correo encolado a ese destinatario que contenga un token de 64 caracteres. */
function demo_codigo(PDO $db, string $correo): string
{
    $st = $db->prepare('SELECT cuerpo FROM correos_en_cola WHERE destinatario = ? ORDER BY id DESC LIMIT 1');
    $st->execute([$correo]);
    preg_match('/[a-f0-9]{64}/', (string)$st->fetchColumn(), $m);
    return $m[0] ?? '';
}

function demo_usuario(PDO $db, string $correo): ?array
{
    $st = $db->prepare('SELECT id, rol, estado FROM usuarios WHERE correo = ?');
    $st->execute([$correo]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Registra y activa el usuario si no existe; devuelve su id. */
function demo_asegurar_usuario(PDO $db, string $correo): int
{
    if (demo_usuario($db, $correo) === null) {
        [$cod] = demo_http('POST', 'registro.php', ['correo' => $correo, 'password' => DEMO_CLAVE]);
        demo_paso("registrar $correo", $cod);
    }
    if (demo_usuario($db, $correo)['estado'] === 'pendiente') {
        [$cod] = demo_http('GET', 'activar.php?token=' . demo_codigo($db, $correo));
        demo_paso("activar $correo", $cod);
    }
    return (int)demo_usuario($db, $correo)['id'];
}

function demo_entrar(string $correo): string
{
    [$cod, $datos] = demo_http('POST', 'login.php', ['correo' => $correo, 'password' => DEMO_CLAVE]);
    if ($cod !== 200 || !isset($datos['token'])) {
        fwrite(STDERR, "No se pudo iniciar sesión con $correo (HTTP $cod).\n");
        exit(1);
    }
    return (string)$datos['token'];
}

$db = db();

echo "== Usuarios de prueba (contraseña " . DEMO_CLAVE . ")\n";
demo_asegurar_usuario($db, DEMO_ADMIN);
$db->prepare("UPDATE usuarios SET rol = 'administrador' WHERE correo = ?")->execute([DEMO_ADMIN]);
demo_asegurar_usuario($db, DEMO_ANA);
$idBeto = demo_asegurar_usuario($db, DEMO_BETO);
$idCarla = demo_asegurar_usuario($db, DEMO_CARLA);

$ta = demo_entrar(DEMO_ADMIN);
$tAna = demo_entrar(DEMO_ANA);
$tBeto = demo_entrar(DEMO_BETO);

echo "== Solicitudes de permiso (RF-AUD-02)\n";
[$cod, $d] = demo_http('POST', 'solicitud_crear.php', ['permiso' => 'eliminar_tareas'], $tAna);
demo_paso('Ana solicita eliminar_tareas', $cod, 201);
if ($id = demo_id($d)) {
    [$cod] = demo_http('POST', 'solicitud_aprobar.php', ['id' => (string)$id], $ta);
    demo_paso("el Administrador aprueba la solicitud $id", $cod);
}
[$cod, $d] = demo_http('POST', 'solicitud_crear.php', ['permiso' => 'eliminar_tareas'], $tBeto);
demo_paso('Beto solicita eliminar_tareas', $cod, 201);
if ($id = demo_id($d)) {
    [$cod] = demo_http('POST', 'solicitud_rechazar.php',
        ['id' => (string)$id, 'motivo' => 'Todavía no tiene tareas asignadas.'], $ta);
    demo_paso("el Administrador rechaza la solicitud $id", $cod);
}

echo "== Documentos (RF-AUD-03)\n";
$dir = sys_get_temp_dir();
file_put_contents("$dir/acta_reunion.txt", "Acta de la reunión de seguimiento.\n");
file_put_contents("$dir/informe_avance.txt", "Informe de avance del proyecto.\n");
[$cod] = demo_http('POST', 'documento_subir.php',
    ['archivo' => new CURLFile("$dir/acta_reunion.txt", 'text/plain', 'acta_reunion.txt')], $tAna);
demo_paso('Ana sube acta_reunion.txt', $cod, 201);
[$cod, $d] = demo_http('POST', 'documento_subir.php',
    ['archivo' => new CURLFile("$dir/informe_avance.txt", 'text/plain', 'informe_avance.txt')], $tAna);
demo_paso('Ana sube informe_avance.txt', $cod, 201);
if ($id = demo_id($d)) {
    [$cod] = demo_http('POST', 'documento_eliminar.php', ['id' => (string)$id], $tAna);
    demo_paso("Ana elimina el documento $id", $cod);
}

echo "== Usuarios: rol y estado (RF-AUD-04)\n";
foreach ([['rol', 'administrador'], ['rol', 'estandar'], ['accion', 'desactivar'], ['accion', 'reactivar']] as [$campo, $valor]) {
    $ruta = $campo === 'rol' ? 'usuario_rol.php' : 'usuario_estado.php';
    [$cod] = demo_http('POST', $ruta, ['id' => (string)$idBeto, $campo => $valor], $ta);
    demo_paso("Beto: $campo = $valor", $cod);
}

echo "== Restablecimientos de contraseña (RF-AUD-05)\n";
[$cod] = demo_http('POST', 'usuario_reset.php', ['id' => (string)$idCarla], $ta);
demo_paso('el Administrador fuerza el restablecimiento de Carla', $cod);
[$cod] = demo_http('POST', 'restablecer.php', ['codigo' => demo_codigo($db, DEMO_CARLA), 'password' => DEMO_CLAVE]);
demo_paso('Carla usa el código del Administrador', $cod);
[$cod] = demo_http('POST', 'recuperar.php', ['correo' => DEMO_CARLA]);
demo_paso('Carla pide recuperar su contraseña', $cod);
[$cod] = demo_http('POST', 'restablecer.php', ['codigo' => demo_codigo($db, DEMO_CARLA), 'password' => DEMO_CLAVE]);
demo_paso('Carla usa su propio código', $cod);

echo "== Tarea del módulo de negocio (tarea.cambiar_estado)\n";
[$cod, $d] = demo_http('POST', 'tarea_crear.php',
    ['titulo' => 'Preparar informe mensual', 'descripcion' => 'Resumen del avance del mes.'], $tAna);
demo_paso('Ana crea una tarea', $cod, 201);
if ($id = demo_id($d)) {
    foreach ([['en_progreso', $tAna, 'Ana'], ['en_revision', $tAna, 'Ana'], ['completada', $ta, 'el Administrador']] as [$estado, $tk, $quien]) {
        [$cod] = demo_http('POST', 'tarea_estado.php', ['id' => (string)$id, 'estado' => $estado], $tk);
        demo_paso("$quien mueve la tarea $id a $estado", $cod);
    }
}

echo "== Resumen del historial\n";
foreach ($db->query('SELECT accion, COUNT(*) AS n FROM auditoria GROUP BY accion ORDER BY accion') as $f) {
    printf("  %-32s %d\n", $f['accion'], $f['n']);
}
echo "\nListo. Entra en http://localhost:8085/entrar.php con " . DEMO_ADMIN . ' / ' . DEMO_CLAVE . "\n";
