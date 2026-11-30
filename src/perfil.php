<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auditoria.php';

// Perfil del propio usuario: nombre visible. La contraseña se cambia con rec_cambiar_propia (src/recuperacion.php).
// La columna usuarios.nombre la crea database/notificaciones.sql.

const PERFIL_MAX_NOMBRE = 100;

/** El código de la excepción es el HTTP que debe devolver el endpoint. */
class PerfilError extends Exception {}

/** Datos públicos del perfil (nunca el hash de la contraseña). */
function perfil_obtener(PDO $db, int $usuarioId): array
{
    $st = $db->prepare('SELECT id, correo, nombre, rol FROM usuarios WHERE id = ?');
    $st->execute([$usuarioId]);
    $fila = $st->fetch(PDO::FETCH_ASSOC);
    if (!$fila) {
        throw new PerfilError('Usuario no encontrado.', 404);
    }
    $fila['id'] = (int)$fila['id'];
    return $fila;
}

/** RD-07: nombre obligatorio, sin caracteres de control, hasta PERFIL_MAX_NOMBRE caracteres. */
function perfil_cambiar_nombre(PDO $db, int $usuarioId, string $nombre): array
{
    $nombre = trim((string)preg_replace('/\s+/u', ' ', texto_utf8($nombre)));
    if ($nombre === '') {
        throw new PerfilError('Escribe tu nombre.', 422);
    }
    if (mb_strlen($nombre) > PERFIL_MAX_NOMBRE) {
        throw new PerfilError('El nombre admite hasta ' . PERFIL_MAX_NOMBRE . ' caracteres.', 422);
    }
    if (preg_match('/[\x00-\x1F\x7F]/', $nombre)) {
        throw new PerfilError('El nombre tiene caracteres no permitidos.', 422);
    }
    $propia = !$db->inTransaction();
    if ($propia) {
        $db->beginTransaction();
    }
    try {
        $antes = perfil_obtener($db, $usuarioId);
        $db->prepare('UPDATE usuarios SET nombre = ? WHERE id = ?')->execute([$nombre, $usuarioId]);
        aud_registro($db)->registrar($usuarioId, 'usuario.cambiar_nombre', 'usuario', $usuarioId,
            ['nombre' => $antes['nombre']], ['nombre' => $nombre]);
        if ($propia) {
            $db->commit();
        }
    } catch (Throwable $e) {
        if ($propia && $db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
    return perfil_obtener($db, $usuarioId);
}
