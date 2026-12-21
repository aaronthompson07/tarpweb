<?php
declare(strict_types=1);

// Live cPanel: copy this file to /home/academyr/config.php (above public_html).
// Local: copy this file to config.php in the site folder. Do not put config.php in GitHub.
//
// TARP and SAMC share this one MySQL database. TARP tables are named tarp_*.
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
        // Live: https://academyroleplay.com/partner/samc/oauth.php
        'redirect_uri' => '',
    ],
];
