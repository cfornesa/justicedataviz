<?php
/**
 * Slice 7L — Independent check suites: filter proof (Issue #81)
 *
 * Independent filter proof: each field, and a combined set.
 *
 * This suite uses the independent counter (police_query_count.php) which reads
 * fixture JSON directly with its own rules, and compares filter results against
 * the room-source endpoint (/api/query.php).
 *
 * The fixtures include ties, missing ages, missing and withheld names, non-numeric ages,
 * and all gender variants.
 *
 * Usage: php tests/slice-7-filter-proof.php
 *
 * Exits 0 on success, non-zero on failure.
 */
declare(strict_types=1);

require_once __DIR__ . '/police_query_count.php';
require_once dirname(__DIR__) . '/lib/query/police-murders.php';

$root = dirname(__DIR__);

// Fixture files to use - same as police_query_test.php
$fixtureFiles = [
    __DIR__ . '/planted/police/query-week/query-week-2026-07-27.json',
    __DIR__ . '/planted/police/query-week/query-week-2026-07-20.json',
    __DIR__ . '/planted/police/query-week/query-week-2026-08-10.json',
    __DIR__ . '/planted/police/query-week/query-week-2026-08-17.json',
];

// Track results
$passCount = 0;
$failCount = 0;

function record_result(string $name, bool $passed, string $message = ''): void
{
    global $passCount, $failCount;

    if ($passed) {
        $passCount++;
        echo "PASS: $name\n";
    } else {
        $failCount++;
        echo "FAIL: $name\n";
        if ($message) {
            echo "  $message\n";
        }
    }
}

/**
 * Query the endpoint using jdv_query_police and return all records concatenated from all batches
 */
function query_all_records(string $dataDir, array $params): array
{
    $first = jdv_query_police($params, $dataDir);
    
    if (isset($first['error'])) {
        return ['error' => $first['error'], 'records' => [], 'match_count' => 0];
    }
    
    $allRecords = $first['records'];
    $totalBatches = $first['batch']['total'] ?? 1;
    
    for ($b = 2; $b <= $totalBatches; $b++) {
        $batchParams = $params;
        $batchParams['batch'] = $b;
        $result = jdv_query_police($batchParams, $dataDir);
        $allRecords = array_merge($allRecords, $result['records']);
    }
    
    return ['match_count' => $first['match_count'], 'records' => $allRecords, 'period_count' => $first['period_count'] ?? 0];
}

// Build a temp live directory with fixtures approved through the pull gate
$tmp = sys_get_temp_dir() . '/jdv-filter-proof-' . bin2hex(random_bytes(8));
mkdir($tmp, 0700);
$live = "$tmp/live";
$pending = "$tmp/pending";
mkdir($live, 0700);
mkdir("$pending/img", 0700, true);

require_once __DIR__ . '/../scripts/build_police_data.php';
require_once __DIR__ . '/../scripts/approve_police_week.php';

$noop = function() {};

// Copy fixtures to pending and add content_sha256 and photos
$pullId = 'pull-' . bin2hex(random_bytes(8));
$pullDir = "$pending/pulls/$pullId";
mkdir($pullDir, 0700, true);

$weekFiles = [];
$files = [];
$count = 0;

foreach ($fixtureFiles as $file) {
    $content = file_get_contents($file);
    $week = json_decode($content, false, 512, JSON_THROW_ON_ERROR);
    
    // Add content_sha256
    $week->content_sha256 = jdv_police_hash($week->coverage, $week->records);
    
    $weekStart = $week->coverage->start;
    $fileName = 'police-week-' . $weekStart . '.json';
    $newContent = json_encode($week, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    file_put_contents("$pullDir/$fileName", $newContent);
    $files[$fileName] = hash_file('sha256', "$pullDir/$fileName");
    $count += count($week->records);
    
    // Copy any referenced photos from the repo to pending/img
    foreach ($week->records as $record) {
        if (property_exists($record, 'image_cached') && is_string($record->image_cached)) {
            if (preg_match('~^/data/img/police/([a-f0-9]{40}\.(?:jpg|png|webp))$~D', $record->image_cached, $m)) {
                $photoName = $m[1];
                $sourcePath = "$root/public/data/img/police/$photoName";
                if (is_file($sourcePath)) {
                    copy($sourcePath, "$pending/img/$photoName");
                }
            }
        }
    }
    
    $weekFiles[] = [
        'week_start' => $weekStart,
        'week_end' => $week->coverage->end,
        'file' => $fileName,
        'count' => count($week->records),
        'sha256' => $files[$fileName],
        'pull_sha256' => $week->content_sha256,
    ];
}

// Sort week files by week_start descending for the index
usort($weekFiles, function($a, $b) {
    return strcmp($b['week_start'], $a['week_start']);
});

$indexRecords = [];
foreach ($weekFiles as $wf) {
    $indexRecords[] = (object)[
        'week_start' => $wf['week_start'],
        'week_end' => $wf['week_end'],
        'month' => substr($wf['week_start'], 0, 7),
        'file' => $wf['file'],
        'count' => $wf['count'],
        'sha256' => $wf['sha256'],
        'pull_sha256' => $wf['pull_sha256'],
    ];
}

$index = (object)[
    'schema' => 'jdv-pull-index/1',
    'exhibit' => 'police-murders',
    'pull_id' => $pullId,
    'records' => $indexRecords,
    'totals' => (object)['records' => $count, 'weeks' => count($weekFiles)],
];
file_put_contents("$pullDir/index.json", json_encode($index));
$files['index.json'] = hash_file('sha256', "$pullDir/index.json");

$manifest = (object)[
    'schema' => 'jdv-pull-manifest/1',
    'exhibit' => 'police-murders',
    'pull_id' => $pullId,
    'counts' => (object)['records' => $count, 'weeks' => count($weekFiles), 'undated' => 0],
    'coverage' => (object)['start' => $weekFiles[count($weekFiles)-1]['week_start'], 'end' => $weekFiles[0]['week_end']],
    'diff' => (object)[],
    'photos' => (object)['count' => 0, 'fetched' => 0, 'failed' => 0],
    'files' => (object)$files,
];
file_put_contents("$pullDir/manifest.json", json_encode($manifest));

// Approve the pull
police_approve_pull($pullId, $live, $pending, false, $noop);

// Main execution
try {
    echo "=== Slice 7L Filter Proof ===\n\n";

    // ========================================================================
    // FILTER PROOF: each field
    // ========================================================================

    // Race filter
    $raceFilters = ['Black', 'White', 'Hispanic', 'Asian'];
    foreach ($raceFilters as $race) {
        $counterResult = police_query_count($fixtureFiles, ['race' => [$race]]);
        $endpointResult = query_all_records($live, ['exhibit' => 'police-murders', 'race' => [$race]]);
        
        $passed = $endpointResult['match_count'] === $counterResult['match_count']
            && $endpointResult['records'] === array_column($counterResult['records'], 'row');
        
        record_result("Filter proof: race=$race", $passed,
            $passed ? "{$counterResult['match_count']} records match"
                : "count: endpoint={$endpointResult['match_count']}, counter={$counterResult['match_count']}");
    }

    // Gender filter
    $genderFilters = ['Male', 'Female'];
    foreach ($genderFilters as $gender) {
        $counterResult = police_query_count($fixtureFiles, ['gender' => [$gender]]);
        $endpointResult = query_all_records($live, ['exhibit' => 'police-murders', 'gender' => [$gender]]);
        
        $passed = $endpointResult['match_count'] === $counterResult['match_count']
            && $endpointResult['records'] === array_column($counterResult['records'], 'row');
        
        record_result("Filter proof: gender=$gender", $passed,
            $passed ? "{$counterResult['match_count']} records match"
                : "count: endpoint={$endpointResult['match_count']}, counter={$counterResult['match_count']}");
    }

    // State filter
    $stateFilters = ['CA', 'TX', 'NY', 'FL'];
    foreach ($stateFilters as $state) {
        $counterResult = police_query_count($fixtureFiles, ['state' => [$state]]);
        $endpointResult = query_all_records($live, ['exhibit' => 'police-murders', 'state' => [$state]]);
        
        $passed = $endpointResult['match_count'] === $counterResult['match_count']
            && $endpointResult['records'] === array_column($counterResult['records'], 'row');
        
        record_result("Filter proof: state=$state", $passed,
            $passed ? "{$counterResult['match_count']} records match"
                : "count: endpoint={$endpointResult['match_count']}, counter={$counterResult['match_count']}");
    }

    // Age range filter
    $ageRanges = [
        ['min' => 20, 'max' => 30, 'name' => '20-30'],
        ['min' => 30, 'max' => 40, 'name' => '30-40'],
        ['min' => 40, 'max' => 50, 'name' => '40-50'],
    ];
    foreach ($ageRanges as $range) {
        $counterResult = police_query_count($fixtureFiles, ['age_min' => $range['min'], 'age_max' => $range['max']]);
        $endpointResult = query_all_records($live, ['exhibit' => 'police-murders', 'age_min' => $range['min'], 'age_max' => $range['max']]);
        
        $passed = $endpointResult['match_count'] === $counterResult['match_count']
            && $endpointResult['records'] === array_column($counterResult['records'], 'row');
        
        record_result("Filter proof: age range {$range['name']}", $passed,
            $passed ? "{$counterResult['match_count']} records match"
                : "count: endpoint={$endpointResult['match_count']}, counter={$counterResult['match_count']}");
    }

    // Date range filter
    $dateRanges = [
        ['from' => '2026-07-20', 'to' => '2026-07-26', 'name' => '2026-07-20 to 2026-07-26'],
        ['from' => '2026-08-10', 'to' => '2026-08-16', 'name' => '2026-08-10 to 2026-08-16'],
    ];
    foreach ($dateRanges as $range) {
        $counterResult = police_query_count($fixtureFiles, ['from' => $range['from'], 'to' => $range['to']]);
        $endpointResult = query_all_records($live, ['exhibit' => 'police-murders', 'from' => $range['from'], 'to' => $range['to']]);
        
        $passed = $endpointResult['match_count'] === $counterResult['match_count']
            && $endpointResult['period_count'] === $counterResult['period_count']
            && $endpointResult['records'] === array_column($counterResult['records'], 'row');
        
        record_result("Filter proof: date range {$range['name']}", $passed,
            $passed ? "{$counterResult['match_count']} records match"
                : "count: endpoint={$endpointResult['match_count']}, counter={$counterResult['match_count']}");
    }

    // ========================================================================
    // FILTER PROOF: multiple values in same filter (OR logic)
    // ========================================================================

    // Multiple races
    $counterResult = police_query_count($fixtureFiles, ['race' => ['Black', 'White']]);
    $endpointResult = query_all_records($live, ['exhibit' => 'police-murders', 'race' => ['Black', 'White']]);
    
    $passed = $endpointResult['match_count'] === $counterResult['match_count']
        && $endpointResult['records'] === array_column($counterResult['records'], 'row');
    
    record_result("Filter proof: race OR (Black, White)", $passed,
        $passed ? "{$counterResult['match_count']} records match"
            : "count: endpoint={$endpointResult['match_count']}, counter={$counterResult['match_count']}");

    // Multiple states
    $counterResult = police_query_count($fixtureFiles, ['state' => ['CA', 'TX']]);
    $endpointResult = query_all_records($live, ['exhibit' => 'police-murders', 'state' => ['CA', 'TX']]);
    
    $passed = $endpointResult['match_count'] === $counterResult['match_count']
        && $endpointResult['records'] === array_column($counterResult['records'], 'row');
    
    record_result("Filter proof: state OR (CA, TX)", $passed,
        $passed ? "{$counterResult['match_count']} records match"
            : "count: endpoint={$endpointResult['match_count']}, counter={$counterResult['match_count']}");

    // ========================================================================
    // FILTER PROOF: combined filters (AND logic)
    // ========================================================================

    // Race AND gender
    $counterResult = police_query_count($fixtureFiles, ['race' => ['Black'], 'gender' => ['Male']]);
    $endpointResult = query_all_records($live, ['exhibit' => 'police-murders', 'race' => ['Black'], 'gender' => ['Male']]);
    
    $passed = $endpointResult['match_count'] === $counterResult['match_count']
        && $endpointResult['records'] === array_column($counterResult['records'], 'row');
    
    record_result("Filter proof: race=Black AND gender=Male", $passed,
        $passed ? "{$counterResult['match_count']} records match"
            : "count: endpoint={$endpointResult['match_count']}, counter={$counterResult['match_count']}");

    // Race AND state
    $counterResult = police_query_count($fixtureFiles, ['race' => ['Black'], 'state' => ['TX']]);
    $endpointResult = query_all_records($live, ['exhibit' => 'police-murders', 'race' => ['Black'], 'state' => ['TX']]);
    
    $passed = $endpointResult['match_count'] === $counterResult['match_count']
        && $endpointResult['records'] === array_column($counterResult['records'], 'row');
    
    record_result("Filter proof: race=Black AND state=TX", $passed,
        $passed ? "{$counterResult['match_count']} records match"
            : "count: endpoint={$endpointResult['match_count']}, counter={$counterResult['match_count']}");

    // Race AND age range
    $counterResult = police_query_count($fixtureFiles, ['race' => ['Black'], 'age_min' => 30, 'age_max' => 40]);
    $endpointResult = query_all_records($live, ['exhibit' => 'police-murders', 'race' => ['Black'], 'age_min' => 30, 'age_max' => 40]);
    
    $passed = $endpointResult['match_count'] === $counterResult['match_count']
        && $endpointResult['records'] === array_column($counterResult['records'], 'row');
    
    record_result("Filter proof: race=Black AND age 30-40", $passed,
        $passed ? "{$counterResult['match_count']} records match"
            : "count: endpoint={$endpointResult['match_count']}, counter={$counterResult['match_count']}");

    // Complex combined: race AND gender AND state AND age range
    $counterResult = police_query_count($fixtureFiles, ['race' => ['Black'], 'gender' => ['Male'], 'state' => ['TX'], 'age_min' => 30, 'age_max' => 40]);
    $endpointResult = query_all_records($live, ['exhibit' => 'police-murders', 'race' => ['Black'], 'gender' => ['Male'], 'state' => ['TX'], 'age_min' => 30, 'age_max' => 40]);
    
    $passed = $endpointResult['match_count'] === $counterResult['match_count']
        && $endpointResult['records'] === array_column($counterResult['records'], 'row');
    
    record_result("Filter proof: race=Black AND gender=Male AND state=TX AND age 30-40", $passed,
        $passed ? "{$counterResult['match_count']} records match"
            : "count: endpoint={$endpointResult['match_count']}, counter={$counterResult['match_count']}");

    // ========================================================================
    // FILTER PROOF: edge cases
    // ========================================================================

    // Age range with non-numeric ages (Unknown, 40s) - they should NOT match
    $counterResult = police_query_count($fixtureFiles, ['age_min' => 10, 'age_max' => 99]);
    $endpointResult = query_all_records($live, ['exhibit' => 'police-murders', 'age_min' => 10, 'age_max' => 99]);
    
    $passed = $endpointResult['match_count'] === $counterResult['match_count']
        && $endpointResult['records'] === array_column($counterResult['records'], 'row');
    
    record_result("Filter proof: age range excludes Unknown and 40s", $passed,
        $passed ? "{$counterResult['match_count']} records match, non-numeric excluded"
            : "count: endpoint={$endpointResult['match_count']}, counter={$counterResult['match_count']}");

    // Filter on a field with withheld/missing values
    $counterResult = police_query_count($fixtureFiles, ['race' => ['Unknown race']]);
    $endpointResult = query_all_records($live, ['exhibit' => 'police-murders', 'race' => ['Unknown race']]);
    
    $passed = $endpointResult['match_count'] === $counterResult['match_count']
        && $endpointResult['records'] === array_column($counterResult['records'], 'row');
    
    record_result("Filter proof: race='Unknown race'", $passed,
        $passed ? "{$counterResult['match_count']} records match"
            : "count: endpoint={$endpointResult['match_count']}, counter={$counterResult['match_count']}");

    // Cleanup - best effort, ignore errors
    function cleanup_dir($dir) {
        if (!is_dir($dir)) return;
        $items = array_diff(scandir($dir), ['.', '..']);
        foreach ($items as $item) {
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                cleanup_dir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
    cleanup_dir($tmp);

    // Summary
    echo "\n=== Summary ===\n";
    echo "Passed: $passCount\n";
    echo "Failed: $failCount\n";

    if ($failCount > 0) {
        echo "\nFilter proof FAILED\n";
        exit(1);
    }

    echo "\nFilter proof PASSED\n";
    exit(0);

} catch (Throwable $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
}
