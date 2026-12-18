<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/provider_route.php';

header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

$base = rtrim((string) (getenv('APP_BASE_URL') ?: ''), '/');
if ($base === '') {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http';
    $base = $scheme . '://' . (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
}

$slugs = provider_public_slugs();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Webmail — escolha o provedor</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #0f1419; color: #e7ecef; margin: 2rem; line-height: 1.5; }
        h1 { font-size: 1.25rem; font-weight: 600; }
        ul { list-style: none; padding: 0; }
        li { margin: 0.5rem 0; }
        a { color: #6cf0c2; text-decoration: none; }
        a:hover { text-decoration: underline; }
        .hint { color: #8b9aab; font-size: 0.9rem; margin-top: 1.5rem; }
    </style>
</head>
<body>
    <h1>Provedores (URL separada por pasta)</h1>
    <ul>
<?php foreach ($slugs as $slug): ?>
        <li><a href="<?= htmlspecialchars($base . '/' . $slug, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($base . '/' . $slug, ENT_QUOTES, 'UTF-8') ?></a></li>
<?php endforeach; ?>
    </ul>
    <p class="hint">Painel unificado: <a href="<?= htmlspecialchars($base . '/painel/', ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($base . '/painel/', ENT_QUOTES, 'UTF-8') ?></a></p>
    <p class="hint">Use o link da pasta do provedor com <code>?=email@dominio</code> quando precisar pré-preencher (sem consulta MX na raiz).</p>
</body>
</html>