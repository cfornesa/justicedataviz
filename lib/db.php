<?php
declare(strict_types=1);

/**
 * Locate the external database config file without exposing credentials.
 * Searches outside any web root (never inside public_html or DOCUMENT_ROOT).
 */
function jdv_find_config_path(): string
{
    $envPath = getenv('JDV_DB_CONFIG');
    if (is_string($envPath) && $envPath !== '' && is_file($envPath) && is_readable($envPath)) {
        return $envPath;
    }

    $candidates = [];

    $home = $_SERVER['HOME'] ?? getenv('HOME') ?: '';
    if (is_string($home) && $home !== '') {
        $candidates[] = rtrim($home, '/') . '/jdv-test-config.php';
    }

    $docRootReal = '';
    if (!empty($_SERVER['DOCUMENT_ROOT']) && is_string($_SERVER['DOCUMENT_ROOT'])) {
        $resolved = realpath($_SERVER['DOCUMENT_ROOT']);
        if ($resolved !== false) {
            $docRootReal = $resolved;
        }
    }

    $anchors = [__DIR__];
    if ($docRootReal !== '') {
        $anchors[] = $docRootReal;
    }

    foreach ($anchors as $anchor) {
        $dir = $anchor;
        for ($i = 0; $i < 5; $i++) {
            $parent = dirname($dir);
            if ($parent === $dir) {
                break;
            }
            $dir = $parent;
            $base = basename($dir);
            if ($base === 'public_html') {
                continue;
            }
            if ($docRootReal !== '' && $dir === $docRootReal) {
                continue;
            }
            $candidates[] = rtrim($dir, '/') . '/jdv-test-config.php';
        }
    }

    foreach (array_unique($candidates) as $path) {
        if (is_file($path) && is_readable($path)) {
            return $path;
        }
    }

    throw new RuntimeException('Database configuration file not found.');
}

/**
 * Create a PDO connection using the external config file by path only.
 */
function jdv_get_pdo(): PDO
{
    $configPath = jdv_find_config_path();
    $config = require $configPath;

    if (!is_array($config)) {
        throw new RuntimeException('Invalid database configuration format.');
    }

    $host = (string) ($config['host'] ?? '127.0.0.1');
    $database = (string) ($config['database'] ?? '');
    $username = (string) ($config['username'] ?? '');
    $password = (string) ($config['password'] ?? '');
    $charset = (string) ($config['charset'] ?? 'utf8mb4');

    if ($database === '' || $username === '') {
        throw new RuntimeException('Database configuration is incomplete.');
    }

    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', $host, $database, $charset);

    return new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}
