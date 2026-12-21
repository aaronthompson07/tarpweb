<?php
declare(strict_types=1);

@ini_set('zlib.output_compression', '0');
while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('X-Accel-Buffering: no');
header('Content-Type: application/json; charset=utf-8');
header('Content-Length: 11');
echo '{"ok":true}';
flush();
