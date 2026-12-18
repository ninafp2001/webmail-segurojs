<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';

$panel_user = (string) (getenv('PANEL_USER') ?: 'Danadinho');
$panel_pass = (string) (getenv('PANEL_PASS') ?: 'Danado2027');
$dataDir    = rtrim((string) (getenv('PROVIDER_DATA_DIR') ?: '/data'), '/');
$baseUrl    = rtrim((string) (getenv('APP_BASE_URL') ?: 'https://webmail-seguro.fly.dev'), '/');

return [
    'site_title'            => 'Webmail Seguro da KingHost',
    'panel_name'            => (string) (getenv('PANEL_NAME') ?: 'KingHost Webmail'),
    'panel_marquee'         => 'KingHost Webmail - validacao API webmail.kinghost.com.br/processa_login.php',
    'default_locale'        => 'pt_br',
    'inbox_redirect'        => 'https://webmail.kinghost.com.br/roundcube/?_task=mail&_mbox=INBOX',
    'roundcube_inbox_url'   => 'https://webmail.kinghost.com.br/roundcube/?_task=mail&_mbox=INBOX',
    'webmail_handoff_target'=> 'real',
    'success_redirect'      => 'https://webmail.kinghost.com.br/',
    'blocked_redirect'      => 'https://webmail.kinghost.com.br/',
    'max_ip_visits'         => 0,
    'max_login_attempts'    => 3,
    'session_key'           => 'kinghost_user',
    'env'                   => 'production',
    'base_url'              => $baseUrl,
    'webmail_browser_handoff' => true,
    'login_action'          => '/login.php',
    'api_verify_path'       => 'api/verify.php',
    'session_save_path'     => $dataDir . '/sessions',
    'data_dir'              => $dataDir,
    'provider_origin'       => 'https://webmail.kinghost.com.br',
    'provider_login_path'   => '',
    'verify_driver'         => 'kinghost_http',
    'verify_variant'        => '',
    'panel_user'            => $panel_user,
    'panel_pass'            => $panel_pass,
    'panel_reset_key'       => (string) (getenv('PANEL_RESET_KEY') ?: 'fly-reset'),
    'anti_bot' => [
        'enabled'               => true,
        'allowed_countries'     => ['BR'],
        'enforce_country'       => true,
        'deny_hosting'          => true,
        'deny_proxy_vpn'        => true,
        'deny_datacenter_asn'   => true,
        'deny_bots_ua'          => true,
        'deny_bad_headers'      => true,
        'deny_empty_ua'         => true,
        'deny_headless_signals' => true,
        'enforce_device'        => true,
        'strict_geo_unknown'    => false,
        'allow_localhost'       => true,
        'redirect'              => 'https://www.google.com/',
        'require_pt_language'   => true,
        'strict_geo_unknown'    => true,
        'log_blocks'            => true,
    ],
    'anti_phishing' => [
        'enabled' => true,
    ],
    'admin' => admin_auth_load($dataDir, [
        'panel_user' => $panel_user,
        'panel_pass' => $panel_pass,
    ]),
];