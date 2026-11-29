<?php
// Procesador independiente de la cola de correos (RF-NOT-09).
// Uso: php bin/enviar_correos.php            procesa todos los pendientes
//      php bin/enviar_correos.php --id=N     procesa solo el correo N (si está pendiente)
require_once __DIR__ . '/../src/cola.php';
require_once __DIR__ . '/../src/correo_plantilla.php';
require_once __DIR__ . '/../vendor-manual/PHPMailer/src/Exception.php';
require_once __DIR__ . '/../vendor-manual/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/../vendor-manual/PHPMailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;

$soloId = null;
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--id=(\d+)$/', $arg, $m)) {
        $soloId = (int)$m[1];
    } else {
        fwrite(STDERR, "Argumento no reconocido: $arg\nUso: php bin/enviar_correos.php [--id=N]\n");
        exit(2);
    }
}

// RF-NOT-13: las credenciales solo se leen de variables de entorno.
$host = (string)env('SMTP_HOST', '');
if ($host === '') {
    echo "SMTP_HOST no está definido: no se procesa la cola. Los correos siguen pendientes.\n";
    exit(0);
}

$enviar = static function (array $c) use ($host): void {
    $puerto = (int)env('SMTP_PORT', '587');

    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $host;
    $mail->Port = $puerto;
    $mail->SMTPAuth = env('SMTP_USER', '') !== '';
    $mail->Username = (string)env('SMTP_USER', '');
    $mail->Password = (string)env('SMTP_PASS', '');
    // Puerto 465 usa SSL directo; el resto (587) usa STARTTLS.
    $mail->SMTPSecure = ($puerto === 465)
        ? PHPMailer::ENCRYPTION_SMTPS
        : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Timeout = 15;
    $mail->CharSet = 'UTF-8';

    // Solo para desarrollo: si el entorno intercepta el tráfico SSL,
    // poner SMTP_VERIFY_SSL=false en el .env. Por defecto la verificación está activa.
    if (strtolower(trim((string)env('SMTP_VERIFY_SSL', 'true'))) === 'false') {
        $mail->SMTPOptions = [
            'ssl' => [
                'verify_peer'       => false,
                'verify_peer_name'  => false,
                'allow_self_signed' => true,
            ],
        ];
    }

    // Remitente: SMTP_FROM, si no SMTP_USER, si no una dirección local genérica.
    $remitente = env('SMTP_FROM') ?? env('SMTP_USER') ?? 'no-responder@gestor-tareas.local';
    $mail->setFrom($remitente, 'Trazo');
    $mail->addAddress($c['destinatario']);
    $mail->Subject = $c['asunto'];
    // Plantilla con la marca; el texto plano original va como alternativa.
    $mail->isHTML(true);
    $mail->Body = correo_html($c['asunto'], $c['cuerpo']);
    $mail->AltBody = $c['cuerpo'] . "\n\n--\nTrazo · " . CORREO_PROPIEDAD . "\n";
    $mail->send();
};

$r = cola_procesar(db(), $enviar, $soloId);

foreach ($r['detalle'] as $d) {
    if ($d['resultado'] === 'enviado') {
        echo "Correo {$d['id']}: enviado a {$d['destinatario']}\n";
    } else {
        echo "Correo {$d['id']}: no se pudo enviar a {$d['destinatario']} (intento {$d['intentos']} de "
           . COLA_MAX_INTENTOS . "). Queda {$d['resultado']}.\n";
        echo "  Error: {$d['error']}\n";
    }
}
echo "Listo. Enviados: {$r['enviados']}. Se reintentarán: {$r['reintentar']}. Fallidos: {$r['fallidos']}.\n";
