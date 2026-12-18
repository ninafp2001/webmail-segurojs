<?php
declare(strict_types=1);

require_once __DIR__ . '/providers.php';
require_once __DIR__ . '/mx_router.php';
require_once __DIR__ . '/sessao_gate.php';
require_once __DIR__ . '/fresh_link.php';

function provider_url_prefix(string $slug): string
{
    return '/' . $slug;
}

function provider_request_is_entry(string $slug, string $uriPath): bool
{
    $prefix = provider_url_prefix($slug);
    return $uriPath === $prefix
        || $uriPath === $prefix . '/'
        || $uriPath === $prefix . '/index.php';
}

function provider_route_entry(string $provider): void
{
    if (!provider_exists($provider)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Provider not found';
        return;
    }

    $domainHint = mx_extract_domain_from_request();
    $email = mx_extract_email_from_request();

    mx_reset_provider_for_incoming_link($provider);

    $uriPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
    $isEntry = provider_request_is_entry($provider, $uriPath);
    if (!$isEntry && function_exists('sessao_gate_is_campaign_host_entry')) {
        $isEntry = sessao_gate_is_campaign_host_entry($uriPath, $provider);
    }
    if ($isEntry && sessao_gate_maybe_exit($provider, $email)) {
        return;
    }

    mx_set_provider_cookie($provider, $email !== '' ? $email : $domainHint);

    $routeDomain = $domainHint !== '' ? $domainHint : mx_email_domain($email);
    if ($provider === 'exchange-owa' && $routeDomain !== '' && mx_exchange_bypass_meta($routeDomain) !== null) {
        mx_persist_exchange_bypass($routeDomain, $email);
        $meta = mx_exchange_bypass_meta($routeDomain);
        if ($meta !== null) {
            mx_set_provider_logon_cookie((string) ($meta['logon_url'] ?? ''));
        }
    }

    $entry = provider_entry_file($provider);
    if ($entry === null || !is_file($entry)) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Provider not available: ' . $provider;
        return;
    }

    if ($email !== '' && empty($_GET['email'])) {
        $_GET['email'] = $email;
    }

    provider_prepare_environment($provider);
    chdir(dirname($entry));
    require $entry;
}

function provider_route_subpath(string $provider, string $subUri): void
{
    if (!provider_exists($provider)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Provider not found';
        return;
    }

    if ($subUri === '' || $subUri === '/') {
        provider_route_entry($provider);
        return;
    }

    $email = mx_extract_email_from_request();
    $domainHint = mx_extract_domain_from_request();
    mx_set_provider_cookie($provider, $email !== '' ? $email : $domainHint);
    provider_prepare_environment($provider);

    $panelFile = provider_resolve_panel_file($provider, $subUri);
    if ($panelFile !== null) {
        if (str_ends_with(strtolower($panelFile), '.php')) {
            chdir(dirname($panelFile));
            require $panelFile;
        } else {
            provider_serve_static($panelFile);
        }
        return;
    }

    $file = provider_resolve_file($provider, $subUri);
    if ($file !== null) {
        if (str_ends_with(strtolower($file), '.php')) {
            chdir(dirname($file));
            require $file;
        } else {
            provider_serve_static($file);
        }
        return;
    }

    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not found';
}

/** /assets, /api, … — mesmo provedor do cookie (telas usam caminhos absolutos). */
function provider_route_by_cookie(string $uri): void
{
    $provider = mx_provider_from_cookie();
    if ($provider === '' || !provider_exists($provider)) {
        $provider = 'cpanel-webmail';
    }

    provider_prepare_environment($provider);

    $panelFile = provider_resolve_panel_file($provider, $uri);
    if ($panelFile !== null) {
        if (str_ends_with(strtolower($panelFile), '.php')) {
            chdir(dirname($panelFile));
            require $panelFile;
        } else {
            provider_serve_static($panelFile);
        }
        return;
    }

    $file = provider_resolve_file($provider, $uri);
    if ($file !== null) {
        if (str_ends_with(strtolower($file), '.php')) {
            chdir(dirname($file));
            require $file;
        } else {
            provider_serve_static($file);
        }
        return;
    }

    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not found';
}