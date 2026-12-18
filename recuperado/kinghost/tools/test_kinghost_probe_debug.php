<?php
declare(strict_types=1);

if ($argc < 3) {
    exit(2);
}

require dirname(__DIR__) . '/includes/kinghost_http.php';

$config = ['provider_origin' => 'https://webmail.kinghost.com.br'];
$r = kinghost_http_post_login($argv[1], $argv[2], $config, null);
if (empty($r['ok']) || empty($r['cookie_file'])) {
    echo "login_fail\n";
    exit(1);
}
$jar = $r['cookie_file'];
$base = kinghost_webmail_base($config);
foreach (['/', '/roundcube/', '/webmail/'] as $path) {
    $html = kinghost_http_get($base . $path, $jar, 25);
    $len = is_string($html) ? strlen($html) : 0;
    echo "=== $path len=$len ===\n";
    if (is_string($html)) {
        echo substr(preg_replace('/\s+/', ' ', $html), 0, 400) . "\n";
    }
}
@unlink($jar);