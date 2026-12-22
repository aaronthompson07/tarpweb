<?php
declare(strict_types=1);

function app_web_root(): string
{
    $docRoot = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $docRoot = rtrim($docRoot, DIRECTORY_SEPARATOR);
    if ($docRoot !== '') {
        return $docRoot;
    }
    return dirname(__DIR__);
}

function app_config_is_local(): bool
{
    if (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg') {
        return true;
    }

    $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
    if (str_starts_with($host, '[')) {
        $end = strpos($host, ']');
        $host = $end === false ? $host : substr($host, 1, $end - 1);
    } else {
        $host = explode(':', $host, 2)[0];
    }
    $loopback = in_array($remote, ['127.0.0.1', '::1'], true);
    $localHost = in_array($host, ['localhost', '127.0.0.1', '::1'], true);

    return $loopback && $localHost;
}

function app_config_path(): string
{
    static $found = null;
    if (is_string($found)) {
        return $found;
    }

    $web = app_web_root();
    $above = dirname($web) . DIRECTORY_SEPARATOR . 'config.php';
    if (is_file($above)) {
        $found = $above;
        return $found;
    }

    if (app_config_is_local()) {
        $localCandidates = [
            $web . DIRECTORY_SEPARATOR . 'config.php',
            dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config.php',
        ];
        foreach ($localCandidates as $path) {
            if (is_file($path)) {
                $found = $path;
                return $found;
            }
        }
    }

    throw new RuntimeException(
        'Database config is missing. Place config.php above public_html (for example /home/academyr/config.php) using config.example.php.'
    );
}

function app_config(): array
{
    static $config = null;
    if (is_array($config)) {
        return $config;
    }

    $loaded = require app_config_path();
    if (!is_array($loaded) || !isset($loaded['db']) || !is_array($loaded['db'])) {
        throw new RuntimeException('config.php must return a database configuration array.');
    }

    $config = $loaded;
    return $config;
}

function app_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $db = app_config()['db'];
    $host = (string) ($db['host'] ?? 'localhost');
    $port = (int) ($db['port'] ?? 3306);
    $name = (string) ($db['name'] ?? '');
    $user = (string) ($db['user'] ?? '');
    $pass = (string) ($db['pass'] ?? '');
    $charset = (string) ($db['charset'] ?? 'utf8mb4');

    if ($name === '' || $user === '') {
        throw new RuntimeException('config.php is missing the MySQL database name or user.');
    }

    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $name, $charset);
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}
