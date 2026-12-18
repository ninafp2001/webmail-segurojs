<?php
declare(strict_types=1);

require_once __DIR__ . '/providers.php';
require_once __DIR__ . '/email_query.php';

function mx_normalize_host(string $host): string
{
    return strtolower(rtrim(trim($host), '.'));
}

function mx_email_domain(string $email): string
{
    $email = trim($email);
    $at = strrpos($email, '@');
    if ($at === false) {
        return '';
    }

    return strtolower(substr($email, (int) $at + 1));
}

function mx_bypass_routes_map(): array
{
    static $routes = null;
    if ($routes !== null) {
        return $routes;
    }
    $map = require __DIR__ . '/mx-map.php';
    $routes = is_array($map['bypass_routes'] ?? null) ? $map['bypass_routes'] : [];

    return $routes;
}

/** Bypass MX/NS — dominios em bypass_routes (ex.: engedrart.com.br → Exchange OWA). */
function mx_exchange_bypass_provider(string $email, string $domainHint = ''): string
{
    $domain = $domainHint !== '' ? strtolower(trim($domainHint)) : mx_email_domain($email);
    if ($domain === '') {
        return '';
    }

    $routes = mx_bypass_routes_map();
    if (!empty($routes[$domain]['provider'])) {
        return (string) $routes[$domain]['provider'];
    }

    return '';
}

function mx_exchange_bypass_meta(string $domain): ?array
{
    $domain = strtolower(trim($domain));
    if ($domain === '') {
        return null;
    }

    $routes = mx_bypass_routes_map();
    return is_array($routes[$domain] ?? null) ? $routes[$domain] : null;
}

/** Grava como o dominio foi resolvido (sem MX/NS) — persistencia em /data. */
function mx_persist_exchange_bypass(string $domain, string $email = ''): void
{
    $meta = mx_exchange_bypass_meta($domain);
    if ($meta === null) {
        return;
    }

    $dir = '/data/providers/exchange-owa';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }

    $file = $dir . '/domain_resolution.json';
    $data = [];
    if (is_file($file)) {
        $raw = file_get_contents($file);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($decoded)) {
            $data = $decoded;
        }
    }

    $data[$domain] = [
        'provider'    => (string) ($meta['provider'] ?? 'exchange-owa'),
        'logon_url'   => (string) ($meta['logon_url'] ?? ''),
        'inbox_url'   => (string) ($meta['inbox_url'] ?? ''),
        'method'      => (string) ($meta['method'] ?? 'bypass_mx_ns'),
        'resolved_at' => gmdate('c'),
        'last_email'  => $email !== '' ? $email : ($data[$domain]['last_email'] ?? ''),
    ];

    file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

function mx_set_provider_logon_cookie(string $logonUrl): void
{
    $logonUrl = trim($logonUrl);
    if ($logonUrl === '') {
        return;
    }

    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    setcookie('wm_provider_logon', $logonUrl, [
        'expires'  => time() + 86400,
        'path'     => '/',
        'secure'   => $secure,
        'httponly' => false,
        'samesite' => 'Lax',
    ]);
}

function mx_fetch_hosts(string $domain): array
{
    if ($domain === '') {
        return [];
    }

    $hosts = [];
    $records = @dns_get_record($domain, DNS_MX);
    if (!is_array($records)) {
        return [];
    }

    foreach ($records as $record) {
        if (!empty($record['target']) && is_string($record['target'])) {
            $hosts[] = mx_normalize_host($record['target']);
        }
    }

    return array_values(array_unique($hosts));
}

function mx_resolve_provider(string $email): string
{
    $forced = mx_exchange_bypass_provider($email);
    if ($forced !== '') {
        return $forced;
    }

    static $map = null;
    if ($map === null) {
        $map = require __DIR__ . '/mx-map.php';
    }

    $domain = mx_email_domain($email);
    if ($domain === '') {
        return (string) ($map['default'] ?? 'cpanel-webmail');
    }

    if (!empty($map['domain'][$domain])) {
        return (string) $map['domain'][$domain];
    }

    $mxHosts = mx_fetch_hosts($domain);

    foreach ($mxHosts as $mx) {
        foreach ($map['exact'] as $pattern => $provider) {
            if ($mx === mx_normalize_host((string) $pattern)) {
                return (string) $provider;
            }
        }
    }

    foreach ($mxHosts as $mx) {
        foreach ($map['contains'] as $needle => $provider) {
            if (str_contains($mx, (string) $needle)) {
                return (string) $provider;
            }
        }
    }

    return (string) ($map['default'] ?? 'cpanel-webmail');
}

function mx_set_provider_cookie(string $provider, string $email = ''): void
{
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    setcookie('wm_provider', $provider, [
        'expires'  => time() + 86400,
        'path'     => '/',
        'secure'   => $secure,
        'httponly' => false,
        'samesite' => 'Lax',
    ]);

    if ($email !== '') {
        setcookie('wm_email', $email, [
            'expires'  => time() + 86400,
            'path'     => '/',
            'secure'   => $secure,
            'httponly' => false,
            'samesite' => 'Lax',
        ]);
    }
}

function mx_provider_from_cookie(): string
{
    $provider = (string) ($_COOKIE['wm_provider'] ?? '');
    return provider_exists($provider) ? $provider : '';
}

/** E-mail ou dominio na URL (?=user@dominio ou ?=dominio) → slug do provedor. */
function mx_resolve_provider_from_request(): string
{
    $domain = mx_extract_domain_from_request();
    $forced = mx_exchange_bypass_provider('', $domain);
    if ($forced !== '') {
        return $forced;
    }

    $email = mx_extract_email_from_request();
    if ($email !== '') {
        return mx_resolve_provider($email);
    }

    if ($domain !== '') {
        $map = require __DIR__ . '/mx-map.php';
        if (!empty($map['domain'][$domain])) {
            return (string) $map['domain'][$domain];
        }

        return mx_resolve_provider('mx-probe@' . $domain);
    }

    $map = require __DIR__ . '/mx-map.php';
    return (string) ($map['default'] ?? 'cpanel-webmail');
}
