<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use Lab\Webmail\Security\HttpHeaders;
use Lab\Webmail\Security\SessionManager;

$config = app_config();
SessionManager::start($config);
HttpHeaders::applyWebmailBridge($config);

require_once dirname(__DIR__) . '/includes/webmail_redirect.php';
require_once dirname(__DIR__) . '/includes/locaweb_webmail_bridge.php';

locaweb_bridge_handle_request($config);
