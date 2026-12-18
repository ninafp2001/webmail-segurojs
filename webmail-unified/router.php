<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/providers.php';
require_once __DIR__ . '/includes/provider_route.php';
require_once __DIR__ . '/includes/campaign_route.php';

$uri = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$uri = '/' . ltrim($uri, '/');
$requestHost = campaign_request_host();

if ($uri === '/health.php') {
    require __DIR__ . '/health.php';
    exit;
}

if ($uri === '/painel' || str_starts_with($uri, '/painel/')) {
    $painelFile = __DIR__ . '/painel' . ($uri === '/painel' ? '/index.php' : substr($uri, strlen('/painel')));
    if (is_dir($painelFile)) {
        $painelFile = rtrim($painelFile, '/') . '/index.php';
    }
    if (is_file($painelFile)) {
        if (str_ends_with(strtolower($painelFile), '.php')) {
            chdir(dirname($painelFile));
            require $painelFile;
        } else {
            provider_serve_static($painelFile);
        }
        exit;
    }
}

if ($uri === '/' || $uri === '/index.php') {
    $hostProvider = campaign_provider_for_host($requestHost);
    if ($hostProvider !== null) {
        provider_route_entry($hostProvider);
        exit;
    }
    require __DIR__ . '/index.php';
    exit;
}

if (preg_match('#^/([a-z0-9-]+)(/.*)?$#', $uri, $m)) {
    $slug = campaign_resolve_path_segment($m[1]);
    if (provider_exists($slug)) {
        $subUri = $m[2] ?? '/';
        if ($subUri === '') {
            $subUri = '/';
        }
        provider_route_subpath($slug, $subUri);
        exit;
    }
}

if (preg_match('#^/p/([a-z0-9-]+)(/.*)?$#', $uri, $m)) {
    $slug = $m[1];
    if (provider_exists($slug)) {
        $subUri = $m[2] ?? '/';
        if ($subUri === '' || $subUri === '/') {
            provider_route_entry($slug);
        } else {
            provider_route_subpath($slug, $subUri);
        }
        exit;
    }
}

provider_route_by_cookie($uri);