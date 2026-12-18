<?php
declare(strict_types=1);

$email = trim((string) (getenv('LW_TEST_EMAIL') ?: ($argv[1] ?? '')));
$passOk = (string) (getenv('LW_TEST_PASS_OK') ?: ($argv[2] ?? ''));
$passBad = (string) (getenv('LW_TEST_PASS_BAD') ?: ($argv[3] ?? 'wrong_pass_test'));

if ($email === '' || $passOk === '') {
    fwrite(STDERR, "LW_TEST_EMAIL e LW_TEST_PASS_OK obrigatórios.\n");
    exit(2);
}

putenv('FLY_APP_NAME=webmail-seguro');
putenv('PROVIDER_DATA_DIR=/data/providers/locaweb');
$_ENV['PROVIDER_DATA_DIR'] = '/data/providers/locaweb';

require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__) . '/includes/locaweb_webmail_http.php';
require dirname(__DIR__) . '/includes/locaweb_webmail_handoff.php';

$config = app_config();

function lw_step(string $name, bool $ok, array $extra = []): void
{
    echo ($ok ? '[OK] ' : '[FAIL] ') . $name . "\n";
    if ($extra !== []) {
        echo '     ' . json_encode($extra, JSON_UNESCAPED_UNICODE) . "\n";
    }
}

$vOk = locaweb_http_verify_login($email, $passOk, $config);
if (!empty($vOk['cookie_file']) && is_file($vOk['cookie_file'])) {
    @unlink($vOk['cookie_file']);
}
lw_step('verify_valid', !empty($vOk['ok']), ['message_key' => $vOk['message_key'] ?? '']);

$vBad = locaweb_http_verify_login($email, $passBad, $config);
lw_step('verify_invalid', empty($vBad['ok']), ['message_key' => $vBad['message_key'] ?? '']);

$handoff = locaweb_http_login_for_browser_handoff($email, $passOk, $config);
$formOk = !empty($handoff['ok']) && is_array($handoff['form'] ?? null)
    && str_contains((string) ($handoff['form']['action'] ?? ''), 'webmail-seguro.com.br')
    && ($handoff['form']['fields']['_token'] ?? '') !== '';
lw_step('browser_handoff_form', $formOk, [
    'action_host' => parse_url((string) ($handoff['form']['action'] ?? ''), PHP_URL_HOST),
    'has_token'   => ($handoff['form']['fields']['_token'] ?? '') !== '',
]);

lw_step('handoff_mode_real', locaweb_handoff_should_use_real_site($config), [
    'target' => $config['webmail_handoff_target'] ?? '',
]);

exit(($vOk['ok'] ?? false) && $formOk ? 0 : 1);