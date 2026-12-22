<?php
declare(strict_types=1);

require_once __DIR__ . '/app-config.php';
require_once __DIR__ . '/tarp-request.php';

const TARP_UPLOAD_MAX_BYTES = 8388608;
const TARP_UPLOAD_MAX_FILES = 6;
const TARP_UPLOAD_MAX_EDGE = 4096;
const TARP_UPLOAD_MAX_PIXELS = 16777216;
const TARP_UPLOAD_BURST_FILES = 12;
const TARP_UPLOAD_DAY_FILES = 36;
const TARP_UPLOAD_HOUR_FILES = 300;
const TARP_UPLOAD_DISK_BYTES = 2147483648;

function tarp_upload_dir(): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
}

function tarp_upload_extensions(): array
{
    return [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];
}

function tarp_upload_public_url(string $filename): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443'
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'academyroleplay.com');
    return ($https ? 'https' : 'http') . '://' . $host . '/uploads/' . rawurlencode($filename);
}

function tarp_upload_filename_ok(string $name): bool
{
    return (bool) preg_match('/^[a-f0-9]{16}\.(jpg|png|gif|webp)$/', $name);
}

function tarp_upload_ensure_dir(): string
{
    $dir = tarp_upload_dir();
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('The upload folder could not be created.');
    }
    return $dir;
}

function tarp_upload_ensure_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    app_db()->exec(
        'CREATE TABLE IF NOT EXISTS tarp_uploads (
            filename VARCHAR(40) NOT NULL PRIMARY KEY,
            mime VARCHAR(40) NOT NULL,
            bytes INT UNSIGNED NOT NULL,
            ip VARCHAR(45) NOT NULL DEFAULT "",
            created_at DATETIME NOT NULL,
            INDEX ip_created (ip, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    $ready = true;
}

function tarp_upload_client_ip(): string
{
    return tarp_request_ip();
}

function tarp_upload_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443'
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function tarp_upload_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    session_name('tarp_players');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/players',
        'secure' => tarp_upload_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function tarp_upload_token(): string
{
    tarp_upload_session_start();
    if (empty($_SESSION['upload_token']) || !is_string($_SESSION['upload_token'])) {
        $_SESSION['upload_token'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['upload_token'];
}

function tarp_upload_rotate_token(): void
{
    tarp_upload_session_start();
    $_SESSION['upload_token'] = bin2hex(random_bytes(16));
}

function tarp_upload_host_name(string $value): string
{
    $host = strtolower(trim($value));
    if ($host === '') {
        return '';
    }
    if (str_starts_with($host, '[')) {
        $end = strpos($host, ']');
        return $end === false ? $host : substr($host, 1, $end - 1);
    }
    return explode(':', $host)[0];
}

function tarp_upload_check_origin(): void
{
    $expected = tarp_upload_host_name((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($expected === '') {
        throw new RuntimeException('The upload could not be accepted.');
    }

    foreach (['HTTP_ORIGIN', 'HTTP_REFERER'] as $header) {
        $raw = trim((string) ($_SERVER[$header] ?? ''));
        if ($raw === '') {
            continue;
        }
        $host = tarp_upload_host_name((string) (parse_url($raw, PHP_URL_HOST) ?? ''));
        if ($host !== '' && $host !== $expected) {
            throw new RuntimeException('The upload could not be accepted.');
        }
    }
}

function tarp_upload_check_request(array $post): void
{
    tarp_upload_session_start();
    if (trim((string) ($post['company'] ?? '')) !== '') {
        throw new RuntimeException('The upload could not be accepted.');
    }

    $sent = (string) ($post['upload_token'] ?? '');
    $expected = (string) ($_SESSION['upload_token'] ?? '');
    if ($expected === '' || $sent === '' || !hash_equals($expected, $sent)) {
        throw new RuntimeException('Refresh the page and upload again.');
    }

    tarp_upload_check_origin();
}

function tarp_upload_count(string $sql, array $params): int
{
    tarp_upload_ensure_table();
    $stmt = app_db()->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

function tarp_upload_guard(string $ip, int $incomingCount, int $incomingBytes): void
{
    if ($ip === '') {
        throw new RuntimeException('The upload could not be accepted.');
    }

    try {
        $burst = tarp_upload_count(
            'SELECT COUNT(*) FROM tarp_uploads WHERE ip = ? AND created_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE)',
            [$ip]
        );
        $day = tarp_upload_count(
            'SELECT COUNT(*) FROM tarp_uploads WHERE ip = ? AND created_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY)',
            [$ip]
        );
        $hour = tarp_upload_count(
            'SELECT COUNT(*) FROM tarp_uploads WHERE created_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR)',
            []
        );
        $stored = tarp_upload_count('SELECT COALESCE(SUM(bytes), 0) FROM tarp_uploads', []);
    } catch (Throwable $exception) {
        throw new RuntimeException('Uploads are unavailable right now. Try again in a few minutes.');
    }

    if ($burst + $incomingCount > TARP_UPLOAD_BURST_FILES) {
        throw new RuntimeException('Please wait a few minutes before uploading more files.');
    }
    if ($day + $incomingCount > TARP_UPLOAD_DAY_FILES) {
        throw new RuntimeException('This connection has reached today\'s upload limit. Try again tomorrow.');
    }
    if ($hour + $incomingCount > TARP_UPLOAD_HOUR_FILES) {
        throw new RuntimeException('Uploads are busy right now. Try again in a few minutes.');
    }
    if ($stored + $incomingBytes > TARP_UPLOAD_DISK_BYTES) {
        throw new RuntimeException('The upload folder is full. Ask staff to clear old photos.');
    }
}

function tarp_upload_record(string $filename, string $mime, int $bytes, string $ip): void
{
    tarp_upload_ensure_table();
    $stmt = app_db()->prepare(
        'INSERT INTO tarp_uploads (filename, mime, bytes, ip, created_at) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$filename, $mime, $bytes, $ip, gmdate('Y-m-d H:i:s')]);
}

function tarp_upload_file_list(array $files): array
{
    if (!isset($files['name'])) {
        return [];
    }
    if (!is_array($files['name'])) {
        return [$files];
    }

    $list = [];
    foreach (array_keys($files['name']) as $index) {
        $list[] = [
            'name' => $files['name'][$index] ?? '',
            'type' => $files['type'][$index] ?? '',
            'tmp_name' => $files['tmp_name'][$index] ?? '',
            'error' => $files['error'][$index] ?? UPLOAD_ERR_NO_FILE,
            'size' => $files['size'][$index] ?? 0,
        ];
    }
    return $list;
}

function tarp_upload_reencode(string $tmp, string $mime, string $dest): void
{
    if (!function_exists('imagecreatetruecolor')) {
        throw new RuntimeException('This server cannot process photos right now.');
    }

    $image = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($tmp),
        'image/png' => @imagecreatefrompng($tmp),
        'image/gif' => @imagecreatefromgif($tmp),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmp) : false,
        default => false,
    };
    if ($image === false) {
        throw new RuntimeException('Upload a PNG, JPG, GIF, or WEBP photo.');
    }

    if ($mime === 'image/png' || $mime === 'image/gif' || $mime === 'image/webp') {
        imagealphablending($image, false);
        imagesavealpha($image, true);
    }

    $saved = match ($mime) {
        'image/jpeg' => imagejpeg($image, $dest, 88),
        'image/png' => imagepng($image, $dest, 6),
        'image/gif' => imagegif($image, $dest),
        'image/webp' => function_exists('imagewebp') ? imagewebp($image, $dest, 88) : false,
        default => false,
    };
    imagedestroy($image);

    if ($saved !== true) {
        @unlink($dest);
        throw new RuntimeException('The file could not be saved.');
    }
}

function tarp_upload_save_one(array $file, string $ip): array
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('That file is larger than the 8 MB limit.');
    }
    if ($error === UPLOAD_ERR_NO_FILE) {
        throw new RuntimeException('Choose a photo to upload.');
    }
    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The file could not be uploaded.');
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    $size = (int) ($file['size'] ?? 0);
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new RuntimeException('The file could not be uploaded.');
    }
    if ($size <= 0 || $size > TARP_UPLOAD_MAX_BYTES) {
        throw new RuntimeException('Upload photos under 8 MB.');
    }

    $info = @getimagesize($tmp);
    if (!is_array($info)) {
        throw new RuntimeException('Upload a PNG, JPG, GIF, or WEBP photo.');
    }
    $mime = (string) ($info['mime'] ?? '');
    $extensions = tarp_upload_extensions();
    if (!isset($extensions[$mime])) {
        throw new RuntimeException('Upload a PNG, JPG, GIF, or WEBP photo.');
    }
    $width = (int) ($info[0] ?? 0);
    $height = (int) ($info[1] ?? 0);
    if ($width < 1 || $height < 1 || $width > TARP_UPLOAD_MAX_EDGE || $height > TARP_UPLOAD_MAX_EDGE) {
        throw new RuntimeException('Upload photos that are 4096 pixels or smaller on each side.');
    }
    if ($width * $height > TARP_UPLOAD_MAX_PIXELS) {
        throw new RuntimeException('That photo is too large to host.');
    }
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $detected = (string) finfo_file($finfo, $tmp);
            finfo_close($finfo);
            if ($detected !== '' && $detected !== $mime) {
                throw new RuntimeException('Upload a PNG, JPG, GIF, or WEBP photo.');
            }
        }
    }

    $ext = $extensions[$mime];
    $filename = bin2hex(random_bytes(8)) . '.' . $ext;
    $dest = tarp_upload_ensure_dir() . DIRECTORY_SEPARATOR . $filename;
    if ($mime === 'image/gif') {
        if (!move_uploaded_file($tmp, $dest)) {
            throw new RuntimeException('The file could not be saved.');
        }
    } else {
        tarp_upload_reencode($tmp, $mime, $dest);
    }
    @chmod($dest, 0644);

    $storedBytes = (int) filesize($dest);
    try {
        tarp_upload_record($filename, $mime, $storedBytes > 0 ? $storedBytes : $size, $ip);
    } catch (Throwable $exception) {
        @unlink($dest);
        throw new RuntimeException('The file could not be saved.');
    }

    return [
        'filename' => $filename,
        'url' => tarp_upload_public_url($filename),
        'bytes' => $storedBytes > 0 ? $storedBytes : $size,
        'kind' => 'image',
    ];
}

function tarp_upload_save_all(array $files, array $post = []): array
{
    tarp_upload_check_request($post);

    $list = tarp_upload_file_list($files);
    $present = array_filter($list, static function (array $file): bool {
        return (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
            || (string) ($file['tmp_name'] ?? '') !== '';
    });
    if ($present === []) {
        throw new RuntimeException('Choose a photo to upload.');
    }
    if (count($present) > TARP_UPLOAD_MAX_FILES) {
        throw new RuntimeException('Upload up to ' . TARP_UPLOAD_MAX_FILES . ' files at a time.');
    }

    $incomingBytes = 0;
    foreach ($present as $file) {
        $incomingBytes += max(0, (int) ($file['size'] ?? 0));
    }

    $ip = tarp_upload_client_ip();
    tarp_upload_guard($ip, count($present), $incomingBytes);

    $saved = [];
    foreach ($present as $file) {
        $saved[] = tarp_upload_save_one($file, $ip);
    }
    tarp_upload_rotate_token();
    return $saved;
}

function tarp_upload_from_query($names): array
{
    $list = is_array($names) ? $names : [$names];
    $found = [];
    foreach ($list as $name) {
        $filename = strtolower(basename((string) $name));
        if (!tarp_upload_filename_ok($filename)) {
            continue;
        }
        $path = tarp_upload_dir() . DIRECTORY_SEPARATOR . $filename;
        if (!is_file($path)) {
            continue;
        }
        $found[] = [
            'filename' => $filename,
            'url' => tarp_upload_public_url($filename),
            'bytes' => (int) filesize($path),
            'kind' => 'image',
        ];
    }
    return $found;
}
