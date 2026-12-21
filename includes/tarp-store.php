<?php
declare(strict_types=1);

require_once __DIR__ . '/app-config.php';

function tarp_default_servers(): array
{
    return [
        [
            'id' => 'partnered',
            'name' => 'Partnered',
            'code' => 'xlzaylm',
            'fallback' => 'http://143.20.58.21:30120/',
            'defaultMax' => 310,
        ],
        [
            'id' => 'ambassador',
            'name' => 'Ambassador',
            'code' => 'y9vd5d9',
            'fallback' => 'http://178.239.199.82:30120/',
            'defaultMax' => 310,
        ],
        [
            'id' => 'outbreak',
            'name' => 'Outbreak',
            'code' => '3ygaoj8',
            'fallback' => 'http://178.239.199.133:30120/',
            'defaultMax' => 280,
        ],
    ];
}

function tarp_ensure(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }

    $pdo = app_db();
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS tarp_servers (
            id VARCHAR(32) NOT NULL PRIMARY KEY,
            name VARCHAR(80) NOT NULL,
            code VARCHAR(32) NOT NULL,
            fallback VARCHAR(191) NOT NULL DEFAULT "",
            default_max INT UNSIGNED NOT NULL DEFAULT 300,
            sort_order INT NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS tarp_streamers (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            login VARCHAR(64) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            UNIQUE KEY login (login)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS tarp_cache (
            name VARCHAR(64) NOT NULL PRIMARY KEY,
            payload LONGTEXT NOT NULL,
            updated_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );

    $count = (int) $pdo->query('SELECT COUNT(*) FROM tarp_servers')->fetchColumn();
    if ($count === 0) {
        $insert = $pdo->prepare(
            'INSERT INTO tarp_servers (id, name, code, fallback, default_max, sort_order) VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach (tarp_default_servers() as $index => $server) {
            $insert->execute([
                $server['id'],
                $server['name'],
                $server['code'],
                $server['fallback'],
                $server['defaultMax'],
                $index,
            ]);
        }
    }

    $count = (int) $pdo->query('SELECT COUNT(*) FROM tarp_streamers')->fetchColumn();
    if ($count === 0) {
        $roster = [];
        $seed = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'streamers.json';
        if (is_file($seed)) {
            $decoded = json_decode((string) file_get_contents($seed), true);
            if (is_array($decoded)) {
                $roster = $decoded;
            }
        }
        $insert = $pdo->prepare(
            'INSERT INTO tarp_streamers (name, login, sort_order) VALUES (?, ?, ?)'
        );
        foreach ($roster as $index => $streamer) {
            $login = strtolower(trim((string) ($streamer['login'] ?? '')));
            $name = trim((string) ($streamer['name'] ?? ''));
            if ($login === '' || $name === '') {
                continue;
            }
            $insert->execute([$name, $login, $index]);
        }
    }

    $ready = true;
}

function tarp_cache_read(string $name, int $seconds): ?array
{
    try {
        tarp_ensure();
        $stmt = app_db()->prepare('SELECT payload, updated_at FROM tarp_cache WHERE name = ?');
        $stmt->execute([$name]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }
        $updated = strtotime((string) $row['updated_at']);
        if ($updated === false || $updated + $seconds < time()) {
            return null;
        }
        $decoded = json_decode((string) $row['payload'], true);
        return is_array($decoded) ? $decoded : null;
    } catch (Throwable $exception) {
        return null;
    }
}

function tarp_cache_write(string $name, array $payload): void
{
    try {
        tarp_ensure();
        $stmt = app_db()->prepare(
            'INSERT INTO tarp_cache (name, payload, updated_at) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE payload = VALUES(payload), updated_at = VALUES(updated_at)'
        );
        $stmt->execute([
            $name,
            json_encode($payload, JSON_UNESCAPED_SLASHES),
            gmdate('Y-m-d H:i:s'),
        ]);
    } catch (Throwable $exception) {
        // Live pages still work if cache cannot be stored.
    }
}
