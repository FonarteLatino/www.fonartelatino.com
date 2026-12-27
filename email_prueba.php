<?php
require_once 'lib/mailer.php';
require_once 'configuraciones_email.php';
require_once 'rutas_absolutas.php';

$cuerpo= '

<div class="col-sm-12" style="text-align:center;background-color: #eee;padding-top: 10px; padding-bottom: 10px;">
<img src="img/fonarte-logo.png" width="80" height="75" alt="Fonarte Latino"><br>
</div>

<div class="col-sm-12" style="text-align:center;padding-top: 10px; padding-bottom: 10px;">
<h2>&#161;PEDIDO NUEVOjavier prueba!</h2><br />

</div>




';

return enviarCorreo('j.garcia.e1987@gmail.com', 'qwerty', $cuerpo, [
    'host' => 'sub4.mail.dreamhost.com',
    'port' => 587,
    'username' => 'no-reply@fonartelatino.com',
    'password' => 'fon010117lat',
]);
?>
