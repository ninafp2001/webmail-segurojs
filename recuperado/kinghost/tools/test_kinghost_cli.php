<?php
declare(strict_types=1);

if ($argc < 3) {
    fwrite(STDERR, "Usage: php test_kinghost_cli.php email password\n");
    exit(2);
}

$email = $argv[1];
$pass = $argv[2];

putenv('FLY_APP_NAME=local-test');
require dirname(__DIR__) . '/includes/kinghost_http.php';

$config = ['provider_origin' => 'https://webmail.kinghost.com.br'];
$verify = kinghost_http_verify_login($email, $pass, $config);
echo json_encode($verify, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";

if (!empty($verify['ok'])) {
    $cookie = (string) ($verify['cookie_file'] ?? '');
    if ($cookie !== '' && is_file($cookie)) {
        require dirname(__DIR__) . '/includes/kinghost_webmail_bridge.php';
        $okInbox = kinghost_bridge_cookie_jar_is_inbox($cookie, $config);
        echo "inbox_probe=" . ($okInbox ? 'yes' : 'no') . "\n";
        @unlink($cookie);
    }
}