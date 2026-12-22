<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/tarp-dxdiag.php';

$id = tarp_speedtest_normalize_id((string) ($_GET['id'] ?? ''));
if (strlen($id) !== 12) {
    $id = tarp_speedtest_mint_visitor_id();
}
tarp_dxdiag_send_helper($id);
