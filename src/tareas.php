<?php
declare(strict_types=1);

require_once __DIR__ . '/estados_tarea.php';
require_once __DIR__ . '/solicitudes.php';
require_once __DIR__ . '/notificaciones.php';
require_once __DIR__ . '/auditoria.php';

/** El código de la excepción es el HTTP que debe devolver el endpoint. */
class TareaError extends Exception {}

/**
 * RF-NOT-03: una tarea que pasa a en_revision avisa a los Administradores activos (menos a quien la movió).
 * RD-03 (hallazgo 3): el evento lo publica el módulo de negocio usando el Core; el Core no lo conoce.
 */
function tarea_notificar_en_revision(PDO $db, array $tarea, ?int $actorId): void
{
    $id = (int)$tarea['id'];
    notif_emitir($db, notif_admins_activos($db, $actorId), 'tarea_en_revision',
        "La tarea #$id «{$tarea['titulo']}» está en revisión y espera tu aprobación.",
        $id, "Tarea #$id en revisión");
}

/** Máximo de caracteres de la descripción (la columna TEXT admite 65 535 bytes; así nunca se llega a un 500). */
const TAREA_MAX_DESCRIPCION = 5000;

/** RD-07: valida título y descripción; devuelve [título, descripción] normalizados. */
function tarea_validar_textos(string $titulo, ?string $descripcion): array
{
    $titulo = trim($titulo);
    if ($titulo === '' || mb_strlen($titulo) > 190) {
        throw new TareaError('El título es obligatorio y admite hasta 190 caracteres.', 422);
    }
    if ($descripcion !== null && mb_strlen($descripcion) > TAREA_MAX_DESCRIPCION) {
        throw new TareaError('La descripción admite hasta ' . TAREA_MAX_DESCRIPCION . ' caracteres.', 422);
    }
    return [$titulo, $descripcion];
}

function tarea_crear(PDO $db, int $usuarioId, string $titulo, ?string $descripcion = null): int
{
    [$titulo, $descripcion] = tarea_validar_textos($titulo, $descripcion);
    $db->prepare("INSERT INTO tareas (titulo, descripcion, estado, creado_por)
                  VALUES (?, ?, 'pendiente', ?)")
       ->execute([$titulo, $descripcion, $usuarioId]);
    return (int)$db->lastInsertId();
}

function tarea_obtener(PDO $db, int $id): array
{
    $st = $db->prepare('SELECT * FROM tareas WHERE id = ?');
    $st->execute([$id]);
    $fila = $st->fetch(PDO::FETCH_ASSOC);
    if (!$fila) {
        throw new TareaError('La tarea no existe.', 404);
    }
    return $fila;
}

/**
 * RD-06 (revisión final): el Estándar solo accede a sus tareas; el Administrador, a todas.
 * Una tarea ajena responde 404, igual que una inexistente (no se revela que exista),
 * como ya hacía la pantalla tarea_detalle.php.
 */
function tarea_obtener_para(PDO $db, int $id, int $usuarioId, string $rol): array
{
    $tarea = tarea_obtener($db, $id);
    if ($rol !== 'administrador' && (int)$tarea['creado_por'] !== $usuarioId) {
        throw new TareaError('La tarea no existe.', 404);
    }
    return $tarea;
}

/** Edita título y descripción (el estado solo cambia con tarea_mover). Queda en la auditoría. */
function tarea_editar(PDO $db, int $id, int $actorId, string $rol, string $titulo, ?string $descripcion): array
{
    [$titulo, $descripcion] = tarea_validar_textos($titulo, $descripcion);
    $propia = !$db->inTransaction();
    if ($propia) {
        $db->beginTransaction();
    }
    try {
        $antes = tarea_obtener_para($db, $id, $actorId, $rol);
        $db->prepare('UPDATE tareas SET titulo = ?, descripcion = ? WHERE id = ?')
           ->execute([$titulo, $descripcion, $id]);
        aud_registro($db)->registrar($actorId, 'tarea.editar', 'tarea', $id,
            ['titulo' => $antes['titulo'], 'descripcion' => $antes['descripcion']],
            ['titulo' => $titulo, 'descripcion' => $descripcion]);
        if ($propia) {
            $db->commit();
        }
    } catch (Throwable $e) {
        if ($propia && $db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
    return tarea_obtener($db, $id);
}

function tarea_listar(PDO $db, int $usuarioId, string $rol): array
{
    if ($rol === 'administrador') {
        return $db->query('SELECT * FROM tareas ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    }
    $st = $db->prepare('SELECT * FROM tareas WHERE creado_por = ? ORDER BY id');
    $st->execute([$usuarioId]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Punto único donde cambia el estado de una tarea (RD-04). */
function tarea_mover(PDO $db, int $id, string $hacia, string $rol, ?int $actorId = null): array
{
    if (!in_array($hacia, TAREA_ESTADOS, true)) {
        throw new TareaError('Estado no válido.', 422);                                        // RD-07
    }
    $db->beginTransaction();
    try {
        $st = $db->prepare('SELECT * FROM tareas WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        $tarea = $st->fetch(PDO::FETCH_ASSOC);
        if (!$tarea) {
            throw new TareaError('La tarea no existe.', 404);
        }
        [$permitido, $mensaje] = tarea_validar_transicion($tarea['estado'], $hacia, $rol);
        if (!$permitido) {
            throw new TareaError($mensaje, 409);                                               // RF-NEG-04
        }
        $db->prepare('UPDATE tareas SET estado = ? WHERE id = ?')->execute([$hacia, $id]);
        $desde = $tarea['estado'];
        $tarea['estado'] = $hacia;
        if ($hacia === 'en_revision') {
            tarea_notificar_en_revision($db, $tarea, $actorId);                                // RF-NOT-03
        }
        // RD-03: el negocio usa la interfaz de auditoría del Core; el Core no conoce las tareas.
        if ($actorId !== null) {
            aud_registro($db)->registrar($actorId, 'tarea.cambiar_estado', 'tarea', $id,
                ['estado' => $desde, 'titulo' => $tarea['titulo']], ['estado' => $hacia, 'titulo' => $tarea['titulo']]);
        }
        $db->commit();
        return $tarea;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

/** Quinta funcionalidad: exige el permiso eliminar_tareas de Gestión de permisos. */
function tarea_eliminar(PDO $db, int $usuarioId, int $id): void
{
    if (!usuario_tiene_permiso($db, $usuarioId, 'eliminar_tareas')) {
        throw new TareaError('No tienes el permiso eliminar_tareas. Solicítalo a un Administrador.', 403);
    }
    $st = $db->prepare('DELETE FROM tareas WHERE id = ?');
    $st->execute([$id]);
    if ($st->rowCount() === 0) {
        throw new TareaError('La tarea no existe.', 404);
    }
}
/** Guarda el costo de una tarea y la moneda en que está expresado. */
function tarea_fijar_costo(PDO $db, int $id, string $costo, string $moneda): array
{
    $moneda = strtoupper(trim($moneda));
    if (!is_numeric($costo) || (float)$costo < 0 || (float)$costo > 9999999999.99) {
        throw new TareaError('El costo debe ser un número mayor o igual a 0.', 422);   // RD-07
    }
    if (!preg_match('/^[A-Z]{3}$/', $moneda)) {
        throw new TareaError('Usa un código de moneda de 3 letras, por ejemplo USD.', 422);
    }
    tarea_obtener($db, $id); // lanza 404 si no existe
    $db->prepare('UPDATE tareas SET costo = ?, moneda = ? WHERE id = ?')
       ->execute([number_format((float)$costo, 2, '.', ''), $moneda, $id]);
    return tarea_obtener($db, $id);
}