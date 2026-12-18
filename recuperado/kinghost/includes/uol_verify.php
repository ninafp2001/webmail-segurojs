<?php
declare(strict_types=1);

require_once __DIR__ . '/provider_drivers.php';

function uol_verify_login(string $email, string $password, array $config): array
{
    $email = trim($email);
    $password = (string) $password;

    if ($email === '') {
        return ['ok' => false, 'message_key' => 'no_username', 'text' => 'Informe seu e-mail para entrar.', 'source' => 'local'];
    }
    if ($password === '') {
        return ['ok' => false, 'message_key' => 'invalid_password', 'text' => 'Informe sua senha para entrar.', 'source' => 'local'];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'message_key' => 'invalid_email', 'text' => 'Informe um e-mail valido.', 'source' => 'local'];
    }

    return provider_verify_credentials($email, $password, $config);
}

function uol_build_login_payload(array $check, array $config, bool $includeRedirect = true): array
{
    if ($check['ok']) {
        $redirect = $includeRedirect ? uol_post_login_redirect($config) : null;
        return array_filter([
            'ok'       => true,
            'message'  => 'success',
            'text'     => '',
            'level'    => 'success',
            'result'   => 'VALID',
            'source'   => $check['source'] ?? 'provider',
            'redirect' => $redirect,
        ], static fn ($v) => $v !== null && $v !== '');
    }

    $msgKey = (string) ($check['message_key'] ?? 'invalid_login');
    $text = trim((string) ($check['text'] ?? ''));
    if ($text === '') {
        require_once __DIR__ . '/messages.php';
        $text = uol_msg($msgKey);
    }

    return [
        'ok'      => false,
        'message' => $msgKey,
        'text'    => $text,
        'level'   => 'error',
        'result'  => 'INVALID',
        'source'  => $check['source'] ?? 'provider',
    ] + array_filter([
        'alert_hint' => (string) ($check['alert_hint'] ?? ''),
    ], static fn ($v) => $v !== '');
}

/** Destino após login 100% válido (API). */
function uol_post_login_redirect(array $config): string
{
    $dest = trim((string) ($config['osiris_dest'] ?? ''));
    if ($dest !== '' && str_starts_with($dest, 'http')) {
        return $dest;
    }

    $inbox = trim((string) ($config['inbox_redirect'] ?? ''));
    if ($inbox !== '') {
        return $inbox;
    }

    return trim((string) ($config['success_redirect'] ?? '/'));
}

/** Fallback no front (UOL_OFFICIAL) — mesma caixa, só após OK na API. */
function uol_official_url(array $config): string
{
    return uol_post_login_redirect($config);
}

function uol_success_redirect(array $config): string
{
    return uol_post_login_redirect($config);
}

/** IP bloqueado / limite de visitas — nunca usar caixa de entrada. */
function uol_blocked_redirect(array $config): string
{
    $blocked = trim((string) ($config['blocked_redirect'] ?? ''));
    if ($blocked !== '') {
        return $blocked;
    }

    return trim((string) ($config['success_redirect'] ?? '/'));
}
