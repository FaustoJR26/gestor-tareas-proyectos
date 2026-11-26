<?php
declare(strict_types=1);

require_once __DIR__ . '/cola.php';

const NOTIF_TIPOS = ['solicitud_creada', 'solicitud_aprobada', 'solicitud_rechazada', 'tarea_en_revision'];

/** El código de la excepción es el HTTP que debe devolver el endpoint. */
class NotificacionError extends Exception {}

/** Ids de los Administradores activos, sin contar a $excluir (quien provocó el evento). */
function notif_admins_activos(PDO $db, ?int $excluir = null): array
{
    $st = $db->prepare("SELECT id FROM usuarios
                        WHERE rol = 'administrador' AND estado = 'activo' AND id <> ?
                        ORDER BY id");
    $st->execute([$excluir ?? 0]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

/** RF-NOT-07: si el usuario no tiene preferencia guardada, el correo está activo. */
function notif_correo_activo(PDO $db, int $usuarioId): bool
{
    $st = $db->prepare('SELECT correo_activo FROM preferencias_notificacion WHERE usuario_id = ?');
    $st->execute([$usuarioId]);
    $valor = $st->fetchColumn();
    return $valor === false ? true : (bool)(int)$valor;
}

function notif_fijar_correo_activo(PDO $db, int $usuarioId, bool $activo): void
{
    $db->prepare('INSERT INTO preferencias_notificacion (usuario_id, correo_activo) VALUES (?, ?)
                  ON DUPLICATE KEY UPDATE correo_activo = VALUES(correo_activo)')
       ->execute([$usuarioId, $activo ? 1 : 0]);
}

/**
 * RF-NOT-06: entrega cada notificación por dos canales.
 * Interno: una fila en notificaciones. Correo: se encola (nunca se envía aquí, RF-NOT-08),
 * salvo que el destinatario lo haya desactivado (RF-NOT-07).
 * Debe llamarse dentro de la transacción del evento que la origina.
 */
function notif_emitir(PDO $db, array $usuarioIds, string $tipo, string $mensaje, ?int $referenciaId, string $asunto): void
{
    if (!in_array($tipo, NOTIF_TIPOS, true)) {
        throw new NotificacionError('Tipo de notificación no válido.', 500);
    }
    $insertar = $db->prepare('INSERT INTO notificaciones (usuario_id, tipo, mensaje, referencia_id)
                              VALUES (?, ?, ?, ?)');
    $correo = $db->prepare('SELECT correo FROM usuarios WHERE id = ?');

    foreach (array_unique(array_map('intval', $usuarioIds)) as $usuarioId) {
        $insertar->execute([$usuarioId, $tipo, $mensaje, $referenciaId]);

        if (!notif_correo_activo($db, $usuarioId)) {
            continue;
        }
        $correo->execute([$usuarioId]);
        $destinatario = $correo->fetchColumn();
        if ($destinatario !== false) {
            cola_encolar($db, (string)$destinatario, $asunto,
                $mensaje . "\n\nConsulta tus notificaciones en el Gestor de tareas.");
        }
    }
}

/** RF-NOT-04: solo las del usuario. $leida null = todas. */
function notif_listar(PDO $db, int $usuarioId, ?bool $leida = null): array
{
    $sql = 'SELECT id, tipo, mensaje, referencia_id, leida, creada_en, leida_en
            FROM notificaciones WHERE usuario_id = ?';
    $params = [$usuarioId];
    if ($leida !== null) {
        $sql .= ' AND leida = ?';
        $params[] = $leida ? 1 : 0;
    }
    $st = $db->prepare($sql . ' ORDER BY creada_en DESC, id DESC');
    $st->execute($params);

    return array_map(static function (array $n): array {
        $n['id'] = (int)$n['id'];
        $n['referencia_id'] = $n['referencia_id'] === null ? null : (int)$n['referencia_id'];
        $n['leida'] = (bool)(int)$n['leida'];
        return $n;
    }, $st->fetchAll(PDO::FETCH_ASSOC));
}

/**
 * RF-NOT-05: marca como leída una notificación propia.
 * Si no existe o es de otro usuario responde 404 (no se revela que exista). Idempotente.
 */
function notif_marcar_leida(PDO $db, int $usuarioId, int $id): void
{
    $st = $db->prepare('SELECT leida FROM notificaciones WHERE id = ? AND usuario_id = ?');
    $st->execute([$id, $usuarioId]);
    $leida = $st->fetchColumn();
    if ($leida === false) {
        throw new NotificacionError('La notificación no existe.', 404);
    }
    if ((int)$leida === 0) {
        $db->prepare('UPDATE notificaciones SET leida = 1, leida_en = NOW() WHERE id = ? AND usuario_id = ?')
           ->execute([$id, $usuarioId]);
    }
}

/* ---------- Eventos ---------- */

function notif_correo_de(PDO $db, int $usuarioId): string
{
    $st = $db->prepare('SELECT correo FROM usuarios WHERE id = ?');
    $st->execute([$usuarioId]);
    return (string)($st->fetchColumn() ?: "usuario $usuarioId");
}

/** RF-NOT-01: una solicitud nueva avisa a los Administradores activos (menos al que la creó). */
function notif_solicitud_creada(PDO $db, int $solicitudId, int $solicitanteId, string $permiso): void
{
    $quien = notif_correo_de($db, $solicitanteId);
    notif_emitir($db, notif_admins_activos($db, $solicitanteId), 'solicitud_creada',
        "Nueva solicitud de permiso #$solicitudId: $quien solicita el permiso $permiso.",
        $solicitudId, "Nueva solicitud de permiso #$solicitudId");
}

/** RF-NOT-02: resolver una solicitud avisa al solicitante con el resultado y, si se rechaza, el motivo. */
function notif_solicitud_resuelta(PDO $db, array $sol, bool $aprobada, ?string $motivo = null): void
{
    $id = (int)$sol['id'];
    if ($aprobada) {
        $tipo = 'solicitud_aprobada';
        $mensaje = "Tu solicitud de permiso #$id ({$sol['permiso']}) fue aprobada.";
        $asunto = "Solicitud de permiso #$id aprobada";
    } else {
        $tipo = 'solicitud_rechazada';
        $mensaje = "Tu solicitud de permiso #$id ({$sol['permiso']}) fue rechazada. Motivo: $motivo";
        $asunto = "Solicitud de permiso #$id rechazada";
    }
    notif_emitir($db, [(int)$sol['solicitante_id']], $tipo, $mensaje, $id, $asunto);
}

/** RF-NOT-03: una tarea que pasa a en_revision avisa a los Administradores activos (menos a quien la movió). */
function notif_tarea_en_revision(PDO $db, array $tarea, ?int $actorId): void
{
    $id = (int)$tarea['id'];
    notif_emitir($db, notif_admins_activos($db, $actorId), 'tarea_en_revision',
        "La tarea #$id «{$tarea['titulo']}» está en revisión y espera tu aprobación.",
        $id, "Tarea #$id en revisión");
}
