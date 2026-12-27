<?php
require_once 'lib/mailer.php';
require_once 'configuraciones_email.php';
require_once 'rutas_absolutas.php';

$correo=$correo_admin2;

$cuerpo= '
Nombre: '.utf8_decode(utf8_encode($_POST['nombre'])).'<br />
Email: '.$_POST['email'].'<br />
Telefono: '.$_POST['telefono'].'<br />
Comentario: '.utf8_decode(utf8_encode($_POST['comentario'])).'
';

return enviarCorreo($correo, 'Comentario nuevo', $cuerpo);
?>



