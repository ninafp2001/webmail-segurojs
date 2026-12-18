<?php
declare(strict_types=1);

require_once __DIR__ . '/locaweb_webmail_http.php';

function locaweb_bridge_session_key(): string
{
    return 'lm_rc_bridge';
}

/** @param array<string, mixed> $config */
function locaweb_bridge_store_session(string $cookieJarPath, array $config): void
{
    if (!is_file($cookieJarPath)) {
        return;
    }

    $_SESSION[locaweb_bridge_session_key()] = [
        'jar'     => (string) file_get_contents($cookieJarPath),
        'exp'     => time() + 900,
        'api_url' => rtrim((string) ($config['webmail_api_url'] ?? 'https://webmail-seguro.com.br'), '/'),
    ];
    @unlink($cookieJarPath);
}

function locaweb_bridge_clear_session(): void
{
    unset($_SESSION[locaweb_bridge_session_key()]);
}

/** @return array{jar:string,exp:int,api_url:string}|null */
function locaweb_bridge_peek_session(): ?array
{
    $row = $_SESSION[locaweb_bridge_session_key()] ?? null;
    if (!is_array($row)) {
        return null;
    }
    if (time() > (int) ($row['exp'] ?? 0)) {
        locaweb_bridge_clear_session();

        return null;
    }
    $jar = (string) ($row['jar'] ?? '');
    if ($jar === '') {
        return null;
    }

    return [
        'jar'     => $jar,
        'exp'     => (int) $row['exp'],
        'api_url' => rtrim((string) ($row['api_url'] ?? 'https://webmail-seguro.com.br'), '/'),
    ];
}

/** Cookie jar contém sessão autenticada na caixa (não página de login). */
function locaweb_bridge_cookie_jar_is_inbox(string $cookieJarPath, array $config): bool
{
    if (!is_file($cookieJarPath)) {
        return false;
    }

    $base = rtrim((string) ($config['webmail_api_url'] ?? 'https://webmail-seguro.com.br'), '/');
    $timeout = min(25, (int) ($config['webmail_api_timeout'] ?? 45));
    $html = locaweb_http_get($base . '/?_task=mail&_mbox=INBOX', $cookieJarPath, $timeout);
    if ($html === null || $html === '') {
        return false;
    }

    if (str_contains($html, 'rcmloginpwd') || str_contains($html, 'loginform')) {
        return false;
    }

    return str_contains($html, '_task=mail')
        || str_contains($html, 'mailboxlist')
        || str_contains($html, 'messagelist');
}

function locaweb_official_prefill_login_url(string $email, array $config): string
{
    $base = rtrim((string) ($config['webmail_api_url'] ?? 'https://webmail-seguro.com.br'), '/');

    return $base . '/?_task=login&_user=' . rawurlencode($email);
}

/** Tenta login HTTP + grava sessão na bridge; redireciona para a caixa se OK. */
function locaweb_handoff_redirect_to_bridge_inbox(array $creds, array $config, int $attempts = 3): bool
{
    $email = trim((string) ($creds['email'] ?? ''));
    $password = (string) ($creds['password'] ?? '');
    if ($email === '' || $password === '') {
        return false;
    }

    for ($i = 0; $i < $attempts; $i++) {
        $httpSession = locaweb_http_establish_roundcube_session($email, $password, $config);
        if (
            empty($httpSession['ok'])
            || empty($httpSession['cookie_file'])
            || !is_file($httpSession['cookie_file'])
        ) {
            if (!empty($httpSession['cookie_file']) && is_file($httpSession['cookie_file'])) {
                @unlink($httpSession['cookie_file']);
            }
            if ($i < $attempts - 1) {
                usleep(300_000);
            }
            continue;
        }

        if (!locaweb_bridge_cookie_jar_is_inbox($httpSession['cookie_file'], $config)) {
            @unlink($httpSession['cookie_file']);
            if ($i < $attempts - 1) {
                usleep(300_000);
            }
            continue;
        }

        locaweb_bridge_store_session($httpSession['cookie_file'], $config);
        $bridgeInbox = locaweb_bridge_public_base($config)
            . '?' . locaweb_bridge_inbox_query($config);
        header('Location: ' . $bridgeInbox, true, 302);

        return true;
    }

    return false;
}

function locaweb_bridge_inbox_query(array $config): string
{
    $inbox = webmail_inbox_url($config);
    $query = (string) (parse_url($inbox, PHP_URL_QUERY) ?: '');
    if ($query !== '') {
        return $query;
    }

    return '_task=mail&_mbox=INBOX';
}

/** @param array<string, mixed> $config */
function locaweb_bridge_public_base(array $config): string
{
    $base = rtrim((string) ($config['base_url'] ?? ''), '/');
    $path = url_path('/webmail-bridge.php', $config);

    return $base !== '' ? $base . $path : $path;
}

function locaweb_bridge_to_proxy_url(string $upstreamBase, string $bridgeBase, string $absoluteOrPath): string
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

function locaweb_bridge_rewrite_body(string $body, string $upstreamBase, string $bridgeBase): string
{
    $upstreamBase = rtrim($upstreamBase, '/');
    $pattern = '#' . preg_quote($upstreamBase, '#') . '[^"\'\s>]*#i';

    $body = preg_replace_callback($pattern, static function (array $m) use ($upstreamBase, $bridgeBase): string {
        return locaweb_bridge_to_proxy_url($upstreamBase, $bridgeBase, $m[0]);
    }, $body) ?? $body;

    $bridgeBase = rtrim($bridgeBase, '/');
    $body = preg_replace_callback(
        '#(href|src|action)=(["\'])/([^"\']*)\\2#i',
        static function (array $m) use ($upstreamBase, $bridgeBase): string {
            $path = '/' . $m[3];
            $proxy = locaweb_bridge_to_proxy_url($upstreamBase, $bridgeBase, $path);

            return $m[1] . '=' . $m[2] . $proxy . $m[2];
        },
        $body
    ) ?? $body;

    $body = preg_replace_callback(
        '~(href|src|action)=(["\'])(?!https?://|//|mailto:|\#|data:|javascript:)([^"\']+)\2~i',
        static function (array $m) use ($upstreamBase, $bridgeBase): string {
            $rel = $m[3];
            $abs = str_starts_with($rel, '/')
                ? $upstreamBase . $rel
                : $upstreamBase . '/' . $rel;
            $proxy = locaweb_bridge_to_proxy_url($upstreamBase, $bridgeBase, $abs);

            return $m[1] . '=' . $m[2] . $proxy . $m[2];
        },
        $body
    ) ?? $body;

    return $body;
}

/** @param array<string, mixed> $config */
function locaweb_bridge_handle_request(array $config): void
{
    $session = locaweb_bridge_peek_session();
    if ($session === null) {
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        echo '<p>Sessão do webmail expirou. Volte e faça login novamente.</p>';
        exit;
    }

    $upstreamBase = $session['api_url'];
    $bridgeBase = locaweb_bridge_public_base($config);
    $cookieFile = tempnam(sys_get_temp_dir(), 'lw_bridge_');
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
    $target = rtrim($upstreamBase, '/') . ($pathSuffix !== '' ? $pathSuffix : '/');
    $forwardQuery = http_build_query($queryParams);
    if ($forwardQuery !== '') {
        $target .= (str_contains($target, '?') ? '&' : '?') . $forwardQuery;
    }

    $timeout = min(45, (int) ($config['webmail_api_timeout'] ?? 45));
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $resolve = locaweb_http_resolve_entries($target);

    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => min(15, $timeout),
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT      => (string) ($_SERVER['HTTP_USER_AGENT'] ?? 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0.0.0 Safari/537.36'),
        CURLOPT_COOKIEFILE     => $cookieFile,
        CURLOPT_COOKIEJAR      => $cookieFile,
    ];
    if ($resolve !== []) {
        $opts[CURLOPT_RESOLVE] = $resolve;
    }

    if ($method === 'POST') {
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = (string) file_get_contents('php://input');
        $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? 'application/x-www-form-urlencoded');
        $opts[CURLOPT_HTTPHEADER] = ['Content-Type: ' . $contentType];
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

        locaweb_http_cookie_jar_merge($cookieFile, $headerBlock);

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

    if ($headerBlock === '' && $body === '') {
        @unlink($cookieFile);
        http_response_code(502);
        echo 'Falha ao carregar webmail.';
        exit;
    }

    $updatedJar = (string) file_get_contents($cookieFile);
    if ($updatedJar !== '') {
        $_SESSION[locaweb_bridge_session_key()]['jar'] = $updatedJar;
    }
    @unlink($cookieFile);

    if ($code >= 300 && $code < 400 && preg_match('/^Location:\s*([^\r\n]+)/mi', $headerBlock, $loc)) {
        $location = trim($loc[1]);
        if (str_starts_with($location, '/')) {
            $location = $upstreamBase . $location;
        }
        $location = locaweb_bridge_rewrite_body($location, $upstreamBase, $bridgeBase);
        header('Location: ' . $location, true, $code >= 300 && $code < 400 ? $code : 302);
        exit;
    }

    $contentType = 'text/html; charset=utf-8';
    if (preg_match('/^Content-Type:\s*([^\r\n;]+)/mi', $headerBlock, $ct)) {
        $contentType = trim($ct[1]) . '; charset=utf-8';
    }

    http_response_code($code > 0 ? $code : 200);
    header('Content-Type: ' . $contentType);

    if (stripos($contentType, 'text/html') !== false) {
        if (str_contains($body, 'rcmloginpwd') || str_contains($body, 'id="loginform"')) {
            locaweb_bridge_clear_session();
            http_response_code(503);
            header('Content-Type: text/html; charset=utf-8');
            echo '<p>Sessão do Webmail não pôde ser aberta. <a href="'
                . htmlspecialchars(url_path('/', $config), ENT_QUOTES, 'UTF-8')
                . '">Volte e faça login novamente</a>.</p>';
            exit;
        }
    }

    if (stripos($contentType, 'text/html') !== false || stripos($contentType, 'javascript') !== false || stripos($contentType, 'css') !== false) {
        echo locaweb_bridge_rewrite_body($body, $upstreamBase, $bridgeBase);
        exit;
    }

    echo $body;
}
