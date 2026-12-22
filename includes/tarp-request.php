<?php
declare(strict_types=1);

function tarp_ip_in_cidr(string $ip, string $cidr): bool
{
    $parts = explode('/', $cidr, 2);
    $subnet = $parts[0];
    $bits = isset($parts[1]) ? (int) $parts[1] : (str_contains($subnet, ':') ? 128 : 32);
    $ipBin = @inet_pton($ip);
    $subnetBin = @inet_pton($subnet);
    if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin)) {
        return false;
    }

    $bytes = intdiv($bits, 8);
    $remain = $bits % 8;
    if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subnetBin, 0, $bytes)) {
        return false;
    }
    if ($remain === 0) {
        return true;
    }

    $mask = (0xFF << (8 - $remain)) & 0xFF;
    return (ord($ipBin[$bytes]) & $mask) === (ord($subnetBin[$bytes]) & $mask);
}

function tarp_cloudflare_cidrs(): array
{
    return [
        '173.245.48.0/20',
        '103.21.244.0/22',
        '103.22.200.0/22',
        '103.31.4.0/22',
        '141.101.64.0/18',
        '108.162.192.0/18',
        '190.93.240.0/20',
        '188.114.96.0/20',
        '197.234.240.0/22',
        '198.41.128.0/17',
        '162.158.0.0/15',
        '104.16.0.0/13',
        '104.24.0.0/14',
        '172.64.0.0/13',
        '131.0.72.0/22',
        '2400:cb00::/32',
        '2606:4700::/32',
        '2803:f800::/32',
        '2405:b500::/32',
        '2405:8100::/32',
        '2a06:98c0::/29',
        '2c0f:f248::/32',
    ];
}

function tarp_ip_is_cloudflare(string $ip): bool
{
    foreach (tarp_cloudflare_cidrs() as $cidr) {
        if (tarp_ip_in_cidr($ip, $cidr)) {
            return true;
        }
    }
    return false;
}

function tarp_ip_is_local_proxy(string $ip): bool
{
    if ($ip === '127.0.0.1' || $ip === '::1') {
        return true;
    }
    return tarp_ip_in_cidr($ip, '10.0.0.0/8')
        || tarp_ip_in_cidr($ip, '172.16.0.0/12')
        || tarp_ip_in_cidr($ip, '192.168.0.0/16')
        || tarp_ip_in_cidr($ip, 'fc00::/7');
}

function tarp_valid_ip(string $value): string
{
    $ip = trim(explode(',', $value)[0]);
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
}

function tarp_request_ip(): string
{
    $remote = tarp_valid_ip((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    if ($remote !== '' && tarp_ip_is_cloudflare($remote)) {
        $cloudflare = tarp_valid_ip((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
        if ($cloudflare !== '') {
            return $cloudflare;
        }
    }
    if ($remote !== '' && tarp_ip_is_local_proxy($remote)) {
        $forwarded = tarp_valid_ip((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
        if ($forwarded !== '') {
            return $forwarded;
        }
    }
    return $remote;
}
