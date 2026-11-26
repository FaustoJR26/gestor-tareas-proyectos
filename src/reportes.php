<?php
declare(strict_types=1);

/** El código de la excepción es el HTTP que debe devolver el endpoint. */
class ReporteError extends Exception {}

/**
 * RF-REP-05: valida el rango (AAAA-MM-DD, ambas fechas incluidas).
 * Devuelve [inicio, fin_exclusivo] listos para `campo >= ? AND campo < ?`.
 */
function rep_validar_rango(?string $desde, ?string $hasta): array
{
    $fechas = [];
    foreach (['desde' => $desde, 'hasta' => $hasta] as $nombre => $valor) {
        $valor = trim((string)$valor);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor, $m)
            || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            throw new ReporteError("Indica '$nombre' como una fecha válida con formato AAAA-MM-DD.", 422);
        }
        $fechas[$nombre] = $valor;
    }
    if ($fechas['desde'] > $fechas['hasta']) {
        throw new ReporteError("'desde' no puede ser posterior a 'hasta'.", 422);
    }
    $fin = (new DateTimeImmutable($fechas['hasta']))->modify('+1 day')->format('Y-m-d');
    return [$fechas['desde'] . ' 00:00:00', $fin . ' 00:00:00'];
}

/** RF-REP-04: un Estándar solo ve lo suyo; el Administrador, todo. */
function rep_filtro_rol(string $columna, int $usuarioId, string $rol): array
{
    return $rol === 'administrador' ? ['', []] : [" AND $columna = ?", [$usuarioId]];
}

/**
 * RF-REP-01, 03: solicitudes de permiso agrupadas por mes y estado.
 * Las aprobadas aparecen como 'aplicada': la aprobación las aplica en la misma transacción.
 */
function rep_solicitudes(PDO $db, int $usuarioId, string $rol, ?string $desde, ?string $hasta): array
{
    [$inicio, $fin] = rep_validar_rango($desde, $hasta);
    [$sqlRol, $paramsRol] = rep_filtro_rol('solicitante_id', $usuarioId, $rol);
    $params = array_merge([$inicio, $fin], $paramsRol);

    $st = $db->prepare(
        "SELECT DATE_FORMAT(creada_en, '%Y-%m') AS periodo, estado, COUNT(*) AS total
         FROM solicitudes_permiso
         WHERE creada_en >= ? AND creada_en < ?$sqlRol
         GROUP BY periodo, estado
         ORDER BY periodo, estado"
    );
    $st->execute($params);
    $filas = array_map(static fn(array $f): array => [
        'periodo' => $f['periodo'], 'estado' => $f['estado'], 'total' => (int)$f['total'],
    ], $st->fetchAll(PDO::FETCH_ASSOC));

    $st = $db->prepare(
        "SELECT estado, COUNT(*) AS total FROM solicitudes_permiso
         WHERE creada_en >= ? AND creada_en < ?$sqlRol
         GROUP BY estado ORDER BY estado"
    );
    $st->execute($params);
    $porEstado = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $f) {
        $porEstado[$f['estado']] = (int)$f['total'];
    }

    return [
        'reporte' => 'Solicitudes de permiso por mes y estado',
        'desde' => trim((string)$desde),
        'hasta' => trim((string)$hasta),
        'alcance' => $rol === 'administrador' ? 'todos los usuarios' : 'solo tus solicitudes',
        'registros_resumidos' => array_sum($porEstado),
        'por_estado' => $porEstado,
        'filas' => $filas,
    ];
}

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
