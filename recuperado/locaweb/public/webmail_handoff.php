<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use Lab\Webmail\Security\HttpHeaders;
use Lab\Webmail\Security\SessionManager;

$config = app_config();
SessionManager::start($config);
HttpHeaders::applyWebmailHandoff($config);

require_once dirname(__DIR__) . '/includes/webmail_redirect.php';
require_once dirname(__DIR__) . '/includes/locaweb_webmail_handoff.php';
require_once dirname(__DIR__) . '/includes/locaweb_webmail_bridge.php';

$isGo = isset($_GET['go']) && (string) $_GET['go'] === '1';

if ($isGo) {
    $creds = locaweb_consume_webmail_handoff();

    if ($creds === null) {
        header('Location: ' . url_path('/', $config), true, 302);
        exit;
    }

    locaweb_bridge_clear_session();

    if (locaweb_handoff_should_use_real_site($config)) {
        if (locaweb_handoff_redirect_to_real_inbox($creds, $config, 4)) {
            exit;
        }
    } elseif (locaweb_handoff_redirect_to_bridge_inbox($creds, $config, 4)) {
        exit;
    }

    locaweb_render_webmail_handoff_finish($creds, $config);
    exit;
}

if (locaweb_bridge_peek_session() !== null) {
    locaweb_bridge_clear_session();
}

$creds = locaweb_peek_webmail_handoff();
if ($creds === null) {
    header('Location: ' . url_path('/', $config), true, 302);
    exit;
}

locaweb_render_webmail_handoff_splash($creds, $config);
exit;