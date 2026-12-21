<?php
declare(strict_types=1);

require_once __DIR__ . '/tarp-store.php';

const TARP_USER_AGENT = 'TARP-Website/1.0';
const TARP_STATS_CACHE = 10;
const TARP_STREAMER_CACHE = 30;
const TARP_TWITCH_CLIENT_ID = 'kimne78kx3ncx6brgo4mv6wki5h1ko';
const TARP_MESSER_LOGIN = 'officermesser';

function tarp_cache_dir(): string
{
    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    return $dir;
}

function tarp_cache_get(string $name, int $seconds): ?array
{
    $fromDb = tarp_cache_read($name, $seconds);
    if ($fromDb !== null) {
        return $fromDb;
    }

    $path = tarp_cache_dir() . DIRECTORY_SEPARATOR . $name . '.json';
    if (!is_file($path)) {
        return null;
    }
    if (filemtime($path) + $seconds < time()) {
        return null;
    }
    $decoded = json_decode((string) file_get_contents($path), true);
    return is_array($decoded) ? $decoded : null;
}

function tarp_cache_set(string $name, array $payload): void
{
    tarp_cache_write($name, $payload);
    $dir = tarp_cache_dir();
    if (is_dir($dir) && is_writable($dir)) {
        file_put_contents(
            $dir . DIRECTORY_SEPARATOR . $name . '.json',
            json_encode($payload, JSON_UNESCAPED_SLASHES)
        );
    }
}

function tarp_curl_request(string $url, string $method, float $timeout, array $headers, ?string $body = null): string
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('cURL is not available.');
    }
    $handle = curl_init($url);
    if ($handle === false) {
        throw new RuntimeException('Request failed.');
    }
    $headerLines = array_merge(['User-Agent: ' . TARP_USER_AGENT], $headers);
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => (int) min(8, max(1, (int) ceil($timeout))),
        CURLOPT_TIMEOUT => (int) max(1, (int) ceil($timeout)),
        CURLOPT_HTTPHEADER => $headerLines,
        CURLOPT_USERAGENT => TARP_USER_AGENT,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    if (strtoupper($method) === 'POST') {
        curl_setopt($handle, CURLOPT_POST, true);
        curl_setopt($handle, CURLOPT_POSTFIELDS, $body ?? '');
    }
    $response = curl_exec($handle);
    $error = curl_error($handle);
    curl_close($handle);
    if (!is_string($response) || $response === '') {
        throw new RuntimeException($error !== '' ? $error : 'Request failed.');
    }
    return $response;
}

function tarp_http_get(string $url, float $timeout = 8.0, array $headers = []): string
{
    try {
        return tarp_curl_request($url, 'GET', $timeout, $headers);
    } catch (Throwable $exception) {
        $headerLines = array_merge(['User-Agent: ' . TARP_USER_AGENT], $headers);
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => $timeout,
                'header' => implode("\r\n", $headerLines) . "\r\n",
                'ignore_errors' => true,
                'follow_location' => 1,
            ],
        ]);
        $body = @file_get_contents($url, false, $context);
        if ($body === false) {
            throw new RuntimeException('Request failed.');
        }
        return $body;
    }
}

function tarp_http_post_json(string $url, array $payload, array $headers = [], float $timeout = 12.0): array
{
    $headerLines = array_merge(['Content-Type: application/json'], $headers);
    $encoded = json_encode($payload, JSON_UNESCAPED_SLASHES);
    try {
        $body = tarp_curl_request($url, 'POST', $timeout, $headerLines, is_string($encoded) ? $encoded : '{}');
    } catch (Throwable $exception) {
        $allHeaders = array_merge(
            ['User-Agent: ' . TARP_USER_AGENT, 'Content-Type: application/json'],
            $headers
        );
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'timeout' => $timeout,
                'header' => implode("\r\n", $allHeaders) . "\r\n",
                'content' => is_string($encoded) ? $encoded : '{}',
                'ignore_errors' => true,
            ],
        ]);
        $body = @file_get_contents($url, false, $context);
        if ($body === false) {
            throw new RuntimeException('Request failed.');
        }
    }
    $decoded = json_decode($body, true);
    return is_array($decoded) ? $decoded : [];
}

function tarp_servers(): array
{
    try {
        tarp_ensure();
        $rows = app_db()->query(
            'SELECT id, name, code, fallback, default_max FROM tarp_servers ORDER BY sort_order ASC, name ASC'
        )->fetchAll();
        $servers = [];
        foreach ($rows as $row) {
            $servers[] = [
                'id' => (string) $row['id'],
                'name' => (string) $row['name'],
                'code' => (string) $row['code'],
                'fallback' => (string) $row['fallback'],
                'defaultMax' => (int) $row['default_max'],
            ];
        }
        if ($servers !== []) {
            return $servers;
        }
    } catch (Throwable $exception) {
        // Fall back to the built-in list if MySQL is not ready yet.
    }

    return tarp_default_servers();
}

function tarp_resolve_endpoint(string $code, string $fallback): string
{
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 8,
            'header' => 'User-Agent: ' . TARP_USER_AGENT . "\r\n",
            'ignore_errors' => true,
            'follow_location' => 0,
        ],
    ]);
    $endpoint = $fallback;
    @file_get_contents('https://cfx.re/join/' . $code, false, $context);
    if (isset($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $header) {
            if (stripos($header, 'x-citizenfx-url:') === 0) {
                $candidate = trim(substr($header, strlen('x-citizenfx-url:')));
                if ($candidate !== '') {
                    $endpoint = $candidate;
                }
                break;
            }
        }
    }
    $host = (string) (parse_url($endpoint, PHP_URL_HOST) ?? '');
    if (in_array($host, ['127.0.0.1', 'localhost', '0.0.0.0'], true)) {
        $endpoint = $fallback;
    }
    if (!str_ends_with($endpoint, '/')) {
        $endpoint .= '/';
    }
    return $endpoint;
}

function tarp_read_dynamic(string $endpoint): array
{
    $decoded = json_decode(tarp_http_get($endpoint . 'dynamic.json', 6.0), true);
    return is_array($decoded) ? $decoded : [];
}

function tarp_collect_server(array $server): array
{
    $result = [
        'id' => $server['id'],
        'name' => $server['name'],
        'code' => $server['code'],
        'online' => false,
        'clients' => 0,
        'maxClients' => $server['defaultMax'],
        'hostname' => '',
        'gametype' => '',
        'mapname' => '',
        'endpoint' => 'cfx.re/join/' . $server['code'],
    ];

    try {
        $payload = json_decode(
            tarp_http_get('https://frontend.cfx-services.net/api/servers/single/' . rawurlencode((string) $server['code']), 8.0),
            true
        );
        $data = is_array($payload['Data'] ?? null) ? $payload['Data'] : [];
        if ($data !== []) {
            $result['online'] = true;
            $result['clients'] = (int) ($data['clients'] ?? $data['selfReportedClients'] ?? 0);
            $result['maxClients'] = (int) ($data['svMaxclients'] ?? $data['sv_maxclients'] ?? $server['defaultMax']);
            $result['hostname'] = (string) ($data['hostname'] ?? '');
            $result['gametype'] = (string) ($data['gametype'] ?? '');
            $result['mapname'] = (string) ($data['mapname'] ?? '');
            return $result;
        }
    } catch (Throwable $exception) {
        // Shared hosts often block outbound game ports; try the public list first, then direct HTTP.
    }

    $endpoint = tarp_resolve_endpoint((string) $server['code'], (string) $server['fallback']);
    $result['endpoint'] = rtrim($endpoint, '/');
    try {
        $data = tarp_read_dynamic($endpoint);
    } catch (Throwable $exception) {
        if (rtrim($endpoint, '/') === rtrim((string) $server['fallback'], '/')) {
            return $result;
        }
        try {
            $data = tarp_read_dynamic((string) $server['fallback']);
            $result['endpoint'] = rtrim((string) $server['fallback'], '/');
        } catch (Throwable $ignored) {
            return $result;
        }
    }
    $result['online'] = true;
    $result['clients'] = (int) ($data['clients'] ?? 0);
    $result['maxClients'] = (int) ($data['sv_maxclients'] ?? $server['defaultMax']);
    $result['hostname'] = (string) ($data['hostname'] ?? '');
    $result['gametype'] = (string) ($data['gametype'] ?? '');
    $result['mapname'] = (string) ($data['mapname'] ?? '');
    return $result;
}

function tarp_stats(): array
{
    $cached = tarp_cache_get('stats', TARP_STATS_CACHE);
    if ($cached !== null) {
        return $cached;
    }
    $payload = [
        'updatedAt' => gmdate('c'),
        'servers' => array_map('tarp_collect_server', tarp_servers()),
    ];
    tarp_cache_set('stats', $payload);
    return $payload;
}

function tarp_streamer_roster(): array
{
    try {
        tarp_ensure();
        $rows = app_db()->query(
            'SELECT name, login FROM tarp_streamers ORDER BY sort_order ASC, name ASC'
        )->fetchAll();
        $roster = [];
        foreach ($rows as $row) {
            $roster[] = [
                'name' => (string) $row['name'],
                'login' => (string) $row['login'],
            ];
        }
        if ($roster !== []) {
            return $roster;
        }
    } catch (Throwable $exception) {
        // Fall back to the seed file if MySQL is not ready yet.
    }

    $path = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'streamers.json';
    $decoded = json_decode((string) file_get_contents($path), true);
    return is_array($decoded) ? $decoded : [];
}

function tarp_twitch_status(array $roster): array
{
    $results = [];
    $chunks = array_chunk($roster, 5);
    foreach ($chunks as $chunk) {
        $fields = [];
        foreach ($chunk as $index => $streamer) {
            $login = str_replace('"', '', (string) $streamer['login']);
            $fields[] = 'u' . $index . ': user(login: "' . $login . '") { login displayName stream { title viewersCount game { name } } }';
        }
        $payload = tarp_http_post_json(
            'https://gql.twitch.tv/gql',
            ['query' => 'query { ' . implode(' ', $fields) . ' }'],
            ['Client-ID: ' . TARP_TWITCH_CLIENT_ID]
        );
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        foreach ($chunk as $index => $streamer) {
            $user = is_array($data['u' . $index] ?? null) ? $data['u' . $index] : [];
            $stream = is_array($user['stream'] ?? null) ? $user['stream'] : [];
            $game = is_array($stream['game'] ?? null) ? $stream['game'] : [];
            $results[strtolower((string) $streamer['login'])] = [
                'displayName' => (string) ($user['displayName'] ?? $streamer['name']),
                'live' => $stream !== [],
                'title' => (string) ($stream['title'] ?? ''),
                'viewers' => (int) ($stream['viewersCount'] ?? 0),
                'game' => (string) ($game['name'] ?? ''),
            ];
        }
    }
    return $results;
}

function tarp_streamers(): array
{
    $cached = tarp_cache_get('streamers', TARP_STREAMER_CACHE);
    if ($cached !== null) {
        return $cached;
    }
    $roster = tarp_streamer_roster();
    try {
        $status = tarp_twitch_status($roster);
    } catch (Throwable $exception) {
        $status = [];
    }
    $streamers = [];
    foreach ($roster as $streamer) {
        $live = $status[strtolower((string) $streamer['login'])] ?? [];
        $streamers[] = [
            'name' => $streamer['name'],
            'login' => $streamer['login'],
            'live' => (bool) ($live['live'] ?? false),
            'title' => (string) ($live['title'] ?? ''),
            'viewers' => (int) ($live['viewers'] ?? 0),
            'game' => (string) ($live['game'] ?? ''),
        ];
    }
    usort($streamers, static function (array $a, array $b): int {
        if ($a['live'] !== $b['live']) {
            return $a['live'] ? -1 : 1;
        }
        return strcasecmp((string) $a['name'], (string) $b['name']);
    });
    $payload = [
        'updatedAt' => gmdate('c'),
        'streamers' => $streamers,
    ];
    tarp_cache_set('streamers', $payload);
    return $payload;
}

function tarp_messer(): array
{
    $cached = tarp_cache_get('messer', TARP_STREAMER_CACHE);
    if ($cached !== null) {
        return $cached;
    }
    try {
        $status = tarp_twitch_status([['name' => 'Officer Messer', 'login' => TARP_MESSER_LOGIN]]);
    } catch (Throwable $exception) {
        $status = [];
    }
    $live = $status[TARP_MESSER_LOGIN] ?? [];
    $payload = [
        'updatedAt' => gmdate('c'),
        'name' => 'Officer Messer',
        'login' => TARP_MESSER_LOGIN,
        'url' => 'https://www.twitch.tv/' . TARP_MESSER_LOGIN,
        'live' => (bool) ($live['live'] ?? false),
        'title' => (string) ($live['title'] ?? ''),
        'viewers' => (int) ($live['viewers'] ?? 0),
        'game' => (string) ($live['game'] ?? ''),
    ];
    tarp_cache_set('messer', $payload);
    return $payload;
}

function tarp_send_json(array $payload): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
}
