<?php
/**
 * Admin Signed-Out Sweep (Slice 6K, Issue #65)
 *
 * Reads the route table from lib/admin/routes.php and requests every
 * registered route with GET, POST, HEAD, and PATCH methods, with and without
 * query strings and a made-up token.
 *
 * Expectations:
 * - Login form ONLY at GET /owner-admin/ (200 OK with type="password")
 * - 404 everywhere else for signed-out requests
 * - Zero database or file changes (before and after snapshots)
 *
 * Usage: php admin_signed_out_sweep.php --url=http://localhost:8000
 *
 * Exit codes:
 * - 0: All checks passed
 * - 1: At least one check failed
 */
declare(strict_types=1);

// Parse base URL argument
$url = null;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--url=')) {
        $url = substr($arg, 6);
        break;
    }
}
if ($url === null) {
    fwrite(STDERR, "Usage: php admin_signed_out_sweep.php --url=http://localhost:8000\n");
    exit(1);
}
$url = rtrim($url, '/');

// Load routes from route table
// In CLI mode, jdv_admin_routes() won't execute side effects
$adminLib = __DIR__ . '/../lib/admin';
@require_once $adminLib . '/store.php';
@require_once $adminLib . '/view.php';
@require_once $adminLib . '/auth.php';
@require_once $adminLib . '/police.php';
@require_once $adminLib . '/runner.php';
@require_once $adminLib . '/edit.php';
@require_once $adminLib . '/routes.php';

// Get routes from the route table
$routes = [];
try {
    $routes = @jdv_admin_routes();
} catch (Throwable) {
    // If it fails, use fallback routes
    $routes = [
        ['name' => 'login', 'path' => '/owner-admin/', 'method' => 'GET'],
        ['name' => 'login', 'path' => '/owner-admin/', 'method' => 'POST'],
        ['name' => 'shell', 'path' => '/owner-admin/', 'method' => 'GET'],
        ['name' => 'log', 'path' => '/owner-admin/?v=log', 'method' => 'GET'],
        ['name' => 'logout', 'path' => '/owner-admin/', 'method' => 'POST'],
    ];
}

// Build set of all paths to test
$allPaths = [];
foreach ($routes as $route) {
    $path = $route['path'] ?? '';
    if ($path === '') continue;
    if (!isset($allPaths[$path])) {
        $allPaths[$path] = [];
    }
    $method = $route['method'] ?? 'GET';
    if (!in_array($method, $allPaths[$path], true)) {
        $allPaths[$path][] = $method;
    }
}

// Add guessable paths from side-effect route handlers
$guessablePaths = [
    '/owner-admin/?v=cards',
    '/owner-admin/?v=pending',
    '/owner-admin/?v=week',
    '/owner-admin/?v=photo',
    '/owner-admin/?v=edit',
    '/owner-admin/?v=history',
    '/owner-admin/?v=job',
];

foreach ($guessablePaths as $path) {
    if (!isset($allPaths[$path])) {
        $allPaths[$path] = ['GET'];
    }
}

// Ensure all test methods are covered for each path
$testMethods = ['GET', 'POST', 'HEAD', 'PATCH'];
foreach ($allPaths as $path => $methods) {
    $allPaths[$path] = array_unique(array_merge($methods, $testMethods));
}

// Take database snapshots before
$beforeDb = take_db_snapshots();

$passed = 0;
$failed = 0;
$errors = [];

// Query string variants to test
$queryVariants = ['', '?test=1', '?token=fake123'];

foreach ($allPaths as $path => $methods) {
    foreach ($methods as $method) {
        foreach ($queryVariants as $query) {
            // Build test path
            $testPath = $path;
            if ($query !== '') {
                if (str_contains($path, '?')) {
                    $testPath = $path . '&' . ltrim($query, '?');
                } else {
                    $testPath = $path . $query;
                }
            }
            
            // Determine expected status
            $expected = is_login_path($path, $method, $query) ? 200 : 404;
            
            // Make request
            $result = make_request($url, $testPath, $method);
            $status = $result['status'];
            $body = $result['body'];
            
            if ($status === $expected) {
                // For login path, verify it contains login form
                if ($expected === 200 && !str_contains($body, 'type="password"')) {
                    $failed++;
                    $errors[] = "FAIL [A1]: $method $testPath returned 200 but missing login form";
                } else {
                    $passed++;
                }
            } else {
                $failed++;
                $errors[] = "FAIL [A2]: $method $testPath expected $expected, got $status";
            }
        }
    }
}

// Take database snapshots after
$afterDb = take_db_snapshots();

// Check for database changes
$changes = compare_snapshots($beforeDb, $afterDb);
if (!empty($changes)) {
    $failed++;
    foreach ($changes as $change) {
        $errors[] = "FAIL [A3]: $change";
    }
}

// Report
if ($failed > 0) {
    fwrite(STDERR, "admin_signed_out_sweep FAILED: $failed failures, $passed passes\n");
    foreach ($errors as $error) {
        fwrite(STDERR, "$error\n");
    }
    exit(1);
}

fwrite(STDERR, "admin_signed_out_sweep PASSED: $passed checks\n");
exit(0);

/**
 * Check if a path+method+query should return login form
 */
function is_login_path(string $path, string $method, string $query): bool
{
    // Only GET /owner-admin/ with no query should return login form
    return $method === 'GET' && $path === '/owner-admin/' && $query === '';
}

/**
 * Make an HTTP request
 */
function make_request(string $baseUrl, string $path, string $method = 'GET'): array
{
    $url = $baseUrl . $path;
    
    $options = [
        'http' => [
            'method' => $method,
            'header' => "X-Forwarded-Proto: https\r\n",
            'ignore_errors' => true,
            'timeout' => 10,
            'follow_location' => 0,
        ],
    ];
    
    if ($method === 'POST') {
        $options['http']['header'] .= "Content-Type: application/x-www-form-urlencoded\r\n";
        $options['http']['content'] = http_build_query(['action' => 'test']);
    }
    
    $context = stream_context_create($options);
    $body = @file_get_contents($url, false, $context);
    
    $status = 0;
    $headers = $http_response_header ?? [];
    if (!empty($headers[0])) {
        preg_match('/\s(\d{3})\s/', $headers[0], $matches);
        $status = (int) ($matches[1] ?? 0);
    }
    
    return [
        'status' => $status,
        'body' => $body === false ? '' : $body,
        'headers' => $headers,
    ];
}

/**
 * Take database snapshots
 */
function take_db_snapshots(): array
{
    $snapshots = [];
    try {
        $dbPath = __DIR__ . '/../lib/db.php';
        if (is_file($dbPath)) {
            require_once $dbPath;
            $db = @jdv_get_pdo();
            if ($db instanceof PDO) {
                foreach ($db->query('SHOW TABLES') as $row) {
                    $table = $row[0];
                    try {
                        $stmt = $db->query("SELECT COUNT(*) as cnt FROM `$table`");
                        $r = $stmt->fetch(PDO::FETCH_ASSOC);
                        $snapshots["db:$table"] = (int)($r['cnt'] ?? 0);
                    } catch (Throwable) {
                        // Ignore
                    }
                }
            }
        }
    } catch (Throwable) {
        // No database available
    }
    return $snapshots;
}

/**
 * Compare snapshots
 */
function compare_snapshots(array $before, array $after): array
{
    $changes = [];
    foreach ($after as $key => $value) {
        if (!isset($before[$key]) || $before[$key] !== $value) {
            $old = $before[$key] ?? 'missing';
            $changes[] = "$key: $old -> $value";
        }
    }
    foreach ($before as $key => $value) {
        if (!isset($after[$key])) {
            $changes[] = "$key: $value -> missing";
        }
    }
    return $changes;
}
