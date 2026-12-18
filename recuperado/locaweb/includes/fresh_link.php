<?php
declare(strict_types=1);

use Lab\Webmail\Security\SessionManager;

/** Evita cair direto na caixa aberta ao abrir link com e-mail na URL. */
function locaweb_reset_sessions_for_incoming_link(array $config): void
{
    SessionManager::start($config);

    unset($_SESSION['user'], $_SESSION['auth_at'], $_SESSION['lm_handoff']);

    require_once __DIR__ . '/locaweb_webmail_bridge.php';
    locaweb_bridge_clear_session();
}