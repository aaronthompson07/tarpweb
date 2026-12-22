<?php
declare(strict_types=1);

require_once __DIR__ . '/tarp-speedtest.php';

const TARP_DXDIAG_MAX_BYTES = 1572864;

function tarp_dxdiag_dir(): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'dxdiag';
}

function tarp_dxdiag_path(string $id): string
{
    return tarp_dxdiag_dir() . DIRECTORY_SEPARATOR . $id . '.txt';
}

function tarp_dxdiag_public_url(string $id): string
{
    return tarp_speedtest_public_url($id);
}

function tarp_dxdiag_ensure(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }

    $dir = tarp_dxdiag_dir();
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('The DXDiag folder could not be created.');
    }

    try {
        app_db()->exec(
            'CREATE TABLE IF NOT EXISTS tarp_dxdiags (
                id CHAR(12) NOT NULL PRIMARY KEY,
                original_name VARCHAR(190) NOT NULL DEFAULT "",
                bytes INT UNSIGNED NOT NULL,
                ip VARCHAR(45) NOT NULL DEFAULT "",
                created_at DATETIME NOT NULL,
                INDEX ip_created (ip, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
    } catch (Throwable $exception) {
        // File storage still works if the log table cannot be created.
    }
    $ready = true;
}

function tarp_dxdiag_looks_valid(string $text): bool
{
    if ($text === '' || strlen($text) < 80) {
        return false;
    }
    return (bool) preg_match('/DxDiag|DirectX Diagnostic|Operating System:/i', $text);
}

function tarp_dxdiag_get(string $id, bool $withText = true): ?array
{
    $id = strtolower(preg_replace('/[^a-f0-9]/', '', $id) ?? '');
    if (strlen($id) !== 12) {
        return null;
    }
    $path = tarp_dxdiag_path($id);
    if (!is_file($path)) {
        return null;
    }
    $created = new DateTimeImmutable('@' . (string) filemtime($path));
    $local = $created->setTimezone(new DateTimeZone('America/New_York'));
    return [
        'id' => $id,
        'url' => tarp_dxdiag_public_url($id),
        'bytes' => (int) filesize($path),
        'text' => $withText ? (string) file_get_contents($path) : '',
        'createdLabel' => $local->format('M j, Y g:i A T'),
    ];
}

function tarp_dxdiag_save(array $file, string $forcedId = ''): array
{
    tarp_dxdiag_ensure();
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('That DXDiag file is larger than the 1.5 MB limit.');
    }
    if ($error === UPLOAD_ERR_NO_FILE) {
        throw new RuntimeException('Choose the DXDiag .txt file to upload.');
    }
    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The DXDiag file could not be uploaded.');
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    $size = (int) ($file['size'] ?? 0);
    $name = strtolower((string) ($file['name'] ?? ''));
    if ($tmp === '' || !is_uploaded_file($tmp) || $size <= 0 || $size > TARP_DXDIAG_MAX_BYTES) {
        throw new RuntimeException('Upload a DXDiag .txt file under 1.5 MB.');
    }
    if (!str_ends_with($name, '.txt')) {
        throw new RuntimeException('Upload the DXDiag report as a .txt file.');
    }

    $text = (string) file_get_contents($tmp);
    $text = str_replace("\0", '', $text);
    if (!tarp_dxdiag_looks_valid($text)) {
        throw new RuntimeException('That file does not look like a DXDiag report. In dxdiag, use Save All Information.');
    }

    $forcedId = strtolower(preg_replace('/[^a-f0-9]/', '', $forcedId) ?? '');
    $ip = tarp_client_ip();
    if (strlen($forcedId) !== 12) {
        try {
            $recent = app_db()->prepare(
                'SELECT COUNT(*) FROM tarp_dxdiags WHERE ip = ? AND created_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE)'
            );
            $recent->execute([$ip]);
            if ((int) $recent->fetchColumn() >= 6) {
                throw new RuntimeException('Please wait a few minutes before uploading another DXDiag.');
            }
        } catch (RuntimeException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            // Continue if the rate-limit table is not available.
        }
    }

    $id = strlen($forcedId) === 12 ? $forcedId : bin2hex(random_bytes(6));
    $dest = tarp_dxdiag_path($id);
    if (file_put_contents($dest, $text) === false) {
        throw new RuntimeException('The DXDiag report could not be saved.');
    }
    @chmod($dest, 0644);

    try {
        $stmt = app_db()->prepare(
            'INSERT INTO tarp_dxdiags (id, original_name, bytes, ip, created_at) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE original_name = VALUES(original_name), bytes = VALUES(bytes), created_at = VALUES(created_at)'
        );
        $stmt->execute([$id, substr(basename((string) $file['name']), 0, 190), $size, $ip, gmdate('Y-m-d H:i:s')]);
    } catch (Throwable $exception) {
        // The text file is enough for staff to open the ticket link.
    }

    $saved = tarp_dxdiag_get($id);
    if ($saved === null) {
        throw new RuntimeException('The DXDiag report could not be saved.');
    }
    return $saved;
}

function tarp_dxdiag_helper_script(string $id, string $origin): string
{
    $id = tarp_speedtest_normalize_id($id);
    $origin = rtrim($origin, '/');
    $attach = $origin . '/qa/api/attach.php';
    $result = $origin . '/qa/?id=' . $id;
    $lines = [
        '@echo off',
        'setlocal EnableExtensions',
        'title TARP QA - DXDiag upload',
        'echo.',
        'echo Collecting a DXDiag report and uploading it to your TARP QA ticket.',
        'echo Leave this window open. This can take a minute.',
        'echo.',
        'set "OUT=%TEMP%\\tarp-dxdiag-' . $id . '.txt"',
        'del /q "%OUT%" >nul 2>&1',
        'where curl.exe >nul 2>&1',
        'if errorlevel 1 (',
        '  echo Windows curl.exe was not found. Run dxdiag yourself and upload the .txt on the QA page.',
        '  start "" "' . $result . '"',
        '  pause',
        '  exit /b 1',
        ')',
        'echo Running dxdiag...',
        'dxdiag /t "%OUT%"',
        'set /a WAIT=0',
        ':waitfile',
        'if exist "%OUT%" goto gotfile',
        'timeout /t 2 /nobreak >nul',
        'set /a WAIT+=1',
        'if %WAIT% LSS 45 goto waitfile',
        'echo dxdiag did not create a report. Press Win+R, type dxdiag, then Save All Information.',
        'start "" "' . $result . '"',
        'pause',
        'exit /b 1',
        ':gotfile',
        'timeout /t 2 /nobreak >nul',
        'echo Uploading to your QA result...',
        'curl.exe -sS -f -X POST -F "id=' . $id . '" -F "dxdiag=@%OUT%;filename=dxdiag.txt;type=text/plain" "' . $attach . '" >nul',
        'if errorlevel 1 (',
        '  echo Upload failed. You can still attach this file on the QA page:',
        '  echo %OUT%',
        '  start "" "' . $result . '"',
        '  pause',
        '  exit /b 1',
        ')',
        'echo Done. Opening your result...',
        'start "" "' . $result . '"',
        'echo.',
        'echo You can close this window.',
        'timeout /t 4 /nobreak >nul',
        'exit /b 0',
        '',
    ];
    return implode("\r\n", $lines);
}

function tarp_dxdiag_send_helper(string $id): void
{
    $id = tarp_speedtest_normalize_id($id);
    if (strlen($id) !== 12) {
        http_response_code(400);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Open /qa/ first so this helper knows your ticket id.';
        exit;
    }

    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="tarp-dxdiag.cmd"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo tarp_dxdiag_helper_script($id, tarp_speedtest_origin());
    exit;
}
