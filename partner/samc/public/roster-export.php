<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
portal_public_viewer();

$filename = 'samc-roster-' . (new DateTimeImmutable('now'))->format('Y-m-d') . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');

$out = fopen('php://output', 'w');
if ($out === false) {
    http_response_code(500);
    exit;
}

fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['Name', 'Callsign', 'Level', 'Certs']);
foreach (roster_export_rows() as $row) {
    fputcsv($out, [$row['name'], $row['callsign'], $row['level'], $row['certs']]);
}
fclose($out);
