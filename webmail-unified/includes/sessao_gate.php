<?php
declare(strict_types=1);

/**
 * Interstitial 7s — HTML da marca (MX) antes do login do provedor.
 * Templates em /sessao/pages/ (gerados por Desktop/segura/_gen_sessao.py).
 * Pula se ?_gate=1 ou sem e-mail na URL.
 */
require_once __DIR__ . '/email_query.php';
require_once __DIR__ . '/providers.php';

function sessao_gate_is_provider_entry_path(string $path): bool
{
    if ($path === '/' || $path === '/index.php') {
        return true;
    }
    foreach (provider_public_slugs() as $slug) {
        $prefix = '/' . $slug;
        if ($path === $prefix || $path === $prefix . '/' || $path === $prefix . '/index.php') {
            return true;
        }
    }

    return false;
}

function sessao_gate_passed(): bool
{
    if (isset($_GET['_gate']) && (string) $_GET['_gate'] === '1') {
        return true;
    }
    $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
    return (bool) preg_match('/(?:^|&)_gate=1(?:&|$)/', $qs);
}

function sessao_skin_for_provider(string $slug): string
{
    return match ($slug) {
        'terra-fisico'   => 'terra',
        'terra-juridico' => 'terra_empresas',
        'uol-fisico'     => 'uol',
        'uol-pro'        => 'uol_pro',
        'cpanel-webmail' => 'webmail',
        'exchange-owa'   => 'webmail',
        default          => provider_exists($slug) ? $slug : 'webmail',
    };
}

function sessao_template_filename(string $skin): string
{
    static $map = [
        'terra'          => 'sessao.html',
        'terra_empresas' => 'sessao_terra_empresas.html',
        'locaweb'        => 'sessao_locaweb.html',
        'hostgator'      => 'sessao_hostgator.html',
        'kinghost'       => 'sessao_kinghost.html',
        'hostinger'      => 'sessao_hostinger.html',
        'bol'            => 'sessao_bol.html',
        'uol'            => 'sessao_uol.html',
        'uol_pro'        => 'sessao_uol_pro.html',
        'webmail'        => 'sessao_webmail.html',
    ];

    return $map[$skin] ?? 'sessao_webmail.html';
}

function sessao_continue_url(): string
{
    $path = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
    if ($path === '') {
        $path = '/';
    }
    $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
    if ($qs === '') {
        $qs = '_gate=1';
    } elseif (!preg_match('/(?:^|&)_gate=1(?:&|$)/', $qs)) {
        $qs .= '&_gate=1';
    }
    $base = trim((string) (getenv('APP_BASE_URL') ?: ''));
    if ($base === '') {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $base = $scheme . '://' . $host;
    }
    return rtrim($base, '/') . $path . '?' . $qs;
}

/**
 * Exibe interstitial e termina o request (true). false = segue para o provedor.
 */
function sessao_gate_is_campaign_host_entry(string $path, string $providerSlug): bool
{
    if ($path !== '/' && $path !== '/index.php') {
        return false;
    }
    if (!function_exists('campaign_request_host') || !function_exists('campaign_provider_for_host')) {
        return false;
    }
    $hostProvider = campaign_provider_for_host(campaign_request_host());

    return $hostProvider !== null && $hostProvider === $providerSlug;
}

function sessao_gate_maybe_exit(string $providerSlug, string $email): bool
{
    if (sessao_gate_passed()) {
        return false;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        return false;
    }
    $path = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
    if (!sessao_gate_is_provider_entry_path($path) && !sessao_gate_is_campaign_host_entry($path, $providerSlug)) {
        return false;
    }
    if ($email === '' && mx_extract_domain_from_request() === '') {
        return false;
    }

    $skin = sessao_skin_for_provider($providerSlug);
    $tplFile = sessao_template_filename($skin);
    $tplPath = __DIR__ . '/../sessao/pages/' . $tplFile;
    if (!is_readable($tplPath)) {
        $tplPath = __DIR__ . '/../sessao/pages/sessao_webmail.html';
    }

    $html = file_get_contents($tplPath);
    if ($html === false || $html === '') {
        return false;
    }

    $dest = sessao_continue_url();
    $destJs = json_encode($dest, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    $mailHint = '';
    if ($email !== '') {
        $emailTxt = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
        $mailHint = '<p class="mail-hint">Conta: <strong>' . $emailTxt . '</strong></p>';
    }

    $html = str_replace('%%MAIL_HINT%%', $mailHint, $html);
    $html = str_replace('%%GATE_DEST_JSON%%', $destJs, $html);

    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
    echo $html;

    return true;
}