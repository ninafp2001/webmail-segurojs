<?php
declare(strict_types=1);

if ($argc < 3) {
    exit(2);
}

require dirname(__DIR__) . '/includes/kinghost_http.php';
require dirname(__DIR__) . '/includes/kinghost_webmail_bridge.php';

$config = ['provider_origin' => 'https://webmail.kinghost.com.br'];
$base = kinghost_webmail_base($config);
$url = $base . '/processa_login.php';
$postBody = http_build_query([
    'login_username' => strtolower(trim($argv[1])),
    'secretkey'      => $argv[2],
    'domain'         => '',
    'captcha'        => '',
]);
$ch = curl_init($url);
curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $postBody, CURLOPT_RETURNTRANSFER => true]);
$rawBody = curl_exec($ch);
curl_close($ch);
$bootstrap = kinghost_login_bootstrap_html(is_string($rawBody) ? $rawBody : '');
preg_match_all('/<input\b[^>]*>/i', $bootstrap, $ins);
echo 'bootstrap_inputs=' . count($ins[0]) . ' has_form=' . (str_contains($bootstrap, 'wm_login') ? 'yes' : 'no') . "\n";

$jar = tempnam(sys_get_temp_dir(), 'kh_flow_');
$r = kinghost_http_post_login($argv[1], $argv[2], $config, $jar);
echo 'login=' . (!empty($r['ok']) ? 'ok' : 'fail') . "\n";
$base = kinghost_webmail_base($config);
foreach (['/roundcube/?_task=mail&_mbox=INBOX', '/roundcube/'] as $p) {
    $html = kinghost_http_get($base . $p, $jar, 30);
    $snip = is_string($html) ? substr(preg_replace('/\s+/', ' ', $html), 0, 220) : '';
    echo $p . ' len=' . (is_string($html) ? strlen($html) : 0) . ' login_form=' . (is_string($html) && kinghost_html_is_webmail_login_form($html) ? 'yes' : 'no') . ' inbox=' . (is_string($html) && kinghost_html_looks_like_webmail_inbox($html) ? 'yes' : 'no') . "\n";
    echo $snip . "\n";
}
echo 'probe=' . (kinghost_bridge_cookie_jar_is_inbox($jar, $config) ? 'yes' : 'no') . "\n";
@unlink($jar);