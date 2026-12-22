<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/tarp-dxdiag.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'POST PC info or a DXDiag file onto a saved speedtest.']);
    exit;
}

try {
    $id = tarp_speedtest_normalize_id((string) ($_POST['id'] ?? ''));
    $existing = tarp_speedtest_ensure_record($id);

    $created = strtotime((string) ($existing['createdAt'] ?? ''));
    if ($created !== false && $created < time() - 7 * 86400) {
        throw new RuntimeException('That speedtest is too old to add more files. Run a new test.');
    }

    $device = tarp_speedtest_device_info((string) ($_POST['deviceInfo'] ?? ''));
    $file = is_array($_FILES['dxdiag'] ?? null) ? $_FILES['dxdiag'] : [];
    $hasFile = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

    if ($device === '' && !$hasFile) {
        throw new RuntimeException('Add PC info or a DXDiag .txt file to this result.');
    }

    if ($device !== '') {
        tarp_speedtest_set_device($id, $device);
    }
    if ($hasFile) {
        tarp_dxdiag_save($file, $id);
    }

    $saved = tarp_speedtest_get($id);
    if ($saved === null) {
        throw new RuntimeException('The extra details could not be saved onto this result.');
    }
    echo json_encode($saved, JSON_UNESCAPED_SLASHES);
} catch (RuntimeException $exception) {
    http_response_code(400);
    echo json_encode(['error' => $exception->getMessage()]);
} catch (Throwable $exception) {
    http_response_code(500);
    echo json_encode(['error' => $exception->getMessage()]);
}
