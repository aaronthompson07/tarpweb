<?php
declare(strict_types=1);

require_once __DIR__ . '/app-config.php';

function tarp_speedtest_ensure(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }

    app_db()->exec(
        'CREATE TABLE IF NOT EXISTS tarp_speedtests (
            id CHAR(12) NOT NULL PRIMARY KEY,
            ping_ms DECIMAL(8,2) NOT NULL DEFAULT 0,
            jitter_ms DECIMAL(8,2) NOT NULL DEFAULT 0,
            download_mbps DECIMAL(10,2) NOT NULL DEFAULT 0,
            upload_mbps DECIMAL(10,2) NOT NULL DEFAULT 0,
            download_latency_ms DECIMAL(8,2) NOT NULL DEFAULT 0,
            upload_latency_ms DECIMAL(8,2) NOT NULL DEFAULT 0,
            ip VARCHAR(45) NOT NULL DEFAULT "",
            user_agent VARCHAR(255) NOT NULL DEFAULT "",
            device_info TEXT NULL,
            created_at DATETIME NOT NULL,
            INDEX created_at (created_at),
            INDEX ip_created (ip, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    try {
        $existing = app_db()->query("SHOW COLUMNS FROM tarp_speedtests LIKE 'device_info'");
        if ($existing === false || !is_array($existing->fetch())) {
            app_db()->exec('ALTER TABLE tarp_speedtests ADD device_info TEXT NULL');
        }
    } catch (Throwable $exception) {
        // Older databases keep working if the extra column cannot be added yet.
    }
    $ready = true;
}

function tarp_client_ip(): string
{
    $candidates = [
        (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''),
        (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''),
        (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
    ];
    foreach ($candidates as $value) {
        $ip = trim(explode(',', $value)[0]);
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }
    return '';
}

function tarp_speedtest_id(): string
{
    return bin2hex(random_bytes(6));
}

function tarp_speedtest_public_url(string $id): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443'
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'academyroleplay.com');
    return ($https ? 'https' : 'http') . '://' . $host . '/qa/?id=' . rawurlencode($id);
}

function tarp_speedtest_clamp(float $value, float $min, float $max): float
{
    return max($min, min($max, $value));
}

function tarp_speedtest_has_device_info(): bool
{
    static $has = null;
    if (is_bool($has)) {
        return $has;
    }
    try {
        $existing = app_db()->query("SHOW COLUMNS FROM tarp_speedtests LIKE 'device_info'");
        $has = $existing !== false && is_array($existing->fetch());
    } catch (Throwable $exception) {
        $has = false;
    }
    return $has;
}

function tarp_speedtest_device_info(string $raw): string
{
    $text = trim(str_replace("\0", '', strip_tags($raw)));
    $text = preg_replace('/[^\P{C}\n\t]/u', '', $text) ?? $text;
    if (strlen($text) > 4000) {
        $text = substr($text, 0, 4000);
    }
    return $text;
}

function tarp_speedtest_from_row(array $row): array
{
    $created = DateTimeImmutable::createFromFormat(
        'Y-m-d H:i:s',
        (string) $row['created_at'],
        new DateTimeZone('UTC')
    );
    if (!$created instanceof DateTimeImmutable) {
        $created = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
    $local = $created->setTimezone(new DateTimeZone('America/New_York'));

    return [
        'id' => (string) $row['id'],
        'pingMs' => round((float) $row['ping_ms'], 2),
        'jitterMs' => round((float) $row['jitter_ms'], 2),
        'downloadMbps' => round((float) $row['download_mbps'], 2),
        'uploadMbps' => round((float) $row['upload_mbps'], 2),
        'downloadLatencyMs' => round((float) $row['download_latency_ms'], 2),
        'uploadLatencyMs' => round((float) $row['upload_latency_ms'], 2),
        'ip' => (string) $row['ip'],
        'userAgent' => (string) $row['user_agent'],
        'deviceInfo' => trim((string) ($row['device_info'] ?? '')),
        'createdAt' => $created->format('c'),
        'createdLabel' => $local->format('M j, Y g:i A T'),
        'url' => tarp_speedtest_public_url((string) $row['id']),
    ];
}

function tarp_speedtest_get(string $id): ?array
{
    $id = strtolower(preg_replace('/[^a-f0-9]/', '', $id) ?? '');
    if (strlen($id) !== 12) {
        return null;
    }

    tarp_speedtest_ensure();
    $stmt = app_db()->prepare('SELECT * FROM tarp_speedtests WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return is_array($row) ? tarp_speedtest_from_row($row) : null;
}

function tarp_speedtest_save(array $input): array
{
    tarp_speedtest_ensure();
    $pdo = app_db();
    $ip = tarp_client_ip();

    $recent = $pdo->prepare(
        'SELECT COUNT(*) FROM tarp_speedtests WHERE ip = ? AND created_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 MINUTE)'
    );
    $recent->execute([$ip]);
    if ((int) $recent->fetchColumn() >= 4) {
        throw new RuntimeException('Please wait a moment before running another saved test.');
    }

    $id = tarp_speedtest_id();
    $agent = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    $device = tarp_speedtest_device_info((string) ($input['deviceInfo'] ?? ''));
    $created = gmdate('Y-m-d H:i:s');
    $metrics = [
        $id,
        tarp_speedtest_clamp((float) ($input['pingMs'] ?? 0), 0, 5000),
        tarp_speedtest_clamp((float) ($input['jitterMs'] ?? 0), 0, 5000),
        tarp_speedtest_clamp((float) ($input['downloadMbps'] ?? 0), 0, 10000),
        tarp_speedtest_clamp((float) ($input['uploadMbps'] ?? 0), 0, 10000),
        tarp_speedtest_clamp((float) ($input['downloadLatencyMs'] ?? 0), 0, 10000),
        tarp_speedtest_clamp((float) ($input['uploadLatencyMs'] ?? 0), 0, 10000),
        $ip,
        $agent,
    ];

    if (tarp_speedtest_has_device_info()) {
        $stmt = $pdo->prepare(
            'INSERT INTO tarp_speedtests (
                id, ping_ms, jitter_ms, download_mbps, upload_mbps,
                download_latency_ms, upload_latency_ms, ip, user_agent, device_info, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([...$metrics, $device !== '' ? $device : null, $created]);
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO tarp_speedtests (
                id, ping_ms, jitter_ms, download_mbps, upload_mbps,
                download_latency_ms, upload_latency_ms, ip, user_agent, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([...$metrics, $created]);
    }

    $saved = tarp_speedtest_get($id);
    if ($saved === null) {
        throw new RuntimeException('The speedtest result could not be saved.');
    }
    return $saved;
}

function tarp_speedtest_format_ms(float $value): string
{
    if ($value <= 0) {
        return '—';
    }
    return ($value >= 100 ? (string) (int) round($value) : number_format($value, 1)) . ' ms';
}

function tarp_speedtest_format_mbps(float $value): string
{
    if ($value <= 0) {
        return '—';
    }
    $decimals = $value >= 100 ? 0 : ($value >= 10 ? 1 : 2);
    return number_format($value, $decimals) . ' Mbps';
}

function tarp_speedtest_no_store(): void
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('X-Accel-Buffering: no');
}
