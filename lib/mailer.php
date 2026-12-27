<?php
/**
 * Envío centralizado de correo electrónico mediante PHPMailer 6.x (Paso 0.5).
 */

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/../vendor/autoload.php';

/**
 * Carga la configuración SMTP base en un ámbito aislado para no sobrescribir variables del llamador.
 *
 * @return array{host: string, port: int, username: string, password: string, from_name: string}
 */
function obtenerConfiguracionSmtp(): array
{
    require __DIR__ . '/../configuraciones_email.php';

    return [
        'host' => (string)($protocolo ?? ''),
        'port' => (int)($puerto ?? 587),
        'username' => (string)($de ?? ''),
        'password' => (string)($psw_de ?? ''),
        'from_name' => (string)($de_mascara ?? ''),
    ];
}

/**
 * Envía un correo HTML usando la configuración SMTP de configuraciones_email.php.
 *
 * @param string|array $destinatarios Correo o lista de correos destino.
 * @param string       $asunto        Asunto del mensaje.
 * @param string       $cuerpoHtml    Cuerpo HTML del mensaje.
 * @param array        $opciones      Opciones: cc, bcc, reply_to, smtp_secure,
 *                                    host, port, username, password, from, from_name,
 *                                    charset, debug, echo_error.
 * @return bool
 */
function enviarCorreo($destinatarios, string $asunto, string $cuerpoHtml, array $opciones = []): bool
{
    $smtp = obtenerConfiguracionSmtp();

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->SMTPDebug = (int)($opciones['debug'] ?? 0);
        $mail->Debugoutput = 'html';
        $mail->Host = (string)($opciones['host'] ?? $smtp['host']);
        $mail->Port = (int)($opciones['port'] ?? $smtp['port']);

        if (!empty($opciones['smtp_secure'])) {
            $mail->SMTPSecure = (string)$opciones['smtp_secure'];
        }

        $mail->SMTPAuth = true;
        $mail->Username = (string)($opciones['username'] ?? $smtp['username']);
        $mail->Password = (string)($opciones['password'] ?? $smtp['password']);
        $mail->CharSet = (string)($opciones['charset'] ?? 'UTF-8');

        $fromEmail = (string)($opciones['from'] ?? $smtp['username']);
        $fromName = (string)($opciones['from_name'] ?? $smtp['from_name']);
        $mail->setFrom($fromEmail, $fromName);

        if (!empty($opciones['reply_to'])) {
            $replyTo = trim((string)$opciones['reply_to']);
            if ($replyTo !== '' && PHPMailer::validateAddress($replyTo)) {
                $mail->addReplyTo($replyTo);
            }
        }

        $listaPara = is_array($destinatarios) ? $destinatarios : [$destinatarios];
        $tieneDestinatario = false;
        foreach ($listaPara as $correo) {
            $correo = trim((string)$correo);
            if ($correo !== '' && PHPMailer::validateAddress($correo)) {
                $mail->addAddress($correo, '');
                $tieneDestinatario = true;
            }
        }

        if (!$tieneDestinatario) {
            throw new Exception('No se proporcionó ningún destinatario válido.');
        }

        if (!empty($opciones['cc'])) {
            $listaCc = is_array($opciones['cc']) ? $opciones['cc'] : [$opciones['cc']];
            foreach ($listaCc as $cc) {
                $cc = trim((string)$cc);
                if ($cc !== '' && PHPMailer::validateAddress($cc)) {
                    $mail->addCC($cc);
                }
            }
        }

        if (!empty($opciones['bcc'])) {
            $listaBcc = is_array($opciones['bcc']) ? $opciones['bcc'] : [$opciones['bcc']];
            foreach ($listaBcc as $bcc) {
                $bcc = trim((string)$bcc);
                if ($bcc !== '' && PHPMailer::validateAddress($bcc)) {
                    $mail->addBCC($bcc);
                }
            }
        }

        $mail->Subject = $asunto;
        $mail->msgHTML($cuerpoHtml);

        return $mail->send();
    } catch (Exception $e) {
        error_log('Error al enviar correo (' . $asunto . '): ' . $e->getMessage());
        if ($opciones['echo_error'] ?? true) {
            echo 'error al enviar ';
        }
        return false;
    }
}
