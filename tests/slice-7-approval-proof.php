<?php
/**
 * Slice 7L — Independent check suites: approval proof (Issue #81)
 *
 * Approval proof: withheld items never return across builds.
 *
 * This suite verifies that when items are withheld via the approval gate,
 * they never appear in query results.
 *
 * Usage: php tests/slice-7-approval-proof.php
 *
 * Exits 0 on success, non-zero on failure.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/query/police-murders.php';
require_once __DIR__ . '/police_query_count.php';

$root = dirname(__DIR__);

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
    
    return ['match_count' => $first['match_count'], 'records' => $allRecords];
}

// Main execution
try {
    echo "=== Slice 7L Approval Proof ===\n\n";

    $tmp = sys_get_temp_dir() . '/jdv-approval-proof-' . bin2hex(random_bytes(8));
    mkdir($tmp, 0700);
    $live = "$tmp/live";
    $pending = "$tmp/pending";
    mkdir($live, 0700);
    mkdir("$pending/img", 0700, true);

    require_once __DIR__ . '/../scripts/build_police_data.php';
    require_once __DIR__ . '/../scripts/approve_police_week.php';

    $noop = function() {};

    // ========================================================================
    // APPROVAL PROOF: Setup - approve initial fixtures
    // ========================================================================

    // Use the same fixtures as the other proofs
    $fixtureFiles = [
        __DIR__ . '/planted/police/query-week/query-week-2026-07-27.json',
        __DIR__ . '/planted/police/query-week/query-week-2026-07-20.json',
        __DIR__ . '/planted/police/query-week/query-week-2026-08-10.json',
        __DIR__ . '/planted/police/query-week/query-week-2026-08-17.json',
    ];

    // Approve initial fixtures
    $pullId = 'pull-' . bin2hex(random_bytes(8));
    $pullDir = "$pending/pulls/$pullId";
    mkdir($pullDir, 0700, true);

    $weekFiles = [];
    $files = [];
    $count = 0;
    $allRecordsForWithhold = [];
    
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
            // Collect records for potential withholding
            foreach ($week->records as $index => $record) {
                $key = police_record_key($record);
                $allRecordsForWithhold[] = [
                    'week_start' => $weekStart,
                    'index' => $index,
                    'record' => $record,
                    'key' => $key,
                ];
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

    // Query to get the initial count
    $initialResult = query_all_records($live, ['exhibit' => 'police-murders']);
    $initialCount = $initialResult['match_count'];
    $initialRecords = $initialResult['records'];
    
    record_result("Approval proof: initial build approved", $initialCount > 0,
        "Initial build has $initialCount records");

    // ========================================================================
    // APPROVAL PROOF: Withhold some records
    // ========================================================================

    // Select a few records to withhold
    $withholdKeys = [];
    $withholdNames = [];
    
    // Find some records from the fixtures to withhold
    $withholdCandidates = [];
    foreach ($allRecordsForWithhold as $r) {
        $withholdCandidates[] = (object)[
            'kind' => 'record',
            'key' => $r['key'],
            'label' => $r['record']->name ?? 'Unknown',
        ];
        if (count($withholdCandidates) >= 3) break;
    }
    
    if (count($withholdCandidates) < 3) {
        throw new RuntimeException('Not enough records to withhold');
    }
    
    // Withhold the first 3 records
    $withholds = array_slice($withholdCandidates, 0, 3);
    foreach ($withholds as $w) {
        $withholdKeys[] = $w->key;
        $withholdNames[] = $w->label;
    }
    
    // Apply withholds
    $withholdResult = police_withhold_apply($live, $pending, $withholds, [], false, $noop);
    
    record_result("Approval proof: withholds applied", $withholdResult === 'Withholds applied; database updated',
        "Withhold message: $withholdResult");

    // Query after withholding
    $afterWithholdResult = query_all_records($live, ['exhibit' => 'police-murders']);
    $afterWithholdCount = $afterWithholdResult['match_count'];
    $afterWithholdRecords = $afterWithholdResult['records'];
    
    // Check that withheld records are not in the results
    $withheldFound = [];
    foreach ($afterWithholdRecords as $record) {
        $key = police_record_key((object)[
            'name' => $record['name'],
            'date' => $record['date'],
            'city' => $record['city'],
            'state' => $record['state'],
            'article_url' => $record['article_url'] ?? '',
        ]);
        if (in_array($key, $withholdKeys)) {
            $withheldFound[] = $record['name'];
        }
    }
    
    $passed = $afterWithholdCount === $initialCount - count($withholdKeys)
        && count($withheldFound) === 0;
    
    record_result("Approval proof: withheld records not in query results", $passed,
        $passed ? "$afterWithholdCount records (expected " . ($initialCount - count($withholdKeys)) . "), no withheld records found"
            : "Count: $afterWithholdCount (expected " . ($initialCount - count($withholdKeys)) . "), withheld found: " . implode(', ', $withheldFound));

    // ========================================================================
    // APPROVAL PROOF: Withhold list persists
    // ========================================================================

    // Read the withhold list and verify it has the withheld entries
    $withholdList = police_withholds_read($pending);
    $withholdEntries = police_withholds_entries($withholdList);
    
    $withholdKeysInList = [];
    foreach ($withholdEntries as $entry) {
        $withholdKeysInList[] = $entry->key;
    }
    
    $passed = count($withholdEntries) >= count($withholdKeys);
    foreach ($withholdKeys as $key) {
        if (!in_array($key, $withholdKeysInList)) {
            $passed = false;
            break;
        }
    }
    
    record_result("Approval proof: withhold list persists", $passed,
        $passed ? "Withhold list has " . count($withholdEntries) . " entries including all withheld keys"
            : "Withhold list missing some keys");

    // ========================================================================
    // APPROVAL PROOF: Verify withheld records stay withheld
    // Query again to make sure they're still not there
    // ========================================================================

    $verifyResult = query_all_records($live, ['exhibit' => 'police-murders']);
    $verifyRecords = $verifyResult['records'];
    
    $withheldFoundVerify = [];
    foreach ($verifyRecords as $record) {
        $key = police_record_key((object)[
            'name' => $record['name'],
            'date' => $record['date'],
            'city' => $record['city'],
            'state' => $record['state'],
            'article_url' => $record['article_url'] ?? '',
        ]);
        if (in_array($key, $withholdKeys)) {
            $withheldFoundVerify[] = $record['name'];
        }
    }
    
    $passed = $verifyResult['match_count'] === $afterWithholdCount
        && count($withheldFoundVerify) === 0;
    
    record_result("Approval proof: withheld records remain absent", $passed,
        $passed ? "Verify query returns $verifyResult[match_count] records, no withheld records found"
            : "Verify found withheld records: " . implode(', ', $withheldFoundVerify));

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
        echo "\nApproval proof FAILED\n";
        exit(1);
    }

    echo "\nApproval proof PASSED\n";
    exit(0);

} catch (Throwable $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
}
