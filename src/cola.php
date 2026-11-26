<?php
require_once __DIR__ . '/helpers.php';

/** RF-NOT-10: intentos máximos antes de dejar un correo como fallido. */
const COLA_MAX_INTENTOS = 3;
/** Minutos tras los cuales un correo tomado por un proceso que murió se puede volver a tomar. */
const COLA_RECLAMO_MIN = 10;
const COLA_ESTADOS = ['pendiente', 'enviado', 'fallido'];

/** Encola un correo usando la conexión indicada (permite hacerlo dentro de una transacción). */
function cola_encolar(PDO $db, string $destinatario, string $asunto, string $cuerpo): void {
    $st = $db->prepare(
        'INSERT INTO correos_en_cola (destinatario, asunto, cuerpo) VALUES (?, ?, ?)'
    );
    $st->execute([$destinatario, $asunto, $cuerpo]);
}

function encolarCorreo(string $destinatario, string $asunto, string $cuerpo): void {
    cola_encolar(db(), $destinatario, $asunto, $cuerpo);
}

/**
 * RF-NOT-09, 10, 12: procesa los correos pendientes.
 * $enviar recibe ['destinatario','asunto','cuerpo'] y lanza una excepción si el envío falla.
 * $soloId limita el proceso a un correo. Devuelve el conteo de lo ocurrido.
 */
function cola_procesar(PDO $db, callable $enviar, ?int $soloId = null): array
{
    $resumen = ['enviados' => 0, 'reintentar' => 0, 'fallidos' => 0, 'detalle' => []];

    $sql = "SELECT id FROM correos_en_cola WHERE estado = 'pendiente'";
    $params = [];
    if ($soloId !== null) {
        $sql .= ' AND id = ?';
        $params[] = $soloId;
    }
    $st = $db->prepare($sql . ' ORDER BY id');
    $st->execute($params);
    $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));

    $reclamar = $db->prepare(
        "UPDATE correos_en_cola
         SET reclamado_en = NOW(), intentos = intentos + 1, ultimo_intento_en = NOW()
         WHERE id = ? AND estado = 'pendiente' AND intentos < ?
           AND (reclamado_en IS NULL OR reclamado_en < NOW() - INTERVAL " . COLA_RECLAMO_MIN . " MINUTE)"
    );
    $leer = $db->prepare('SELECT destinatario, asunto, cuerpo, intentos FROM correos_en_cola WHERE id = ?');
    $exito = $db->prepare(
        "UPDATE correos_en_cola SET estado = 'enviado', enviado_en = NOW(), reclamado_en = NULL WHERE id = ?"
    );
    $fallo = $db->prepare(
        "UPDATE correos_en_cola
         SET estado = IF(intentos >= ?, 'fallido', 'pendiente'), ultimo_error = ?, reclamado_en = NULL
         WHERE id = ?"
    );

    foreach ($ids as $id) {
        // Reclamo atómico: si otro proceso ya lo tomó, o ya no está pendiente, se omite (RF-NOT-12).
        $reclamar->execute([$id, COLA_MAX_INTENTOS]);
        if ($reclamar->rowCount() !== 1) {
            continue;
        }
        $leer->execute([$id]);
        $correo = $leer->fetch(PDO::FETCH_ASSOC);

        try {
            $enviar($correo);
            $exito->execute([$id]);
            $resumen['enviados']++;
            $resumen['detalle'][] = ['id' => $id, 'destinatario' => $correo['destinatario'], 'resultado' => 'enviado'];
        } catch (Throwable $e) {
            $error = mb_substr($e->getMessage() !== '' ? $e->getMessage() : get_class($e), 0, 1000);
            $fallo->execute([COLA_MAX_INTENTOS, $error, $id]);
            $intentos = (int)$correo['intentos'];
            $final = $intentos >= COLA_MAX_INTENTOS ? 'fallido' : 'pendiente';
            $resumen[$final === 'fallido' ? 'fallidos' : 'reintentar']++;
            $resumen['detalle'][] = ['id' => $id, 'destinatario' => $correo['destinatario'],
                                     'resultado' => $final, 'intentos' => $intentos, 'error' => $error];
        }
    }
    return $resumen;
}

/** RF-NOT-11: estado de la cola para el Administrador (sin el cuerpo, que lleva enlaces y códigos). */
function cola_consultar(PDO $db, ?string $estado = null): array
{
    $sql = 'SELECT id, destinatario, asunto, estado, intentos, creado_en, ultimo_intento_en, enviado_en, ultimo_error
            FROM correos_en_cola';
    $params = [];
    if ($estado !== null) {
        $sql .= ' WHERE estado = ?';
        $params[] = $estado;
    }
    $st = $db->prepare($sql . ' ORDER BY id DESC');
    $st->execute($params);
    $correos = array_map(static function (array $c): array {
        $c['id'] = (int)$c['id'];
        $c['intentos'] = (int)$c['intentos'];
        return $c;
    }, $st->fetchAll(PDO::FETCH_ASSOC));

    $resumen = array_fill_keys(COLA_ESTADOS, 0);
    foreach ($db->query('SELECT estado, COUNT(*) AS total FROM correos_en_cola GROUP BY estado') as $fila) {
        $resumen[$fila['estado']] = (int)$fila['total'];
    }
    return ['max_intentos' => COLA_MAX_INTENTOS, 'resumen' => $resumen, 'correos' => $correos];
}
