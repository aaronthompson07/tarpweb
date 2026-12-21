<?php
declare(strict_types=1);

ignore_user_abort(true);
@ini_set('zlib.output_compression', '0');
while (ob_get_level() > 0) {
    ob_end_clean();
}

$bytes = 0;
$stream = fopen('php://input', 'rb');
if (is_resource($stream)) {
    while (!feof($stream)) {
        $chunk = fread($stream, 65536);
        if ($chunk === false || $chunk === '') {
            break;
        }
        $bytes += strlen($chunk);
    }
    fclose($stream);
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('X-Accel-Buffering: no');
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['bytes' => $bytes], JSON_UNESCAPED_SLASHES);
