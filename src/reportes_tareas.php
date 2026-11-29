<?php
declare(strict_types=1);

// Reporte del módulo de negocio Tareas (RF-REP-02).
// RD-03 (hallazgo 3): vive en el negocio y usa el Core de reportes (rango de fechas y filtro por rol);
// el Core no conoce las tareas.
require_once __DIR__ . '/reportes.php';

/**
 * RF-REP-02, 03: «En este período, ¿qué proporción de las tareas que creó cada usuario
 * llegó a completarse, y cuántas siguen atascadas en revisión?»
 */
function rep_tareas(PDO $db, int $usuarioId, string $rol, ?string $desde, ?string $hasta): array
{
    [$inicio, $fin] = rep_validar_rango($desde, $hasta);
    [$sqlRol, $paramsRol] = rep_filtro_rol('t.creado_por', $usuarioId, $rol);
    $params = array_merge([$inicio, $fin], $paramsRol);

    $st = $db->prepare(
        "SELECT t.creado_por AS usuario_id, u.correo AS usuario,
                COUNT(*) AS total,
                SUM(t.estado = 'pendiente')   AS pendientes,
                SUM(t.estado = 'en_progreso') AS en_progreso,
                SUM(t.estado = 'en_revision') AS en_revision,
                SUM(t.estado = 'completada')  AS completadas,
                ROUND(100 * SUM(t.estado = 'completada') / COUNT(*), 1) AS porcentaje_completadas
         FROM tareas t JOIN usuarios u ON u.id = t.creado_por
         WHERE t.creado_en >= ? AND t.creado_en < ?$sqlRol
         GROUP BY t.creado_por, u.correo
         ORDER BY porcentaje_completadas DESC, u.correo"
    );
    $st->execute($params);
    $filas = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $f) {
        $filas[(int)$f['usuario_id']] = [
            'usuario' => $f['usuario'],
            'total' => (int)$f['total'],
            'pendientes' => (int)$f['pendientes'],
            'en_progreso' => (int)$f['en_progreso'],
            'en_revision' => (int)$f['en_revision'],
            'completadas' => (int)$f['completadas'],
            'porcentaje_completadas' => (float)$f['porcentaje_completadas'],
            'costo_completado' => new stdClass(),
        ];
    }

    // Suma de costos de las completadas, por moneda (no se suman monedas distintas).
    $st = $db->prepare(
        "SELECT t.creado_por AS usuario_id, t.moneda, SUM(t.costo) AS total
         FROM tareas t
         WHERE t.creado_en >= ? AND t.creado_en < ? AND t.estado = 'completada' AND t.costo IS NOT NULL$sqlRol
         GROUP BY t.creado_por, t.moneda
         ORDER BY t.moneda"
    );
    $st->execute($params);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $f) {
        $id = (int)$f['usuario_id'];
        if (isset($filas[$id])) {
            $filas[$id]['costo_completado']->{$f['moneda']} = round((float)$f['total'], 2);
        }
    }

    return [
        'reporte' => 'Tasa de finalización de tareas por usuario',
        'pregunta' => 'En este período, ¿qué proporción de las tareas que creó cada usuario llegó a completarse, y cuántas siguen atascadas en revisión?',
        'desde' => trim((string)$desde),
        'hasta' => trim((string)$hasta),
        'alcance' => $rol === 'administrador' ? 'todos los usuarios' : 'solo tus tareas',
        'registros_resumidos' => array_sum(array_column($filas, 'total')),
        'filas' => array_values($filas),
    ];
}
