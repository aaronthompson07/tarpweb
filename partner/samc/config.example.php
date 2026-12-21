<?php
declare(strict_types=1);

// Copy this file to config.php and fill in the MySQL and Google details.
// config.php stays on the server and is not stored in GitHub.
//
// cPanel:
// 1. MultiPHP Manager: PHP 8.2 or newer (8.0 minimum).
// 2. MySQL Database Wizard: create a database and user, then paste the
//    prefixed names here (example: tarp_samc / tarp_samcuser).
// 3. Upload this site into public_html so academyroleplay.com serves index.php.
// 4. Make storage and partner/samc/storage writable (755 or 775).
// 5. Google Cloud: authorized redirect URI
//    https://academyroleplay.com/partner/samc/oauth.php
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
        // Live example: https://academyroleplay.com/partner/samc/oauth.php
        // Local example: http://127.0.0.1:8080/partner/samc/oauth.php
        'redirect_uri' => '',
    ],
];
