<?php
declare(strict_types=1);

// Pieza 6 del Core: historial de auditoría (RF-AUD-01 a 07).
// RD-03: este archivo no carga ni menciona ningún módulo de negocio. Los módulos (Core o negocio)
// reciben un RegistroAuditoria y lo llaman; el Core no sabe quién lo usa.
// RF-AUD-06: aquí no existe ninguna función que modifique o borre registros (y MySQL lo impide con triggers).

require_once __DIR__ . '/helpers.php';

/** El código de la excepción es el HTTP que debe devolver el endpoint. */
class AuditoriaError extends Exception {}

/** Contrato que usa cualquier módulo para dejar constancia de un cambio. */
interface RegistroAuditoria
{
    /**
     * Guarda quién ($actorId) hizo qué ($accion) sobre qué ($entidad, $entidadId), con el valor
     * anterior y el nuevo. Debe llamarse dentro de la transacción del cambio que registra.
     */
    public function registrar(int $actorId, string $accion, string $entidad, int $entidadId,
                              array $anterior, array $nuevo): void;
}

/** Implementación sobre MySQL: escribe en la misma conexión (y transacción) que el cambio. */
final class AuditoriaMysql implements RegistroAuditoria
{
    public function __construct(private PDO $db) {}

    public function registrar(int $actorId, string $accion, string $entidad, int $entidadId,
                              array $anterior, array $nuevo): void
    {
        // Atomicidad: sin transacción abierta podría quedar un cambio sin su registro.
        if (!$this->db->inTransaction()) {
            throw new LogicException('El registro de auditoría debe escribirse en la transacción del cambio.');
        }
        if (!preg_match(AUD_FORMATO, $accion) || !preg_match(AUD_FORMATO, $entidad)) {
            throw new LogicException('Acción o entidad de auditoría mal formada.');
        }
        $st = $this->db->prepare('SELECT correo FROM usuarios WHERE id = ?');
        $st->execute([$actorId]);
        $correo = $st->fetchColumn();
        if ($correo === false) {
            throw new LogicException("El usuario $actorId que actúa no existe.");
        }
        $this->db->prepare(
            'INSERT INTO auditoria (usuario_id, usuario_correo, accion, entidad, entidad_id, valor_anterior, valor_nuevo)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $actorId, (string)$correo, $accion, $entidad, $entidadId,
            aud_json(aud_sin_sensibles($anterior)), aud_json(aud_sin_sensibles($nuevo)),
        ]);
    }
}

const AUD_FORMATO = '/^[a-z][a-z0-9_.]{1,59}$/';
const AUD_POR_PAGINA = 20;
const AUD_MAX_POR_PAGINA = 100;
/** Partes de un nombre de campo que nunca se guardan (RF-AUD-05): contraseñas, hashes, códigos y tokens. */
const AUD_CAMPOS_SENSIBLES = ['password', 'contrasena', 'contraseña', 'hash', 'codigo', 'código', 'token', 'secreto', 'clave'];

/** El registrador de auditoría para una conexión. */
function aud_registro(PDO $db): RegistroAuditoria
{
    return new AuditoriaMysql($db);
}

/**
 * RF-AUD-05: quita (en cualquier nivel) los campos cuyo nombre indica un dato secreto.
 * Único filtro: toda escritura pasa por aquí.
 */
function aud_sin_sensibles(array $valores): array
{
    $limpio = [];
    foreach ($valores as $clave => $valor) {
        $nombre = mb_strtolower((string)$clave);
        foreach (AUD_CAMPOS_SENSIBLES as $sensible) {
            if (str_contains($nombre, $sensible)) {
                continue 2;
            }
        }
        $limpio[$clave] = is_array($valor) ? aud_sin_sensibles($valor) : $valor;
    }
    return $limpio;
}

function aud_json(array $valores): string
{
    // Un objeto vacío ({}) indica "no existía" o "ya no existe"; nunca NULL (RF-AUD-01).
    return $valores === [] ? '{}' : json_encode($valores, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}

/**
 * RF-AUD-07: consulta del historial. Solo Administrador, también si se llama directo (RD-06).
 * $filtros: usuario_id, entidad, desde, hasta (AAAA-MM-DD, ambos incluidos), pagina, por_pagina.
 * Un filtro inválido lanza AuditoriaError 422 con un mensaje propio (RD-07, RD-08).
 */
function aud_consultar(PDO $db, string $rolActor, array $filtros): array
{
    if ($rolActor !== 'administrador') {
        throw new AuditoriaError('Solo un Administrador puede consultar el historial de auditoría.', 403);
    }
    $donde = [];
    $params = [];

    $usuario = trim((string)($filtros['usuario_id'] ?? ''));
    if ($usuario !== '') {
        if (!ctype_digit($usuario) || (int)$usuario < 1) {
            throw new AuditoriaError('El filtro usuario debe ser el id numérico de un usuario.', 422);
        }
        $donde[] = 'usuario_id = ?';
        $params[] = (int)$usuario;
    }

    $entidad = trim((string)($filtros['entidad'] ?? ''));
    if ($entidad !== '') {
        if (!preg_match(AUD_FORMATO, $entidad)) {
            throw new AuditoriaError('El filtro entidad no es válido.', 422);
        }
        $donde[] = 'entidad = ?';
        $params[] = $entidad;
    }

    $desde = trim((string)($filtros['desde'] ?? ''));
    $hasta = trim((string)($filtros['hasta'] ?? ''));
    $fDesde = $desde !== '' ? aud_fecha($desde, 'desde') : null;
    $fHasta = $hasta !== '' ? aud_fecha($hasta, 'hasta') : null;
    if ($fDesde && $fHasta && $fDesde > $fHasta) {
        throw new AuditoriaError("La fecha 'desde' no puede ser posterior a 'hasta'.", 422);
    }
    if ($fDesde) {
        $donde[] = 'creado_en >= ?';
        $params[] = $fDesde->format('Y-m-d 00:00:00');
    }
    if ($fHasta) {
        // El último día queda incluido: creado_en < hasta + 1 día.
        $donde[] = 'creado_en < ?';
        $params[] = $fHasta->modify('+1 day')->format('Y-m-d 00:00:00');
    }

    $pagina = aud_entero($filtros['pagina'] ?? '', 1, PHP_INT_MAX, 1, 'pagina');
    $porPagina = aud_entero($filtros['por_pagina'] ?? '', 1, AUD_MAX_POR_PAGINA, AUD_POR_PAGINA, 'por_pagina');

    $sqlDonde = $donde ? ' WHERE ' . implode(' AND ', $donde) : '';
    $st = $db->prepare("SELECT COUNT(*) FROM auditoria$sqlDonde");
    $st->execute($params);
    $total = (int)$st->fetchColumn();

    $st = $db->prepare(
        "SELECT id, usuario_id, usuario_correo, accion, entidad, entidad_id, valor_anterior, valor_nuevo, creado_en
         FROM auditoria$sqlDonde ORDER BY creado_en DESC, id DESC LIMIT $porPagina OFFSET " . (($pagina - 1) * $porPagina)
    );
    $st->execute($params);
    $registros = array_map(static function (array $r): array {
        $r['id'] = (int)$r['id'];
        $r['usuario_id'] = (int)$r['usuario_id'];
        $r['entidad_id'] = (int)$r['entidad_id'];
        $r['valor_anterior'] = json_decode((string)$r['valor_anterior'], true) ?: new stdClass();
        $r['valor_nuevo'] = json_decode((string)$r['valor_nuevo'], true) ?: new stdClass();
        return $r;
    }, $st->fetchAll(PDO::FETCH_ASSOC));

    return [
        'filtros' => ['usuario_id' => $usuario, 'entidad' => $entidad, 'desde' => $desde, 'hasta' => $hasta],
        'pagina' => $pagina,
        'por_pagina' => $porPagina,
        'total' => $total,
        'paginas' => max(1, (int)ceil($total / $porPagina)),
        'registros' => $registros,
    ];
}

/** Entidades con registros, para el selector de la interfaz. */
function aud_entidades(PDO $db): array
{
    return $db->query('SELECT DISTINCT entidad FROM auditoria ORDER BY entidad')->fetchAll(PDO::FETCH_COLUMN);
}

function aud_fecha(string $valor, string $nombre): DateTimeImmutable
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
        throw new AuditoriaError("Indica '$nombre' como una fecha válida con formato AAAA-MM-DD.", 422);
    }
    return new DateTimeImmutable($valor);
}

function aud_entero(mixed $valor, int $min, int $max, int $defecto, string $nombre): int
{
    $valor = trim((string)(is_scalar($valor) ? $valor : 'x'));
    if ($valor === '') {
        return $defecto;
    }
    if (!ctype_digit($valor) || strlen($valor) > 9 || (int)$valor < $min || (int)$valor > $max) {
        throw new AuditoriaError("El valor de '$nombre' no es válido.", 422);
    }
    return (int)$valor;
}
