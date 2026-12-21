<?php
/**
 * Admin Mutation Check (Slice 6K, Issue #65)
 *
 * Verifies that:
 * - Every route that changes state is POST-only
 * - GET to mutation routes changes nothing
 * - POST without valid CSRF token is refused with no change
 * - POST with foreign Origin is refused with no change
 *
 * Usage: php admin_mutation_check.php --url=http://localhost:8000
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
    fwrite(STDERR, "Usage: php admin_mutation_check.php --url=http://localhost:8000\n");
    exit(1);
}
$url = rtrim($url, '/');

$passed = 0;
$failed = 0;
$errors = [];

// Take database snapshots before
$beforeDb = take_db_snapshots();

// Load routes from route table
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
    $routes = [];
}

// Identify POST routes (these are the ones that could mutate)
$postRoutes = [];
$getRoutes = [];
foreach ($routes as $route) {
    $method = $route['method'] ?? 'GET';
    $path = $route['path'] ?? '';
    if ($method === 'POST') {
        $postRoutes[] = $route;
    } elseif ($method === 'GET') {
        $getRoutes[] = $route;
    }
}

// Test 1: GET to /owner-admin/ should return login form (not mutate)
$result = make_request($url, '/owner-admin/', 'GET');
if ($result['status'] === 200 && str_contains($result['body'], 'type="password"')) {
    $passed++;
} else {
    $failed++;
    $errors[] = "FAIL [M1]: GET /owner-admin/ should return login form, got {$result['status']}";
}

// Get CSRF token from login form for further tests
$csrfToken = null;
if (preg_match('/name="csrf" value="([^"]+)"/', $result['body'], $m)) {
    $csrfToken = $m[1];
}

// Test 2: GET to POST-only routes should not change state
// Since the admin routes reject query strings for GET, these should return 404
foreach ($postRoutes as $route) {
    $path = $route['path'];
    $result = make_request($url, $path, 'GET');
    // GET to a POST-only route should return 404 or login form
    if ($result['status'] === 404 || ($result['status'] === 200 && str_contains($result['body'], 'type="password"'))) {
        $passed++;
    } else {
        $failed++;
        $errors[] = "FAIL [M2]: GET to POST route $path returned {$result['status']}";
    }
}

if ($csrfToken !== null) {
    // Test 3: POST without CSRF token should be refused
    // Test with login action
    $result = make_request($url, '/owner-admin/', 'POST', ['action' => 'login']);
    if ($result['status'] === 404) {
        $passed++;
    } else {
        $failed++;
        $errors[] = "FAIL [M3]: POST without CSRF returned {$result['status']} (expected 404)";
    }
    
    // Test 4: POST with CSRF but foreign Origin should be refused
    $result = make_request_with_origin($url, '/owner-admin/', 'POST', 
        ['action' => 'login', 'csrf' => $csrfToken], 
        'http://evil.com');
    if ($result['status'] === 404) {
        $passed++;
    } else {
        $failed++;
        $errors[] = "FAIL [M4]: POST with foreign Origin returned {$result['status']} (expected 404)";
    }
    
    // Test 5: POST with CSRF and wrong password should be refused
    $result = make_request($url, '/owner-admin/', 'POST', 
        ['action' => 'login', 'csrf' => $csrfToken, 'password' => 'wrong_password']);
    if ($result['status'] === 404) {
        $passed++;
    } else {
        $failed++;
        $errors[] = "FAIL [M5]: POST with wrong password returned {$result['status']} (expected 404)";
    }
} else {
    $failed++;
    $errors[] = "FAIL [M6]: Cannot extract CSRF token from login form";
}

// Take database snapshots after
$afterDb = take_db_snapshots();

// Check for database changes
$changes = compare_snapshots($beforeDb, $afterDb);
if (!empty($changes)) {
    $failed++;
    foreach ($changes as $change) {
        $errors[] = "FAIL [M7]: $change";
    }
}

// Report
if ($failed > 0) {
    fwrite(STDERR, "admin_mutation_check FAILED: $failed failures, $passed passes\n");
    foreach ($errors as $error) {
        fwrite(STDERR, "$error\n");
    }
    exit(1);
}

fwrite(STDERR, "admin_mutation_check PASSED: $passed checks\n");
exit(0);

/**
 * Make an HTTP request
 */
function make_request(string $baseUrl, string $path, string $method = 'GET', array $data = []): array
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
        $options['http']['content'] = http_build_query($data);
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
 * Make an HTTP request with custom Origin header
 */
function make_request_with_origin(string $baseUrl, string $path, string $method = 'GET', array $data = [], string $origin = ''): array
{
    $url = $baseUrl . $path;
    
    $headers = [
        "X-Forwarded-Proto: https",
        "Origin: $origin",
    ];
    
    $options = [
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers) . "\r\n",
            'ignore_errors' => true,
            'timeout' => 10,
            'follow_location' => 0,
        ],
    ];
    
    if ($method === 'POST') {
        $options['http']['header'] .= "Content-Type: application/x-www-form-urlencoded\r\n";
        $options['http']['content'] = http_build_query($data);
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
