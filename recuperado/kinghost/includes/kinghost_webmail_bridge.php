<?php
declare(strict_types=1);

require_once __DIR__ . '/kinghost_http.php';

function kinghost_bridge_session_key(): string
{
    return 'kh_wm_bridge';
}

function kinghost_bridge_cookie_name(): string
{
    return 'KH_WM_BID';
}

function kinghost_bridge_cookie_path(array $config): string
{
    $base = (string) ($config['base_url'] ?? '');
    if ($base === '') {
        return '/';
    }
    $path = parse_url($base, PHP_URL_PATH);
    if (!is_string($path) || $path === '' || $path === '/') {
        return '/';
    }

    return rtrim($path, '/') . '/';
}

function kinghost_bridge_storage_dir(array $config): string
{
    $dir = rtrim((string) ($config['data_dir'] ?? ''), '/') . '/kh_bridge';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }

    return $dir;
}

function kinghost_bridge_storage_file(string $bridgeId, array $config): string
{
    return kinghost_bridge_storage_dir($config) . '/' . $bridgeId . '.json';
}

function kinghost_bridge_read_id(): string
{
    $id = (string) ($_COOKIE[kinghost_bridge_cookie_name()] ?? $_SESSION['kh_bridge_id'] ?? '');

    return preg_match('/^[a-f0-9]{36}$/', $id) ? $id : '';
}

/** @return array{jar:string,exp:int,api_url:string}|null */
function kinghost_bridge_read_row(string $bridgeId, array $config): ?array
{
    $path = kinghost_bridge_storage_file($bridgeId, $config);
    if (!is_file($path)) {
        return null;
    }
    $raw = (string) file_get_contents($path);
    $row = json_decode($raw, true);
    if (!is_array($row) || time() > (int) ($row['exp'] ?? 0)) {
        @unlink($path);

        return null;
    }
    $jar = (string) ($row['jar'] ?? '');
    if ($jar === '') {
        return null;
    }

    return [
        'jar'     => $jar,
        'exp'     => (int) $row['exp'],
        'api_url' => rtrim((string) ($row['api_url'] ?? kinghost_webmail_base($config)), '/'),
    ];
}

function kinghost_bridge_write_row(string $bridgeId, array $row, array $config): void
{
    $row['exp'] = time() + 3600;
    $path = kinghost_bridge_storage_file($bridgeId, $config);
    file_put_contents($path, json_encode($row, JSON_UNESCAPED_UNICODE), LOCK_EX);
}

function kinghost_bridge_store_session(string $cookieJarPath, array $config): void
{
    if (!is_file($cookieJarPath)) {
        return;
    }

    $bridgeId = bin2hex(random_bytes(18));
    $row = [
        'jar'     => (string) file_get_contents($cookieJarPath),
        'exp'     => time() + 3600,
        'api_url' => kinghost_webmail_base($config),
    ];
    kinghost_bridge_write_row($bridgeId, $row, $config);
    $_SESSION['kh_bridge_id'] = $bridgeId;
    $_SESSION[kinghost_bridge_session_key()] = ['id' => $bridgeId, 'exp' => $row['exp']];

    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $cookiePath = kinghost_bridge_cookie_path($config);
    setcookie(kinghost_bridge_cookie_name(), $bridgeId, [
        'expires'  => time() + 3600,
        'path'     => $cookiePath,
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    @unlink($cookieJarPath);
}

function kinghost_bridge_clear_session(?array $config = null): void
{
    $bridgeId = kinghost_bridge_read_id();
    unset($_SESSION[kinghost_bridge_session_key()], $_SESSION['kh_bridge_id']);
    if ($bridgeId !== '' && is_array($config)) {
        @unlink(kinghost_bridge_storage_file($bridgeId, $config));
    }
    if ($bridgeId !== '') {
        setcookie(kinghost_bridge_cookie_name(), '', [
            'expires'  => time() - 3600,
            'path'     => is_array($config) ? kinghost_bridge_cookie_path($config) : '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}

/** @return array{jar:string,exp:int,api_url:string,id:string}|null */
function kinghost_bridge_peek_session(array $config): ?array
{
    $bridgeId = kinghost_bridge_read_id();
    if ($bridgeId === '') {
        $legacy = $_SESSION[kinghost_bridge_session_key()] ?? null;
        if (is_array($legacy) && is_string($legacy['jar'] ?? null) && $legacy['jar'] !== '') {
            $tmp = tempnam(sys_get_temp_dir(), 'kh_bridge_migrate_');
            if ($tmp !== false) {
                file_put_contents($tmp, (string) $legacy['jar'], LOCK_EX);
                kinghost_bridge_store_session($tmp, $config);
                $bridgeId = kinghost_bridge_read_id();
            }
        }
    }
    if ($bridgeId === '') {
        return null;
    }
    $row = kinghost_bridge_read_row($bridgeId, $config);
    if ($row === null) {
        kinghost_bridge_clear_session($config);

        return null;
    }

    return $row + ['id' => $bridgeId];
}

function kinghost_bridge_touch_jar(string $bridgeId, string $jar, array $config, string $apiUrl): void
{
    kinghost_bridge_write_row($bridgeId, [
        'jar'     => $jar,
        'api_url' => $apiUrl,
        'exp'     => time() + 3600,
    ], $config);
}

function kinghost_bridge_cookie_jar_is_inbox(string $cookieJarPath, array $config): bool
{
    if (!is_file($cookieJarPath)) {
        return false;
    }

    $base = kinghost_webmail_base($config);
    $paths = [
        '/?_task=mail&_mbox=INBOX',
        '/roundcube/?_task=mail&_mbox=INBOX',
        '/',
        '/roundcube/',
    ];

    foreach ($paths as $path) {
        $html = kinghost_http_get($base . $path, $cookieJarPath, 25);
        if ($html === null || $html === '') {
            continue;
        }

        if (kinghost_html_is_webmail_login_form($html)) {
            continue;
        }

        if (kinghost_html_looks_like_webmail_inbox($html)) {
            return true;
        }

        if (preg_match('/<form[^>]+name=["\']wm_login["\']/i', $html)) {
            kinghost_http_follow_roundcube_bootstrap($html, $cookieJarPath, $config);
        }
    }

    $html = kinghost_http_get($base . '/?_task=mail&_mbox=INBOX', $cookieJarPath, 25);
    if (is_string($html) && $html !== '' && !kinghost_html_is_webmail_login_form($html)) {
        return kinghost_html_looks_like_webmail_inbox($html);
    }

    return false;
}

function kinghost_html_is_webmail_login_form(string $html): bool
{
    if (str_contains($html, 'id="secretkey"') || str_contains($html, 'name="secretkey"')) {
        return true;
    }
    if (str_contains($html, 'login_username') && str_contains($html, 'processa_login')) {
        return true;
    }
    if (str_contains($html, 'rcmloginpwd') || str_contains($html, 'loginform')) {
        return true;
    }

    return false;
}

function kinghost_html_looks_like_webmail_inbox(string $html): bool
{
    return str_contains($html, 'messagelist')
        || str_contains($html, 'mailboxlist')
        || str_contains($html, '_task=mail')
        || (str_contains($html, 'rcmail') && !str_contains($html, 'rcmloginpwd'));
}

function kinghost_bridge_public_base(array $config): string
{
    return kinghost_url_path('/webmail-bridge.php', $config);
}

function kinghost_bridge_inbox_public_url(array $config): string
{
    $base = kinghost_bridge_public_base($config);

    return $base
        . '?__u=' . rawurlencode('/roundcube/')
        . '&_task=mail&_mbox=INBOX';
}

function kinghost_bridge_to_proxy_url(string $upstreamBase, string $bridgeBase, string $absoluteOrPath): string
{
    $upstreamBase = rtrim($upstreamBase, '/');
    $bridgeBase = rtrim($bridgeBase, '/');
    $url = $absoluteOrPath;
    if (str_starts_with($url, '/')) {
        $url = $upstreamBase . $url;
    }
    if (!str_starts_with($url, $upstreamBase)) {
        return $absoluteOrPath;
    }
    $rest = substr($url, strlen($upstreamBase));
    if ($rest === '' || $rest === '/') {
        return $bridgeBase;
    }
    if (str_starts_with($rest, '/?')) {
        $qs = substr($rest, 2);

        return $bridgeBase . '?__u=' . rawurlencode('/roundcube/') . ($qs !== '' ? '&' . $qs : '');
    }
    if (str_starts_with($rest, '/')) {
        return $bridgeBase . '?__u=' . rawurlencode($rest);
    }

    return $absoluteOrPath;
}

function kinghost_bridge_resolve_upstream_path(string $upstreamBase, string $upstreamPath, string $ref): string
{
    $base = rtrim($upstreamBase, '/');
    $ctx = '/' . trim($upstreamPath, '/');
    if ($ctx === '/') {
        $ctx = '';
    }

    if (
        str_starts_with($ref, 'http://') || str_starts_with($ref, 'https://')
        || str_starts_with($ref, '//') || str_starts_with($ref, 'data:')
        || str_starts_with($ref, 'mailto:') || str_starts_with($ref, 'javascript:')
    ) {
        return $ref;
    }
    if (str_starts_with($ref, '/')) {
        return $base . $ref;
    }
    if (str_starts_with($ref, '?')) {
        return $base . $ctx . $ref;
    }

    return $base . $ctx . '/' . ltrim($ref, '/');
}

function kinghost_bridge_rewrite_body(string $body, string $upstreamBase, string $bridgeBase, string $upstreamPath = '/roundcube/'): string
{
    $upstreamBase = rtrim($upstreamBase, '/');
    $upstreamPath = $upstreamPath !== '' ? $upstreamPath : '/roundcube/';

    $pattern = '#' . preg_quote($upstreamBase, '#') . '[^"\'\s>)]*#i';
    $body = preg_replace_callback($pattern, static function (array $m) use ($upstreamBase, $bridgeBase): string {
        return kinghost_bridge_to_proxy_url($upstreamBase, $bridgeBase, $m[0]);
    }, $body) ?? $body;

    $bridgeBase = rtrim($bridgeBase, '/');
    $body = preg_replace_callback(
        '#(href|src|action)=(["\'])/([^"\']*)\\2#i',
        static function (array $m) use ($upstreamBase, $bridgeBase): string {
            $path = '/' . $m[3];
            $proxy = kinghost_bridge_to_proxy_url($upstreamBase, $bridgeBase, $upstreamBase . $path);

            return $m[1] . '=' . $m[2] . $proxy . $m[2];
        },
        $body
    ) ?? $body;

    $body = preg_replace_callback(
        '~(href|src|action)=(["\'])(?!https?://|//|mailto:|#|data:|javascript:)([^"\']+)\2~i',
        static function (array $m) use ($upstreamBase, $bridgeBase, $upstreamPath): string {
            $abs = kinghost_bridge_resolve_upstream_path($upstreamBase, $upstreamPath, $m[3]);
            $proxy = kinghost_bridge_to_proxy_url($upstreamBase, $bridgeBase, $abs);

            return $m[1] . '=' . $m[2] . $proxy . $m[2];
        },
        $body
    ) ?? $body;

    $body = preg_replace_callback(
        '~url\((["\']?)(?!https?://|//|data:)([^"\')]+)\1\)~i',
        static function (array $m) use ($upstreamBase, $bridgeBase, $upstreamPath): string {
            $ref = trim($m[2]);
            $abs = kinghost_bridge_resolve_upstream_path($upstreamBase, $upstreamPath, $ref);
            $proxy = kinghost_bridge_to_proxy_url($upstreamBase, $bridgeBase, $abs);
            $q = $m[1] !== '' ? $m[1] : '';

            return 'url(' . $q . $proxy . $q . ')';
        },
        $body
    ) ?? $body;

    return $body;
}

function kinghost_handoff_redirect_to_bridge_inbox(array $creds, array $config, int $attempts = 3): bool
{
    $email = trim((string) ($creds['email'] ?? ''));
    $password = (string) ($creds['password'] ?? '');
    if ($email === '' || $password === '') {
        return false;
    }

    for ($i = 0; $i < $attempts; $i++) {
        $session = kinghost_http_establish_webmail_session($email, $password, $config);
        if (empty($session['ok']) || empty($session['cookie_file']) || !is_file($session['cookie_file'])) {
            if (!empty($session['cookie_file']) && is_file($session['cookie_file'])) {
                @unlink($session['cookie_file']);
            }
            if ($i < $attempts - 1) {
                usleep(300_000);
            }
            continue;
        }
        if (!kinghost_bridge_cookie_jar_is_inbox($session['cookie_file'], $config)) {
            @unlink($session['cookie_file']);
            if ($i < $attempts - 1) {
                usleep(300_000);
            }
            continue;
        }
        kinghost_bridge_store_session($session['cookie_file'], $config);
        header('Location: ' . kinghost_bridge_inbox_public_url($config), true, 302);

        return true;
    }

    return false;
}

function kinghost_bridge_handle_request(array $config): void
{
    $session = kinghost_bridge_peek_session($config);
    if ($session === null) {
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        echo '<p>Sessão do webmail expirou. Volte e faça login novamente.</p>';
        exit;
    }
    $bridgeId = (string) ($session['id'] ?? '');

    $upstreamBase = $session['api_url'];
    $bridgeBase = kinghost_bridge_public_base($config);
    $cookieFile = tempnam(sys_get_temp_dir(), 'kh_bridge_');
    if ($cookieFile === false) {
        http_response_code(500);
        exit;
    }
    file_put_contents($cookieFile, $session['jar'], LOCK_EX);

    $queryParams = [];
    parse_str((string) ($_SERVER['QUERY_STRING'] ?? ''), $queryParams);
    $pathSuffix = '';
    if (isset($queryParams['__u']) && is_string($queryParams['__u']) && str_starts_with($queryParams['__u'], '/')) {
        $pathSuffix = $queryParams['__u'];
        unset($queryParams['__u']);
    }
    if ($pathSuffix === '') {
        $pathSuffix = '/roundcube/';
        if (!isset($queryParams['_task'])) {
            $queryParams['_task'] = 'mail';
        }
        if (!isset($queryParams['_mbox'])) {
            $queryParams['_mbox'] = 'INBOX';
        }
    }
    $target = rtrim($upstreamBase, '/') . ($pathSuffix !== '' ? $pathSuffix : '/');
    $forwardQuery = http_build_query($queryParams);
    if ($forwardQuery !== '') {
        $target .= (str_contains($target, '?') ? '&' : '?') . $forwardQuery;
    }

    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT        => 45,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_USERAGENT      => (string) ($_SERVER['HTTP_USER_AGENT'] ?? 'Mozilla/5.0 Chrome/120.0.0.0 Safari/537.36'),
        CURLOPT_COOKIEFILE     => $cookieFile,
        CURLOPT_COOKIEJAR      => $cookieFile,
    ];
    if ($method === 'POST') {
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = (string) file_get_contents('php://input');
        $opts[CURLOPT_HTTPHEADER] = ['Content-Type: ' . (string) ($_SERVER['CONTENT_TYPE'] ?? 'application/x-www-form-urlencoded')];
    }

    $headerBlock = '';
    $body = '';
    $code = 0;
    $currentTarget = $target;

    for ($hop = 0; $hop < 8; $hop++) {
        $ch = curl_init($currentTarget);
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($raw)) {
            break;
        }
        $sep = strpos($raw, "\r\n\r\n");
        $headerBlock = $sep !== false ? substr($raw, 0, $sep) : '';
        $body = $sep !== false ? substr($raw, $sep + 4) : $raw;
        if ($code >= 300 && $code < 400 && preg_match('/^Location:\s*([^\r\n]+)/mi', $headerBlock, $loc)) {
            $location = trim($loc[1]);
            if (str_starts_with($location, '/')) {
                $location = $upstreamBase . $location;
            }
            if (str_starts_with($location, $upstreamBase)) {
                $currentTarget = $location;
                continue;
            }
        }
        break;
    }

    if ($body !== '' && strlen($body) < 600 && preg_match('/location\.href\s*=\s*[\'"]([^\'"]+)[\'"]/i', $body, $jsHop)) {
        $hop = html_entity_decode(trim($jsHop[1]), ENT_QUOTES, 'UTF-8');
        if (str_starts_with($hop, '/')) {
            $hop = rtrim($upstreamBase, '/') . $hop;
        }
        if (str_starts_with($hop, $upstreamBase)) {
            $follow = kinghost_http_get($hop, $cookieFile, 35);
            if (is_string($follow) && $follow !== '') {
                $body = $follow;
                $code = 200;
            }
        }
    }

    $updatedJar = (string) file_get_contents($cookieFile);
    if ($updatedJar !== '' && $bridgeId !== '') {
        kinghost_bridge_touch_jar($bridgeId, $updatedJar, $config, $upstreamBase);
    }
    @unlink($cookieFile);

    if ($headerBlock === '' && $body === '') {
        http_response_code(502);
        echo 'Falha ao carregar webmail.';
        exit;
    }

    if ($code >= 300 && $code < 400 && preg_match('/^Location:\s*([^\r\n]+)/mi', $headerBlock, $loc)) {
        $location = trim($loc[1]);
        if (str_starts_with($location, '/')) {
            $location = $upstreamBase . $location;
        }
        $location = kinghost_bridge_to_proxy_url($upstreamBase, $bridgeBase, $location);
        header('Location: ' . $location, true, $code >= 300 && $code < 400 ? $code : 302);
        exit;
    }

    $contentType = 'text/html; charset=utf-8';
    if (preg_match('/^Content-Type:\s*([^\r\n;]+)/mi', $headerBlock, $ct)) {
        $contentType = trim($ct[1]) . '; charset=utf-8';
    }

    if (
        stripos($contentType, 'text/html') !== false
        && kinghost_html_is_webmail_login_form($body)
        && !kinghost_html_looks_like_webmail_inbox($body)
    ) {
        kinghost_bridge_clear_session($config);
        http_response_code(503);
        header('Content-Type: text/html; charset=utf-8');
        echo '<p>Sessão do Webmail não pôde ser aberta. <a href="' . htmlspecialchars(kinghost_url_path('/', $config), ENT_QUOTES, 'UTF-8') . '">Voltar</a></p>';
        exit;
    }

    $rewritePath = $pathSuffix !== '' ? $pathSuffix : '/roundcube/';

    http_response_code($code > 0 ? $code : 200);
    header('Content-Type: ' . $contentType);
    if (stripos($contentType, 'text/html') !== false || stripos($contentType, 'javascript') !== false || stripos($contentType, 'css') !== false) {
        echo kinghost_bridge_rewrite_body($body, $upstreamBase, $bridgeBase, $rewritePath);
        exit;
    }
    echo $body;
}