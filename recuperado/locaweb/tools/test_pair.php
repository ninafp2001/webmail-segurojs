<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__) . '/includes/api_auth.php';

$config = app_config();
$email = 'clinicar@clinicar.com.br';
$cases = [
    'good' => 'Rrl33177@',
    'bad'  => 'Rrl33177@ds',
];

foreach ($cases as $label => $pass) {
    $result = locaweb_api_verify_login($email, $pass, $config, true);
    echo $label
        . ' http=' . $result['status']
        . ' result=' . ($result['payload']['result'] ?? '')
        . ' source=' . ($result['payload']['source'] ?? '')
        . ' msg=' . ($result['payload']['message_key'] ?? $result['payload']['message'] ?? '')
        . PHP_EOL;
}