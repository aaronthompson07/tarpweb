<?php
declare(strict_types=1);

$query = $_SERVER['QUERY_STRING'] ?? '';
header('Location: /players/' . ($query !== '' ? '?' . $query : ''), true, 301);
exit;
