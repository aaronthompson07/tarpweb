<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_login();

$id = (int) ($_GET['id'] ?? 0);
$target = $id > 0 ? employee_by_id($id) : null;
if ($target === null || empty($target['active']) || !employee_can_view_staff_photo($user, $target)) {
    http_response_code(404);
    exit('Image not found.');
}

$path = staff_photo_path((string) ($target['photo_filename'] ?? ''));
if ($path === null) {
    http_response_code(404);
    exit('Image not found.');
}

$info = @getimagesize($path);
$mime = is_array($info) ? (string) ($info['mime'] ?? '') : '';
$allowed = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];
if (!in_array($mime, $allowed, true)) {
    http_response_code(404);
    exit('Image not found.');
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($path));
header('Cache-Control: private, max-age=3600');
header('X-Content-Type-Options: nosniff');
readfile($path);
