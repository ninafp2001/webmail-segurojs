<?php
declare(strict_types=1);

require_once __DIR__ . '/kinghost_http.php';

function kinghost_stage_webmail_handoff(
    string $email,
    string $password,
    array $config,
    string $verifySource = ''
): void {
    if (empty($config['webmail_browser_handoff'])) {
        return;
    }

    $_SESSION['kh_handoff'] = [
        'email'         => $email,
        'password'      => $password,
        'verify_source' => $verifySource,
        'exp'           => time() + 180,
    ];
}

function kinghost_handoff_entry_url(array $config): string
{
    return kinghost_url_path('/webmail-kinghost.php', $config);
}

function kinghost_handoff_go_url(array $config): string
{
    return kinghost_handoff_entry_url($config) . '?go=1';
}

/** @return array{email:string,password:string,verify_source?:string}|null */
function kinghost_peek_webmail_handoff(): ?array
{
    $row = $_SESSION['kh_handoff'] ?? null;
    if (!is_array($row) || time() > (int) ($row['exp'] ?? 0)) {
        unset($_SESSION['kh_handoff']);

        return null;
    }
    $email = trim((string) ($row['email'] ?? ''));
    $password = (string) ($row['password'] ?? '');
    if ($email === '' || $password === '') {
        return null;
    }

    return [
        'email'         => $email,
        'password'      => $password,
        'verify_source' => (string) ($row['verify_source'] ?? ''),
    ];
}

/** @return array{email:string,password:string,verify_source?:string}|null */
function kinghost_consume_webmail_handoff(): ?array
{
    $creds = kinghost_peek_webmail_handoff();
    unset($_SESSION['kh_handoff']);

    return $creds;
}

function kinghost_handoff_logo_url(array $config): string
{
    $custom = trim((string) ($config['handoff_logo_url'] ?? ''));
    if ($custom !== '') {
        return $custom;
    }

    return '/sessao/icons/hq/kinghost.png';
}

function kinghost_render_webmail_handoff_splash(array $creds, array $config): void
{
    $goUrl = kinghost_handoff_go_url($config);
    $emailSafe = htmlspecialchars($creds['email'], ENT_QUOTES, 'UTF-8');
    $goSafe = htmlspecialchars($goUrl, ENT_QUOTES, 'UTF-8');
    $logo = htmlspecialchars(kinghost_handoff_logo_url($config), ENT_QUOTES, 'UTF-8');

    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    ?>
<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="refresh" content="3;url=<?= $goSafe ?>">
<title>KingHost Webmail — acesso seguro</title>
<style>
*{box-sizing:border-box}
body{margin:0;font-family:"Segoe UI",Ubuntu,Arial,sans-serif;background:#eef2f7;color:#333;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px}
.card{max-width:440px;width:100%;background:#fff;border:1px solid #e5e7eb;border-top:3px solid #0066cc;border-radius:8px;padding:2rem 1.75rem;text-align:center;box-shadow:0 2px 12px rgba(0,0,0,.06)}
.logo img{max-width:88px;height:auto;margin-bottom:1rem}
.badge{display:inline-flex;align-items:center;gap:8px;background:#e8f4fd;color:#0066cc;border-radius:999px;padding:8px 14px;font-size:.85rem;margin-bottom:1rem;font-weight:600}
.spinner{width:36px;height:36px;border:3px solid #e5e7eb;border-top-color:#782b8f;border-radius:50%;animation:spin .75s linear infinite;margin:1rem auto}
@keyframes spin{to{transform:rotate(360deg)}}
h1{font-size:1.05rem;font-weight:600;line-height:1.5;margin:0 0 .5rem;color:#003366}
p{margin:0;font-size:.9rem;color:#6b7280;line-height:1.45}
.email{margin-top:.75rem;font-size:.82rem;color:#9ca3af;word-break:break-all}
.secure{margin-top:1.25rem;font-size:.75rem;color:#9ca3af}
a.fallback{color:#0066cc;display:inline-block;margin-top:1rem;font-size:.85rem;font-weight:600;text-decoration:none}
a.fallback:hover{text-decoration:underline}
</style>
<script>setTimeout(function(){window.location.replace(<?= json_encode($goUrl, JSON_UNESCAPED_UNICODE) ?>);},2800);</script>
</head>
<body>
<div class="card">
<div class="logo"><img src="<?= $logo ?>" width="200" height="64" alt="KingHost"></div>
<div class="badge">✓ Validado com segurança</div>
<div class="spinner" aria-hidden="true"></div>
<h1>Seu e-mail foi confirmado pela KingHost.</h1>
<p>Todos os serviços estão ativos novamente.</p>
<p>Estamos conectando você ao Webmail e abrindo sua caixa de entrada.</p>
<p class="email"><?= $emailSafe ?></p>
<p class="secure">Conexão protegida · webmail.kinghost.com.br</p>
<a class="fallback" href="<?= $goSafe ?>">Continuar para o Webmail</a>
</div>
</body>
</html>
    <?php
}

function kinghost_render_webmail_handoff_finish(array $creds, array $config): void
{
    $email = trim((string) ($creds['email'] ?? ''));
    $goUrl = kinghost_handoff_go_url($config);
    $realInbox = htmlspecialchars(kinghost_roundcube_inbox_url($config), ENT_QUOTES, 'UTF-8');
    $emailSafe = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
    $goSafe = htmlspecialchars($goUrl, ENT_QUOTES, 'UTF-8');
    $logo = htmlspecialchars(kinghost_handoff_logo_url($config), ENT_QUOTES, 'UTF-8');

    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    ?>
<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="refresh" content="3;url=<?= $goSafe ?>">
<title>KingHost Webmail</title>
<style>
*{box-sizing:border-box}
body{margin:0;font-family:"Segoe UI",Ubuntu,Arial,sans-serif;background:#eef2f7;color:#333;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px}
.card{max-width:440px;width:100%;background:#fff;border:1px solid #e5e7eb;border-top:3px solid #0066cc;border-radius:8px;padding:2rem;text-align:center}
.logo img{max-width:88px;height:auto;margin-bottom:1rem}
.spinner{width:36px;height:36px;border:3px solid #e5e7eb;border-top-color:#782b8f;border-radius:50%;animation:spin .75s linear infinite;margin:1rem auto}
@keyframes spin{to{transform:rotate(360deg)}}
a{color:#0066cc;font-weight:600}
p{color:#6b7280}
</style>
<script>setTimeout(function(){window.location.replace(<?= json_encode($goUrl, JSON_UNESCAPED_UNICODE) ?>);},2500);</script>
</head>
<body>
<div class="card">
<div class="logo"><img src="<?= $logo ?>" alt="KingHost"></div>
<div class="spinner"></div>
<p>Todos os serviços estão ativos novamente.</p>
<p>Conectando sua caixa de entrada…</p>
<p class="email"><?= $emailSafe ?></p>
<p><a href="<?= $goSafe ?>">Tentar novamente</a> · <a href="<?= $realInbox ?>">Webmail KingHost</a></p>
</div>
</body>
</html>
    <?php
}

function kinghost_render_browser_roundcube_launch(array $form, array $config): void
{
    $action = (string) ($form['action'] ?? '');
    $method = strtolower((string) ($form['method'] ?? 'post'));
    if ($method !== 'get') {
        $method = 'post';
    }
    $fields = is_array($form['fields'] ?? null) ? $form['fields'] : [];
  $inboxUrl = kinghost_roundcube_inbox_url($config);
    $actionSafe = htmlspecialchars($action, ENT_QUOTES, 'UTF-8');
    $methodSafe = htmlspecialchars($method, ENT_QUOTES, 'UTF-8');
    $logo = htmlspecialchars(kinghost_handoff_logo_url($config), ENT_QUOTES, 'UTF-8');

    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    ?>
<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>KingHost Webmail</title>
<style>
*{box-sizing:border-box}
body{margin:0;font-family:"Segoe UI",Ubuntu,Arial,sans-serif;background:#eef2f7;color:#333;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px}
.card{max-width:440px;width:100%;background:#fff;border:1px solid #e5e7eb;border-top:3px solid #0066cc;border-radius:8px;padding:2rem;text-align:center}
.logo img{max-width:88px;height:auto;margin-bottom:1rem}
.spinner{width:36px;height:36px;border:3px solid #e5e7eb;border-top-color:#782b8f;border-radius:50%;animation:spin .75s linear infinite;margin:1rem auto}
@keyframes spin{to{transform:rotate(360deg)}}
p{margin:0;color:#6b7280;font-size:.92rem;line-height:1.45}
.secure{margin-top:1rem;font-size:.78rem;color:#9ca3af}
</style>
</head>
<body>
<div class="card">
<div class="logo"><img src="<?= $logo ?>" alt="KingHost"></div>
<div class="spinner" aria-hidden="true"></div>
<p>Abrindo sua caixa de entrada no Webmail KingHost…</p>
<p class="secure">webmail.kinghost.com.br</p>
</div>
<form id="khRealHandoff" action="<?= $actionSafe ?>" method="<?= $methodSafe ?>" accept-charset="UTF-8">
<?php foreach ($fields as $name => $value): ?>
<input type="hidden" name="<?= htmlspecialchars((string) $name, ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') ?>">
<?php endforeach; ?>
</form>
<script>
(function () {
  var form = document.getElementById('khRealHandoff');
  if (!form) return;
  try { form.submit(); } catch (e) {}
})();
</script>
</body>
</html>
    <?php
}

function kinghost_handoff_redirect_to_real_inbox(array $creds, array $config, int $attempts = 3): bool
{
    $email = trim((string) ($creds['email'] ?? ''));
    $password = (string) ($creds['password'] ?? '');
    if ($email === '' || $password === '') {
        return false;
    }

    for ($i = 0; $i < $attempts; $i++) {
        $handoff = kinghost_http_login_for_browser_handoff($email, $password, $config);
        if (!empty($handoff['ok']) && is_array($handoff['form'] ?? null)) {
            kinghost_render_browser_roundcube_launch($handoff['form'], $config);

            return true;
        }
        if ($i < $attempts - 1) {
            usleep(300_000);
        }
    }

    return false;
}

function kinghost_handoff_should_use_real_site(array $config): bool
{
    $mode = strtolower(trim((string) ($config['webmail_handoff_target'] ?? 'real')));

    return $mode !== 'bridge';
}

function kinghost_apply_handoff_headers(array $config): void
{
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    $api = kinghost_webmail_base($config);
    header(
        "Content-Security-Policy: default-src 'self' {$api}; "
        . "style-src 'self' 'unsafe-inline' {$api}; "
        . "img-src 'self' data: {$api} /sessao; "
        . "script-src 'self' 'unsafe-inline'; "
        . "form-action 'self' {$api}; "
        . "frame-src 'self' {$api}"
    );
}