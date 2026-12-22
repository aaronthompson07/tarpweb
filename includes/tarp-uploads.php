<?php
declare(strict_types=1);

require_once __DIR__ . '/app-config.php';

const TARP_UPLOAD_MAX_BYTES = 8388608;
const TARP_UPLOAD_MAX_FILES = 6;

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
    return (bool) preg_match('/^[a-f0-9]{16}\.(jpg|png|gif|webp|txt)$/', $name);
}

function tarp_upload_is_dxdiag_text(string $text): bool
{
    return $text !== '' && (bool) preg_match('/DxDiag|DirectX Diagnostic|Operating System:/i', $text);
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

function tarp_upload_rate_ok(string $ip): bool
{
    try {
        tarp_upload_ensure_table();
        $stmt = app_db()->prepare(
            'SELECT COUNT(*) FROM tarp_uploads WHERE ip = ? AND created_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 5 MINUTE)'
        );
        $stmt->execute([$ip]);
        return (int) $stmt->fetchColumn() < 12;
    } catch (Throwable $exception) {
        return true;
    }
}

function tarp_upload_record(string $filename, string $mime, int $bytes, string $ip): void
{
    try {
        tarp_upload_ensure_table();
        $stmt = app_db()->prepare(
            'INSERT INTO tarp_uploads (filename, mime, bytes, ip, created_at) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$filename, $mime, $bytes, $ip, gmdate('Y-m-d H:i:s')]);
    } catch (Throwable $exception) {
        // The file is already on disk for in-city use even if the log row cannot be saved.
    }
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

function tarp_upload_save_one(array $file, string $ip): array
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('That file is larger than the 8 MB limit.');
    }
    if ($error === UPLOAD_ERR_NO_FILE) {
        throw new RuntimeException('Choose a photo or DXDiag .txt file to upload.');
    }
    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The file could not be uploaded.');
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    $size = (int) ($file['size'] ?? 0);
    $original = strtolower((string) ($file['name'] ?? ''));
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new RuntimeException('The file could not be uploaded.');
    }
    if ($size <= 0 || $size > TARP_UPLOAD_MAX_BYTES) {
        throw new RuntimeException('Upload photos under 8 MB, or a DXDiag .txt under 1.5 MB.');
    }

    $info = @getimagesize($tmp);
    if (is_array($info)) {
        $mime = (string) ($info['mime'] ?? '');
        $extensions = tarp_upload_extensions();
        if (!isset($extensions[$mime])) {
            throw new RuntimeException('Upload a PNG, JPG, GIF, WEBP, or DXDiag .txt file.');
        }
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $detected = (string) finfo_file($finfo, $tmp);
                finfo_close($finfo);
                if ($detected !== '' && $detected !== $mime) {
                    throw new RuntimeException('Upload a PNG, JPG, GIF, WEBP, or DXDiag .txt file.');
                }
            }
        }
        $ext = $extensions[$mime];
        $kind = 'image';
        $storedMime = $mime;
    } else {
        if ($size > 1572864 || !str_ends_with($original, '.txt')) {
            throw new RuntimeException('Upload a PNG, JPG, GIF, WEBP, or DXDiag .txt file.');
        }
        $text = str_replace("\0", '', (string) file_get_contents($tmp));
        if (!tarp_upload_is_dxdiag_text($text)) {
            throw new RuntimeException('That text file does not look like a DXDiag report. In dxdiag, use Save All Information.');
        }
        $ext = 'txt';
        $kind = 'dxdiag';
        $storedMime = 'text/plain';
    }

    $filename = bin2hex(random_bytes(8)) . '.' . $ext;
    $dest = tarp_upload_ensure_dir() . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($tmp, $dest)) {
        throw new RuntimeException('The file could not be saved.');
    }
    @chmod($dest, 0644);
    tarp_upload_record($filename, $storedMime, $size, $ip);

    return [
        'filename' => $filename,
        'url' => tarp_upload_public_url($filename),
        'bytes' => $size,
        'kind' => $kind,
    ];
}

function tarp_upload_save_all(array $files): array
{
    $list = tarp_upload_file_list($files);
    $present = array_filter($list, static function (array $file): bool {
        return (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
            || (string) ($file['tmp_name'] ?? '') !== '';
    });
    if ($present === []) {
        throw new RuntimeException('Choose a photo or DXDiag .txt file to upload.');
    }
    if (count($present) > TARP_UPLOAD_MAX_FILES) {
        throw new RuntimeException('Upload up to ' . TARP_UPLOAD_MAX_FILES . ' files at a time.');
    }

    $ip = tarp_upload_client_ip();
    if (!tarp_upload_rate_ok($ip)) {
        throw new RuntimeException('Please wait a few minutes before uploading more files.');
    }

    $saved = [];
    foreach ($present as $file) {
        $saved[] = tarp_upload_save_one($file, $ip);
    }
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
        $kind = str_ends_with($filename, '.txt') ? 'dxdiag' : 'image';
        $found[] = [
            'filename' => $filename,
            'url' => tarp_upload_public_url($filename),
            'bytes' => (int) filesize($path),
            'kind' => $kind,
            'text' => $kind === 'dxdiag' ? (string) file_get_contents($path) : '',
        ];
    }
    return $found;
}
