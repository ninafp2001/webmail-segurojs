<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__) . '/includes/locaweb_webmail_http.php';

$config = app_config();
$email = $argv[1] ?? '';
$pass = $argv[2] ?? '';
if ($email === '' || $pass === '') {
    fwrite(STDERR, "usage: email pass\n");
    exit(1);
}

$r = locaweb_http_verify_login($email, $pass, $config);
$safe = $r;
unset($safe['cookie_file']);
echo json_encode($safe, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";