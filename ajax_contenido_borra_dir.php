<?php
require_once __DIR__ . '/lib/security.php';
fonarte_require_customer_session();
fonarte_require_get_post_with_csrf();

$idUsuario = (int) $_SESSION['USUARIO_ECOMMERCE']['id'];
$idDireccion = filter_var($_GET['id_dir'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($idDireccion === false) {
	fonarte_security_abort(400, 'Identificador de dirección inválido.');
}
require_once('Connections/conexion.php');
?>
<?php
if (!function_exists("GetSQLValueString")) {
function GetSQLValueString($theValue, $theType, $theDefinedValue = "", $theNotDefinedValue = "") 
{
  if (PHP_VERSION < 6) {
    $theValue = get_magic_quotes_gpc() ? stripslashes($theValue) : $theValue;
  }

  $theValue = function_exists("mysqli_real_escape_string") ? mysqli_real_escape_string($theValue) : mysqli_escape_string($theValue);

  switch ($theType) {
    case "text":
      $theValue = ($theValue != "") ? "'" . $theValue . "'" : "NULL";
      break;    
    case "long":
    case "int":
      $theValue = ($theValue != "") ? intval($theValue) : "NULL";
      break;
    case "double":
      $theValue = ($theValue != "") ? doubleval($theValue) : "NULL";
      break;
    case "date":
      $theValue = ($theValue != "") ? "'" . $theValue . "'" : "NULL";
      break;
    case "defined":
      $theValue = ($theValue != "") ? $theDefinedValue : $theNotDefinedValue;
      break;
  }
  return $theValue;
}
}


?>
<?php
mysqli_select_db($conexion,$database_conexion);
$query_Direccion = "SELECT * FROM direcciones WHERE id=".$idDireccion." AND id_usr=".$idUsuario;
$Direccion  = mysqli_query($conexion,$query_Direccion) or die(mysqli_error($conexion));
$row_Direccion  = mysqli_fetch_assoc($Direccion );
$totalRows_Direccion  = mysqli_num_rows($Direccion );
if (!$row_Direccion) {
	fonarte_security_abort(404, 'La dirección no existe o no pertenece a la cuenta.');
}

if(isset($_POST['query_delete'])  and ($_POST['query_delete']==1))
{
	
	$deleteSQL = "DELETE FROM direcciones WHERE id=".$idDireccion." AND id_usr=".$idUsuario;
	
	mysqli_select_db($conexion,$database_conexion);
	$Result1 = mysqli_query($conexion,$deleteSQL) or die(mysqli_error($conexion));
	
	$deleteGoTo = "direcciones_envio.php?alerta=204";
	if (isset($_SERVER['QUERY_STRING'])) {
	$deleteGoTo .= (strpos($deleteGoTo, '?')) ? "&" : "?";
	$deleteGoTo .= $_SERVER['QUERY_STRING'];
	}
	?><script type="text/javascript">window.location="<?php echo $deleteGoTo; ?>";</script><?php

}

?>
<div class="modal-header">
    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
    <h4 class="modal-title" id="myModalLabel" style="color:#F00;"># <?php echo $idDireccion; ?> &#191;Seguro deseas eliminar esta direcci&oacute;n?</h4>
</div>



<div class="modal-body">

 <?php
                
echo "CALLE: ".utf8_encode(utf8_decode($row_Direccion['calle']));
echo "<br>COLONIA: ".utf8_encode(utf8_decode($row_Direccion['colonia']));
echo "<br>DELEGACION O MUNICIPIO: ".utf8_encode(utf8_decode($row_Direccion['muni_dele'])).", ".utf8_encode(utf8_decode($row_Direccion['n_ext'])).", ".utf8_encode(utf8_decode($row_Direccion['n_int']));
echo "<br>PAIS: ".utf8_encode(utf8_decode($row_Direccion['pais']));
echo "<br> ESTADO: ".utf8_encode(utf8_decode($row_Direccion['estado']));
echo "<br> CP: ".$row_Direccion['cp'];
echo "<br>ENTRE LA CALLE ".utf8_encode(utf8_decode($row_Direccion['entre_calle_1']))." Y LA CALLE ".utf8_encode(utf8_decode($row_Direccion['entre_calle_2']));
echo "<br>PARA: ".utf8_encode(utf8_decode($row_Direccion['nombre_recibe']));
echo "<br>TELEFONO: ".utf8_encode(utf8_decode($row_Direccion['tel_recibe']));

?>
                


</div>


<form action="ajax_contenido_borra_dir.php?id_dir=<?php echo $idDireccion; ?>" method="post">
<div class="modal-footer">
    <button type="button" class="btn btn-default" data-dismiss="modal"><i class="fa fa-times" aria-hidden="true"></i>&nbsp;No</button>
    <input type="hidden" name="query_delete" value="1">
    <input type="hidden" name="id_dir" value="<?php echo $idDireccion; ?>">
    <?php echo fonarte_csrf_field(); ?>
    <button type="submit" class="btn btn-primary" style="background-color:#F00; border:#F00;"><i class="fa fa-check" aria-hidden="true"></i>&nbsp;Si</button>
</div>
</form>