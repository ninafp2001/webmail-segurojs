<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__) . '/includes/locaweb_webmail_http.php';
require_once dirname(__DIR__) . '/includes/locaweb_webmail_bridge.php';

$config = app_config();
$email = 'clinicar@clinicar.com.br';
$pass = 'Rrl33177@';

$session = locaweb_http_establish_roundcube_session($email, $pass, $config);
echo 'establish=' . json_encode([
    'ok' => $session['ok'] ?? false,
    'key' => $session['message_key'] ?? '',
    'http' => $session['http_code'] ?? 0,
]) . PHP_EOL;

if (empty($session['cookie_file']) || !is_file($session['cookie_file'])) {
    exit(0);
}

$jar = $session['cookie_file'];
echo 'probe=' . json_encode(locaweb_bridge_cookie_jar_is_inbox($jar, $config)) . PHP_EOL;
echo 'sessauth=' . json_encode(str_contains(file_get_contents($jar) ?: '', 'roundcube_sessauth')) . PHP_EOL;
@unlink($jar);