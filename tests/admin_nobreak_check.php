<?php
/**
 * Admin No-Break Check (Slice 6K, Issue #65)
 *
 * Requests exhibit routes and compares status/body SHA-256 against
 * a baseline taken from main at pin 412856299882dd728003b89f9428d0eb727433bd.
 *
 * Routes checked:
 * - Six exhibit routes
 * - Home (/)
 * - /sources
 * - Plain View (/police-murders?view=plain)
 * - Embed (/police-murders/embed)
 * - Query endpoint (/api/query.php?exhibit=police-murders)
 *
 * Prints cron expectations for manual comparison on the host.
 *
 * Usage: php admin_nobreak_check.php --url=http://localhost:8000 [--update-baseline]
 *
 * Exit codes:
 * - 0: All checks passed
 * - 1: At least one check failed, or baseline creation failed on 5xx response
 */
declare(strict_types=1);

// Parse arguments
$url = null;
$updateBaseline = false;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--url=')) {
        $url = substr($arg, 6);
    } elseif ($arg === '--update-baseline') {
        $updateBaseline = true;
    }
}
if ($url === null) {
    fwrite(STDERR, "Usage: php admin_nobreak_check.php --url=http://localhost:8000 [--update-baseline]\n");
    exit(1);
}
$url = rtrim($url, '/');

$baselineFile = __DIR__ . '/admin_nobreak_baseline.json';

// Define routes to check - known exhibits from the codebase
$routes = [
    ['path' => '/', 'name' => 'home'],
    ['path' => '/sources', 'name' => 'sources'],
    ['path' => '/police-murders', 'name' => 'police-murders'],
    ['path' => '/government-killings', 'name' => 'government-killings'],
    ['path' => '/media-mentions', 'name' => 'media-mentions'],
    ['path' => '/gaza-daily-counts', 'name' => 'gaza-daily-counts'],
    ['path' => '/gaza-named-list', 'name' => 'gaza-named-list'],
    ['path' => '/ice', 'name' => 'ice'],
    ['path' => '/incarceration-landscape', 'name' => 'incarceration-landscape'],
    ['path' => '/police-murders?view=plain', 'name' => 'police-murders-plain'],
    ['path' => '/police-murders/embed', 'name' => 'police-murders-embed'],
    ['path' => '/api/query.php?exhibit=police-murders', 'name' => 'query-police-murders'],
];

// Load or create baseline
$baseline = [];
if (is_file($baselineFile) && !$updateBaseline) {
    $baseline = json_decode(file_get_contents($baselineFile), true);
    if (!is_array($baseline)) {
        $baseline = [];
    }
}

$passed = 0;
$failed = 0;
$errors = [];
$newBaseline = [];
$has5xx = false;

foreach ($routes as $route) {
    $path = $route['path'];
    $name = $route['name'];
    
    $result = make_request($url, $path, 'GET');
    $status = $result['status'];
    $body = $result['body'];
    $hash = hash('sha256', $body);
    
    if ($updateBaseline) {
        // Baseline creation: refuse any 5xx response
        if ($status >= 500 && $status < 600) {
            $has5xx = true;
            fwrite(STDERR, "FAIL [N0]: 5xx response for {$name} ($path): status=$status\n");
        }
        $newBaseline[$name] = [
            'path' => $path,
            'status' => $status,
            'hash' => $hash,
        ];
        $passed++;
    } else {
        if (isset($baseline[$name])) {
            $expected = $baseline[$name];
            if ($status === $expected['status'] && $hash === $expected['hash']) {
                $passed++;
            } else {
                $failed++;
                $errors[] = "FAIL [N1]: {$name} ($path): status=$status (expected {$expected['status']}), hash=$hash (expected {$expected['hash']})";
            }
        } else {
            $failed++;
            $errors[] = "FAIL [N2]: {$name} not in baseline";
        }
    }
}

// If baseline creation encountered any 5xx, refuse to write and exit 1
if ($updateBaseline && $has5xx) {
    // Don't write baseline file
    fwrite(STDERR, "\nadmin_nobreak_check FAILED: baseline creation refused due to 5xx response(s)\n");
    exit(1);
}

// Save new baseline if requested and no 5xx
if ($updateBaseline) {
    file_put_contents($baselineFile, json_encode($newBaseline, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    fwrite(STDERR, "Updated baseline with " . count($newBaseline) . " entries\n");
}

// Print cron expectations
fwrite(STDERR, "\nCron expectations for manual comparison on host:\n");
fwrite(STDERR, "  Police refresh: every 15 minutes (*/15 * * * *)\n");
fwrite(STDERR, "  Government killings: daily at 03:00 UTC (0 3 * * *)\n");
fwrite(STDERR, "  Media mentions: daily at 04:00 UTC (0 4 * * *)\n");
fwrite(STDERR, "  Gaza daily counts: every 6 hours (0 */6 * * *)\n");
fwrite(STDERR, "  ICE: daily at 05:00 UTC (0 5 * * *)\n");
fwrite(STDERR, "  Gaza infrastructure: weekly on Monday at 06:00 UTC (0 6 * * 1)\n");
fwrite(STDERR, "  Gaza named list: weekly on Tuesday at 06:00 UTC (0 6 * * 2)\n");
fwrite(STDERR, "  Incarceration landscape: weekly on Wednesday at 06:00 UTC (0 6 * * 3)\n");

// Report
if ($failed > 0) {
    fwrite(STDERR, "\nadmin_nobreak_check FAILED: $failed failures, $passed passes\n");
    foreach ($errors as $error) {
        fwrite(STDERR, "$error\n");
    }
    exit(1);
}

fwrite(STDERR, "\nadmin_nobreak_check PASSED: $passed checks\n");
exit(0);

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
            'timeout' => 30,
            'follow_location' => 0,
        ],
    ];
    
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
