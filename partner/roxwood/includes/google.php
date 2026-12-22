<?php
declare(strict_types=1);

function google_config(): array
{
    $google = app_config()['google'] ?? [];
    return is_array($google) ? $google : [];
}

function google_configured(): bool
{
    $google = google_config();
    return trim((string) ($google['client_id'] ?? '')) !== ''
        && trim((string) ($google['client_secret'] ?? '')) !== '';
}

function google_redirect_uri(): string
{
    $configured = trim((string) (google_config()['redirect_uri'] ?? ''));
    $portalBase = defined('PORTAL_BASE') ? rtrim((string) PORTAL_BASE, '/') : '';
    if ($configured !== '' && ($portalBase === '' || str_contains($configured, $portalBase . '/'))) {
        return $configured;
    }

    $https = function_exists('request_is_https')
        ? request_is_https()
        : ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443')
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    $scheme = $https ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $base = defined('PORTAL_BASE') ? rtrim((string) PORTAL_BASE, '/') : '';
    if ($base !== '') {
        return $scheme . '://' . $host . $base . '/oauth.php';
    }
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/oauth.php'));
    $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
    if ($dir === '/' || $dir === '\\' || $dir === '.') {
        $dir = '';
    }
    return $scheme . '://' . $host . $dir . '/oauth.php';
}

function google_oauth_state_key(): string
{
    $secret = trim((string) (google_config()['client_secret'] ?? ''));
    if ($secret === '') {
        throw new RuntimeException('Google sign-in is not set up yet. Add the Google client ID and secret in config.php.');
    }
    return $secret;
}

function google_oauth_state(string $role): string
{
    if (!in_array($role, ['staff', 'patient'], true)) {
        throw new RuntimeException('Choose staff or patient sign-in.');
    }
    $payload = $role . '.' . bin2hex(random_bytes(16)) . '.' . time();
    return $payload . '.' . hash_hmac('sha256', $payload, google_oauth_state_key());
}

function google_oauth_state_role(string $state): string
{
    $parts = explode('.', $state);
    if (count($parts) !== 4) {
        throw new RuntimeException('Google sign-in could not be verified. Try again.');
    }

    [$role, $nonce, $issued, $signature] = $parts;
    $payload = $role . '.' . $nonce . '.' . $issued;
    $expected = hash_hmac('sha256', $payload, google_oauth_state_key());
    if (!in_array($role, ['staff', 'patient'], true)
        || !preg_match('/^[0-9a-f]{32}$/', $nonce)
        || !ctype_digit($issued)
        || !hash_equals($expected, $signature)
        || abs(time() - (int) $issued) > 900
    ) {
        throw new RuntimeException('Google sign-in could not be verified. Try again.');
    }

    return $role;
}

function google_auth_url(string $role): string
{
    if (!in_array($role, ['staff', 'patient'], true)) {
        throw new RuntimeException('Choose staff or patient sign-in.');
    }
    if (!google_configured()) {
        throw new RuntimeException('Google sign-in is not set up yet. Add the Google client ID and secret in config.php.');
    }

    $state = google_oauth_state($role);
    $_SESSION['oauth_state'] = $state;
    $_SESSION['oauth_role'] = $role;

    return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
        'client_id' => (string) google_config()['client_id'],
        'redirect_uri' => google_redirect_uri(),
        'response_type' => 'code',
        'scope' => 'openid email profile',
        'state' => $state,
        'prompt' => 'select_account',
        // POST the result back so IIS never sees https:// in the callback URL.
        'response_mode' => 'form_post',
    ]);
}

function google_http(string $url, array $options = []): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('This server cannot reach Google because PHP cURL is missing.');
    }

    $curl = curl_init($url);
    $curlOptions = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ] + $options;
    $caFile = dirname(__DIR__) . '/storage/cacert.pem';
    if (is_file($caFile)) {
        $curlOptions[CURLOPT_CAINFO] = $caFile;
    }
    curl_setopt_array($curl, $curlOptions);
    $response = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $error = curl_error($curl);
    curl_close($curl);

    if ($response === false) {
        throw new RuntimeException('Could not reach Google. ' . $error);
    }
    $data = json_decode($response, true);
    if ($status < 200 || $status >= 300 || !is_array($data)) {
        throw new RuntimeException('Google sign-in could not be completed.');
    }
    return $data;
}

function google_exchange_code(string $code, ?string $redirectUri = null): array
{
    $token = google_http('https://oauth2.googleapis.com/token', [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'code' => $code,
            'client_id' => (string) google_config()['client_id'],
            'client_secret' => (string) google_config()['client_secret'],
            'redirect_uri' => $redirectUri ?? google_redirect_uri(),
            'grant_type' => 'authorization_code',
        ]),
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
    ]);

    $accessToken = trim((string) ($token['access_token'] ?? ''));
    if ($accessToken === '') {
        throw new RuntimeException('Google did not return an access token.');
    }

    $profile = google_http('https://www.googleapis.com/oauth2/v3/userinfo', [
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $accessToken],
    ]);

    $email = strtolower(trim((string) ($profile['email'] ?? '')));
    $sub = trim((string) ($profile['sub'] ?? ''));
    $verified = $profile['email_verified'] ?? false;
    if ($email === '' || $sub === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Google did not return a verified email address.');
    }
    if ($verified !== true && $verified !== 'true' && $verified !== 1 && $verified !== '1') {
        throw new RuntimeException('That Google account email is not verified.');
    }

    return [
        'email' => $email,
        'sub' => $sub,
        'name' => trim((string) ($profile['name'] ?? $email)),
    ];
}

function normalize_gmail(string $email): string
{
    return strtolower(trim($email));
}
