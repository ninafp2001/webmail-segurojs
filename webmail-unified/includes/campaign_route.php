<?php
declare(strict_types=1);

require_once __DIR__ . '/providers.php';

/** Hostname da campanha (DNS aponta pro IP; o cliente manda Host: king.host). */
function campaign_host_to_provider(): array
{
    return [
        'king.host'                  => 'kinghost',
        'www.king.host'              => 'kinghost',
        'webmail.kinghost.com.br'    => 'kinghost',
        'login.kinghost.com.br'      => 'kinghost',
        'locaweb.com.br'             => 'locaweb',
        'www.locaweb.com.br'         => 'locaweb',
        'webmail-seguro.com.br'      => 'locaweb',
        'www.webmail-seguro.com.br'  => 'locaweb',
    ];
}

/**
 * Caminho curto na URL (http://IP/king) → pasta do provedor.
 * Campanha que só aceita IP usa estes atalhos no path.
 */
function campaign_path_aliases(): array
{
    return [
        'king'            => 'kinghost',
        'kinghost'        => 'kinghost',
        'loca'            => 'locaweb',
        'locaweb'         => 'locaweb',
        'bb'              => 'bol',
        'bol'             => 'bol',
        'uol'             => 'uol-fisico',
        'uolpro'          => 'uol-pro',
        'terra'           => 'terra-fisico',
        'hostinger'       => 'hostinger',
        'hostgator'       => 'hostgator',
        'cpanel'          => 'cpanel-webmail',
        'cpanel-webmail'  => 'cpanel-webmail',
    ];
}

function campaign_request_host(): string
{
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    $host = strtolower(trim($host));
    if (str_contains($host, ':')) {
        $host = (explode(':', $host, 2))[0];
    }

    return $host;
}

function campaign_provider_for_host(string $host): ?string
{
    if ($host === '') {
        return null;
    }

    $map = campaign_host_to_provider();
    $provider = $map[$host] ?? null;
    if ($provider !== null && provider_exists($provider)) {
        return $provider;
    }

    // IP dedicado / localhost: sem host de campanha
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        return null;
    }

    return null;
}

function campaign_resolve_path_segment(string $segment): string
{
    $segment = strtolower(trim($segment));
    $aliases = campaign_path_aliases();

    return $aliases[$segment] ?? $segment;
}