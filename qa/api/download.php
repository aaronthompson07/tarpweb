<?php
declare(strict_types=1);

ignore_user_abort(true);
@ini_set('zlib.output_compression', '0');
@ini_set('output_buffering', '0');
while (ob_get_level() > 0) {
    ob_end_clean();
}

$size = (int) ($_GET['size'] ?? 1048576);
$size = max(65536, min($size, 8388608));

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('X-Accel-Buffering: no');
header('Content-Encoding: identity');
header('Content-Type: application/octet-stream');
header('Content-Length: ' . $size);

$block = random_bytes(32768);
$sent = 0;
while ($sent < $size && connection_status() === CONNECTION_NORMAL) {
    $chunk = min(strlen($block), $size - $sent);
    echo $chunk === strlen($block) ? $block : substr($block, 0, $chunk);
    $sent += $chunk;
    flush();
}
