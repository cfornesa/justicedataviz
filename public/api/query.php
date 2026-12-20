<?php
// Find the library outside the web root, as in public/index.php.
function jdv_query_lib_file(string $filename): ?string
{
    $root = dirname(__DIR__);
    $candidates = [
        dirname($root) . '/lib/' . $filename,
        dirname($root, 2) . '/jdv-test/lib/' . $filename,
        dirname($root, 3) . '/jdv-test/lib/' . $filename,
        dirname($root, 4) . '/jdv-test/lib/' . $filename,
    ];
    $home = $_SERVER['HOME'] ?? getenv('HOME') ?: '';
    if (is_string($home) && $home !== '') $candidates[] = rtrim($home, '/') . '/jdv-test/lib/' . $filename;
    foreach ($candidates as $path) {
        if (is_file($path) && is_readable($path)) return $path;
    }
    return null;
}

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-cache');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
ob_start();
set_error_handler(static function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});

function jdv_query_send(int $status, array $body): void
{
    global $method;
    $json = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    ob_clean();
    http_response_code($status);
    if ($method !== 'HEAD') echo $json;
    ob_end_flush();
    exit;
}

function jdv_query_refuse(int $status, string $code, string $message): void
{
    jdv_query_send($status, ['error'=>['code'=>$code, 'message'=>function_exists('jdv_safe_error') ? jdv_safe_error($message) : $message]]);
}

try {
    if ($method !== 'GET' && $method !== 'HEAD') {
        header('Allow: GET, HEAD');
        jdv_query_refuse(405, 'method_not_allowed', 'Use GET or HEAD.');
    }
    if (strlen($_SERVER['QUERY_STRING'] ?? '') > 1000) {
        jdv_query_refuse(414, 'too_long', 'Query string is too long.');
    }
    $registryFile = jdv_query_lib_file('query/_registry.php');
    if ($registryFile === null) throw new RuntimeException();
    $registry = require $registryFile;
    $exhibit = $_GET['exhibit'] ?? null;
    if (!is_string($exhibit) || !isset($registry[$exhibit])) {
        jdv_query_refuse(404, 'unknown_exhibit', 'Unknown exhibit.');
    }
    $adapter = $registry[$exhibit];
    require_once $adapter['file'];
    $parsed = jdv_police_params($_GET);
    if (isset($parsed['error'])) {
        $code = $parsed['error'];
        jdv_query_refuse(400, $code, $code === 'unknown_field' ? 'Unknown query field.' : 'Invalid query value.');
    }
    $dataDir = dirname(__DIR__) . '/data';
    $result = $parsed['meta'] ? ($adapter['meta'])($dataDir) : ($adapter['query'])($_GET, $dataDir);
    jdv_query_send(200, $result);
} catch (Throwable $e) {
    jdv_query_refuse(500, 'store_error', 'Unable to read the approved store.');
}
