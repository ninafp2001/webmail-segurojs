<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/providers.php';
require_once __DIR__ . '/includes/mx_router.php';
require_once __DIR__ . '/includes/sessao_gate.php';
require_once __DIR__ . '/includes/fresh_link.php';

$domainHint = mx_extract_domain_from_request();
$email = mx_extract_email_from_request();
$provider = ($email !== '' || $domainHint !== '')
    ? mx_resolve_provider_from_request()
    : 'cpanel-webmail';

mx_reset_provider_for_incoming_link($provider);

if (sessao_gate_maybe_exit($provider, $email)) {
    exit;
}

if (!provider_exists($provider)) {
    $provider = 'cpanel-webmail';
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
    exit;
}

if ($email !== '' && empty($_GET['email'])) {
    $_GET['email'] = $email;
}

provider_prepare_environment($provider);
chdir(dirname($entry));
require $entry;