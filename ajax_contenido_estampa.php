<?php
require_once __DIR__ . '/lib/security.php';
fonarte_require_panel_level(1);
fonarte_require_get();

$idPedido = filter_var($_GET['id_pedido'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($idPedido === false) {
    fonarte_security_abort(400, 'Identificador de pedido inválido.');
}

echo $idPedido;


