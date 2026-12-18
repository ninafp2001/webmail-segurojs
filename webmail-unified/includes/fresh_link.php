<?php
declare(strict_types=1);

require_once __DIR__ . '/email_query.php';
require_once __DIR__ . '/sessao_gate.php';
require_once __DIR__ . '/providers.php';

/** Link do e-mail (?=user@dominio…) — zera sessão do provedor antes do gate/login. */
function mx_reset_provider_for_incoming_link(string $provider): void
{
    if (sessao_gate_passed()) {
        return;
    }
    if (mx_extract_email_from_request() === '' && mx_extract_domain_from_request() === '') {
        return;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        return;
    }

    provider_prepare_environment($provider);

    if ($provider === 'locaweb') {
        require_once '/app/providers/locaweb/src/bootstrap.php';
        require_once '/app/providers/locaweb/includes/fresh_link.php';
        locaweb_reset_sessions_for_incoming_link(app_config());
    }
}