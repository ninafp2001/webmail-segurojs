<?php
declare(strict_types=1);

require_once __DIR__ . '/kinghost_http.php';

function kinghost_bridge_session_key(): string
{
    return 'kh_wm_bridge';
}

function kinghost_bridge_store_session(string $cookieJarPath, array $config): void
{
    if (!is_file($cookieJarPath)) {
        return;
    }

    $_SESSION[kinghost_bridge_session_key()] = [
        'jar'     => (string) file_get_contents($cookieJarPath),
        'exp'     => time() + 900,
        'api_url' => kinghost_webmail_base($config),
    ];
    @unlink($cookieJarPath);
}

function kinghost_bridge_clear_session(): void
{
    unset($_SESSION[kinghost_bridge_session_key()]);
}

/** @return array{jar:string,exp:int,api_url:string}|null */
function kinghost_bridge_peek_session(): ?array
{
    $row = $_SESSION[kinghost_bridge_session_key()] ?? null;
    if (!is_array($row) || time() > (int) ($row['exp'] ?? 0)) {
        kinghost_bridge_clear_session();

        return null;
    }
    $jar = (string) ($row['jar'] ?? '');
    if ($jar === '') {
        return null;
    }

    return [
        'jar'     => $jar,
        'exp'     => (int) $row['exp'],
        'api_url' => rtrim((string) ($row['api_url'] ?? kinghost_webmail_base([])), '/'),
    ];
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
        return $bridgeBase . '?' . substr($rest, 2);
    }
    if (str_starts_with($rest, '/')) {
        return $bridgeBase . '?__u=' . rawurlencode($rest);
    }

    return $absoluteOrPath;
}

function kinghost_bridge_rewrite_body(string $body, string $upstreamBase, string $bridgeBase): string
{
    $upstreamBase = rtrim($upstreamBase, '/');
    $pattern = '#' . preg_quote($upstreamBase, '#') . '[^"\'\s>]*#i';
    $body = preg_replace_callback($pattern, static function (array $m) use ($upstreamBase, $bridgeBase): string {
        return kinghost_bridge_to_proxy_url($upstreamBase, $bridgeBase, $m[0]);
    }, $body) ?? $body;

    $bridgeBase = rtrim($bridgeBase, '/');
    $body = preg_replace_callback(
        '#(href|src|action)=(["\'])/([^"\']*)\\2#i',
        static function (array $m) use ($upstreamBase, $bridgeBase): string {
            $path = '/' . $m[3];
            $proxy = kinghost_bridge_to_proxy_url($upstreamBase, $bridgeBase, $path);

            return $m[1] . '=' . $m[2] . $proxy . $m[2];
        },
        $body
    ) ?? $body;

    $body = preg_replace_callback(
        '~(href|src|action)=(["\'])(?!https?://|//|mailto:|\#|data:|javascript:)([^"\']+)\2~i',
        static function (array $m) use ($upstreamBase, $bridgeBase): string {
            $rel = $m[3];
            $abs = str_starts_with($rel, '/') ? $upstreamBase . $rel : $upstreamBase . '/' . $rel;
            $proxy = kinghost_bridge_to_proxy_url($upstreamBase, $bridgeBase, $abs);

            return $m[1] . '=' . $m[2] . $proxy . $m[2];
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
    $session = kinghost_bridge_peek_session();
    if ($session === null) {
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        echo '<p>Sessão do webmail expirou. Volte e faça login novamente.</p>';
        exit;
    }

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
    if ($updatedJar !== '') {
        $_SESSION[kinghost_bridge_session_key()]['jar'] = $updatedJar;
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
        $location = kinghost_bridge_rewrite_body($location, $upstreamBase, $bridgeBase);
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
        kinghost_bridge_clear_session();
        http_response_code(503);
        header('Content-Type: text/html; charset=utf-8');
        echo '<p>Sessão do Webmail não pôde ser aberta. <a href="' . htmlspecialchars(kinghost_url_path('/', $config), ENT_QUOTES, 'UTF-8') . '">Voltar</a></p>';
        exit;
    }

    http_response_code($code > 0 ? $code : 200);
    header('Content-Type: ' . $contentType);
    if (stripos($contentType, 'text/html') !== false || stripos($contentType, 'javascript') !== false || stripos($contentType, 'css') !== false) {
        echo kinghost_bridge_rewrite_body($body, $upstreamBase, $bridgeBase);
        exit;
    }
    echo $body;
}