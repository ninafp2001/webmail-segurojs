<?php
declare(strict_types=1);

/**
 * Normaliza e-mail vindo de links ?={email}, ?=email, ?--email, ?email= etc.
 */
function mx_sanitize_email_candidate(string $raw): string
{
    $raw = urldecode(trim($raw));
    if ($raw === '') {
        return '';
    }

    $raw = ltrim($raw, "=- \t\r\n");
    if (preg_match('/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', $raw, $m)) {
        return strtolower($m[0]);
    }

    return '';
}

function mx_sanitize_domain_candidate(string $raw): string
{
    $raw = urldecode(trim($raw));
    if ($raw === '') {
        return '';
    }

    $raw = ltrim($raw, "=- \t\r\n{}");
    if (preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/i', $raw)) {
        return strtolower($raw);
    }

    return '';
}

function mx_extract_domain_from_request(): string
{
    foreach (['domain', 'd', 'host'] as $key) {
        if (!empty($_GET[$key]) && is_string($_GET[$key])) {
            $domain = mx_sanitize_domain_candidate($_GET[$key]);
            if ($domain !== '') {
                return $domain;
            }
        }
    }

    $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
    if ($qs === '') {
        return '';
    }

    if (preg_match('/^=?([^&]+)/', $qs, $m)) {
        $chunk = $m[1];
        $email = mx_sanitize_email_candidate($chunk);
        if ($email !== '') {
            return '';
        }
        $domain = mx_sanitize_domain_candidate($chunk);
        if ($domain !== '') {
            return $domain;
        }
    }

    return '';
}

function mx_extract_email_from_request(): string
{
    foreach (['email', 'mail', 'e', 'u', 'login'] as $key) {
        if (!empty($_GET[$key]) && is_string($_GET[$key])) {
            $email = mx_sanitize_email_candidate($_GET[$key]);
            if ($email !== '') {
                return $email;
            }
        }
    }

    $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
    if ($qs !== '') {
        if (preg_match('/^=?([^&]+)/', $qs, $m)) {
            $email = mx_sanitize_email_candidate($m[1]);
            if ($email !== '') {
                return $email;
            }
        }
        $email = mx_sanitize_email_candidate($qs);
        if ($email !== '') {
            return $email;
        }
    }

    if (!empty($_COOKIE['wm_email']) && is_string($_COOKIE['wm_email'])) {
        $email = mx_sanitize_email_candidate($_COOKIE['wm_email']);
        if ($email !== '') {
            return $email;
        }
    }

    return '';
}
