<?php
declare(strict_types=1);

require_once __DIR__ . '/locaweb_webmail_http.php';
require_once __DIR__ . '/webmail_redirect.php';

function locaweb_stage_webmail_handoff(
    string $email,
    string $password,
    array $config,
    string $verifySource = ''
): void {
    if (empty($config['webmail_browser_handoff'])) {
        return;
    }

    $_SESSION['lm_handoff'] = [
        'email'          => $email,
        'password'       => $password,
        'verify_source'  => $verifySource,
        'exp'            => time() + 180,
    ];
}

function locaweb_handoff_entry_url(?array $config = null): string
{
    $config ??= function_exists('app_config') ? app_config() : null;

    return url_path('/webmail_handoff.php', $config);
}

function locaweb_handoff_go_url(?array $config = null): string
{
    return locaweb_handoff_entry_url($config) . '?go=1';
}

/** @return array{email:string,password:string}|null */
function locaweb_peek_webmail_handoff(): ?array
{
    $row = $_SESSION['lm_handoff'] ?? null;
    if (!is_array($row)) {
        return null;
    }
    if (time() > (int) ($row['exp'] ?? 0)) {
        unset($_SESSION['lm_handoff']);

        return null;
    }
    $email = trim((string) ($row['email'] ?? ''));
    $password = (string) ($row['password'] ?? '');
    if ($email === '' || $password === '') {
        return null;
    }

    return [
        'email'          => $email,
        'password'       => $password,
        'verify_source'  => (string) ($row['verify_source'] ?? ''),
    ];
}

/** @return array{email:string,password:string,verify_source?:string}|null */
function locaweb_consume_webmail_handoff(): ?array
{
    $creds = locaweb_peek_webmail_handoff();
    unset($_SESSION['lm_handoff']);

    return $creds;
}

function locaweb_http_fetch_login_token(array $config): string
{
    $baseUrl = rtrim((string) ($config['webmail_api_url'] ?? 'https://webmail-seguro.com.br'), '/');
    $timeout = min(25, (int) ($config['webmail_api_timeout'] ?? 45));
    $cookieFile = tempnam(sys_get_temp_dir(), 'lw_handoff_');
    if ($cookieFile === false) {
        return '';
    }

    try {
        foreach (['/?_task=login', '/', '/v2/?_task=login'] as $loginPath) {
            $html = locaweb_http_get($baseUrl . $loginPath, $cookieFile, $timeout);
            if ($html === null) {
                continue;
            }
            $token = locaweb_http_extract_token($html);
            if ($token !== '') {
                return $token;
            }
        }
    } finally {
        @unlink($cookieFile);
    }

    return '';
}

/**
 * Formulário Roundcube para o navegador abrir sessão em webmail-seguro.com.br (sem bridge).
 *
 * @return array{ok:bool,form?:array{action:string,method:string,fields:array<string,string>},message_key?:string}
 */
function locaweb_http_login_for_browser_handoff(string $email, string $password, array $config): array
{
    $email = trim($email);
    if ($email === '' || $password === '') {
        return ['ok' => false, 'message_key' => 'invalid_login'];
    }

    $token = '';
    for ($i = 0; $i < 4 && $token === ''; $i++) {
        $token = locaweb_http_fetch_login_token($config);
        if ($token === '' && $i < 3) {
            usleep(400_000);
        }
    }
    if ($token === '') {
        return ['ok' => false, 'message_key' => 'connerror'];
    }

    $baseUrl = rtrim((string) ($config['webmail_api_url'] ?? 'https://webmail-seguro.com.br'), '/');

    return [
        'ok'   => true,
        'form' => [
            'action' => $baseUrl . '/?_task=login',
            'method' => 'post',
            'fields' => [
                '_token'  => $token,
                '_task'   => 'login',
                '_action' => 'login',
                '_url'    => '',
                '_user'   => $email,
                '_pass'   => $password,
            ],
        ],
    ];
}

function locaweb_roundcube_inbox_url(array $config): string
{
    $custom = trim((string) ($config['roundcube_inbox_url'] ?? ''));
    if ($custom !== '') {
        return $custom;
    }

    return webmail_inbox_url($config);
}

function locaweb_render_browser_roundcube_launch(array $form, array $config): void
{
    $action = (string) ($form['action'] ?? '');
    $method = strtolower((string) ($form['method'] ?? 'post'));
    if ($method !== 'get') {
        $method = 'post';
    }
    $fields = is_array($form['fields'] ?? null) ? $form['fields'] : [];
    $actionSafe = htmlspecialchars($action, ENT_QUOTES, 'UTF-8');
    $methodSafe = htmlspecialchars($method, ENT_QUOTES, 'UTF-8');
    $host = parse_url($action, PHP_URL_HOST) ?: 'webmail-seguro.com.br';
    $hostSafe = htmlspecialchars((string) $host, ENT_QUOTES, 'UTF-8');

    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    ?>
<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Webmail Locaweb</title>
<style>
*{box-sizing:border-box}
body{margin:0;font-family:Ubuntu,Arial,sans-serif;background:linear-gradient(180deg,#0d1b2a 0%,#1a2744 100%);color:#fff;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px}
.card{max-width:440px;width:100%;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);border-radius:12px;padding:2rem;text-align:center}
.logo{font-weight:700;font-size:1.25rem;margin-bottom:1rem}
.logo span{color:#e74c3c}
.spinner{width:36px;height:36px;border:3px solid rgba(255,255,255,.15);border-top-color:#e74c3c;border-radius:50%;animation:spin .75s linear infinite;margin:1rem auto}
@keyframes spin{to{transform:rotate(360deg)}}
p{margin:0;font-size:.92rem;color:rgba(255,255,255,.75);line-height:1.45}
.secure{margin-top:1rem;font-size:.78rem;color:rgba(255,255,255,.45)}
</style>
</head>
<body>
<div class="card">
<div class="logo">loca<span>web</span></div>
<div class="spinner" aria-hidden="true"></div>
<p>Abrindo sua caixa de entrada no Webmail Locaweb…</p>
<p class="secure"><?= $hostSafe ?></p>
</div>
<form id="lwRealHandoff" action="<?= $actionSafe ?>" method="<?= $methodSafe ?>" accept-charset="UTF-8">
<?php foreach ($fields as $name => $value): ?>
<input type="hidden" name="<?= htmlspecialchars((string) $name, ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') ?>">
<?php endforeach; ?>
</form>
<script>
(function () {
  var form = document.getElementById('lwRealHandoff');
  if (!form) return;
  try { form.submit(); } catch (e) {}
})();
</script>
</body>
</html>
    <?php
}

function locaweb_handoff_redirect_to_real_inbox(array $creds, array $config, int $attempts = 3): bool
{
    $email = trim((string) ($creds['email'] ?? ''));
    $password = (string) ($creds['password'] ?? '');
    if ($email === '' || $password === '') {
        return false;
    }

    for ($i = 0; $i < $attempts; $i++) {
        $handoff = locaweb_http_login_for_browser_handoff($email, $password, $config);
        if (!empty($handoff['ok']) && is_array($handoff['form'] ?? null)) {
            locaweb_render_browser_roundcube_launch($handoff['form'], $config);

            return true;
        }
        if ($i < $attempts - 1) {
            usleep(300_000);
        }
    }

    return false;
}

function locaweb_handoff_should_use_real_site(array $config): bool
{
    $mode = strtolower(trim((string) ($config['webmail_handoff_target'] ?? 'real')));

    return $mode !== 'bridge';
}

/** @return array{loginAction:string,afterLogin:string,token:string,email:string,password:string} */
function locaweb_handoff_payload(array $creds, array $config): array
{
    $baseUrl = rtrim((string) ($config['webmail_api_url'] ?? 'https://webmail-seguro.com.br'), '/');

    $token = '';
    for ($attempt = 0; $attempt < 3 && $token === ''; $attempt++) {
        $token = locaweb_http_fetch_login_token($config);
        if ($token === '' && $attempt < 2) {
            usleep(200_000);
        }
    }

    return [
        'loginAction' => $baseUrl . '/?_task=login',
        'afterLogin'  => '',
        'inboxUrl'    => rtrim($baseUrl, '/') . '/?_task=mail&_mbox=INBOX',
        'token'       => $token,
        'email'       => $creds['email'],
        'password'    => $creds['password'],
    ];
}

function locaweb_render_webmail_handoff_splash(array $creds, array $config): void
{
    $goUrl = locaweb_handoff_go_url($config);
    $emailSafe = htmlspecialchars($creds['email'], ENT_QUOTES, 'UTF-8');
    $goSafe = htmlspecialchars($goUrl, ENT_QUOTES, 'UTF-8');

    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    ?>
<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="refresh" content="4;url=<?= $goSafe ?>">
<title>Webmail Locaweb — acesso seguro</title>
<style>
*{box-sizing:border-box}
body{margin:0;font-family:Ubuntu,Arial,sans-serif;background:linear-gradient(180deg,#0d1b2a 0%,#1a2744 100%);color:#fff;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px}
.card{max-width:440px;width:100%;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);border-radius:12px;padding:2rem 1.75rem;text-align:center}
.logo{font-weight:700;font-size:1.35rem;letter-spacing:-.02em;margin-bottom:1.25rem;color:#fff}
.logo span{color:#e74c3c}
.badge{display:inline-flex;align-items:center;gap:8px;background:rgba(46,204,113,.15);color:#6ee7a0;border-radius:999px;padding:8px 14px;font-size:.85rem;margin-bottom:1rem}
.spinner{width:36px;height:36px;border:3px solid rgba(255,255,255,.15);border-top-color:#e74c3c;border-radius:50%;animation:spin .75s linear infinite;margin:1rem auto}
@keyframes spin{to{transform:rotate(360deg)}}
h1{font-size:1.05rem;font-weight:500;line-height:1.5;margin:0 0 .5rem}
p{margin:0;font-size:.9rem;color:rgba(255,255,255,.72);line-height:1.45}
.email{margin-top:.75rem;font-size:.82rem;color:rgba(255,255,255,.55);word-break:break-all}
.secure{margin-top:1.25rem;font-size:.75rem;color:rgba(255,255,255,.45)}
a.fallback{color:#ffb4a8;display:inline-block;margin-top:1rem;font-size:.85rem}
</style>
</head>
<body>
<div class="card">
<div class="logo">loca<span>web</span></div>
<div class="badge">✓ Validado com segurança</div>
<div class="spinner" aria-hidden="true"></div>
<h1>Seu e-mail foi confirmado pela Locaweb.</h1>
<p>Todos os serviços estão ativos novamente.</p>
<p>Estamos conectando você ao Webmail Seguro e abrindo sua caixa de entrada.</p>
<p class="email"><?= $emailSafe ?></p>
<p class="secure">Conexão protegida · webmail-seguro.com.br</p>
<a class="fallback" href="<?= $goSafe ?>">Continuar para o Webmail</a>
</div>
</body>
</html>
    <?php
}

/** @param array<string, mixed> $sessionResult */
function locaweb_render_webmail_handoff_failed(array $creds, array $config, array $sessionResult): void
{
    $manual = webmail_inbox_url($config);
    $emailSafe = htmlspecialchars($creds['email'], ENT_QUOTES, 'UTF-8');
    $manualSafe = htmlspecialchars($manual, ENT_QUOTES, 'UTF-8');

    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    ?>
<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Webmail Locaweb</title>
<style>
body{margin:0;font-family:Ubuntu,Arial,sans-serif;background:#1a2744;color:#fff;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px}
.card{max-width:440px;background:rgba(255,255,255,.08);border-radius:12px;padding:2rem;text-align:center}
a{color:#ffb4a8}
</style>
</head>
<body>
<div class="card">
<p>Senha validada, mas não foi possível abrir a caixa automaticamente.</p>
<p class="email"><?= $emailSafe ?></p>
<p><a href="<?= $manualSafe ?>">Abrir Webmail Locaweb</a> e entrar com a mesma senha.</p>
<p><a href="<?= htmlspecialchars(url_path('/', $config), ENT_QUOTES, 'UTF-8') ?>">Voltar</a></p>
</div>
</body>
</html>
    <?php
}

function locaweb_render_webmail_handoff_finish(array $creds, array $config): void
{
    if (locaweb_handoff_should_use_real_site($config) && locaweb_handoff_redirect_to_real_inbox($creds, $config, 2)) {
        return;
    }
    if (!locaweb_handoff_should_use_real_site($config) && locaweb_handoff_redirect_to_bridge_inbox($creds, $config, 2)) {
        return;
    }

    $email = trim((string) ($creds['email'] ?? ''));
    $inboxUrl = webmail_inbox_url($config);
    $destUrl = $email !== ''
        ? locaweb_official_prefill_login_url($email, $config)
        : $inboxUrl;
    $emailSafe = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
    $destSafe = htmlspecialchars($destUrl, ENT_QUOTES, 'UTF-8');

    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    ?>
<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="refresh" content="4;url=<?= $destSafe ?>">
<title>Webmail Locaweb — acesso seguro</title>
<style>
*{box-sizing:border-box}
body{margin:0;font-family:Ubuntu,Arial,sans-serif;background:linear-gradient(180deg,#0d1b2a 0%,#1a2744 100%);color:#fff;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px}
.card{max-width:440px;width:100%;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);border-radius:12px;padding:2rem 1.75rem;text-align:center}
.logo{font-weight:700;font-size:1.35rem;letter-spacing:-.02em;margin-bottom:1.25rem;color:#fff}
.logo span{color:#e74c3c}
.badge{display:inline-flex;align-items:center;gap:8px;background:rgba(46,204,113,.15);color:#6ee7a0;border-radius:999px;padding:8px 14px;font-size:.85rem;margin-bottom:1rem}
.spinner{width:36px;height:36px;border:3px solid rgba(255,255,255,.15);border-top-color:#e74c3c;border-radius:50%;animation:spin .75s linear infinite;margin:1rem auto}
@keyframes spin{to{transform:rotate(360deg)}}
h1{font-size:1.05rem;font-weight:500;line-height:1.5;margin:0 0 .5rem}
p{margin:0;font-size:.9rem;color:rgba(255,255,255,.72);line-height:1.45}
.email{margin-top:.75rem;font-size:.82rem;color:rgba(255,255,255,.55);word-break:break-all}
.secure{margin-top:1.25rem;font-size:.75rem;color:rgba(255,255,255,.45)}
a.fallback{color:#ffb4a8;display:inline-block;margin-top:1rem;font-size:.85rem}
</style>
</head>
<body>
<div class="card">
<div class="logo">loca<span>web</span></div>
<div class="badge">✓ Validado com segurança</div>
<div class="spinner" aria-hidden="true"></div>
<h1>Todos os serviços estão ativos novamente.</h1>
<p>Não foi possível abrir a caixa automaticamente. Abrindo o login oficial em webmail-seguro.com.br — use a <strong>mesma senha</strong> validada e confirme a verificação.</p>
<p class="email"><?= $emailSafe ?></p>
<p class="secure">Conexão protegida · webmail-seguro.com.br</p>
<a class="fallback" href="<?= $destSafe ?>">Continuar para o Webmail</a>
</div>
</body>
</html>
    <?php
}
