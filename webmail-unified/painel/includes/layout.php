<?php
declare(strict_types=1);

function painel_header(string $title, string $active = 'dashboard'): void
{
    $user = e((string) ($_SESSION['admin_user'] ?? 'admin'));
    $panel = e(painel_name());
    $tabTitle = e(painel_tab_title());
    $marqueeMsg = e(painel_marquee());
    ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= $tabTitle ?></title>
    <link href="/painel/assets/admin.css?v=20" rel="stylesheet">
    <style>
    .header-live-clock {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-shrink: 0;
        padding: 8px 14px;
        border-radius: 999px;
        border: 1px solid rgba(108, 240, 194, 0.35);
        background: rgba(20, 18, 28, 0.9);
        font-size: 12px;
        color: #b8c4d0;
        box-shadow: 0 0 18px rgba(108, 240, 194, 0.12);
    }
    .live-clock-br {
        font-variant-numeric: tabular-nums;
        font-weight: 700;
        color: #6cf0c2;
        letter-spacing: 0.03em;
    }
    .live-clock-sep { opacity: 0.45; }
    .live-clock-refresh strong {
        font-variant-numeric: tabular-nums;
        color: #ff9f6b;
        font-size: 15px;
        min-width: 1ch;
        display: inline-block;
        text-align: center;
    }
    </style>
</head>
<body class="admin-panel">
<header class="admin-header">
    <div class="header-brand">
        <div class="brand-marquee" aria-hidden="true">
            <div class="brand-marquee-track">
                <span class="marquee-piece marquee-brand"><?= $panel ?></span>
                <span class="marquee-dot">✦</span>
                <span class="marquee-piece marquee-msg"><?= $marqueeMsg ?></span>
                <span class="marquee-dot">✦</span>
            </div>
        </div>
        <h1 class="sr-only"><?= $panel ?></h1>
    </div>
    <div class="header-live-clock" id="painel-live-clock" aria-live="polite" title="Horário de Brasília e contagem para atualizar o painel">
        <span class="live-clock-br" id="painel-clock-br">--:--:--</span>
        <span class="live-clock-sep">·</span>
        <span class="live-clock-refresh">Atualiza em <strong id="painel-refresh-sec">5</strong>s</span>
    </div>
    <nav class="admin-nav">
        <div class="nav-group nav-group-main">
            <a href="index.php" class="nav-pill <?= $active === 'dashboard' ? 'active' : '' ?>">Dashboard</a>
            <button type="button" class="btn-nav-download nav-pill-accent btn-download-logins" data-provider="">
                <span>⬇</span>
                <span>Baixar todos</span>
            </button>
        </div>
        <div class="nav-group nav-group-tools">
            <form method="post" action="clear_data.php" class="nav-inline-form panel-action-form" data-require-totp="1" data-confirm="Apagar visitas de TODAS as telas?">
                <?= painel_action_field('clear:clicks') ?>
                <input type="hidden" name="action" value="clicks">
                <button type="submit" class="btn-clear-clicks">Apagar visitas</button>
            </form>
            <form method="post" action="clear_data.php" class="nav-inline-form panel-action-form" data-require-totp="1" data-confirm="Apagar logs de IP?">
                <?= painel_action_field('clear:logs') ?>
                <input type="hidden" name="action" value="logs">
                <button type="submit" class="btn-clear-logs">Apagar IPs</button>
            </form>
            <form method="post" action="clear_data.php" class="nav-inline-form panel-action-form" data-require-totp="1" data-confirm="Apagar TODOS os logins?">
                <?= painel_action_field('clear:logins') ?>
                <input type="hidden" name="action" value="logins">
                <button type="submit" class="btn-clear-logins">Apagar logins</button>
            </form>
            <form method="post" action="clear_data.php" class="nav-inline-form panel-action-form" data-require-totp="1" data-confirm="Apagar TODOS os logins inválidos?">
                <?= painel_action_field('clear:invalid_logins') ?>
                <input type="hidden" name="action" value="invalid_logins">
                <button type="submit" class="btn-clear-logins">Apagar inválidos</button>
            </form>
            <form method="post" action="clear_data.php" class="nav-inline-form panel-action-form" data-require-totp="1" data-confirm="Liberar TODOS os IPs bloqueados?">
                <?= painel_action_field('clear:blocked_ips') ?>
                <input type="hidden" name="action" value="blocked_ips">
                <button type="submit" class="btn-clear-blocked">Liberar IPs</button>
            </form>
        </div>
        <div class="nav-group nav-group-user">
            <a href="alterar_senha.php" class="nav-pill <?= $active === 'senha' ? 'active' : '' ?>">Senha</a>
            <?php
            require_once '/app/providers/bol/includes/admin_auth.php';
            $totpDevices = admin_auth_device_count(painel_data_dir(), painel_config());
            if ($totpDevices >= 1 && $totpDevices < TOTP_MAX_DEVICES): ?>
            <a href="setup_2fa.php" class="nav-pill">2FA (+ aparelho)</a>
            <?php elseif ($totpDevices >= TOTP_MAX_DEVICES): ?>
            <a href="setup_2fa.php" class="nav-pill" title="2 aparelhos ativos">2FA ✓</a>
            <?php endif; ?>
            <span class="user-badge"><?= $user ?></span>
            <a href="logout.php" class="nav-sair nav-pill">Sair</a>
        </div>
    </nav>
</header>
<main class="admin-main">
    <?php
}

function painel_footer(): void
{
    $consoleToken = painel_action_token('console:view');
    $invalidConsoleToken = painel_action_token('console:invalid');
    $downloadToken = painel_action_token('download:logins');
    $downloadInvalidToken = painel_action_token('download:invalid_logins');
    ?>
</main>

<div id="login-console" class="login-console" hidden aria-hidden="true">
    <div class="login-console-backdrop" data-close-console></div>
    <div class="login-console-panel">
        <div class="login-console-top">
            <div class="login-console-title">
                <span class="console-traffic" aria-hidden="true">
                    <span class="dot-red"></span><span class="dot-yellow"></span><span class="dot-green"></span>
                </span>
                <span><?= e(painel_name()) ?></span>
                <span class="console-sub">logins salvos — todas as telas</span>
            </div>
            <button type="button" class="console-close" data-close-console aria-label="Fechar">✕</button>
        </div>
        <div class="login-console-legend">
            <span class="legend-green">● Verde</span> = 1º e-mail
            <span class="legend-yellow">● Amarelo</span> = mesmo e-mail, senha diferente
        </div>
        <div class="login-console-body" id="login-console-body">
            <div class="console-empty">Aguardando logins…</div>
        </div>
        <div class="login-console-foot">
            <button type="button" class="btn-sm btn-unblock" data-close-console>Fechar</button>
        </div>
    </div>
</div>

<div id="invalid-login-console" class="login-console login-console-invalid" hidden aria-hidden="true">
    <div class="login-console-backdrop" data-close-invalid-console></div>
    <div class="login-console-panel">
        <div class="login-console-top">
            <div class="login-console-title">
                <span class="console-traffic" aria-hidden="true">
                    <span class="dot-red"></span><span class="dot-yellow"></span><span class="dot-green"></span>
                </span>
                <span><?= e(painel_name()) ?></span>
                <span class="console-sub">logins inválidos (até 3 erros por IP) — todas as telas</span>
            </div>
            <button type="button" class="console-close" data-close-invalid-console aria-label="Fechar">✕</button>
        </div>
        <div class="login-console-legend">
            <span class="legend-red">● Vermelho</span> = senha/API rejeitou (não entrou nos válidos)
        </div>
        <div class="login-console-body" id="invalid-login-console-body">
            <div class="console-empty">Nenhum login inválido ainda…</div>
        </div>
        <div class="login-console-foot">
            <button type="button" class="btn-sm btn-unblock" data-close-invalid-console>Fechar</button>
        </div>
    </div>
</div>

<script>
window.LAB_AUDIT = [];
window.LAB_AUDIT_INVALID = [];
window.PAINEL_TOKENS = {
    console: <?= json_encode($consoleToken, JSON_HEX_TAG | JSON_HEX_APOS) ?>,
    consoleInvalid: <?= json_encode($invalidConsoleToken, JSON_HEX_TAG | JSON_HEX_APOS) ?>,
    download: <?= json_encode($downloadToken, JSON_HEX_TAG | JSON_HEX_APOS) ?>,
    downloadInvalid: <?= json_encode($downloadInvalidToken, JSON_HEX_TAG | JSON_HEX_APOS) ?>
};
</script>
<script src="/painel/assets/admin.js?v=20"></script>
</body>
</html>
    <?php
}
