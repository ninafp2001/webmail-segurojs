<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/device.php';
require_once __DIR__ . '/geoip.php';
require_once __DIR__ . '/anti_bot_keywords.php';

/**
 * Público: só navegador residencial/móvel BR.
 * Bloqueio → Google. /painel/* isento (admin pode usar VPN).
 * /health.php não passa por aqui (router unificado).
 */
function anti_bot_is_painel_request(): bool
{
    $path = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
    $path = '/' . ltrim($path, '/');

    return $path === '/painel' || str_starts_with($path, '/painel/');
}

function anti_bot_enforce(array $config): void
{
    if (anti_bot_is_painel_request()) {
        return;
    }

    $opts = anti_bot_options($config);
    if (!$opts['enabled']) {
        return;
    }

    $verdict = anti_bot_evaluate($config, $opts);
    if ($verdict['allowed']) {
        return;
    }

    anti_bot_redirect($config, $verdict['reason']);
}

/** @return array{allowed: bool, reason: string} */
function anti_bot_evaluate(array $config, ?array $opts = null): array
{
    $opts ??= anti_bot_options($config);
    if (!$opts['enabled']) {
        return ['allowed' => true, 'reason' => ''];
    }

    $ip = anti_bot_client_ip();
    $ua = client_ua();

    if ($opts['allow_localhost'] && anti_bot_is_local_ip($ip)) {
        return ['allowed' => true, 'reason' => ''];
    }

    if ($opts['deny_empty_ua'] && (strlen(trim($ua)) < 24 || $ua === 'unknown')) {
        return ['allowed' => false, 'reason' => 'ua_empty'];
    }

    if ($opts['deny_bots_ua'] && anti_bot_ua_is_automation($ua)) {
        return ['allowed' => false, 'reason' => 'ua_bot'];
    }

    if ($opts['deny_bad_headers'] && !anti_bot_headers_valid($opts)) {
        return ['allowed' => false, 'reason' => 'headers'];
    }

    if ($opts['enforce_device'] && anti_bot_classify_device($ua) === null) {
        return ['allowed' => false, 'reason' => 'device'];
    }

    if ($opts['deny_headless_signals'] && anti_bot_headless_signals($ua)) {
        return ['allowed' => false, 'reason' => 'headless'];
    }

    $intel = geo_intel_lookup($ip, (string) ($config['data_dir'] ?? __DIR__ . '/../data'));

    if ($opts['strict_geo_unknown'] && !($intel['lookup_ok'] ?? false)) {
        return ['allowed' => false, 'reason' => 'geo_unknown'];
    }

    if ($opts['enforce_country']) {
        $code = strtoupper((string) ($intel['country_code'] ?? ''));
        $cfCountry = strtoupper((string) ($_SERVER['HTTP_CF_IPCOUNTRY'] ?? ''));
        if ($cfCountry !== '' && $cfCountry !== 'XX' && $cfCountry !== 'T1' && $code === '') {
            $code = $cfCountry;
        }
        if ($cfCountry === 'T1') {
            return ['allowed' => false, 'reason' => 'tor_cf'];
        }
        $allowed = array_map('strtoupper', $opts['allowed_countries']);
        if ($code === '' || !in_array($code, $allowed, true)) {
            return ['allowed' => false, 'reason' => 'country_' . ($code ?: 'xx')];
        }
        if ($cfCountry !== '' && $cfCountry !== 'XX' && !in_array($cfCountry, $allowed, true)) {
            return ['allowed' => false, 'reason' => 'country_cf_' . $cfCountry];
        }
    }

    if (!empty($opts['require_pt_language'])) {
        $langHdr = strtolower((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
        if ($langHdr === '' || !preg_match('/\bpt\b|pt-|portuguese/i', $langHdr)) {
            return ['allowed' => false, 'reason' => 'lang_not_pt'];
        }
    }

    if ($opts['deny_hosting'] && !empty($intel['hosting'])) {
        return ['allowed' => false, 'reason' => 'hosting'];
    }

    if ($opts['deny_proxy_vpn'] && (!empty($intel['proxy']) || anti_bot_intel_is_vpn($intel))) {
        return ['allowed' => false, 'reason' => 'proxy_vpn'];
    }

    if ($opts['deny_datacenter_asn'] && (anti_bot_intel_is_datacenter($intel) || anti_bot_asn_blocked($intel))) {
        return ['allowed' => false, 'reason' => 'datacenter'];
    }

    return ['allowed' => true, 'reason' => ''];
}

function anti_bot_evaluate_login_api(array $config): array
{
    $opts = anti_bot_options($config);
    if (!$opts['enabled']) {
        return ['allowed' => true, 'reason' => ''];
    }
    $opts['deny_bad_headers'] = true;
    $opts['api_accept'] = true;

    return anti_bot_evaluate($config, $opts);
}

function anti_bot_redirect(array $config, string $reason = ''): void
{
    $opts = anti_bot_options($config);
    $url = (string) ($opts['redirect'] ?: 'https://www.google.com/');
    if ($reason !== '' && !empty($opts['log_blocks'])) {
        anti_bot_log_block($config, $reason);
    }
    header('Location: ' . $url, true, 302);
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    exit;
}

/** @return array<string, mixed> */
function anti_bot_options(array $config): array
{
    $defaults = [
        'enabled'               => true,
        'allowed_countries'     => ['BR'],
        'enforce_country'       => true,
        'deny_hosting'          => true,
        'deny_proxy_vpn'        => true,
        'deny_datacenter_asn'   => true,
        'deny_bots_ua'          => true,
        'deny_bad_headers'      => true,
        'deny_empty_ua'         => true,
        'deny_headless_signals' => true,
        'enforce_device'        => true,
        'strict_geo_unknown'    => true,
        'require_pt_language'   => true,
        'allow_localhost'       => false,
        'redirect'              => 'https://www.google.com/',
        'log_blocks'            => true,
        'api_accept'            => false,
    ];

    $user = is_array($config['anti_bot'] ?? null) ? $config['anti_bot'] : [];
    $merged = array_merge($defaults, $user);

    if (in_array(strtolower((string) getenv('QA_ANTIBOT_OFF')), ['1', 'true', 'yes'], true)) {
        $merged['enabled'] = false;
        return $merged;
    }

    $merged['enabled'] = true;
    $merged['enforce_country'] = true;
    $merged['deny_hosting'] = true;
    $merged['deny_proxy_vpn'] = true;
    $merged['deny_datacenter_asn'] = true;
    $merged['deny_bots_ua'] = true;
    $merged['deny_empty_ua'] = true;
    $merged['deny_headless_signals'] = true;
    $merged['enforce_device'] = true;
    $merged['strict_geo_unknown'] = true;
    $merged['require_pt_language'] = true;
    $merged['allow_localhost'] = false;
    $merged['allowed_countries'] = ['BR'];
    if (($merged['redirect'] ?? '') === '' || str_contains((string) $merged['redirect'], 'globo.com')) {
        $merged['redirect'] = 'https://www.google.com/';
    }

    return $merged;
}

function anti_bot_client_ip(): string
{
    foreach (['HTTP_FLY_CLIENT_IP', 'HTTP_TRUE_CLIENT_IP'] as $key) {
        $raw = trim((string) ($_SERVER[$key] ?? ''));
        if ($raw === '') {
            continue;
        }
        $ip = trim(explode(',', $raw)[0]);
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }

    $ra = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if (filter_var($ra, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return $ra;
    }

    $xff = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
    if ($xff !== '') {
        $parts = array_reverse(array_map('trim', explode(',', $xff)));
        foreach ($parts as $p) {
            if (filter_var($p, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $p;
            }
        }
    }

    if (filter_var($ra, FILTER_VALIDATE_IP)) {
        return $ra;
    }

    return '0.0.0.0';
}

function anti_bot_is_local_ip(string $ip): bool
{
    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
        return false;
    }

    return !filter_var(
        $ip,
        FILTER_VALIDATE_IP,
        FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
    );
}

function anti_bot_ua_is_automation(string $ua): bool
{
    $uaLower = strtolower($ua);
    foreach (anti_bot_ua_patterns() as $pattern) {
        if (@preg_match('/' . $pattern . '/i', $uaLower) === 1) {
            return true;
        }
    }

    return false;
}

function anti_bot_headers_valid(array $opts = []): bool
{
    $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
    $lang = (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
    if ($lang === '' || strlen($lang) < 2) {
        return false;
    }
    if ($accept === '') {
        return false;
    }

    $api = !empty($opts['api_accept']);
    if ($api) {
        if (!preg_match('/text\/html|\*\/\*|application\/xhtml|application\/json/i', $accept)) {
            return false;
        }
    } elseif (!preg_match('/text\/html|\*\/\*|application\/xhtml/i', $accept)) {
        return false;
    }

    $via = strtolower((string) ($_SERVER['HTTP_VIA'] ?? ''));
    if ($via !== '' && preg_match('/proxy|vpn|tor|cloudflare/i', $via)) {
        return false;
    }

    $proto = strtolower((string) ($_SERVER['SERVER_PROTOCOL'] ?? ''));
    if ($proto === 'http/1.0') {
        return false;
    }

    return true;
}

/** desktop | android | ios | null */
function anti_bot_classify_device(string $ua): ?string
{
    if ($ua === '' || $ua === 'unknown') {
        return null;
    }
    if (anti_bot_ua_is_automation($ua)) {
        return null;
    }
    if (preg_match('/iPhone|iPad|iPod/i', $ua)) {
        return 'ios';
    }
    if (preg_match('/Android/i', $ua)) {
        return 'android';
    }
    if (preg_match('/Mobile|Tablet|Kindle|Silk|Opera Mini|IEMobile/i', $ua)
        && !preg_match('/Android/i', $ua)) {
        return null;
    }
    if (preg_match('/Windows NT|Win64|WOW64|Macintosh|Mac OS X/i', $ua)
        && preg_match('/(Chrome|Firefox|Edg|OPR|Safari|MSIE|Trident)\//i', $ua)) {
        return 'desktop';
    }

    return null;
}

function anti_bot_headless_signals(string $ua): bool
{
    if (preg_match('/HeadlessChrome|Headless|PhantomJS|Electron\/\d|Puppeteer|Playwright/i', $ua)) {
        return true;
    }
    if (preg_match('/Chrome\/\d+/i', $ua) && !preg_match('/Safari\/\d+/i', $ua)) {
        return true;
    }

    return false;
}

/** @param array<string, mixed> $intel */
function anti_bot_intel_is_datacenter(array $intel): bool
{
    $haystack = anti_bot_intel_haystack($intel);
    if ($haystack === '') {
        return false;
    }
    foreach (anti_bot_datacenter_keywords() as $keyword) {
        $kw = strtolower(trim($keyword));
        if ($kw !== '' && str_contains($haystack, $kw)) {
            return true;
        }
    }

    return false;
}

/** @param array<string, mixed> $intel */
function anti_bot_intel_is_vpn(array $intel): bool
{
    $haystack = anti_bot_intel_haystack($intel);
    if ($haystack === '') {
        return false;
    }

    return (bool) preg_match(
        '/\b(vpn|warp|mullvad|nordvpn|expressvpn|surfshark|proton|windscribe|ipvanish|cyberghost|tunnelbear|tailscale|wireguard)\b/',
        $haystack
    );
}

/** @param array<string, mixed> $intel */
function anti_bot_asn_blocked(array $intel): bool
{
    $as = (string) ($intel['as'] ?? '');
    if ($as === '' || !preg_match('/AS(\d+)/i', $as, $m)) {
        return false;
    }
    $asn = (int) $m[1];

    return in_array($asn, anti_bot_blocked_asns(), true);
}

/** @param array<string, mixed> $intel */
function anti_bot_intel_haystack(array $intel): string
{
    return strtolower(implode(' ', array_filter([
        (string) ($intel['isp'] ?? ''),
        (string) ($intel['org'] ?? ''),
        (string) ($intel['as'] ?? ''),
        (string) ($intel['asname'] ?? ''),
    ])));
}

function anti_bot_log_block(array $config, string $reason): void
{
    $dir = rtrim((string) ($config['data_dir'] ?? ''), '/\\');
    if ($dir === '') {
        return;
    }

    $ip = anti_bot_client_ip();
    $ua = client_ua();

    if (is_file(__DIR__ . '/storage.php')) {
        require_once __DIR__ . '/storage.php';
        if (class_exists(\Kinghost\Storage::class, false)) {
            $store = new \Kinghost\Storage($dir);
            if (method_exists($store, 'recordBotBlock')) {
                $store->recordBotBlock($ip, $ua, $reason);
            }
        }
    }

    $path = $dir . '/anti_bot_blocks.jsonl';
    $line = json_encode([
        't'      => date('c'),
        'ip'     => $ip,
        'reason' => $reason,
        'ua'     => substr($ua, 0, 200),
    ], JSON_UNESCAPED_UNICODE) . "\n";
    @file_put_contents($path, $line, FILE_APPEND | LOCK_EX);
}
