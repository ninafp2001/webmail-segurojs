<?php
declare(strict_types=1);

if ($argc < 3) {
    exit(2);
}

$email = $argv[1];
$pass = $argv[2];
$base = 'https://webmail.kinghost.com.br';
$url = $base . '/processa_login.php';
$postBody = http_build_query([
    'login_username' => strtolower(trim($email)),
    'secretkey'      => $pass,
    'domain'         => '',
    'captcha'        => '',
]);

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => $postBody,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_USERAGENT      => 'Mozilla/5.0 Chrome/122.0.0.0 Safari/537.36',
    CURLOPT_HTTPHEADER     => [
        'Content-Type: application/x-www-form-urlencoded',
        'Referer: ' . $base . '/',
        'Origin: ' . $base,
    ],
]);
$body = curl_exec($ch);
$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "http=$code len=" . (is_string($body) ? strlen($body) : 0) . "\n";
if (is_string($body)) {
    echo substr($body, 0, 2500) . "\n";
}