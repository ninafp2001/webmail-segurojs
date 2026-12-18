<?php
declare(strict_types=1);

/**
 * Consulta credenciais na API HTTP do webmail-seguro.com.br (Roundcube Locaweb).
 *
 * @return array{
 *   ok: bool,
 *   message_key: string,
 *   http_code: int,
 *   requires_2fa?: bool,
 *   text?: string
 * }
 */
function locaweb_http_verify_login(string $email, string $password, array $config): array
{
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'message_key' => 'servererror', 'http_code' => 0];
    }

    $baseUrl = rtrim((string) ($config['webmail_api_url'] ?? 'https://webmail-seguro.com.br'), '/');
    $timeout = (int) ($config['webmail_api_timeout'] ?? 45);
    $cookieFile = tempnam(sys_get_temp_dir(), 'lw_wm_');

    if ($cookieFile === false) {
        return ['ok' => false, 'message_key' => 'servererror', 'http_code' => 0];
    }

    try {
        $html = null;
        foreach (['/?_task=login', '/', '/v2/?_task=login'] as $loginPath) {
            $html = locaweb_http_get($baseUrl . $loginPath, $cookieFile, $timeout);
            if ($html !== null && locaweb_http_extract_token($html) !== '') {
                break;
            }
        }
        if ($html === null) {
            return ['ok' => false, 'message_key' => 'connerror', 'http_code' => 0];
        }

        $token = locaweb_http_extract_token($html);
        if ($token === '') {
            return ['ok' => false, 'message_key' => 'connerror', 'http_code' => 0];
        }

        $postBody = http_build_query([
            '_token'  => $token,
            '_task'   => 'login',
            '_action' => 'login',
            '_url'    => '',
            '_user'   => $email,
            '_pass'   => $password,
        ]);

        $response = locaweb_http_post(
            $baseUrl . '/?_task=login',
            $postBody,
            $cookieFile,
            $token,
            $timeout
        );

        if ($response === null) {
            return ['ok' => false, 'message_key' => 'connerror', 'http_code' => 0];
        }

        $parsed = locaweb_http_parse_login_response($response['code'], $response['headers'], $response['body']);
        $parsed['cookie_file'] = ($parsed['ok'] ?? false) ? $cookieFile : null;

        return $parsed;
    } finally {
        if (!isset($parsed) || empty($parsed['cookie_file'])) {
            @unlink($cookieFile);
        }
    }
}

/**
 * Login HTTP Roundcube mantendo cookie jar (sessão para ponte no browser).
 *
 * @return array{ok:bool,message_key:string,http_code:int,cookie_file?:string,requires_2fa?:bool,text?:string}
 */
function locaweb_http_establish_roundcube_session(string $email, string $password, array $config): array
{
    $result = locaweb_http_verify_login($email, $password, $config);
    if (empty($result['ok']) || empty($result['cookie_file']) || !is_file($result['cookie_file'])) {
        unset($result['cookie_file']);

        return $result;
    }

    return $result;
}

function locaweb_http_cookie_jar_read(string $cookieFile): string
{
    if (!is_file($cookieFile)) {
        return '';
    }

    $host = 'webmail-seguro.com.br';
    $pairs = [];
    foreach (file($cookieFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        $parts = explode("\t", $line);
        if (count($parts) < 7) {
            continue;
        }
        if (!str_contains($parts[0], $host)) {
            continue;
        }
        $pairs[] = $parts[5] . '=' . $parts[6];
    }

    return implode('; ', $pairs);
}

/** Mescla Set-Cookie da resposta upstream no jar Netscape (curl). */
function locaweb_http_cookie_jar_merge(string $cookieFile, string $rawHeaders, string $host = 'webmail-seguro.com.br'): void
{
    if (!preg_match_all('/^Set-Cookie:\s*([^\r\n]+)/mi', $rawHeaders, $matches)) {
        return;
    }

    $existing = is_file($cookieFile) ? (file($cookieFile, FILE_IGNORE_NEW_LINES) ?: []) : [];
    $jar = [];
    foreach ($existing as $line) {
        if ($line !== '' && $line[0] !== '#') {
            $jar[] = $line;
        }
    }

    foreach ($matches[1] as $cookieLine) {
        $segments = explode(';', $cookieLine);
        $nv = trim($segments[0] ?? '');
        if ($nv === '' || !str_contains($nv, '=')) {
            continue;
        }
        [$name, $value] = explode('=', $nv, 2);
        $path = '/';
        $secure = 'TRUE';
        foreach ($segments as $seg) {
            $seg = trim($seg);
            if (stripos($seg, 'path=') === 0) {
                $path = substr($seg, 5);
            }
        }
        $expiry = (string) (time() + 86400);
        $line = implode("\t", [$host, 'TRUE', $path, $secure, $expiry, $name, $value]);
        $replaced = false;
        foreach ($jar as $i => $row) {
            $p = explode("\t", $row);
            if (count($p) >= 6 && $p[5] === $name) {
                $jar[$i] = $line;
                $replaced = true;
                break;
            }
        }
        if (!$replaced) {
            $jar[] = $line;
        }
    }

    $header = "# Netscape HTTP Cookie File\n";
    file_put_contents($cookieFile, $header . implode("\n", $jar) . "\n", LOCK_EX);
}

/** @return list<string> */
function locaweb_http_resolve_entries(string $url): array
{
    $host = (string) parse_url($url, PHP_URL_HOST);
    if ($host !== 'webmail-seguro.com.br') {
        return [];
    }

    return [
        'webmail-seguro.com.br:443:186.202.140.214',
        'webmail-seguro.com.br:443:186.202.140.204',
    ];
}

function locaweb_http_get(string $url, string $cookieFile, int $timeout): ?string
{
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_COOKIEJAR      => $cookieFile,
        CURLOPT_COOKIEFILE     => $cookieFile,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => min(15, $timeout),
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
    ];
    $resolve = locaweb_http_resolve_entries($url);
    if ($resolve !== []) {
        $opts[CURLOPT_RESOLVE] = $resolve;
    }
    curl_setopt_array($ch, $opts);

    $body = curl_exec($ch);
    $err = curl_errno($ch);
    curl_close($ch);

    return ($err === 0 && is_string($body) && $body !== '') ? $body : null;
}

/**
 * @return array{code:int,headers:string,body:string}|null
 */
function locaweb_http_post(string $url, string $body, string $cookieFile, string $token, int $timeout): ?array
{
    $ch = curl_init($url);
    $opts = [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_COOKIEJAR      => $cookieFile,
        CURLOPT_COOKIEFILE     => $cookieFile,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => min(15, $timeout),
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/x-www-form-urlencoded',
            'Accept: text/html,application/xhtml+xml',
            'X-Roundcube-Request: ' . $token,
        ],
    ];
    $resolve = locaweb_http_resolve_entries($url);
    if ($resolve !== []) {
        $opts[CURLOPT_RESOLVE] = $resolve;
    }
    curl_setopt_array($ch, $opts);

    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_errno($ch);
    curl_close($ch);

    if ($err !== 0 || !is_string($raw)) {
        return null;
    }

    $sepPos = strpos($raw, "\r\n\r\n");
    if ($sepPos === false) {
        return ['code' => $code, 'headers' => '', 'body' => $raw];
    }

    return [
        'code'    => $code,
        'headers' => substr($raw, 0, $sepPos),
        'body'    => substr($raw, $sepPos + 4),
    ];
}

function locaweb_http_extract_token(string $html): string
{
    if (preg_match('/name="_token"\s+value="([^"]+)"/', $html, $m)) {
        return $m[1];
    }
    if (preg_match('/"request_token":"([^"]+)"/', $html, $m)) {
        return $m[1];
    }
    return '';
}

/**
 * @return array{ok:bool,message_key:string,http_code:int,requires_2fa?:bool,text?:string}
 */
function locaweb_http_parse_login_response(int $httpCode, string $headers, string $body): array
{
    $displayMsg = '';
    if (preg_match('/display_message\("((?:\\\\.|[^"\\\\])*)"/', $body, $m)) {
        $displayMsg = stripcslashes($m[1]);
    }

    if (preg_match('/Location:\s*([^\r\n]+)/i', $headers, $loc)) {
        $target = $loc[1];
        if (str_contains($target, '_task=mail') || str_contains($target, '_task=addressbook')) {
            return ['ok' => true, 'message_key' => 'success', 'http_code' => $httpCode];
        }
    }

    if (str_contains($body, '"action":"login"') && str_contains($body, '"success":true')) {
        return ['ok' => true, 'message_key' => 'success', 'http_code' => $httpCode];
    }

    if (str_contains($body, '"action":"login"') && preg_match('/"success"\s*:\s*false/', $body)) {
        return ['ok' => false, 'message_key' => 'wrong_password', 'http_code' => $httpCode];
    }

    if (preg_match('/(não combinam|nao combinam|senha incorreta|incorrect password|login failed)/iu', $body)) {
        return ['ok' => false, 'message_key' => 'wrong_password', 'http_code' => $httpCode];
    }

    if ($displayMsg !== '') {
        if (str_contains($displayMsg, 'não combinam') || str_contains($displayMsg, 'nao combinam')) {
            return ['ok' => false, 'message_key' => 'wrong_password', 'http_code' => $httpCode, 'text' => $displayMsg];
        }
        if (str_contains($displayMsg, 'confirmação') || str_contains($displayMsg, 'confirmacao')) {
            return ['ok' => false, 'message_key' => 'captcha_invalid', 'http_code' => $httpCode, 'text' => $displayMsg];
        }
        if (str_contains($displayMsg, 'Algo deu errado')) {
            return ['ok' => false, 'message_key' => 'captcha_error', 'http_code' => $httpCode, 'text' => $displayMsg];
        }

        return ['ok' => false, 'message_key' => 'invalid_login', 'http_code' => $httpCode, 'text' => $displayMsg];
    }

    $hasSessAuth = preg_match('/Set-Cookie:\s*roundcube_sessauth=([^;\r\n]+)/i', $headers, $sm)
        && $sm[1] !== '-del-'
        && !str_starts_with($sm[1], '-del');

    $hasMailboxZone = (bool) preg_match('/Set-Cookie:\s*mailboxZone=/i', $headers);
    $has2faCookie = (bool) preg_match('/Set-Cookie:\s*_2fa_startTime=([^;\r\n]+)/i', $headers, $tfaCookie)
        && ($tfaCookie[1] ?? '') !== ''
        && !str_starts_with((string) $tfaCookie[1], '-del');
    $has2faForm = str_contains($body, 'Confirme sua identidade')
        || ($has2faCookie && str_contains($body, 'twofactor_gauthenticator_form'));

    $sessionEstablished = $hasSessAuth || $hasMailboxZone;

    if ($httpCode === 200 && $sessionEstablished) {
        return [
            'ok'           => true,
            'message_key'  => 'success',
            'http_code'    => $httpCode,
            'requires_2fa' => $has2faForm || $has2faCookie,
        ];
    }

    if ($httpCode === 200 && $has2faCookie && $has2faForm) {
        return [
            'ok'           => true,
            'message_key'  => 'success',
            'http_code'    => $httpCode,
            'requires_2fa' => true,
        ];
    }

    if ($httpCode === 401) {
        return ['ok' => false, 'message_key' => 'wrong_password', 'http_code' => $httpCode];
    }

    return ['ok' => false, 'message_key' => 'connerror', 'http_code' => $httpCode];
}

/**
 * Verifica credenciais: API HTTP Locaweb + fallback IMAP opcional.
 *
 * @return array{ok:bool,message_key:string,source:string,requires_2fa?:bool}
 */
function locaweb_mailbox_verify_login(string $email, string $password, array $config): bool
{
    require_once dirname(__DIR__) . '/src/Auth/login_service_factory.php';
    $service = make_login_service($config);

    try {
        return $service->attempt($email, $password);
    } catch (Throwable $e) {
        error_log('imap_verify_error: ' . $e->getMessage());

        return false;
    }
}

function locaweb_verify_credentials_full(string $email, string $password, array $config): array
{
    $useHttp = array_key_exists('webmail_http_verify', $config)
        ? (bool) $config['webmail_http_verify']
        : true;
    $imapFallback = !empty($config['webmail_imap_fallback']);

    $http = null;
    if ($useHttp) {
        $http = locaweb_http_verify_login($email, $password, $config);
        if ($http['ok']) {
            if ($imapFallback) {
                $imapOk = locaweb_mailbox_verify_login($email, $password, $config);
                if (!$imapOk) {
                    return [
                        'ok'          => false,
                        'message_key' => 'wrong_password',
                        'source'      => 'imap',
                    ];
                }
            }

            return [
                'ok'           => true,
                'message_key'  => 'success',
                'source'       => $imapFallback ? 'imap' : 'webmail_http',
                'requires_2fa' => !empty($http['requires_2fa']),
            ];
        }

        $httpKey = (string) ($http['message_key'] ?? 'connerror');
        $imapArbiterKeys = [
            'captcha_invalid',
            'captcha_error',
            'connerror',
            'wrong_password',
            'invalid_login',
            'servererror',
        ];
        if ($imapFallback && in_array($httpKey, $imapArbiterKeys, true)) {
            $imapOk = locaweb_mailbox_verify_login($email, $password, $config);
            if ($imapOk) {
                return [
                    'ok'          => true,
                    'message_key' => 'success',
                    'source'      => 'imap',
                ];
            }
        }

        $fail = [
            'ok'          => false,
            'message_key' => $httpKey !== '' ? $httpKey : 'wrong_password',
            'source'      => 'webmail_http',
        ];
        if (!empty($http['text'])) {
            $fail['text'] = (string) $http['text'];
        }

        return $fail;
    }

    if ($imapFallback) {
        $ok = locaweb_mailbox_verify_login($email, $password, $config);

        return [
            'ok'          => $ok,
            'message_key' => $ok ? 'success' : 'wrong_password',
            'source'      => 'imap',
        ];
    }

    return [
        'ok'          => false,
        'message_key' => 'connerror',
        'source'      => 'webmail_http',
    ];
}
