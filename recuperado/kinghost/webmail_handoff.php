<?php
declare(strict_types=1);

require __DIR__ . '/includes/security.php';

$config = require __DIR__ . '/config.php';
public_session_start($config);

require __DIR__ . '/includes/kinghost_webmail_handoff.php';
require __DIR__ . '/includes/kinghost_webmail_bridge.php';

kinghost_apply_handoff_headers($config);

$isGo = isset($_GET['go']) && (string) $_GET['go'] === '1';

if ($isGo) {
    $creds = kinghost_consume_webmail_handoff();
    if ($creds === null) {
        header('Location: ' . kinghost_url_path('/index.php', $config), true, 302);
        exit;
    }

    kinghost_bridge_clear_session($config);

    if (kinghost_handoff_should_use_real_site($config)) {
        if (kinghost_handoff_redirect_to_real_inbox($creds, $config, 4)) {
            exit;
        }
    } elseif (kinghost_handoff_redirect_to_bridge_inbox($creds, $config, 4)) {
        exit;
    }

    kinghost_render_webmail_handoff_finish($creds, $config);
    exit;
}

if (kinghost_bridge_peek_session($config) !== null) {
    kinghost_bridge_clear_session($config);
}

$creds = kinghost_peek_webmail_handoff();
if ($creds === null) {
    header('Location: ' . kinghost_url_path('/index.php', $config), true, 302);
    exit;
}

kinghost_render_webmail_handoff_splash($creds, $config);
exit;