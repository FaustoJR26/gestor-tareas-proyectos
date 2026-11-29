<?php
declare(strict_types=1);

/**
 * Plantilla HTML de los correos (pieza del Core: no conoce ningún módulo).
 * Los mensajes siguen guardándose en texto plano en correos_en_cola; el procesador los envuelve
 * al enviarlos y manda también el texto plano como alternativa.
 * Sin imágenes externas (los clientes de correo las bloquean): la marca va como texto y estilos en línea.
 */

const CORREO_MARCA = 'trazo';
const CORREO_DESCRIPCION = 'Gestor de tareas por proyecto';
const CORREO_PROPIEDAD = 'Propiedad de Silverpro · Programación III · ITLA';

function correo_html(string $asunto, string $texto): string
{
    $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    // Texto escapado; los enlaces se vuelven botones o vínculos y los códigos largos se destacan.
    $parrafos = [];
    foreach (preg_split('/\R{2,}/', trim($texto)) as $bloque) {
        $linea = trim($bloque);
        if (preg_match('#^https?://\S+$#', $linea)) {
            $parrafos[] = '<p style="margin:24px 0;text-align:center;"><a href="' . $esc($linea) . '" '
                . 'style="display:inline-block;background:#3A6EA5;color:#ffffff;text-decoration:none;font-weight:600;'
                . 'padding:12px 24px;border-radius:8px;">Abrir enlace</a></p>'
                . '<p style="margin:0 0 16px;font-size:12px;color:#6B7079;word-break:break-all;">Si el botón no funciona, copia este enlace: '
                . $esc($linea) . '</p>';
        } elseif (preg_match('/^[a-f0-9]{32,}$/i', $linea)) {
            $parrafos[] = '<p style="margin:16px 0;padding:12px;background:#F4F5F7;border:1px solid #C9CCD3;border-radius:8px;'
                . 'font-family:Consolas,Menlo,monospace;font-size:13px;word-break:break-all;color:#0E0E10;">' . $esc($linea) . '</p>';
        } else {
            $html = nl2br($esc($linea), false);
            $html = preg_replace('#(https?://[^\s<]+)#', '<a href="$1" style="color:#3A6EA5;">$1</a>', $html);
            $parrafos[] = '<p style="margin:0 0 16px;line-height:1.55;">' . $html . '</p>';
        }
    }

    return '<!doctype html><html lang="es"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1"><title>' . $esc($asunto) . '</title></head>'
        . '<body style="margin:0;padding:0;background:#F4F5F7;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F4F5F7;padding:24px 12px;">'
        . '<tr><td align="center">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:12px;overflow:hidden;'
        . 'font-family:\'Segoe UI\',Arial,Helvetica,sans-serif;color:#1C1C21;font-size:15px;">'
        . '<tr><td style="background:#0E0E10;padding:20px 28px;">'
        . '<span style="display:inline-block;width:22px;height:22px;border:2px solid #C9CCD3;border-radius:7px;vertical-align:middle;'
        . 'text-align:center;line-height:22px;color:#7FA6D1;font-weight:700;font-size:15px;">&#10003;</span>'
        . '<span style="color:#F4F5F7;font-size:20px;font-weight:700;letter-spacing:.5px;vertical-align:middle;margin-left:10px;">' . CORREO_MARCA . '</span>'
        . '<div style="color:#C9CCD3;font-size:12px;margin-top:4px;">' . $esc(CORREO_DESCRIPCION) . '</div>'
        . '</td></tr>'
        . '<tr><td style="padding:28px;">'
        . '<h1 style="margin:0 0 20px;font-size:20px;color:#0E0E10;">' . $esc($asunto) . '</h1>'
        . implode('', $parrafos)
        . '</td></tr>'
        . '<tr><td style="padding:16px 28px;border-top:1px solid #E5E7EB;font-size:12px;color:#6B7079;text-align:center;">'
        . 'Este correo lo envió ' . CORREO_MARCA . ' automáticamente; no respondas a este mensaje.<br>'
        . '<span style="letter-spacing:2px;">SILVERPRO</span> · ' . $esc(CORREO_PROPIEDAD)
        . '</td></tr></table></td></tr></table></body></html>';
}
