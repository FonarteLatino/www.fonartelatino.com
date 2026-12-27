<?php
require_once 'lib/mailer.php';

$correo = 'j.garcia.e1987@gmail.com';

$cabecera= "imprime los 10 primeros numeros ";

$numeros=0;
for($i=1;$i<=10;$i++)
{
	$i;

$arreglo = array(
    "foo" => "bar",
    "bar" => "foo",
);

var_dump($arreglo);

}

$pie=" fin de email";

return enviarCorreo($correo, 'PRUEBA PHP EN CORREO', $cuerpo ?? '', [
    'host' => 'smtp.gmail.com',
    'port' => 465,
    'smtp_secure' => 'ssl',
    'username' => 'javier.garcia@axisdigital.com.mx',
    'password' => '6arcia3.',
    'from' => 'javier.garcia@axisdigital.com.mx',
    'from_name' => 'Contacto Fonarte',
]);
?>
