<?php
declare(strict_types=1);

require_once __DIR__ . '/permisos.php';
require_once __DIR__ . '/auditoria.php';

const ADM_ROLES = ['administrador', 'estandar'];

/** RF-CA-21: nunca incluye password_hash ni tokens. */
function adm_listar(): array
{
    return db()->query('SELECT id, correo, rol, estado, creado_en FROM usuarios ORDER BY id')
        ->fetchAll(PDO::FETCH_ASSOC);
}

/** Ejecuta $cambio en una transacción; si algo falla no queda ni el cambio ni su registro. */
function adm_en_transaccion(PDO $pdo, callable $cambio): array
{
    $pdo->beginTransaction();
    try {
        $resultado = $cambio();
        $pdo->commit();
        return $resultado;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** RF-CA-08 y RF-AUD-04. $actorId es el Administrador que hace el cambio. Devuelve [código HTTP, datos]. */
function adm_cambiar_rol(int $actorId, int $id, string $rol): array
{
    if (!in_array($rol, ADM_ROLES, true)) {
        return [422, ['error' => 'Rol no válido. Usa administrador o estandar.']];
    }
    $pdo = db();
    return adm_en_transaccion($pdo, static function () use ($pdo, $actorId, $id, $rol): array {
        $st = $pdo->prepare('SELECT rol FROM usuarios WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        $u = $st->fetch(PDO::FETCH_ASSOC);
        if (!$u) {
            return [404, ['error' => 'Usuario no encontrado.']];
        }
        if ($u['rol'] === 'administrador' && $rol === 'estandar') {
            $n = (int)$pdo->query("SELECT COUNT(*) FROM usuarios WHERE rol = 'administrador' AND estado = 'activo'")
                ->fetchColumn();
            if ($n <= 1) {
                return [409, ['error' => 'No se puede quitar el rol al único administrador activo.']];
            }
        }
        $pdo->prepare('UPDATE usuarios SET rol = ? WHERE id = ?')->execute([$rol, $id]);
        aud_registro($pdo)->registrar($actorId, 'usuario.cambiar_rol', 'usuario', $id,
            ['rol' => $u['rol']], ['rol' => $rol]);
        return [200, ['mensaje' => 'Rol actualizado.']];
    });
}

/** RF-CA-20 y RF-AUD-04. $accion es 'desactivar' o 'reactivar'. Devuelve [código HTTP, datos]. */
function adm_cambiar_estado(int $actorId, int $id, string $accion): array
{
    if ($accion === 'desactivar' && $id === $actorId) {
        return [409, ['error' => 'Un administrador no puede desactivarse a sí mismo.']];
    }
    $pdo = db();
    return adm_en_transaccion($pdo, static function () use ($pdo, $actorId, $id, $accion): array {
        $st = $pdo->prepare('SELECT estado FROM usuarios WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        $u = $st->fetch(PDO::FETCH_ASSOC);
        if (!$u) {
            return [404, ['error' => 'Usuario no encontrado.']];
        }

        if ($accion === 'desactivar') {
            if ($u['estado'] !== 'activo') {
                return [409, ['error' => 'Solo se puede desactivar a un usuario activo.']];
            }
            $pdo->prepare("UPDATE usuarios SET estado = 'desactivado' WHERE id = ?")->execute([$id]);
            ses_invalidar_todas($id);
            aud_registro($pdo)->registrar($actorId, 'usuario.desactivar', 'usuario', $id,
                ['estado' => 'activo'], ['estado' => 'desactivado', 'sesiones_cerradas' => true]);
            return [200, ['mensaje' => 'Usuario desactivado.']];
        }

        if ($u['estado'] !== 'desactivado') {
            return [409, ['error' => 'Solo se puede reactivar a un usuario desactivado.']];
        }
        $pdo->prepare("UPDATE usuarios SET estado = 'activo', intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = ?")
            ->execute([$id]);
        aud_registro($pdo)->registrar($actorId, 'usuario.reactivar', 'usuario', $id,
            ['estado' => 'desactivado'], ['estado' => 'activo']);
        return [200, ['mensaje' => 'Usuario reactivado.']];
    });
}

/**
 * Pantalla «Usuarios»: un Administrador crea una cuenta con el rol que elija.
 * La cuenta queda activa sin enlace de activación, porque la crea alguien de confianza.
 * El registro de auditoría (usuario.crear) se escribe en la misma transacción. Devuelve [código HTTP, datos].
 */
function adm_crear_usuario(int $actorId, string $correo, string $password, string $rol): array
{
    $correo = trim(mb_strtolower($correo));
    if (!correoValido($correo)) {
        return [422, ['error' => 'Escribe un correo válido.']];
    }
    if ($error = errorPassword($password)) {
        return [422, ['error' => $error]];
    }
    if (!in_array($rol, ADM_ROLES, true)) {
        return [422, ['error' => 'Rol no válido. Usa administrador o estandar.']];
    }
    $pdo = db();
    try {
        return adm_en_transaccion($pdo, static function () use ($pdo, $actorId, $correo, $password, $rol): array {
            $st = $pdo->prepare('SELECT id FROM usuarios WHERE correo = ?');
            $st->execute([$correo]);
            if ($st->fetch()) {
                return [409, ['error' => 'Ese correo ya está registrado.']];
            }
            $pdo->prepare("INSERT INTO usuarios (correo, password_hash, rol, estado) VALUES (?, ?, ?, 'activo')")
                ->execute([$correo, password_hash($password, PASSWORD_DEFAULT), $rol]);
            $id = (int)$pdo->lastInsertId();
            aud_registro($pdo)->registrar($actorId, 'usuario.crear', 'usuario', $id,
                [], ['correo' => $correo, 'rol' => $rol, 'estado' => 'activo']);
            return [201, ['mensaje' => 'Usuario creado.', 'id' => $id]];
        });
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            return [409, ['error' => 'Ese correo ya está registrado.']];   // dos altas a la vez del mismo correo
        }
        throw $e;
    }
}

/**
 * Pantalla «Usuarios»: un Administrador activa una cuenta que quedó pendiente
 * (por ejemplo, si el correo de activación no llegó). Auditada como usuario.activar.
 */
function adm_activar_pendiente(int $actorId, int $id): array
{
    $pdo = db();
    return adm_en_transaccion($pdo, static function () use ($pdo, $actorId, $id): array {
        $st = $pdo->prepare('SELECT estado FROM usuarios WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        $u = $st->fetch(PDO::FETCH_ASSOC);
        if (!$u) {
            return [404, ['error' => 'Usuario no encontrado.']];
        }
        if ($u['estado'] !== 'pendiente') {
            return [409, ['error' => 'Solo se puede activar una cuenta pendiente.']];
        }
        $pdo->prepare("UPDATE usuarios SET estado = 'activo' WHERE id = ?")->execute([$id]);
        $pdo->prepare("UPDATE tokens SET usado = 1 WHERE usuario_id = ? AND tipo = 'activacion' AND usado = 0")
            ->execute([$id]);
        aud_registro($pdo)->registrar($actorId, 'usuario.activar', 'usuario', $id,
            ['estado' => 'pendiente'], ['estado' => 'activo']);
        return [200, ['mensaje' => 'Cuenta activada.']];
    });
}
