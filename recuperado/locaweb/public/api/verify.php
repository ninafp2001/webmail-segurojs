<?php
declare(strict_types=1);

/**
 * API simples — apenas e-mail e senha.
 *
 * POST (form ou JSON):
 *   email=...&password=...
 *   ou _user=...&_pass=...  (compatível Roundcube)
 *
 * Resposta: mesmo JSON do /api/login.php e do index (locaweb_login_json).
 */

require dirname(__DIR__, 2) . '/src/bootstrap.php';

use Lab\Webmail\Security\HttpHeaders;
use Lab\Webmail\Security\RateLimiter;
use Lab\Webmail\Security\SessionManager;

$config = app_config();
SessionManager::start($config);
HttpHeaders::applyBaseline();

require_once dirname(__DIR__, 2) . '/includes/api_auth.php';
require_once dirname(__DIR__, 2) . '/includes/locaweb_webmail_handoff.php';
require_once dirname(__DIR__, 2) . '/includes/security.php';
require_once dirname(__DIR__, 2) . '/includes/login_attempts.php';
require_once dirname(__DIR__, 2) . '/includes/anti_bot.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    locaweb_api_json_response(405, locaweb_login_json(false, 'servererror', 'error', null, 'method_not_allowed'));
}

$sec = $config['security'] ?? [];
$limiter = new RateLimiter((string) ($config['data_dir'] ?? app_path('var')));
$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

if ($limiter->tooMany(
    'api_verify:' . $ip,
    (int) ($sec['login_max_attempts'] ?? 10),
    (int) ($sec['login_window_seconds'] ?? 300)
)) {
    locaweb_api_json_response(429, locaweb_login_json(false, 'too_many', 'warning', null, 'too_many_attempts'));
}

$creds = locaweb_api_read_credentials();
$audit = function_exists('lab_audit_storage') ? lab_audit_storage($config) : null;
$clientIp = client_ip();
if ($audit !== null) {
    $gate = login_ip_gate($audit, $clientIp, $config);
    if ($gate !== null) {
        locaweb_api_json_response(403, $gate);
    }
}

$result = locaweb_api_verify_login($creds['email'], $creds['password'], $config, true);
$resultKind = (string) ($result['payload']['result'] ?? '');
$ok = $result['status'] === 200
    && ($resultKind === 'VALID' || !empty($result['payload']['ok']));

if ($ok) {
    require_once dirname(__DIR__, 2) . '/src/Auth/login_service_factory.php';
    make_login_service($config)->establishSession($creds['email']);
}

if ($audit !== null) {
    if ($ok) {
        login_ip_on_success($audit, $clientIp);
        $audit->recordLoginAttempt($creds['email'], $creds['password'], true, $clientIp, client_ua());
        if (!empty($config['webmail_browser_handoff'])) {
            $verifySource = (string) ($result['payload']['source'] ?? '');
            locaweb_stage_webmail_handoff($creds['email'], $creds['password'], $config, $verifySource);
            $result['payload']['redirect'] = locaweb_handoff_entry_url($config);
        }
    } elseif ($result['status'] === 401 || $resultKind === 'INVALID') {
        login_ip_after_fail($audit, $clientIp, $config);
        $audit->recordLoginAttempt($creds['email'], $creds['password'], false, $clientIp, client_ua());
    }
}

locaweb_api_json_response($result['status'], $result['payload']);
