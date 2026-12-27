<?php
require_once 'lib/mailer.php';
require_once 'configuraciones_email.php';
require_once 'rutas_absolutas.php';

$correo=$_POST['email'];

$cuerpo= '

Gracias por enviar tus comentarios, nos pondremos en contacto contigo lo antes posible


';

return enviarCorreo($correo, $asunto5, $cuerpo);
?>

