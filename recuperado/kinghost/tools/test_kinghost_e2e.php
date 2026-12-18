<?php
declare(strict_types=1);

/**
 * E2E KingHost — rodar no Fly: php tools/test_kinghost_e2e.php
 * Variáveis: KH_TEST_EMAIL, KH_TEST_PASS_OK, KH_TEST_PASS_BAD
 */

$email = trim((string) (getenv('KH_TEST_EMAIL') ?: ($argv[1] ?? '')));
$passOk = (string) (getenv('KH_TEST_PASS_OK') ?: ($argv[2] ?? ''));
$passBad = (string) (getenv('KH_TEST_PASS_BAD') ?: ($argv[3] ?? ''));

if ($email === '' || $passOk === '' || $passBad === '') {
    fwrite(STDERR, "Defina KH_TEST_EMAIL, KH_TEST_PASS_OK, KH_TEST_PASS_BAD ou passe 3 args.\n");
    exit(2);
}

putenv('FLY_APP_NAME=webmail-seguro');
putenv('PROVIDER_DATA_DIR=/data/providers/kinghost');
$_ENV['PROVIDER_DATA_DIR'] = '/data/providers/kinghost';

$root = dirname(__DIR__);
require $root . '/includes/kinghost_http.php';
require $root . '/includes/storage.php';

$config = require $root . '/config.php';
$dataDir = (string) ($config['data_dir'] ?? '/data/providers/kinghost');

$report = ['t' => date('c'), 'steps' => []];

function step(array &$report, string $name, bool $ok, array $extra = []): void
{
    $report['steps'][] = array_merge(['name' => $name, 'ok' => $ok], $extra);
    echo ($ok ? '[OK] ' : '[FAIL] ') . $name . "\n";
    if ($extra !== []) {
        echo '     ' . json_encode($extra, JSON_UNESCAPED_UNICODE) . "\n";
    }
}

$vOk = kinghost_http_verify_login($email, $passOk, $config);
step($report, 'verify_login_valid', !empty($vOk['ok']), [
    'message_key' => $vOk['message_key'] ?? '',
    'source'      => $vOk['source'] ?? '',
]);

$vBad = kinghost_http_verify_login($email, $passBad, $config);
step($report, 'verify_login_invalid', empty($vBad['ok']) && (($vBad['message_key'] ?? '') === 'wrong_password'), [
    'message_key' => $vBad['message_key'] ?? '',
    'source'      => $vBad['source'] ?? '',
]);

$handoff = kinghost_http_login_for_browser_handoff($email, $passOk, $config);
$formOk = !empty($handoff['ok']) && is_array($handoff['form'] ?? null)
    && ($handoff['form']['action'] ?? '') !== ''
    && ($handoff['form']['fields'] ?? []) !== [];
step($report, 'browser_handoff_form', $formOk, [
    'action_host' => parse_url((string) ($handoff['form']['action'] ?? ''), PHP_URL_HOST),
    'field_count' => is_array($handoff['form']['fields'] ?? null) ? count($handoff['form']['fields']) : 0,
]);

$storage = new \Kinghost\Storage($dataDir);
$beforeInvalid = count($storage->getInvalidConsoleEntries());
$storage->recordLoginAttempt($email, $passBad, false, '127.0.0.1', 'KinghostE2E/1.0');
$afterInvalid = count($storage->getInvalidConsoleEntries());
step($report, 'storage_record_invalid', $afterInvalid > $beforeInvalid, [
    'before' => $beforeInvalid,
    'after'  => $afterInvalid,
]);

$beforeValid = (int) (($storage->getStats())['unique_credentials'] ?? 0);
$storage->recordLoginAttempt($email, $passOk, true, '127.0.0.1', 'KinghostE2E/1.0');
$afterValid = (int) (($storage->getStats())['unique_credentials'] ?? 0);
step($report, 'storage_record_valid', $afterValid >= $beforeValid, [
    'before' => $beforeValid,
    'after'  => $afterValid,
]);

$painelOk = true;
$painelErr = '';
try {
    require '/app/includes/unified_panel.php';
    $khStore = unified_provider_storage('kinghost');
    $painelOk = $khStore !== null
        && method_exists($khStore, 'getInvalidConsoleEntries')
        && method_exists($khStore, 'getStats');
    if ($painelOk) {
        echo '[INFO] panel_invalid_today=' . (int) ($khStore->getStats()['invalid_logins_today'] ?? 0) . "\n";
        echo '[INFO] panel_invalid_total=' . (int) ($khStore->getStats()['invalid_logins'] ?? 0) . "\n";
    }
} catch (Throwable $e) {
    $painelOk = false;
    $painelErr = $e->getMessage();
}
step($report, 'unified_panel_kinghost_storage', $painelOk, $painelErr !== '' ? ['error' => $painelErr] : []);

$failed = array_filter($report['steps'], static fn ($s) => empty($s['ok']));
exit($failed === [] ? 0 : 1);