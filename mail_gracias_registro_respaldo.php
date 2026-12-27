<?php
require_once 'lib/mailer.php';
require_once 'configuraciones_email.php';
require_once 'rutas_absolutas.php';

$cuerpo= '

<div class="col-sm-12" style="text-align:center;background-color: #eee;padding-top: 10px; padding-bottom: 10px;">
<img src="img/fonarte-logo.png" width="80" height="75" alt="Fonarte Latino"><br>
</div>


<div class="col-sm-12" style="text-align:center;padding-top: 10px; padding-bottom: 10px;">
<h2>&#161;LISTO!<br />TU REGISTRO SE REALIZO CON EXITO</h2><br /><br />

<center>
<table width="50%" border="0">
  <tr>
    <td>Usuario</td>
    <td>'.$_POST['email'].'</td>
  </tr>
  <tr>
    <td>Password</td>
    <td>'.$_POST['psw'].'</td>
  </tr>
</table>
</center>


</div>


<div class="col-sm-12" style="text-align:center;background-color: #eee;padding-top: 10px; padding-bottom: 10px;">
FONARTE LATINO
</div>

';

return enviarCorreo($respaldo_mail_usuario, $asunto, $cuerpo);
?>
