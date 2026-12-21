<?php
declare(strict_types=1);

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/view.php';
require_once __DIR__ . '/routes.php';

function jdv_admin_config(): array
{
    $config = require jdv_find_config_path();
    $admin = $config['admin'] ?? null;
    if (!is_array($admin)) {
        throw new RuntimeException('Admin configuration unavailable.');
    }
    foreach (['password_hash', 'code_root', 'data_dir', 'pending_dir', 'php_binary'] as $key) {
        if (!isset($admin[$key]) || !is_string($admin[$key]) || $admin[$key] === '' ||
            str_starts_with($admin[$key], 'CHANGE_ME')) {
            throw new RuntimeException('Admin configuration unavailable.');
        }
    }
    if (password_get_info($admin['password_hash'])['algo'] === null) {
        throw new RuntimeException('Admin configuration unavailable.');
    }
    return $admin;
}

function jdv_admin_now(array $config): int
{
    return isset($config['clock']) && is_callable($config['clock']) ? ($config['clock'])() : time();
}

function jdv_admin_private_dir(string $path): void
{
    if (!is_dir($path) && !@mkdir($path, 0700, true) && !is_dir($path)) {
        throw new RuntimeException('Private storage unavailable.');
    }
}

function jdv_admin_run(): void
{
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
    header('Content-Type: text/html; charset=utf-8');
    $path = explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0];
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $query = str_contains($_SERVER['REQUEST_URI'] ?? '', '?');
    $routes = jdv_admin_routes();
    $matches = [];
    foreach ($routes as $entry) {
        if ($entry['path'] === $path && $entry['method'] === $method) {
            $matches[] = $entry;
        }
    }
    if ($query || $matches === []) {
        jdv_admin_not_found($path);
        return;
    }
    if ($method === 'POST' && empty($_COOKIE['jdv_admin'])) {
        jdv_admin_not_found($path);
        return;
    }
    try {
        $config = jdv_admin_config();
        $now = jdv_admin_now($config);
        jdv_admin_session($config);
        $expired = isset($_SESSION['uid']) && (
            $now - ($_SESSION['last'] ?? 0) >= 1800 ||
            $now - ($_SESSION['born'] ?? 0) >= 28800
        );
        $unknownCookie = isset($_COOKIE['jdv_admin']) && $_COOKIE['jdv_admin'] !== session_id();
        $signedIn = jdv_admin_session_valid($now);
        if ($expired || $unknownCookie) {
            $_SESSION = [];
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_destroy();
            }
            setcookie(session_name(), '', [
                'expires' => time() - 3600, 'path' => '/owner-admin/',
                'secure' => session_get_cookie_params()['secure'],
                'httponly' => true, 'samesite' => 'Strict',
            ]);
            jdv_admin_not_found($path);
            return;
        }
        $route = null;
        foreach ($matches as $entry) {
            if ($entry['auth'] !== $signedIn) {
                continue;
            }
            if ($method === 'POST' && ($_POST['action'] ?? '') !== $entry['name']) {
                continue;
            }
            $route = $entry;
            break;
        }
        if ($route === null) {
            jdv_admin_not_found($path);
            return;
        }
        if ($method === 'POST' && !jdv_admin_post_valid()) {
            jdv_admin_not_found($path);
            return;
        }
        $route['handler']($config, $now);
    } catch (Throwable) {
        http_response_code(500);
        echo 'Unable to load admin right now.';
    }
}
