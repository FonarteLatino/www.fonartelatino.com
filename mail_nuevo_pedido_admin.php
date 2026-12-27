<?php
require_once 'lib/mailer.php';
require_once 'configuraciones_email.php';
require_once 'rutas_absolutas.php';

$asunto4 .="-".$tipo;

$cuerpo= '

<div class="col-sm-12" style="text-align:center;background-color: #eee;padding-top: 10px; padding-bottom: 10px;">
<img src="img/fonarte-logo.png" width="80" height="75" alt="Fonarte Latino"><br>
</div>

<div class="col-sm-12" style="text-align:center;padding-top: 10px; padding-bottom: 10px;">
<h2>&#161;PEDIDO NUEVO!</h2><br />

<h1>PEDIDO #'.$_SESSION['PEDIDO_NUEVO'].'</h1>
</div>




';

return enviarCorreo($correo_admin, $asunto4, $cuerpo, [
    'bcc' => [$correo_copia, $respaldo_mail_admin],
]);
?>
