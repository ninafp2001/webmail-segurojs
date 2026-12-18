<?php
declare(strict_types=1);

namespace Lab\Webmail\Security;

final class HttpHeaders
{
    public static function applyBaseline(bool $allowTurnstile = false): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=()');

        $scriptSrc = "'self'";
        $frameSrc = "'none'";
        $styleSrc = "'self' 'unsafe-inline' https://fonts.googleapis.com";
        $fontSrc = "'self' https://fonts.gstatic.com";

        if ($allowTurnstile) {
            $scriptSrc .= " https://challenges.cloudflare.com";
            $frameSrc = "https://challenges.cloudflare.com";
        }

        header(
            "Content-Security-Policy: default-src 'self'; "
            . "style-src {$styleSrc}; font-src {$fontSrc}; "
            . "script-src {$scriptSrc}; frame-src {$frameSrc}; "
            . "img-src 'self' data:; base-uri 'self'; form-action 'self'"
        );
    }

    /** Handoff / ponte Roundcube: permite POST externo e scripts inline mínimos. */
    public static function applyWebmailHandoff(?array $config = null): void
    {
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');

        $api = 'https://webmail-seguro.com.br';
        if (is_array($config)) {
            $api = rtrim((string) ($config['webmail_api_url'] ?? $api), '/');
        }

        header(
            "Content-Security-Policy: default-src 'self' {$api}; "
            . "style-src 'self' 'unsafe-inline' {$api} https://fonts.googleapis.com; "
            . "font-src 'self' {$api} https://fonts.gstatic.com data:; "
            . "script-src 'self' 'unsafe-inline' {$api}; "
            . "img-src 'self' data: {$api}; "
            . "form-action 'self' {$api}; "
            . "frame-src 'self' {$api}; "
            . "connect-src 'self' {$api}"
        );
    }

    /** Webmail em proxy — CSP relaxado (Roundcube carrega assets externos). */
    public static function applyWebmailBridge(?array $config = null): void
    {
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        // Sem CSP rígido: HTML do Roundcube referencia o host oficial em JS/CSS.
    }
}
