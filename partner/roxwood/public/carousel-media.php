<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_staff_portal();

$file = carousel_media_filename((string) ($_GET['f'] ?? ''));
$path = $file !== '' ? carousel_media_path($file) : null;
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
