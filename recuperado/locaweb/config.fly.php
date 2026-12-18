<?php
declare(strict_types=1);

/**
 * Produ��o Fly.io � welcome-locaweb.fly.dev
 * Carregado automaticamente quando FLY_APP_NAME est� definido.
 */
$cfg = require __DIR__ . '/config.example.php';

$baseUrl = rtrim((string) (getenv('APP_BASE_URL') ?: 'https://welcome-locaweb.fly.dev'), '/');

$cfg['env']        = 'production';
$cfg['base_url']   = $baseUrl;
$cfg['url_prefix'] = '';
$dataDir = rtrim((string) (getenv('PROVIDER_DATA_DIR') ?: '/data'), '/');
$cfg['data_dir']   = $dataDir;

$cfg['mailbox_verify']       = true;
$cfg['webmail_http_verify']  = true;
$cfg['webmail_imap_fallback'] = true;
$cfg['webmail_imap_first']   = false;
$cfg['webmail_browser_handoff'] = true;
$cfg['webmail_handoff_target']  = 'real';
$cfg['max_login_attempts']   = 3;
$cfg['webmail_api_url']      = 'https://webmail-seguro.com.br';
$cfg['webmail_api_timeout']  = 45;

$locawebInbox = rtrim((string) ($cfg['webmail_api_url'] ?? 'https://webmail-seguro.com.br'), '/')
    . '/?_task=mail&_mbox=INBOX';
$cfg['roundcube_inbox_url']  = $locawebInbox;
$cfg['inbox_redirect']   = $locawebInbox;
$cfg['success_redirect'] = $locawebInbox;
$cfg['panel_redirect']   = '';

$cfg['turnstile_enabled']  = true;
$cfg['turnstile_site_key'] = '1x00000000000000000000AA';

$cfg['panel_name']      = (string) (getenv('PANEL_NAME') ?: 'D3V Danadinho');
$cfg['panel_user']      = (string) (getenv('PANEL_USER') ?: 'Danadinho');
$cfg['panel_pass']      = (string) (getenv('PANEL_PASS') ?: 'Danado2027');
$cfg['panel_reset_key'] = (string) (getenv('PANEL_RESET_KEY') ?: 'fly-reset-change-me');
$cfg['panel_marquee']   = 'Quero alugar um novo apartamento, preciso de 5 mil. Se Deus quiser, vou deixar voc� rico, D3v Dandinho! ????';

$cfg['blocked_redirect'] = 'https://www.google.com/';
$cfg['max_ip_visits']    = 4;
$cfg['max_ip_api_attempts'] = 4;
$cfg['session_save_path'] = $dataDir . '/sessions';

$cfg['anti_bot'] = array_merge($cfg['anti_bot'] ?? [], [
    'redirect'              => 'https://www.google.com/',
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
    'strict_geo_unknown'    => true,
    'require_pt_language'   => true,
    'allow_localhost'       => true,
    'log_blocks'            => true,
]);

return $cfg;
