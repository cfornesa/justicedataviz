<?php
declare(strict_types=1);

function jdv_probe_web_shared(): ?string
{
    $root = dirname(__DIR__, 2);
    $candidates = [
        $root . '/scripts/probe_refresh_route.php',
        dirname(__DIR__, 4) . '/jdv-test/scripts/probe_refresh_route.php',
        dirname(__DIR__, 3) . '/jdv-test/scripts/probe_refresh_route.php',
        dirname(__DIR__, 2) . '/jdv-test/scripts/probe_refresh_route.php',
    ];
    $home = $_SERVER['HOME'] ?? getenv('HOME') ?: '';
    if (is_string($home) && $home !== '') {
        $candidates[] = rtrim($home, '/') . '/jdv-test/scripts/probe_refresh_route.php';
    }
    foreach ($candidates as $path) {
        if (is_file($path) && is_readable($path)) {
            return $path;
        }
    }
    return null;
}

function jdv_probe_web_404(): void
{
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo <<<'HTML'
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>404 — Justice Data Viz</title>
  <link rel="stylesheet" href="/assets/shell.css">
</head>
<body>
  <main class="simple-page">
    <div class="simple-card">
      <h1>404 — Not Found</h1>
      <p>Page not found.</p>
      <div class="simple-links">
        <a href="/">Home</a>
        <a href="/sources">Data and Sources</a>
      </div>
    </div>
  </main>
</body>
</html>
HTML;
    exit;
}

$shared = jdv_probe_web_shared();
if ($shared === null) {
    jdv_probe_web_404();
}
require_once $shared;

$configPath = jdv_probe_config_path();
$tokenFile = $configPath !== null ? dirname($configPath) . '/jdv-probe-token.sha256' : '';
$expected = '';
if ($tokenFile !== '' && is_file($tokenFile) && is_readable($tokenFile)) {
    $raw = @file_get_contents($tokenFile);
    if (is_string($raw)) {
        $expected = strtolower(trim($raw));
    }
}

$provided = '';
if (isset($_GET['token']) && is_string($_GET['token'])) {
    $provided = $_GET['token'];
} elseif (isset($_SERVER['HTTP_X_PROBE_TOKEN']) && is_string($_SERVER['HTTP_X_PROBE_TOKEN'])) {
    $provided = $_SERVER['HTTP_X_PROBE_TOKEN'];
}

if (preg_match('/\A[a-f0-9]{64}\z/', $expected) !== 1
    || $provided === ''
    || !hash_equals($expected, hash('sha256', $provided))) {
    jdv_probe_web_404();
}

try {
    $report = jdv_probe_run();
    $json = json_encode($report, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo $json;
} catch (Throwable) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo 'Probe failed.';
}
exit;
