<?php
declare(strict_types=1);

function kinghost_webmail_base(array $config): string
{
    return rtrim((string) ($config['provider_origin'] ?? $config['webmail_api_url'] ?? 'https://webmail.kinghost.com.br'), '/');
}

function kinghost_url_path(string $path, array $config): string
{
    $path = '/' . ltrim($path, '/');
    $base = rtrim((string) ($config['base_url'] ?? ''), '/');

    return $base !== '' ? $base . $path : $path;
}

/** Validacao KingHost — POST /processa_login.php (sem abrir sessao Roundcube). */
function kinghost_http_verify_login(string $email, string $password, array $config): array
{
    if (!function_exists('curl_init')) {
        return kinghost_fail('connerror', 'Nao foi possivel contactar o servidor KingHost.');
    }

    $base = kinghost_webmail_base($config);
    $url = $base . '/processa_login.php';
    $postBody = http_build_query([
        'login_username' => strtolower(trim($email)),
        'secretkey'      => $password,
        'domain'         => '',
        'captcha'        => '',
    ]);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $postBody,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_CONNECTTIMEOUT => 12,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/122.0.0.0 Safari/537.36',
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/x-www-form-urlencoded',
            'Accept: */*',
            'Origin: ' . $base,
            'Referer: ' . $base . '/',
        ],
    ]);

    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if (!is_string($body) || trim($body) === '') {
        return kinghost_fail('connerror', $err !== '' ? 'Erro de conexao com o webmail KingHost.' : 'Resposta vazia do webmail KingHost.');
    }

    return kinghost_parse_response($body, $code);
}

/**
 * Login HTTP com cookie jar (sessao para ponte no navegador).
 *
 * @return array{ok:bool,message_key?:string,text?:string,source?:string,cookie_file?:string}
 */
function kinghost_http_post_login(string $email, string $password, array $config, ?string $cookieFile): array
{
    if (!function_exists('curl_init')) {
        return kinghost_fail('connerror', 'Nao foi possivel contactar o servidor KingHost.');
    }

    $base = kinghost_webmail_base($config);
    $url = $base . '/processa_login.php';
    $ownJar = false;

    if ($cookieFile === null || $cookieFile === '') {
        $cookieFile = tempnam(sys_get_temp_dir(), 'kh_wm_');
        if ($cookieFile === false) {
            return kinghost_fail('connerror', 'Erro interno ao abrir sessao KingHost.');
        }
        $ownJar = true;
    }

    $postBody = http_build_query([
        'login_username' => strtolower(trim($email)),
        'secretkey'      => $password,
        'domain'         => '',
        'captcha'        => '',
    ]);

    kinghost_http_get($base . '/', $cookieFile, 20);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $postBody,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_CONNECTTIMEOUT => 12,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEJAR      => $cookieFile,
        CURLOPT_COOKIEFILE     => $cookieFile,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/x-www-form-urlencoded',
            'Accept: */*',
            'Origin: ' . $base,
            'Referer: ' . $base . '/',
        ],
    ]);

    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if (!is_string($body) || trim($body) === '') {
        if ($ownJar) {
            @unlink($cookieFile);
        }

        return kinghost_fail('connerror', $err !== '' ? 'Erro de conexao com o webmail KingHost.' : 'Resposta vazia do webmail KingHost.');
    }

    $parsed = kinghost_parse_response($body, $code);
    if (!empty($parsed['ok'])) {
        $bootstrapHtml = kinghost_login_bootstrap_html($body);
        kinghost_http_follow_roundcube_bootstrap($bootstrapHtml, $cookieFile, $config);
        $parsed['cookie_file'] = $cookieFile;

        return $parsed;
    }

    if ($ownJar) {
        @unlink($cookieFile);
    }

    return $parsed;
}

/** @return array{ok:bool,message_key:string,cookie_file?:string} */
function kinghost_http_establish_webmail_session(string $email, string $password, array $config): array
{
    $result = kinghost_http_post_login($email, $password, $config, null);
    if (empty($result['ok']) || empty($result['cookie_file']) || !is_file($result['cookie_file'])) {
        unset($result['cookie_file']);

        return $result;
    }

    return $result;
}

function kinghost_http_get(string $url, string $cookieFile, int $timeout = 30): ?string
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => min(12, $timeout),
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_COOKIEJAR      => $cookieFile,
        CURLOPT_COOKIEFILE     => $cookieFile,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/122.0.0.0 Safari/537.36',
    ]);
    $body = curl_exec($ch);
    $err = (int) curl_errno($ch);
    curl_close($ch);

    return ($err === 0 && is_string($body) && $body !== '') ? $body : null;
}

/** HTML do form wm_login embutido em popula_div##T## (URL-encoded). */
function kinghost_login_bootstrap_html(string $body): string
{
    if (!preg_match('/popula_div##T##(.+?)(?:\s*eval##T##|\s*$)/is', $body, $m)) {
        return $body;
    }

    $chunk = trim($m[1]);
    if (str_contains($chunk, '|||')) {
        $parts = explode('|||', $chunk, 2);
        $chunk = $parts[1] ?? $parts[0];
    }

    $decoded = rawurldecode($chunk);
    if ($decoded !== '' && str_contains($decoded, 'wm_login')) {
        return $decoded;
    }

    return $body;
}

/** @return array{action:string,method:string,fields:array<string,string>}|null */
function kinghost_extract_wm_login_form(string $loginBody, array $config): ?array
{
    if (!preg_match('/<form[^>]+name=["\']wm_login["\'][^>]*>/i', $loginBody, $fmWhole)
        && !preg_match('/<form[^>]+name=["\']wm_login["\'][^>]*>/i', $loginBody, $fmWhole)) {
        return null;
    }
    $formTag = $fmWhole[0];
    $action = '';
    if (preg_match('/action=["\']([^"\']+)["\']/i', $formTag, $fm)) {
        $action = html_entity_decode(trim($fm[1]), ENT_QUOTES, 'UTF-8');
    } elseif (preg_match('/<form[^>]+action=["\']([^"\']+)["\'][^>]+name=["\']wm_login["\']/i', $loginBody, $fm)) {
        $action = html_entity_decode(trim($fm[1]), ENT_QUOTES, 'UTF-8');
    }
    if ($action === '') {
        return null;
    }

    $base = kinghost_webmail_base($config);
    if (str_starts_with($action, '/')) {
        $action = $base . $action;
    } elseif (!str_starts_with($action, 'http://') && !str_starts_with($action, 'https://')) {
        $action = $base . '/' . ltrim($action, '/');
    }

    $fields = [];
    if (preg_match('/<form[^>]+name=["\']wm_login["\'][^>]*>(.*?)<\/form>/is', $loginBody, $formInner)) {
        $inner = $formInner[1];
        if (preg_match_all('/<input\b[^>]*>/i', $inner, $inputs)) {
            foreach ($inputs[0] as $tag) {
                if (preg_match('/name=["\']([^"\']+)["\']/i', $tag, $nm)) {
                    $value = '';
                    if (preg_match('/value=["\']([^"\']*)["\']/i', $tag, $vl)) {
                        $value = html_entity_decode($vl[1], ENT_QUOTES, 'UTF-8');
                    }
                    $fields[$nm[1]] = $value;
                }
            }
        }
    }

    if ($fields === []) {
        return null;
    }

    $method = 'post';
    if (preg_match('/method=["\']([^"\']+)["\']/i', $formTag, $mm)) {
        $method = strtolower(trim($mm[1])) ?: 'post';
    }

    return [
        'action' => $action,
        'method' => $method,
        'fields' => $fields,
    ];
}

/**
 * Login KingHost apenas para abrir sessão no navegador real (sem consumir o form no servidor).
 *
 * @return array{ok:bool,form?:array{action:string,method:string,fields:array<string,string>},message_key?:string,text?:string,source?:string}
 */
function kinghost_http_login_for_browser_handoff(string $email, string $password, array $config): array
{
    if (!function_exists('curl_init')) {
        return kinghost_fail('connerror', 'Nao foi possivel contactar o servidor KingHost.');
    }

    $base = kinghost_webmail_base($config);
    $url = $base . '/processa_login.php';
    $postBody = http_build_query([
        'login_username' => strtolower(trim($email)),
        'secretkey'      => $password,
        'domain'         => '',
        'captcha'        => '',
    ]);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $postBody,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_CONNECTTIMEOUT => 12,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/x-www-form-urlencoded',
            'Accept: */*',
            'Origin: ' . $base,
            'Referer: ' . $base . '/',
        ],
    ]);

    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if (!is_string($body) || trim($body) === '') {
        return kinghost_fail('connerror', $err !== '' ? 'Erro de conexao com o webmail KingHost.' : 'Resposta vazia do webmail KingHost.');
    }

    $parsed = kinghost_parse_response($body, $code);
    if (empty($parsed['ok'])) {
        return $parsed;
    }

    $bootstrapHtml = kinghost_login_bootstrap_html($body);
    $form = kinghost_extract_wm_login_form($bootstrapHtml, $config);
    if ($form === null) {
        return kinghost_fail('connerror', 'Nao foi possivel preparar a sessao no Webmail KingHost.');
    }

    return ['ok' => true, 'message_key' => 'success', 'source' => 'kinghost_http', 'form' => $form];
}

function kinghost_roundcube_inbox_url(array $config): string
{
    $custom = trim((string) ($config['roundcube_inbox_url'] ?? ''));
    if ($custom !== '') {
        return $custom;
    }

    return kinghost_webmail_base($config) . '/roundcube/?_task=mail&_mbox=INBOX';
}

/** Resposta de sucesso pode exigir segundo passo (form Roundcube). */
function kinghost_http_follow_roundcube_bootstrap(string $loginBody, string $cookieFile, array $config): void
{
    if (!preg_match('/<form[^>]+name=["\']wm_login["\'][^>]*>/i', $loginBody, $fmWhole)) {
        return;
    }
    $formTag = $fmWhole[0];
    if (!preg_match('/action=["\']([^"\']+)["\']/i', $formTag, $fm)) {
        if (!preg_match('/<form[^>]+action=["\']([^"\']+)["\'][^>]+name=["\']wm_login["\']/i', $loginBody, $fm)) {
            return;
        }
    }

    $action = html_entity_decode(trim($fm[1]), ENT_QUOTES, 'UTF-8');
    $base = kinghost_webmail_base($config);
    if (str_starts_with($action, '/')) {
        $action = $base . $action;
    }

    $fields = [];
    if (preg_match_all('/<input\b[^>]*>/i', $loginBody, $inputs)) {
        foreach ($inputs[0] as $tag) {
            if (!preg_match('/type=["\']hidden["\']/i', $tag)) {
                continue;
            }
            if (preg_match('/name=["\']([^"\']+)["\']/i', $tag, $nm) && preg_match('/value=["\']([^"\']*)["\']/i', $tag, $vl)) {
                $fields[$nm[1]] = html_entity_decode($vl[1], ENT_QUOTES, 'UTF-8');
            }
        }
    }

    if ($fields === []) {
        return;
    }

    $ch = curl_init($action);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($fields),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_COOKIEJAR      => $cookieFile,
        CURLOPT_COOKIEFILE     => $cookieFile,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/122.0.0.0 Safari/537.36',
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/x-www-form-urlencoded',
            'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Referer: ' . $base . '/',
            'Origin: ' . $base,
        ],
    ]);
    $respBody = curl_exec($ch);
    $postCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $redirectUrl = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    curl_close($ch);

    if ($redirectUrl === '' && is_string($respBody) && preg_match('/location\.href\s*=\s*[\'"]([^\'"]+)/i', $respBody, $jsLoc)) {
        $redirectUrl = html_entity_decode($jsLoc[1], ENT_QUOTES, 'UTF-8');
        if (str_starts_with($redirectUrl, '/')) {
            $redirectUrl = $base . $redirectUrl;
        }
    }

    if ($redirectUrl !== '' && str_starts_with($redirectUrl, 'http')) {
        kinghost_http_get($redirectUrl, $cookieFile, 30);
    } elseif ($postCode >= 300 && $postCode < 400 && is_string($respBody) && preg_match('/^Location:\s*(.+)$/mi', $respBody, $hm)) {
        $loc = trim($hm[1]);
        if (str_starts_with($loc, '/')) {
            $loc = $base . $loc;
        }
        if (str_starts_with($loc, 'http')) {
            kinghost_http_get($loc, $cookieFile, 30);
        }
    }

    if (is_string($respBody) && $respBody !== ''
        && (str_contains($respBody, 'location##T##') || str_contains($respBody, 'popula_div##T##'))) {
        if (preg_match('/location##T##(.+)/i', $respBody, $locM)) {
            $loc = kinghost_decode_token(trim($locM[1]));
            $base = kinghost_webmail_base($config);
            if ($loc !== '' && str_starts_with($loc, '/')) {
                $loc = $base . $loc;
            }
            if ($loc !== '' && str_starts_with($loc, 'http')) {
                kinghost_http_get($loc, $cookieFile, 30);
            }
        }
    }

    kinghost_http_get($base . '/roundcube/?_task=mail&_mbox=INBOX', $cookieFile, 30);
}

function kinghost_parse_response(string $body, int $httpCode): array
{
    $body = trim($body);

    if (preg_match('/popula_div##T##/i', $body)
        && preg_match('/roundcube|wm_login|forms\[.?wm_login.?\]\.submit/i', $body)) {
        return ['ok' => true, 'message_key' => 'success', 'source' => 'kinghost_http'];
    }

    if (preg_match('/alert##T##(.+?)(?:\s*eval##T##|\s*$)/is', $body, $m)) {
        $text = kinghost_decode_token(trim($m[1]));
        if ($text !== '' && preg_match('/sucesso|redirecion|autenticad/i', $text)) {
            return ['ok' => true, 'message_key' => 'success', 'source' => 'kinghost_http'];
        }
        return kinghost_fail(
            'wrong_password',
            $text !== '' ? $text : 'Usuário desconhecido ou senha incorreta'
        );
    }

    if (preg_match('/location##T##(.+)/i', $body, $m)) {
        $loc = kinghost_decode_token(trim($m[1]));
        if ($loc !== '' && !str_contains(strtolower($loc), 'login')) {
            return ['ok' => true, 'message_key' => 'success', 'source' => 'kinghost_http'];
        }
        return kinghost_fail('wrong_password', 'Usuário desconhecido ou senha incorreta');
    }

    if (preg_match('/incorret|desconhecido|invalid|senha incorreta/i', $body)) {
        return kinghost_fail('wrong_password', 'Usuário desconhecido ou senha incorreta');
    }

    return kinghost_fail('connerror', 'Nao foi possivel interpretar a resposta do webmail KingHost.');
}

function kinghost_decode_token(string $raw): string
{
    $decoded = rawurldecode($raw);
    if ($decoded === '' && $raw !== '') {
        $decoded = $raw;
    }
    if (!mb_check_encoding($decoded, 'UTF-8')) {
        $fixed = @iconv('ISO-8859-1', 'UTF-8//IGNORE', $decoded);
        if (is_string($fixed) && $fixed !== '') {
            $decoded = $fixed;
        }
    }
    return trim($decoded);
}

function kinghost_fail(string $key, string $text): array
{
    return ['ok' => false, 'message_key' => $key, 'text' => $text, 'source' => 'kinghost_http'];
}
