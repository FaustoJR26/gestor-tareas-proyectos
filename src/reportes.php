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
