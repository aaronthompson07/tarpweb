<?php
declare(strict_types=1);

$uri = urldecode((string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/'));
$uri = '/' . ltrim(str_replace('\\', '/', $uri), '/');
$root = __DIR__;

function tarp_router_blocked(string $uri): bool
{
    $path = strtolower($uri);
    $blocked = [
        '#^/includes(/|$)#',
        '#^/storage(/|$)#',
        '#^/partner/samc/includes(/|$)#',
        '#^/partner/samc/storage(/|$)#',
        '#^/partner/samc/config\.php$#',
        '#^/partner/samc/config\.example\.php$#',
        '#^/router\.php$#',
    ];
    foreach ($blocked as $pattern) {
        if (preg_match($pattern, $path)) {
            return true;
        }
    }
    return false;
}

function tarp_router_mime(string $path): string
{
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    return match ($ext) {
        'css' => 'text/css; charset=UTF-8',
        'js' => 'application/javascript; charset=UTF-8',
        'json' => 'application/json; charset=UTF-8',
        'png' => 'image/png',
        'jpg', 'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'svg' => 'image/svg+xml',
        'ico' => 'image/x-icon',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'html' => 'text/html; charset=UTF-8',
        'txt' => 'text/plain; charset=UTF-8',
        default => 'application/octet-stream',
    };
}

function tarp_router_send_file(string $path): bool
{
    if (!is_file($path)) {
        return false;
    }
    header('Content-Type: ' . tarp_router_mime($path));
    header('Content-Length: ' . (string) filesize($path));
    readfile($path);
    return true;
}

function tarp_router_run_php(string $script, string $scriptName): void
{
    chdir(dirname($script));
    $_SERVER['SCRIPT_FILENAME'] = $script;
    $_SERVER['SCRIPT_NAME'] = $scriptName;
    $_SERVER['PHP_SELF'] = $scriptName;
    require $script;
}

if ($uri !== '/' && tarp_router_blocked($uri)) {
    http_response_code(404);
    echo 'Not found';
    return true;
}

if (preg_match('#^/api/(stats|streamers|messer)/?$#', $uri, $matches)) {
    tarp_router_run_php($root . '/api/' . $matches[1] . '.php', '/api/' . $matches[1] . '.php');
    return true;
}

if (preg_match('#^/(index|join|streamers|messer)\.html$#', $uri, $matches)) {
    header('Location: /' . $matches[1] . '.php', true, 301);
    return true;
}

if (preg_match('#^/partner/samc(/.*)?$#', $uri, $matches)) {
    $rel = $matches[1] ?? '/';
    if ($rel === '' || $rel === '/') {
        $rel = '/index.php';
    }
    if (preg_match('#^/(index|privacy|terms)\.html$#', $rel)) {
        $rel = preg_replace('#\.html$#', '.php', $rel) ?? $rel;
    }
    $publicRoot = realpath($root . '/partner/samc/public');
    if ($publicRoot === false) {
        http_response_code(500);
        echo 'SAMC public folder is missing.';
        return true;
    }
    $target = $publicRoot . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    $real = realpath($target);
    if ($real === false && is_dir(dirname($target))) {
        $real = $target;
    }
    if ($real === false || !str_starts_with($real, $publicRoot)) {
        http_response_code(404);
        echo 'Not found';
        return true;
    }
    if (is_dir($real)) {
        $real .= DIRECTORY_SEPARATOR . 'index.php';
        $rel = rtrim($rel, '/') . '/index.php';
    }
    if (!is_file($real)) {
        http_response_code(404);
        echo 'Not found';
        return true;
    }
    if (str_ends_with(strtolower($real), '.php')) {
        $scriptName = '/partner/samc' . str_replace('\\', '/', $rel);
        tarp_router_run_php($real, $scriptName);
        return true;
    }
    tarp_router_send_file($real);
    return true;
}

$file = $root . str_replace('/', DIRECTORY_SEPARATOR, $uri);
if ($uri !== '/' && is_file($file)) {
    return false;
}

if ($uri === '/' || $uri === '/index.php') {
    tarp_router_run_php($root . '/index.php', '/index.php');
    return true;
}

if (preg_match('#^/([a-z0-9._-]+)\.php$#', $uri) && is_file($root . $uri)) {
    tarp_router_run_php($root . $uri, $uri);
    return true;
}

http_response_code(404);
echo 'Not found';
return true;
