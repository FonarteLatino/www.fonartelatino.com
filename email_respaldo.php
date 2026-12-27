<?php
require_once 'lib/mailer.php';
require_once 'configuraciones_email.php';

$correo = $email_respaldo ?? ($respaldo_mail_usuario ?? '');

$cuerpo= '

Nombre: '.utf8_decode($_POST['nombre'] ?? '').'<br />
Email: '.($_POST['email'] ?? '').'<br />
Telefono: '.($_POST['tel'] ?? '').'<br />
Asunto: '.($_POST['asunto'] ?? '').'<br />

';

return enviarCorreo($correo, $asunto, $cuerpo, [
    'smtp_secure' => 'ssl',
]);
?>
