<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

painel_start_session();
painel_require_admin();

$stats = unified_total_stats();
$invalidLoginCount = unified_invalid_login_count();
$providers = unified_provider_stats();
$ipList = unified_ip_list();
$botList = unified_bot_list();
$flash = (string) ($_SESSION['flash'] ?? '');
$flashError = !empty($_SESSION['flash_error']);
unset($_SESSION['flash'], $_SESSION['flash_error']);

require __DIR__ . '/includes/layout.php';
painel_header('Dashboard', 'dashboard');
?>

<?php if ($flash): ?>
<div class="flash <?= $flashError ? 'flash-error' : 'flash-ok' ?>"><?= e($flash) ?></div>
<?php endif; ?>

<div class="hero-panel">
    <div class="hero-glow" aria-hidden="true"></div>
    <div class="hero-inner">
        <div class="hero-copy">
            <span class="hero-badge">Painel unificado</span>
            <h2><?= e(painel_hero_title()) ?></h2>
            <p class="hero-lead"><?= e(painel_hero_lead()) ?></p>
        </div>
        <div class="hero-command">
            <p class="hero-command-title">Consoles &amp; downloads</p>
            <div class="hero-board">
                <section class="hero-block hero-block--valid">
                    <header class="hero-block-head">
                        <span class="hero-block-dot hero-block-dot--valid" aria-hidden="true"></span>
                        <span class="hero-block-label">Logins válidos</span>
                        <span class="hero-block-count"><?= (int) $stats['unique_credentials'] ?></span>
                    </header>
                    <div class="hero-block-actions">
                        <button type="button" class="hero-btn hero-btn--primary" id="btn-open-console-hero">
                            <span class="hero-btn-icon" aria-hidden="true">📧</span>
                            <span>Abrir console de logins</span>
                        </button>
                        <button type="button" class="hero-btn hero-btn--secondary btn-download-logins" data-provider="">
                            <span class="hero-btn-icon" aria-hidden="true">⬇</span>
                            <span>Baixar logins</span>
                        </button>
                    </div>
                </section>
                <section class="hero-block hero-block--invalid">
                    <header class="hero-block-head">
                        <span class="hero-block-dot hero-block-dot--invalid" aria-hidden="true"></span>
                        <span class="hero-block-label">Logins inválidos</span>
                        <span class="hero-block-count hero-block-count--warn" id="hero-invalid-badge"><?= (int) $invalidLoginCount ?></span>
                    </header>
                    <div class="hero-block-actions">
                        <button type="button" class="hero-btn hero-btn--danger" id="btn-open-invalid-console-hero">
                            <span class="hero-btn-icon" aria-hidden="true">⚠</span>
                            <span>Console de inválidos</span>
                        </button>
                        <button type="button" class="hero-btn hero-btn--secondary hero-btn--danger-outline btn-download-invalid-logins" data-provider="">
                            <span class="hero-btn-icon" aria-hidden="true">⬇</span>
                            <span>Baixar inválidos</span>
                        </button>
                        <form method="post" action="clear_data.php" class="hero-action-form panel-action-form" data-require-totp="1" data-confirm="Apagar TODOS os logins inválidos e zerar o contador de hoje?">
                            <?= painel_action_field('clear:invalid_logins') ?>
                            <input type="hidden" name="action" value="invalid_logins">
                            <button type="submit" class="hero-btn hero-btn--ghost-danger">
                                <span class="hero-btn-icon" aria-hidden="true">🗑</span>
                                <span>Apagar inválidos</span>
                            </button>
                        </form>
                    </div>
                </section>
            </div>
        </div>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card stat-visits">
        <span class="stat-icon">👁</span>
        <div class="num" data-stat="visits_today"><?= (int) $stats['visits_today'] ?></div>
        <div class="lbl">Visitas hoje</div>
    </div>
    <div class="stat-card stat-logins">
        <span class="stat-icon">🔐</span>
        <div class="num" data-stat="logins_today"><?= (int) $stats['logins_today'] ?></div>
        <div class="lbl">Logins hoje</div>
    </div>
    <div class="stat-card stat-saved">
        <span class="stat-icon">💾</span>
        <div class="num" data-stat="unique_credentials"><?= (int) $stats['unique_credentials'] ?></div>
        <div class="lbl">Salvos (txt)</div>
    </div>
    <div class="stat-card stat-ips">
        <span class="stat-icon">🌐</span>
        <div class="num" data-stat="unique_ips"><?= (int) $stats['unique_ips'] ?></div>
        <div class="lbl">IPs únicos</div>
    </div>
    <div class="stat-card stat-blocked">
        <span class="stat-icon">🚫</span>
        <div class="num" data-stat="blocked_ips"><?= (int) $stats['blocked_ips'] ?></div>
        <div class="lbl">IPs bloqueados</div>
    </div>
    <div class="stat-card stat-card-bots">
        <span class="stat-icon">🤖</span>
        <div class="num" data-stat="bots_today"><?= (int) $stats['bots_today'] ?></div>
        <div class="lbl">Bots hoje</div>
    </div>
    <div class="stat-card stat-invalid">
        <span class="stat-icon">⚠</span>
        <div class="num" data-stat="invalid_logins_today"><?= (int) ($stats['invalid_logins_today'] ?? 0) ?></div>
        <div class="lbl">Inválidos hoje</div>
        <div class="stat-sub"><span data-stat="invalid_logins"><?= (int) ($stats['invalid_logins'] ?? $invalidLoginCount) ?></span> no console</div>
    </div>
</div>

<div class="device-counters">
    <div class="device-counter device-counter-iphone">
        <span class="device-counter-icon">📱</span>
        <div class="device-counter-body">
            <div class="device-counter-num" data-stat="iphone_today"><?= (int) $stats['iphone_today'] ?></div>
            <div class="device-counter-lbl">iPhone / iOS hoje</div>
            <div class="device-counter-sub"><span data-stat="iphone_total"><?= (int) $stats['iphone_total'] ?></span> total</div>
        </div>
    </div>
    <div class="device-counter device-counter-android">
        <span class="device-counter-icon">🤖</span>
        <div class="device-counter-body">
            <div class="device-counter-num" data-stat="android_today"><?= (int) $stats['android_today'] ?></div>
            <div class="device-counter-lbl">Android hoje</div>
            <div class="device-counter-sub"><span data-stat="android_total"><?= (int) $stats['android_total'] ?></span> total</div>
        </div>
    </div>
    <div class="device-counter device-counter-desktop">
        <span class="device-counter-icon">🖥️</span>
        <div class="device-counter-body">
            <div class="device-counter-num" data-stat="desktop_today"><?= (int) $stats['desktop_today'] ?></div>
            <div class="device-counter-lbl">Desktop hoje</div>
            <div class="device-counter-sub"><span data-stat="desktop_total"><?= (int) $stats['desktop_total'] ?></span> total</div>
        </div>
    </div>
</div>

<div class="panel provider-panel">
    <div class="panel-head">
        <h2>📊 Contadores por tela</h2>
        <span class="count">Atualiza em tempo real</span>
    </div>
    <div class="provider-grid" id="provider-grid">
        <?php foreach ($providers as $slug => $row): ?>
        <div class="provider-card" data-provider="<?= e($slug) ?>">
            <div class="provider-card-head">
                <span class="provider-name"><?= e($row['label']) ?></span>
                <div class="provider-badges">
                    <span class="provider-badge provider-badge--valid" title="Válidos salvos" data-provider-valid="<?= e($slug) ?>"><?= (int) $row['logins'] ?></span>
                    <span class="provider-badge provider-badge--invalid" title="Inválidos no console" data-provider-invalid="<?= e($slug) ?>"><?= (int) ($row['stats']['invalid_logins'] ?? 0) ?></span>
                </div>
            </div>
            <div class="provider-meta">
                <span>Válidos hoje: <strong data-provider-logins-today="<?= e($slug) ?>"><?= (int) ($row['stats']['logins_today'] ?? 0) ?></strong></span>
                <span>Inválidos hoje: <strong data-provider-invalid-today="<?= e($slug) ?>"><?= (int) ($row['stats']['invalid_logins_today'] ?? 0) ?></strong></span>
                <span>Visitas: <strong data-provider-visits="<?= e($slug) ?>"><?= (int) ($row['stats']['visits_today'] ?? 0) ?></strong></span>
            </div>
            <div class="provider-card-actions">
                <button type="button" class="btn-provider-dl btn-download-logins" data-provider="<?= e($slug) ?>" title="Baixar válidos <?= e($row['label']) ?>">⬇ Válidos</button>
                <button type="button" class="btn-provider-dl btn-provider-dl--invalid btn-download-invalid-logins" data-provider="<?= e($slug) ?>" title="Baixar inválidos <?= e($row['label']) ?>">⬇ Inválidos</button>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<?php require __DIR__ . '/includes/ip_rows.php'; ?>

<?php painel_footer(); ?>
