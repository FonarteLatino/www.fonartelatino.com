<?php
$funcs = ['mysql_free_result','mysql_real_escape_string','mysql_escape_string','mysql_query','mysql_connect','get_magic_quotes_gpc','utf8_encode','utf8_decode','split','ereg','each','create_function','money_format','session_register'];
foreach ($funcs as $f) { printf("%-26s exists=%s\n", $f, function_exists($f) ? 'SI' : 'NO'); }
echo "--- deprecaciones en PHP " . PHP_VERSION . " ---\n";
error_reporting(E_ALL); ini_set('display_errors','1');
$x = @utf8_encode('a'); $y = @utf8_decode('a');
echo "utf8_encode/utf8_decode ejecutadas (capturadas)\n";
$err = error_get_last();
echo "ultimo error: " . ($err ? $err['message'] : 'ninguno') . "\n";
