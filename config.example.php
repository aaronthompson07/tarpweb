<?php
declare(strict_types=1);

// Live cPanel: copy this file to /home/academyr/config.php (above public_html).
// The live site will not load a config.php that sits inside public_html.
// Local: copy this file to config.php in the site folder. Do not put config.php in GitHub.
//
// TARP, SAMC, and Roxwood share this one MySQL database.
// TARP tables are tarp_*. SAMC tables are unprefixed. Roxwood tables are rw_*.
if (
    PHP_SAPI !== 'cli'
    && PHP_SAPI !== 'phpdbg'
    && isset($_SERVER['SCRIPT_FILENAME'])
    && is_file((string) $_SERVER['SCRIPT_FILENAME'])
    && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)
) {
    http_response_code(404);
    exit;
}

return [
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'samc',
        'user' => 'samc',
        'pass' => 'change-me',
        'charset' => 'utf8mb4',
    ],
    'google' => [
        'client_id' => '',
        'client_secret' => '',
        // Leave blank to detect the current site automatically.
        // Add both live callbacks in the Google Cloud client:
        // https://academyroleplay.com/partner/samc/oauth.php
        // https://academyroleplay.com/partner/roxwood/oauth.php
        'redirect_uri' => '',
    ],
];
