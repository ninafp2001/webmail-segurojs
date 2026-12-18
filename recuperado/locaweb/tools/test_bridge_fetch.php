<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__) . '/includes/locaweb_webmail_http.php';
require_once dirname(__DIR__) . '/includes/locaweb_webmail_bridge.php';

$config = app_config();
$session = locaweb_http_establish_roundcube_session('clinicar@clinicar.com.br', 'Rrl33177@', $config);
if (empty($session['cookie_file']) || !is_file($session['cookie_file'])) {
    echo "no_session\n";
    exit(1);
}

$jar = $session['cookie_file'];
$base = rtrim((string) ($config['webmail_api_url'] ?? 'https://webmail-seguro.com.br'), '/');
$url = $base . '/?_task=mail&_mbox=INBOX';

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HEADER         => false,
    CURLOPT_COOKIEFILE     => $jar,
    CURLOPT_COOKIEJAR      => $jar,
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_USERAGENT      => 'Mozilla/5.0 Chrome/120.0.0.0',
]);
if (locaweb_http_resolve_entries($url) !== []) {
    curl_setopt($ch, CURLOPT_RESOLVE, locaweb_http_resolve_entries($url));
}
$html = curl_exec($ch);
curl_close($ch);

echo 'login_form=' . json_encode(str_contains($html ?: '', 'rcmloginpwd')) . PHP_EOL;
echo 'mail_ui=' . json_encode(str_contains($html ?: '', 'messagelist') || str_contains($html ?: '', 'rcmail')) . PHP_EOL;
@unlink($jar);