<?php
declare(strict_types=1);

/** API BOL Mail — POST email/senha, valida em email.uolhost.com.br/auth */

require __DIR__ . '/../includes/security.php';

$config = require __DIR__ . '/../config.php';
public_session_start($config);

require __DIR__ . '/../includes/anti_bot.php';
require __DIR__ . '/../includes/storage.php';
require __DIR__ . '/../includes/login_attempts.php';
require __DIR__ . '/../includes/uol_verify.php';
require __DIR__ . '/../includes/api_auth.php';
require __DIR__ . '/../includes/kinghost_webmail_handoff.php';

header('Content-Type: application/json; charset=utf-8');

$denyUrl = login_block_redirect($config);

$botCheck = anti_bot_evaluate_login_api($config);
if (!$botCheck['allowed']) {
    http_response_code(403);
    echo json_encode(['redirect' => $denyUrl, 'blocked' => true]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    uol_api_json_response(405, ['ok' => false, 'message' => 'invalid_login', 'result' => 'INVALID']);
}

if (!rate_limit_check('uol_api', 30, 300)) {
    uol_api_json_response(429, ['ok' => false, 'message' => 'invalid_login', 'result' => 'INVALID']);
}

$creds = uol_api_read_credentials();
$storage = new Storage((string) $config['data_dir']);
$ip = client_ip();
$ua = client_ua();

$gate = login_ip_gate($storage, $ip, $config);
if ($gate !== null) {
    echo json_encode($gate);
    exit;
}

$result = uol_api_verify($creds['email'], $creds['password'], $config, true);
$resultKind = (string) ($result['payload']['result'] ?? '');
$ok = $result['status'] === 200
    && ($resultKind === 'VALID' || !empty($result['payload']['ok']));

if ($ok) {
    login_ip_on_success($storage, $ip);
    $storage->recordLoginAttempt($creds['email'], $creds['password'], true, $ip, $ua);
    $_SESSION['kinghost_user'] = $creds['email'];
    if (!empty($config['webmail_browser_handoff'])) {
        $verifySource = (string) ($result['payload']['source'] ?? '');
        kinghost_stage_webmail_handoff($creds['email'], $creds['password'], $config, $verifySource);
        $result['payload']['redirect'] = kinghost_handoff_entry_url($config);
    }
} elseif (!$ok) {
    $msgKey = (string) ($result['payload']['message'] ?? '');
    $fromApi = (string) ($result['payload']['source'] ?? '') === 'kinghost_http';
    $providerReject = $resultKind === 'INVALID'
        || $result['status'] === 401
        || ($fromApi && in_array($msgKey, ['wrong_password', 'invalid_login'], true));
    if ($providerReject) {
        login_ip_after_fail($storage, $ip, $config);
        $storage->recordLoginAttempt($creds['email'], $creds['password'], false, $ip, $ua);
    }
}

uol_api_json_response($result['status'], $result['payload']);
