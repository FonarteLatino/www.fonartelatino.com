<?php
require_once 'lib/mailer.php';
require_once 'configuraciones_email.php';
require_once 'rutas_absolutas.php';

if(isset($_GET['id_pedido']))
{
	$id_ped=$_GET['id_pedido'];//viene de ajax_contenido_ticket.php
}
else
{
	$id_ped=$_SESSION['PEDIDO_NUEVO'];//viene de pago_paypal.php
	
	
}

$cuerpo= '

<div class="col-sm-12" style="text-align:center;background-color: #eee;padding-top: 10px; padding-bottom: 10px;">
<img src="img/fonarte-logo.png" width="80" height="75" alt="Fonarte Latino"><br>
</div>

<div class="col-sm-12" style="text-align:center;padding-top: 10px; padding-bottom: 10px;">
<h2>&#161;GRACIAS!</h2><br />FINALIZA TU PAGO A TRAV&Eacute;S DE PAYPAL YC<br />ENVIAREMOS TU PAQUETE A LA MAYOR BREVEDAD POSIBLE.

<h3>PEDIDO #'.$id_ped.'</h3>
</div>




<div class="col-sm-4" style="text-align:center;padding-top: 10px; padding-bottom: 10px;">
COMPRA <span style="color:#66BB6A; font-size:12px;">(LISTO)</span>
</div>

<div class="col-sm-4" style="text-align:center;padding-top: 10px; padding-bottom: 10px;">
PAGO <span style="color:#ff0; font-size:12px;">(EN PROCESO)</span>
</div>

<div class="col-sm-4" style="text-align:center;padding-top: 10px; padding-bottom: 10px;">
ENV&Iacute;O <span style="color:#000000; font-size:12px;">(PENDIENTE)</span>
</div>



';  

return enviarCorreo($correo_comprador, $asunto6, $cuerpo, [
    'bcc' => $respaldo_mail_admin,
]);
?>



