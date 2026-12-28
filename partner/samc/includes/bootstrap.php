<?php
declare(strict_types=1);

date_default_timezone_set('America/New_York');

function request_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    if ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443') {
        return true;
    }
    if (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
        return true;
    }
    $visitor = (string) ($_SERVER['HTTP_CF_VISITOR'] ?? '');
    return $visitor !== '' && str_contains($visitor, 'https');
}

$https = request_is_https();

define('PORTAL_BASE', '/partner/samc');

session_set_cookie_params([
    'lifetime' => 0,
    'path' => PORTAL_BASE,
    'secure' => $https,
    'httponly' => true,
    // Google returns the sign-in result with a cross-site POST.
    'samesite' => $https ? 'None' : 'Lax',
]);
session_start();

define('ROOT_PATH', dirname(__DIR__));
define('STORAGE_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'storage');
define('PUBLIC_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'public');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lemon.php';
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/commissions.php';
require_once __DIR__ . '/lottery.php';
require_once __DIR__ . '/feedback.php';
require_once __DIR__ . '/uniforms.php';
require_once __DIR__ . '/psych.php';
require_once __DIR__ . '/surgeon.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/changelog.php';
require_once __DIR__ . '/google.php';
require_once __DIR__ . '/ai.php';
require_once dirname(__DIR__, 3) . '/includes/security-headers.php';
tarp_security_headers();

require_once __DIR__ . '/layout.php';

try {
    store_ensure();
} catch (Throwable $exception) {
    error_log('SAMC setup error: ' . $exception->getMessage());
    http_response_code(500);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>SAMC setup</title></head><body>';
    echo '<h1>SAMC could not open the database</h1>';
    echo '<p>Place config.php above public_html (example: /home/academyr/config.php) using the site config.example.php.</p>';
    echo '</body></html>';
    exit;
}
