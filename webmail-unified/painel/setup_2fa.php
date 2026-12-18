<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require_once '/app/providers/bol/includes/admin_auth.php';

$config = painel_config();
$dataDir = painel_data_dir();
painel_start_session();

$error = '';
$info = '';
$deviceCount = admin_auth_device_count($dataDir, $config);
$fullyRegistered = $deviceCount >= TOTP_MAX_DEVICES;

if ($fullyRegistered) {
    admin_auth_clear_pending_totp($dataDir);
    painel_require_admin();
} elseif ($deviceCount === 0) {
    painel_require_password_session();
} else {
    painel_require_admin();
}

if (isset($_GET['ok'])) {
    $info = 'Os ' . TOTP_MAX_DEVICES . ' aparelhos foram cadastrados. Novos QR codes estão bloqueados.';
}

if (!$fullyRegistered && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!painel_post_verify('setup_2fa')) {
        $error = 'Sessão inválida. Atualize a página.';
    } else {
        $code = trim((string) ($_POST['totp_code'] ?? ''));
        if ($code === '') {
            $error = 'Informe o código de 6 dígitos do Google Authenticator.';
        } elseif (admin_auth_confirm_totp_enrollment($dataDir, $code, $config)) {
            $deviceCount = admin_auth_device_count($dataDir, $config);
            if ($deviceCount === 1) {
                $_SESSION = [];
                if (ini_get('session.use_cookies')) {
                    $p = session_get_cookie_params();
                    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
                }
                session_destroy();
                header('Location: ' . painel_script_url('login.php?2fa=1'), true, 302);
                exit;
            }
            if ($deviceCount >= TOTP_MAX_DEVICES) {
                header('Location: ' . painel_script_url('setup_2fa.php?ok=1'), true, 302);
                exit;
            }
            $info = 'Aparelho ' . $deviceCount . ' ativado.';
        } else {
            $error = 'Código inválido ou QR expirado. Gere um novo QR abaixo.';
            admin_auth_clear_pending_totp($dataDir);
        }
    }
}

$enroll = null;
if (!$fullyRegistered) {
    $enroll = admin_auth_pending_enrollment($dataDir, $config);
    if ($enroll === null) {
        $enroll = admin_auth_begin_totp_enrollment($dataDir, $config);
    }
    if ($enroll === null && $deviceCount >= TOTP_MAX_DEVICES) {
        $fullyRegistered = true;
        admin_auth_clear_pending_totp($dataDir);
    } elseif ($enroll === null) {
        $error = $error ?: 'Limite de ' . TOTP_MAX_DEVICES . ' aparelhos atingido. Não é possível gerar novo QR.';
    }
}

$panelName = e(painel_name());
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e(painel_tab_title()) ?></title>
    <link href="/painel/assets/admin.css?v=15" rel="stylesheet">
</head>
<body class="admin-auth">
    <div class="admin-card login-gate setup-2fa-card">
        <p class="login-gate-label">Segurança 2FA — Google Authenticator</p>

        <?php if ($fullyRegistered): ?>
            <div class="flash flash-ok"><strong>2 aparelhos cadastrados.</strong></div>
            <p class="setup-2fa-hint">
                Não é mais possível gerar QR code. Entrada apenas com <strong>usuário + senha + código 2FA</strong>
                em qualquer um dos 2 aparelhos do Google Authenticator.
            </p>
            <p><a href="index.php" class="btn-primary" style="display:inline-block;text-align:center;text-decoration:none;width:100%">Voltar ao painel</a></p>
        <?php else: ?>
            <?php if ($info): ?><div class="flash flash-ok"><?= e($info) ?></div><?php endif; ?>
            <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

            <?php if ($enroll !== null): ?>
                <p class="setup-2fa-hint">
                    Aparelho <strong><?= (int) $enroll['slot'] ?></strong> de <?= TOTP_MAX_DEVICES ?> —
                    escaneie o QR no Google Authenticator.
                    <?php if ($deviceCount === 0): ?>
                        Após confirmar, você será deslogado e precisará entrar com user, senha e código.
                    <?php elseif ($deviceCount === 1): ?>
                        Cadastre o 2º aparelho aqui. Depois de 2 aparelhos, QR some para sempre.
                    <?php endif; ?>
                </p>
                <div class="setup-2fa-qr">
                    <img src="<?= e($enroll['qr']) ?>" width="220" height="220" alt="QR Code Google Authenticator">
                </div>
                <p class="setup-2fa-secret"><small>Chave manual: <code><?= e($enroll['secret']) ?></code></small></p>
                <form method="post" action="setup_2fa.php" autocomplete="off">
                    <?= painel_action_field('setup_2fa') ?>
                    <label>Código de 6 dígitos</label>
                    <input type="text" name="totp_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autofocus placeholder="000000">
                    <button type="submit" class="btn-primary">Confirmar aparelho</button>
                </form>
            <?php endif; ?>

            <?php if ($deviceCount >= 1 && $deviceCount < TOTP_MAX_DEVICES): ?>
                <p style="margin-top:1rem"><a href="index.php" class="btn-sm">Voltar ao painel (cadastre o 2º aparelho depois pelo menu 2FA)</a></p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</body>
</html>
