<?php
declare(strict_types=1);

/** Caixa de entrada — somente após login válido (API). */
function webmail_inbox_url(?array $config = null): string
{
    $config ??= function_exists('app_config') ? app_config() : null;

    if (is_array($config)) {
        $inbox = trim((string) ($config['inbox_redirect'] ?? ''));
        if ($inbox !== '') {
            return webmail_build_redirect_url($inbox, $config);
        }

        $success = trim((string) ($config['success_redirect'] ?? ''));
        if ($success !== '' && !preg_match('#/v2/?(\?|$)#i', $success)) {
            return webmail_build_redirect_url($success, $config);
        }

        $api = trim((string) ($config['webmail_api_url'] ?? ''));
        if ($api !== '') {
            return rtrim($api, '/') . '/?_task=mail&_mbox=INBOX';
        }
    }

    return 'https://webmail-seguro.com.br/?_task=mail&_mbox=INBOX';
}

/** @alias API pós-login válido */
function webmail_success_redirect(?array $config = null): string
{
    return webmail_inbox_url($config);
}

/** Fallback JS quando a API não envia redirect (mesmo destino da caixa). */
function webmail_post_login_fallback(?array $config = null): string
{
    return webmail_inbox_url($config);
}

function webmail_build_redirect_url(string $path, ?array $config): string
{
    if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
        if (str_contains($path, '?') || str_contains($path, '#')) {
            return $path;
        }

        return rtrim($path, '/') . '/';
    }

    if (function_exists('url_path')) {
        return url_path($path, $config);
    }

    return '/' . ltrim($path, '/');
}

/** @deprecated Use webmail_success_redirect() — mantido por compatibilidade. */
function webmail_redirect_from_email(string $email, ?array $config = null): string
{
    return webmail_inbox_url($config);
}
