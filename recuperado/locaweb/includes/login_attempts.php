<?php
declare(strict_types=1);

/** 3 erros → grava inválidos; 4ª tentativa → Globo/Google + IP bloqueado. */

function login_max_failures(array $config): int
{
    return max(1, (int) ($config['max_login_attempts'] ?? 3));
}

function login_block_redirect(array $config): string
{
    $anti = $config['anti_bot'] ?? [];
    $url = (string) ($anti['redirect'] ?? '');
    if ($url !== '') {
        return $url;
    }
    return 'https://www.globo.com/';
}

/** Antes de validar credencial. null = pode continuar. */
function login_ip_gate(object $storage, string $ip, array $config): ?array
{
    $deny = login_block_redirect($config);
    if ($storage->isIpBlocked($ip)) {
        return ['redirect' => $deny, 'blocked' => true];
    }
    $max = login_max_failures($config);
    if ($storage->getIpLoginAttempts($ip) >= $max) {
        $storage->setIpBlocked($ip, true);
        return ['redirect' => $deny, 'blocked' => true];
    }
    return null;
}

/** Depois de falha na API. null = ainda pode tentar de novo. */
function login_ip_after_fail(object $storage, string $ip, array $config): ?array
{
    $deny = login_block_redirect($config);
    $attempts = $storage->incrementIpLoginAttempt($ip);
    $max = login_max_failures($config);
    if ($attempts >= $max) {
        // 3 falhas registradas; próxima requisição cai no gate (4ª).
        return null;
    }
    return null;
}

function login_ip_on_success(object $storage, string $ip): void
{
    $storage->resetIpLoginAttempts($ip);
}
