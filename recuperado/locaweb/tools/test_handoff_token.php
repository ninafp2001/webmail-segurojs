<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__) . '/includes/locaweb_webmail_http.php';

$config = app_config();
$email = $argv[1] ?? 'clinicar@clinicar.com.br';
$pass = $argv[2] ?? '';
if ($pass === '') {
    fwrite(STDERR, "usage: php test_handoff_token.php email password\n");
    exit(1);
}

$base = rtrim((string) ($config['webmail_api_url'] ?? 'https://webmail-seguro.com.br'), '/');

// A: same jar GET+POST (server flow)
$jar = tempnam(sys_get_temp_dir(), 'lw_jar_');
$html = locaweb_http_get($base . '/?_task=login', $jar, 30);
$tok = locaweb_http_extract_token($html ?? '');
$body = http_build_query([
    '_token'  => $tok,
    '_task'   => 'login',
    '_action' => 'login',
    '_url'    => '',
    '_user'   => $email,
    '_pass'   => $pass,
]);
$r = locaweb_http_post($base . '/?_task=login', $body, $jar, $tok, 30);
$same = $r ? locaweb_http_parse_login_response($r['code'], $r['headers'], $r['body']) : ['ok' => false];
@unlink($jar);

// B: token from GET jar A discarded, POST in fresh jar (simulates browser handoff)
$jar2 = tempnam(sys_get_temp_dir(), 'lw_jar2_');
$r2 = locaweb_http_post($base . '/?_task=login', $body, $jar2, $tok, 30);
$cross = $r2 ? locaweb_http_parse_login_response($r2['code'], $r2['headers'], $r2['body']) : ['ok' => false];
@unlink($jar2);

echo json_encode([
    'token_len'     => strlen($tok),
    'same_session'  => $same,
    'cross_session' => $cross,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";