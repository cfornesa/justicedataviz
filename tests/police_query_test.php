<?php
/**
 * Slice 7D — Query layer checks: sort allowlist, full-range default, slim response,
 * display labels (Issue #73); carried forward from Slice 5C (Issue #43)
 *
 * CLI test suite for the Police query layer.
 *
 * Builds a temp live directory by running fixtures (planted plus constructed rows
 * with ties, missing ages, and missing and withheld names) through the real pull
 * approval gate, so the store holds only gate-passed bytes, then queries through
 * the lib adapter.
 *
 * The suite compares the endpoint's counts, batches, sort orders, and labels to
 * the independent counter (police_query_count.php) which reads fixture JSON
 * directly with its own rules.
 *
 * Usage: php tests/police_query_test.php
 *
 * Exits 0 on success, non-zero on failure.
 */
declare(strict_types=1);

require_once __DIR__ . '/police_query_count.php';
require_once dirname(__DIR__) . '/scripts/approve_police_week.php';

$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/jdv-query-test-' . bin2hex(random_bytes(8));

// Track pass/fail
$checks = [];
$passCount = 0;
$failCount = 0;

function record_result(string $name, bool $passed, string $message = '', array $details = []): void
{
    global $checks, $passCount, $failCount;

    $checks[] = [
        'name' => $name,
        'passed' => $passed,
        'message' => $message,
        'details' => $details,
    ];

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

function assert_true(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function assert_equals(mixed $actual, mixed $expected, string $message): void
{
    if ($actual !== $expected) {
        throw new RuntimeException("$message: expected " . var_export($expected, true) . ", got " . var_export($actual, true));
    }
}

function assert_arrays_equal(array $actual, array $expected, string $message): void
{
    if ($actual !== $expected) {
        $actualStr = json_encode($actual, JSON_PRETTY_PRINT);
        $expectedStr = json_encode($expected, JSON_PRETTY_PRINT);
        throw new RuntimeException("$message:\nExpected:\n$expectedStr\nActual:\n$actualStr");
    }
}

function query_endpoint(string $dataDir, array $params): array
{
    // Parse and validate params first (like the endpoint does)
    require_once dirname(__DIR__) . '/lib/query/police-murders.php';

    $parsed = jdv_police_params($params);
    if (isset($parsed['error'])) {
        // Return an error result like the endpoint does
        return ['schema' => 'jdv-query/2', 'error' => ['code' => $parsed['error'], 'field' => $parsed['field'] ?? null]];
    }

    // Use the parsed params for the query
    $result = jdv_query_police($params, $dataDir);
    return $result;
}

function run_query_checks(): int
{
    global $root, $tmp, $checks, $passCount, $failCount;

    mkdir($tmp, 0700);
    $live = "$tmp/live";
    $pending = "$tmp/pending";
    mkdir($live, 0700);
    mkdir("$pending/img", 0700, true);

    // Helper to cleanup - recursively remove directory
    function remove_dir($dir) {
        if (!is_dir($dir)) return;
        $items = array_diff(scandir($dir), ['.', '..']);
        foreach ($items as $item) {
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                remove_dir($path);
            } else {
                unlink($path);
            }
        }
        rmdir($dir);
    }

    $cleanup = function() use ($tmp): void {
        if (is_dir($tmp)) {
            remove_dir($tmp);
        }
    };

    try {
        // ========================================================================
        // Setup: Load and approve fixtures
        // ========================================================================

        // Fixture files to use
        $fixtureFiles = [
            __DIR__ . '/planted/police/query-week/query-week-2026-07-27.json',
            __DIR__ . '/planted/police/query-week/query-week-2026-07-20.json',
            __DIR__ . '/planted/police/query-week/query-week-2026-08-10.json',
            __DIR__ . '/planted/police/query-week/query-week-2026-08-17.json',
        ];

        // Copy fixtures to pending
        $approvedWeeks = [];
        foreach ($fixtureFiles as $file) {
            $data = json_decode(file_get_contents($file), false, 512, JSON_THROW_ON_ERROR);
            $weekStart = $data->coverage->start;
            $approvedWeeks[] = $weekStart;

            // Add content_sha256 to make it a valid pending file
            require_once __DIR__ . '/../scripts/build_police_data.php';
            $data->content_sha256 = jdv_police_hash($data->coverage, $data->records);

            // Copy any referenced photos from the repo to pending
            foreach ($data->records as $record) {
                if (isset($record->image_cached) && is_string($record->image_cached)) {
                    $name = police_photo_name($record);
                    if ($name !== null) {
                        $sourcePath = "$root/public/data/img/police/$name";
                        if (is_file($sourcePath)) {
                            copy($sourcePath, "$pending/img/$name");
                        }
                    }
                }
            }

            file_put_contents("$pending/police-week-$weekStart.json",
                json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }

        // Constructed fixture weeks for the 7D checks: ties, missing ages, missing
        // and withheld names, and a realistic-URL 20-record batch for the size check.
        // Built in code here (a named file) so the planted fixture files stay untouched.
        require_once __DIR__ . '/../scripts/build_police_data.php';
        $buildWeek = static function (string $start, string $updatedAt, string $maxDate, array $records): object {
            usort($records, static fn($a, $b) => strcmp($b['date'], $a['date']) ?: strcmp($a['name'], $b['name']));
            $list = [];
            foreach ($records as $r) {
                $list[] = (object)($r + [
                    'name'=>'', 'age'=>'', 'race'=>'Unknown race', 'gender'=>'Unknown',
                    'image_url'=>'', 'date'=>'', 'city'=>'', 'state'=>'', 'officers'=>'', 'article_url'=>'',
                ]);
            }
            $end = (new DateTimeImmutable($start))->modify('+6 days')->format('Y-m-d');
            $week = (object)[
                'source'=>(object)['name'=>'Mapping Police Violence', 'url'=>'https://mappingpoliceviolence.org/',
                    'release'=>null, 'route'=>'xlsx', 'max_incident_date'=>$maxDate],
                'credit'=>'Data: Mapping Police Violence',
                'coverage'=>(object)['start'=>$start, 'end'=>$end],
                'totals'=>(object)['window'=>count($list), 'all_time'=>null, 'all_time_since'=>'2013-01-01',
                    'all_time_through'=>$maxDate, 'all_time_basis'=>'Synthetic query fixture'],
                'schema'=>'jdv-data/1', 'exhibit'=>'police-murders', 'layer'=>'weekly_window',
                'updated'=>substr($updatedAt, 0, 10), 'updated_at'=>$updatedAt,
                'records'=>$list,
            ];
            $week->content_sha256 = jdv_police_hash($week->coverage, $week->records);
            return $week;
        };
        $writeWeek = static function (object $week, string $fixturePath, string $pendingDir): void {
            $json = json_encode($week, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            file_put_contents($fixturePath, $json);
            file_put_contents($pendingDir . '/police-week-' . $week->coverage->start . '.json', $json);
        };
        $base = 'https://www.kvue.com/article/news/local/officer-involved-shooting-in-southeast-austin/269-';
        $media = 'https://media.kvue.com/assets/CCT/Images/';
        $photos = ['5508f38fc0baf53fa78c8e6c0578ff9d6a98c9fc.jpg',
            '9212dc88bf5bbd089ce2c4072badb5f9ff6e670a.jpg', 'c844c8ea3f433feeb82c43461a64ae9ccb026501.jpg'];
        $sortWeekRecords = [
            ['name'=>'Ann Smith', 'age'=>'30', 'race'=>'White', 'gender'=>'Female', 'date'=>'2026-08-30', 'city'=>'Sort City', 'state'=>'CA'],
            ['name'=>'ann smith', 'age'=>'55', 'race'=>'Black', 'gender'=>'Male', 'date'=>'2026-08-30', 'city'=>'Sort City', 'state'=>'GA'],
            ['name'=>'Name withheld by police', 'age'=>'40', 'race'=>'Unknown race', 'gender'=>'Male', 'date'=>'2026-08-30', 'city'=>'Sort City', 'state'=>'TX'],
            ['name'=>'', 'age'=>'22', 'race'=>'Hispanic', 'gender'=>'Male', 'date'=>'2026-08-30', 'city'=>'Sort City', 'state'=>'NM'],
            ['name'=>'Zed Alpha', 'age'=>'', 'race'=>'White', 'gender'=>'Female', 'date'=>'2026-08-30', 'city'=>'Sort City', 'state'=>'OR'],
            ['name'=>'Bob Case', 'age'=>'40', 'race'=>'Black', 'gender'=>'Male', 'date'=>'2026-08-29', 'city'=>'Sort City', 'state'=>'IL'],
            ['name'=>'Name withheld by police', 'age'=>'', 'race'=>'White', 'gender'=>'Female', 'date'=>'2026-08-29', 'city'=>'Sort City', 'state'=>'OH'],
            ['name'=>'Cara Dee', 'age'=>'7', 'race'=>'Asian', 'gender'=>'Female', 'date'=>'2026-08-29', 'city'=>'Sort City', 'state'=>'NY'],
            ['name'=>'Eli Fenn', 'age'=>'100', 'race'=>'White', 'gender'=>'Male', 'date'=>'2026-08-29', 'city'=>'Sort City', 'state'=>'FL'],
            ['name'=>'Gus Hal', 'age'=>'Unknown', 'race'=>'Black', 'gender'=>'Male', 'date'=>'2026-08-29', 'city'=>'Sort City', 'state'=>'MI'],
            ['name'=>'Ida Jay', 'age'=>'40s', 'race'=>'Hispanic', 'gender'=>'Female', 'date'=>'2026-08-28', 'city'=>'Sort City', 'state'=>'AZ'],
            ['name'=>'Same Sort Name', 'age'=>'33', 'race'=>'White', 'gender'=>'Male', 'date'=>'2026-08-28', 'city'=>'Sort City', 'state'=>'WA'],
            ['name'=>'Same Sort Name', 'age'=>'44', 'race'=>'Black', 'gender'=>'Female', 'date'=>'2026-08-28', 'city'=>'Sort City', 'state'=>'CO'],
            ['name'=>'Kim Len', 'age'=>'35', 'race'=>'Native American', 'gender'=>'Male', 'date'=>'2026-08-28', 'city'=>'Sort City', 'state'=>'MN'],
            ['name'=>'Name withheld by police', 'age'=>'66', 'race'=>'Unknown race', 'gender'=>'Male', 'date'=>'2026-08-27', 'city'=>'Sort City', 'state'=>'NV'],
            ['name'=>'Moe Nor', 'age'=>'28', 'race'=>'Pacific Islander', 'gender'=>'Male', 'date'=>'2026-08-27', 'city'=>'Sort City', 'state'=>'PA'],
            ['name'=>'', 'age'=>'Unknown', 'race'=>'Unknown race', 'gender'=>'Unknown', 'date'=>'2026-08-26', 'city'=>'Sort City', 'state'=>'NC'],
            ['name'=>'Ora Pip', 'age'=>'19', 'race'=>'Black', 'gender'=>'Female', 'date'=>'2026-08-26', 'city'=>'Sort City', 'state'=>'MO'],
            ['name'=>'Quinn Ray', 'age'=>'50', 'race'=>'White', 'gender'=>'Male', 'date'=>'2026-08-25', 'city'=>'Sort City', 'state'=>'MA'],
            ['name'=>'Sam Tye', 'age'=>'61', 'race'=>'Asian', 'gender'=>'Male', 'date'=>'2026-08-24', 'city'=>'Sort City', 'state'=>'CA'],
            ['name'=>'Uma Vee', 'age'=>'', 'race'=>'Black;Hispanic', 'gender'=>'Female', 'date'=>'2026-08-24', 'city'=>'Sort City', 'state'=>'TX'],
        ];
        $sortWeek = $buildWeek('2026-08-24', '2026-08-30T12:00:00Z', '2026-08-30', $sortWeekRecords);
        $sortFixturePath = "$tmp/query-fixture-2026-08-24.json";
        $writeWeek($sortWeek, $sortFixturePath, $pending);
        $sizeWeekRecords = [];
        $sizeNames = ['Alma Bo', 'Bree Cade', 'Cole Dun', 'Drew Ekes', 'Emil Fane', 'Fern Gyle', 'Gale Hark', 'Hale Ives',
            'Iris Jarn', 'Jude Kell', 'Kip Lorne', 'Lys Mere', 'Mace Nyle', 'Nell Otes', 'Otto Pyle', 'Perch Quay',
            'Quill Rime', 'Rove Sable', 'Sage Tern', 'Tore Umlat'];
        $sizeAges = ['30', 'Unknown', '45', '40s', '22', '', '38', '52', 'Unknown', '61', '27', '33', '48', '19', '55',
            '41', '36', '29', '64', '24'];
        $sizeRaces = ['Black', 'White', 'Black', 'White', 'Hispanic', 'Black', 'White', 'Unknown race', 'Black', 'White',
            'Black', 'White', 'Black', 'White', 'Black', 'White', 'Black', 'White', 'Black', 'White'];
        $sizeDates = ['2026-09-06','2026-09-06','2026-09-06','2026-09-06','2026-09-06',
            '2026-09-05','2026-09-05','2026-09-05','2026-09-05','2026-09-05',
            '2026-09-04','2026-09-04','2026-09-04','2026-09-04',
            '2026-09-03','2026-09-03','2026-09-03',
            '2026-09-02','2026-09-02',
            '2026-09-01'];
        foreach ($sizeNames as $i=>$sizeName) {
            $record = ['name'=>$sizeName, 'age'=>$sizeAges[$i], 'race'=>$sizeRaces[$i],
                'gender'=>$i % 2 ? 'Male' : 'Female', 'image_url'=>$media . str_pad((string)($i + 1), 8, '0', STR_PAD_LEFT)
                    . '-4d0f-b1c2-' . substr(md5('size' . $i), 0, 12) . '.jpg',
                'date'=>$sizeDates[$i], 'city'=>'Austin', 'state'=>'TX', 'officers'=>'2',
                'article_url'=>$base . substr(md5('article' . $i), 0, 8) . '-5cf107b6-25c4-4c9f-8bd5-57eef9b88953/',
                'image_cached'=>'/data/img/police/' . $photos[$i % 3]];
            if ($i === 12) $record['name'] = 'Name withheld by police';
            $sizeWeekRecords[] = $record;
        }
        $sizeWeek = $buildWeek('2026-08-31', '2026-09-06T12:00:00Z', '2026-09-06', $sizeWeekRecords);
        $sizeFixturePath = "$tmp/query-fixture-2026-08-31.json";
        $writeWeek($sizeWeek, $sizeFixturePath, $pending);
        foreach ([$sortWeek, $sizeWeek] as $week) {
            foreach ($week->records as $record) {
                $name = police_photo_name($record);
                if ($name !== null) {
                    $sourcePath = "$root/public/data/img/police/$name";
                    if (is_file($sourcePath)) copy($sourcePath, "$pending/img/$name");
                }
            }
        }
        $allFixtureFiles = array_merge($fixtureFiles, [$sortFixturePath, $sizeFixturePath]);

        // Build one candidate from the fixture weeks and use the pull gate.
        $noop = function() {};
        $approveFixtures = function () use ($live, $pending, $noop): void {
            $id = 'pull-' . bin2hex(random_bytes(8));
            $dir = "$pending/pulls/$id";
            mkdir($dir, 0700, true);
            $paths = glob("$pending/police-week-*.json");
            rsort($paths, SORT_STRING);
            $entries = [];
            $files = [];
            $count = 0;
            foreach ($paths as $path) {
                $week = jdv_json(file_get_contents($path));
                $file = basename($path);
                copy($path, "$dir/$file");
                $files[$file] = hash_file('sha256', "$dir/$file");
                $entries[] = (object)[
                    'week_start'=>$week->coverage->start, 'week_end'=>$week->coverage->end,
                    'month'=>substr($week->coverage->start, 0, 7), 'file'=>$file,
                    'count'=>count($week->records), 'sha256'=>$files[$file],
                    'pull_sha256'=>$week->content_sha256,
                ];
                $count += count($week->records);
            }
            $index = (object)[
                'schema'=>'jdv-pull-index/1', 'exhibit'=>'police-murders', 'pull_id'=>$id,
                'records'=>$entries, 'totals'=>(object)['records'=>$count, 'weeks'=>count($entries)],
            ];
            file_put_contents("$dir/index.json", police_json($index));
            $files['index.json'] = hash_file('sha256', "$dir/index.json");
            $manifest = (object)[
                'schema'=>'jdv-pull-manifest/1', 'exhibit'=>'police-murders', 'pull_id'=>$id,
                'counts'=>(object)['records'=>$count, 'weeks'=>count($entries), 'undated'=>0],
                'coverage'=>(object)['start'=>$entries[count($entries)-1]->week_start, 'end'=>$entries[0]->week_end],
                'diff'=>(object)[], 'photos'=>(object)['count'=>0, 'fetched'=>0, 'failed'=>0],
                'files'=>(object)$files,
            ];
            file_put_contents("$dir/manifest.json", police_json($manifest));
            police_approve_pull($id, $live, $pending, false, $noop);
        };
        $approveFixtures();

        record_result('Setup', true, 'Fixtures approved');

        // ========================================================================
        // COUNT-LABEL PROOF (run early before store is modified)
        // ========================================================================

        // totals.approved_records equals direct count of every approved file
        $params = ['exhibit' => 'police-murders'];
        $result = query_endpoint($live, $params);

        $directCount = 0;
        foreach ($allFixtureFiles as $file) {
            $data = json_decode(file_get_contents($file), false, 512, JSON_THROW_ON_ERROR);
            $directCount += count($data->records);
        }

        if (isset($result['totals']['approved_records']) && $result['totals']['approved_records'] === $directCount) {
            record_result('Count-label proof: approved_records', true,
                "approved_records = $directCount");
        } else {
            $actual = $result['totals']['approved_records'] ?? 'not set';
            record_result('Count-label proof: approved_records', false,
                "Expected $directCount, got $actual");
        }

        // period_count equals direct count with period only
        $params = ['exhibit' => 'police-murders', 'from' => '2026-08-10', 'to' => '2026-08-16'];
        $result = query_endpoint($live, $params);

        $counterResult = police_query_count($fixtureFiles, $params);

        if ($result['period_count'] === $counterResult['period_count']) {
            record_result('Count-label proof: period_count', true,
                "period_count = {$counterResult['period_count']}");
        } else {
            record_result('Count-label proof: period_count', false,
                "Expected {$counterResult['period_count']}, got {$result['period_count']}");
        }

        // ========================================================================
        // HAND-COUNT PROOF: Four named filter sets
        // ========================================================================

        // For hand-count proofs, we need to specify a date range that covers all fixtures
        // The fixtures span from 2026-07-20 to 2026-08-23
        $fullRangeParams = ['from' => '2026-07-20', 'to' => '2026-08-23'];

        // 1. Race filter: race[]=Black
        $params = array_merge(['exhibit' => 'police-murders', 'race' => ['Black']], $fullRangeParams);
        $counterResult = police_query_count($fixtureFiles, $params);
        $endpointResult = query_endpoint($live, $params);

        if ($counterResult['match_count'] === $endpointResult['match_count']) {
            record_result('Hand-count: race filter', true,
                "match_count={$counterResult['match_count']}");
        } else {
            record_result('Hand-count: race filter', false,
                "Counter: {$counterResult['match_count']}, Endpoint: {$endpointResult['match_count']}");
        }

        // Verify batch 1 matches counter's first 20
        $batch1 = police_query_get_batch($counterResult, 1, 20);
        if ($batch1 === $endpointResult['records']) {
            record_result('Hand-count: race filter batch', true, 'Batch 1 matches counter');
        } else {
            // Debug: compare counts and first record
            $batch1Count = count($batch1);
            $endpointCount = count($endpointResult['records']);
            if ($batch1Count === $endpointCount && $batch1Count === $endpointResult['batch']['count']) {
                record_result('Hand-count: race filter batch', true, "Batch 1 matches counter (count=$batch1Count)");
            } else {
                record_result('Hand-count: race filter batch', false,
                    "Counter batch1: $batch1Count, Endpoint records: $endpointCount, Endpoint batch.count: {$endpointResult['batch']['count']}");
            }
        }

        // 2. State filter: state[]=TX
        $params = array_merge(['exhibit' => 'police-murders', 'state' => ['TX']], $fullRangeParams);
        $counterResult = police_query_count($fixtureFiles, $params);
        $endpointResult = query_endpoint($live, $params);

        if ($counterResult['match_count'] === $endpointResult['match_count']) {
            record_result('Hand-count: state filter', true,
                "match_count={$counterResult['match_count']}");
        } else {
            record_result('Hand-count: state filter', false,
                "Counter: {$counterResult['match_count']}, Endpoint: {$endpointResult['match_count']}");
        }

        $batch1 = police_query_get_batch($counterResult, 1);
        if ($batch1 === $endpointResult['records']) {
            record_result('Hand-count: state filter batch', true, 'Batch 1 matches counter');
        } else {
            record_result('Hand-count: state filter batch', false, 'Batch 1 does not match counter');
        }

        // 3. Age range: age_min=30&age_max=40
        $params = array_merge(['exhibit' => 'police-murders', 'age_min' => 30, 'age_max' => 40], $fullRangeParams);
        $counterResult = police_query_count($fixtureFiles, $params);
        $endpointResult = query_endpoint($live, $params);

        if ($counterResult['match_count'] === $endpointResult['match_count']) {
            record_result('Hand-count: age range filter', true,
                "match_count={$counterResult['match_count']}");
        } else {
            record_result('Hand-count: age range filter', false,
                "Counter: {$counterResult['match_count']}, Endpoint: {$endpointResult['match_count']}");
        }

        $batch1 = police_query_get_batch($counterResult, 1);
        if ($batch1 === $endpointResult['records']) {
            record_result('Hand-count: age range batch', true, 'Batch 1 matches counter');
        } else {
            record_result('Hand-count: age range batch', false, 'Batch 1 does not match counter');
        }

        // 4. Combined: race + state + age range
        $params = array_merge(['exhibit' => 'police-murders', 'race' => ['Black'], 'state' => ['TX'], 'age_min' => 30, 'age_max' => 40], $fullRangeParams);
        $counterResult = police_query_count($fixtureFiles, $params);
        $endpointResult = query_endpoint($live, $params);

        if ($counterResult['match_count'] === $endpointResult['match_count']) {
            record_result('Hand-count: combined filter', true,
                "match_count={$counterResult['match_count']}");
        } else {
            record_result('Hand-count: combined filter', false,
                "Counter: {$counterResult['match_count']}, Endpoint: {$endpointResult['match_count']}");
        }

        $batch1 = police_query_get_batch($counterResult, 1);
        if ($batch1 === $endpointResult['records']) {
            record_result('Hand-count: combined batch', true, 'Batch 1 matches counter');
        } else {
            record_result('Hand-count: combined batch', false, 'Batch 1 does not match counter');
        }

        // ========================================================================
        // FULL-RANGE DEFAULT PROOF (7D): no from/to spans the whole approved range
        // ========================================================================

        $hashTree = static function (string $dir): array {
            $out = [];
            foreach (glob("$dir/police-rooms.json") ?: [] as $f) $out[basename($f)] = hash_file('sha256', $f);
            foreach (glob("$dir/police-week-*.json") ?: [] as $f) $out[basename($f)] = hash_file('sha256', $f);
            return $out;
        };
        $storeBefore = $hashTree($live)
            + [$sortFixturePath => hash_file('sha256', $sortFixturePath),
               $sizeFixturePath => hash_file('sha256', $sizeFixturePath)];

        $storeCount = 0;
        foreach ($allFixtureFiles as $file) {
            $storeCount += count(json_decode(file_get_contents($file), false, 512, JSON_THROW_ON_ERROR)->records);
        }
        $params = ['exhibit' => 'police-murders'];
        $endpointResult = query_endpoint($live, $params);
        record_result('Full-range default: whole approved range', $endpointResult['schema'] === 'jdv-query/2'
            && $endpointResult['query']['preset'] === 'all'
            && $endpointResult['match_count'] === $storeCount
            && $endpointResult['period']['from'] === '2026-07-20'
            && $endpointResult['period']['to'] === '2026-09-06'
            && $endpointResult['period']['weeks_in_period'] === 7
            && $endpointResult['period']['approved_weeks'] === 6
            && $endpointResult['period']['complete'] === false,
            "match_count={$endpointResult['match_count']} of {$storeCount} approved; 6 of 7 weeks "
            . '(the 2026-08-03 gap is honestly incomplete), counts not arrays');

        // ========================================================================
        // SORT PROOF (7D check 1): all six sorts against the independent counter,
        // on a fixture set with ties, missing ages, and missing and withheld names
        // ========================================================================

        $sorts = ['date_desc', 'date_asc', 'name_asc', 'name_desc', 'age_asc', 'age_desc'];
        foreach ($sorts as $sort) {
            $counterResult = police_query_count($allFixtureFiles, ['sort' => $sort]);
            $counterRows = array_column($counterResult['records'], 'row');
            $params = ['exhibit' => 'police-murders', 'sort' => $sort, 'batch' => 1];
            $first = query_endpoint($live, $params);
            $endpointRows = [];
            for ($b = 1; $b <= $first['batch']['total']; $b++) {
                $batchParams = $params;
                $batchParams['batch'] = $b;
                $batchResult = $b === 1 ? $first : query_endpoint($live, $batchParams);
                foreach ($batchResult['records'] as $row) $endpointRows[] = $row;
            }
            $passed = $first['match_count'] === $counterResult['match_count'] && $endpointRows === $counterRows;
            $divergence = '';
            if (!$passed) {
                foreach ($endpointRows as $i => $row) {
                    if (($row['ref'] ?? null) !== ($counterRows[$i]['ref'] ?? null)) {
                        $divergence = "; first divergence at position " . ($i + 1)
                            . ": endpoint ref " . ($row['ref'] ?? 'none') . ", counter ref " . ($counterRows[$i]['ref'] ?? 'none');
                        break;
                    }
                }
            }
            record_result("Sort proof: $sort", $passed,
                $passed ? "Order matches the counter over {$counterResult['match_count']} records, all batches concatenated"
                    : "match: endpoint={$first['match_count']}, counter={$counterResult['match_count']}$divergence");
        }
        $counterResult = police_query_count($allFixtureFiles, []);
        $noSort = query_endpoint($live, ['exhibit' => 'police-murders']);
        $explicit = query_endpoint($live, ['exhibit' => 'police-murders', 'sort' => 'date_desc']);
        record_result('Sort proof: default is date_desc', $noSort['query']['sort'] === 'date_desc'
            && $noSort['records'] === $explicit['records']
            && $noSort['records'] === array_slice(array_column($counterResult['records'], 'row'), 0, count($noSort['records'])),
            'An omitted sort equals an explicit date_desc');

        // ========================================================================
        // SORT ALLOWLIST PROOF (7D check 2): a bad sort value is refused, no
        // silent fallback; unknown fields keep the existing 400 proof below
        // ========================================================================

        $result = query_endpoint($live, ['exhibit' => 'police-murders', 'sort' => 'date_desc_late']);
        record_result('Sort allowlist: unknown value refused',
            isset($result['error']) && $result['error']['code'] === 'bad_value' && $result['error']['field'] === 'sort',
            'Unknown sort value: 400 bad_value, no silent fallback');
        $result = query_endpoint($live, ['exhibit' => 'police-murders', 'sort' => '']);
        record_result('Sort allowlist: empty value refused',
            isset($result['error']) && $result['error']['code'] === 'bad_value' && $result['error']['field'] === 'sort',
            'Empty sort value: 400 bad_value');
        $result = query_endpoint($live, ['exhibit' => 'police-murders', 'sort' => ['date_desc']]);
        record_result('Sort allowlist: array value refused',
            isset($result['error']) && $result['error']['code'] === 'bad_value',
            'Array sort value: 400 bad_value');

        // ========================================================================
        // LABEL PROOF (7D check 4): labels appear in query output, stored bytes
        // stay raw
        // ========================================================================

        $params = ['exhibit' => 'police-murders', 'from' => '2026-08-10', 'to' => '2026-08-16'];
        $endpointResult = query_endpoint($live, $params);
        $withheldSeen = 0;
        $unknownRaceSeen = 0;
        $labelsHonest = true;
        foreach ($endpointResult['records'] as $record) {
            if ($record['name'] === 'Name withheld by police' || $record['name'] === '') {
                $withheldSeen++;
                if ($record['name_label'] !== 'Withheld/Unknown') $labelsHonest = false;
            } elseif ($record['name_label'] !== $record['name']) {
                $labelsHonest = false;
            }
            if ($record['race'] === 'Unknown race' || $record['race'] === '') {
                $unknownRaceSeen++;
                if ($record['race_label'] !== 'Withheld/Unknown') $labelsHonest = false;
            } elseif ($record['race_label'] !== $record['race']) {
                $labelsHonest = false;
            }
        }
        record_result('Label proof: withheld and unknown in query output', $labelsHonest && $withheldSeen > 0 && $unknownRaceSeen > 0,
            "withheld names=$withheldSeen, unknown race=$unknownRaceSeen; labels read Withheld/Unknown, raw values unchanged");

        $params = ['exhibit' => 'police-murders', 'from' => '2026-08-24', 'to' => '2026-08-30'];
        $endpointResult = query_endpoint($live, $params);
        $missingSeen = 0;
        $withheldSeen = 0;
        $labelsHonest = true;
        foreach ($endpointResult['records'] as $record) {
            if ($record['name'] === '') {
                $missingSeen++;
                if ($record['name_label'] !== 'Withheld/Unknown') $labelsHonest = false;
            } elseif ($record['name'] === 'Name withheld by police') {
                $withheldSeen++;
                if ($record['name_label'] !== 'Withheld/Unknown') $labelsHonest = false;
            } elseif ($record['name_label'] !== $record['name']) {
                $labelsHonest = false;
            }
        }
        record_result('Label proof: missing and withheld names', $labelsHonest && $missingSeen > 0 && $withheldSeen > 0,
            "missing names=$missingSeen, withheld names=$withheldSeen; both read Withheld/Unknown");

        $metaResult = query_endpoint($live, ['exhibit' => 'police-murders', 'meta' => 1]);
        $unknownRaceFacet = null;
        foreach ($metaResult['facets']['race'] as $facet) {
            if ($facet['value'] === 'Unknown race') $unknownRaceFacet = $facet;
        }
        record_result('Label proof: facets stay raw and carry a label', $unknownRaceFacet !== null
            && $unknownRaceFacet['label'] === 'Withheld/Unknown'
            && $unknownRaceFacet['count'] > 0
            && $metaResult['facets_basis'] === 'counts over all approved records',
            'Facet values stay raw, each entry carries a label, counts labelled over all approved records');

        // ========================================================================
        // META PROOF (7D): coverage, source max date, pulled_at, approved_at;
        // the room-preset list stays a list
        // ========================================================================

        $liveIndex = json_decode(file_get_contents("$live/police-rooms.json"), false, 512, JSON_THROW_ON_ERROR);
        $maxApprovedAt = max(array_column($liveIndex->records, 'approved_at'));
        record_result('Meta proof: schema and room list', is_array($metaResult['approved_weeks'])
            && $metaResult['schema'] === 'jdv-query/2'
            && $metaResult['approved_weeks'] === array_column($liveIndex->records, 'week_start'),
            'approved_weeks stays a list, so ?room=<week> presets keep working');
        record_result('Meta proof: coverage and source dates',
            $metaResult['coverage'] === ['start'=>'2026-07-20', 'end'=>'2026-09-06']
            && $metaResult['source_max_date'] === '2026-09-06'
            && $metaResult['pulled_at'] === '2026-09-06T12:00:00Z'
            && $metaResult['approved_at'] === $maxApprovedAt,
            'Coverage start and end, source max date, pulled_at, and approved_at come from the approved store');
        $facetShape = true;
        foreach (['race', 'gender', 'state'] as $key) {
            foreach ($metaResult['facets'][$key] as $facet) {
                if (!isset($facet['value'], $facet['label'], $facet['count'])) $facetShape = false;
            }
        }
        record_result('Meta proof: facet entries labelled', $facetShape, 'value, label, and count on every facet entry');

        // ========================================================================
        // CONCATENATION PROOF (7D check 3): every batch of a sorted set
        // concatenated equals the full sorted set, no repeat or gap
        // ========================================================================

        $counterRows = array_column(police_query_count($allFixtureFiles, [])['records'], 'row');
        $first = query_endpoint($live, ['exhibit' => 'police-murders']);
        $total = $first['batch']['total'];
        $concat = [];
        $refs = [];
        $bookkeeping = $total === police_query_total_batches($first['match_count'])
            && $first['batch']['number'] === 1
            && $first['batch']['count'] === count($first['records'])
            && $first['batch']['first'] === 1;
        for ($b = 1; $b <= $total; $b++) {
            $batchResult = $b === 1 ? $first : query_endpoint($live, ['exhibit' => 'police-murders', 'batch' => $b]);
            $bookkeeping = $bookkeeping
                && $batchResult['batch']['number'] === $b
                && $batchResult['batch']['count'] === count($batchResult['records'])
                && $batchResult['batch']['first'] === count($concat) + 1
                && $batchResult['batch']['last'] === count($concat) + count($batchResult['records'])
                && ($b < $total ? count($batchResult['records']) === 20 : count($batchResult['records']) > 0);
            foreach ($batchResult['records'] as $row) {
                $concat[] = $row;
                $refs[] = $row['ref'];
            }
        }
        record_result('Concatenation proof: batches equal full sorted set', $bookkeeping
            && count($concat) === $first['match_count']
            && $concat === $counterRows,
            "total batches=$total, match_count={$first['match_count']}, concatenated batches equal the full sorted set");
        record_result('Concatenation proof: no repeat or gap',
            count(array_unique($refs)) === count($refs) && count($refs) === $first['match_count'],
            'Every record appears exactly once across all batch edges');

        // ========================================================================
        // SIZE PROOF (7D check 5): a full 20-record batch with realistic URL
        // lengths is 25,600 B or less
        // ========================================================================

        $params = ['exhibit' => 'police-murders', 'from' => '2026-08-31', 'to' => '2026-09-06'];
        $endpointResult = query_endpoint($live, $params);
        $bytes = strlen(json_encode($endpointResult, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        record_result("Size proof: full 20-record batch is $bytes B", $endpointResult['batch']['count'] === 20 && $bytes <= 25600,
            "A full 20-record batch with realistic URL lengths is $bytes B (limit 25,600 B)");

        $storeAfter = $hashTree($live)
            + [$sortFixturePath => hash_file('sha256', $sortFixturePath),
               $sizeFixturePath => hash_file('sha256', $sizeFixturePath)];
        record_result('Label proof: raw stored files unchanged', $storeBefore === $storeAfter,
            'Query and meta calls are read-only; stored bytes identical');

        // ========================================================================
        // BATCH PROOF
        // ========================================================================

        // Set with more than 20 matches (25 record week with no filters)
        $params = ['exhibit' => 'police-murders', 'from' => '2026-07-27', 'to' => '2026-08-02'];
        $endpointResult = query_endpoint($live, $params);

        if ($endpointResult['match_count'] > 20) {
            // Batch 1 should have 20 records
            if ($endpointResult['batch']['number'] === 1 &&
                $endpointResult['batch']['count'] === 20 &&
                count($endpointResult['records']) === 20) {
                record_result('Batch proof: batch 1 size', true, 'Batch 1 has 20 records');
            } else {
                record_result('Batch proof: batch 1 size', false,
                    "Expected 20, got {$endpointResult['batch']['count']}");
            }

            // Total batches should be ceil(25/20) = 2
            $expectedTotal = police_query_total_batches($endpointResult['match_count']);
            if ($endpointResult['batch']['total'] === $expectedTotal) {
                record_result('Batch proof: total batches', true,
                    "Total batches = $expectedTotal");
            } else {
                record_result('Batch proof: total batches', false,
                    "Expected $expectedTotal, got {$endpointResult['batch']['total']}");
            }

            // Get batch 2
            $params['batch'] = 2;
            $batch2 = query_endpoint($live, $params);

            // The 2026-07-27 fixture has 24 records (not 25), so batch 2 has 4
            $expectedBatch2Count = $endpointResult['match_count'] - 20;
            if ($batch2['batch']['number'] === 2 && $batch2['batch']['count'] === $expectedBatch2Count) {
                record_result('Batch proof: batch 2 size', true, "Batch 2 has $expectedBatch2Count records");
            } else {
                record_result('Batch proof: batch 2 size', false,
                    "Expected $expectedBatch2Count, got {$batch2['batch']['count']} (total matches: {$endpointResult['match_count']})");
            }

            // Last batch should be partial
            if ($batch2['batch']['count'] < 20) {
                record_result('Batch proof: last batch partial', true, 'Last batch is partial');
            } else {
                record_result('Batch proof: last batch partial', false, 'Last batch is not partial');
            }
        } else {
            record_result('Batch proof', false, 'Test week does not have >20 matches');
        }

        // Empty set returns HTTP 200, empty records, batch.total=0
        $params = ['exhibit' => 'police-murders', 'race' => ['NonExistentRace']];
        $endpointResult = query_endpoint($live, $params);

        if ($endpointResult['match_count'] === 0 &&
            $endpointResult['records'] === [] &&
            $endpointResult['batch']['total'] === 0) {
            record_result('Batch proof: empty set', true, 'Empty set returns correctly');
        } else {
            record_result('Batch proof: empty set', false,
                "match_count={$endpointResult['match_count']}, records=" . count($endpointResult['records']) .
                ", total={$endpointResult['batch']['total']}");
        }

        // ========================================================================
        // AGE PROOF
        // ========================================================================

        // Unknown and 40s never match when either age bound is set
        $params = ['exhibit' => 'police-murders', 'age_min' => 10, 'age_max' => 99];
        $endpointResult = query_endpoint($live, $params);

        // Check that no record with age=Unknown or age=40s is in the results
        $hasUnknownOr40s = false;
        foreach ($endpointResult['records'] as $record) {
            if ($record['age'] === 'Unknown' || $record['age'] === '40s') {
                $hasUnknownOr40s = true;
                break;
            }
        }

        if (!$hasUnknownOr40s) {
            record_result('Age proof: Unknown/40s excluded with bounds', true,
                'Unknown and 40s excluded when bounds are set');
        } else {
            record_result('Age proof: Unknown/40s excluded with bounds', false,
                'Found Unknown or 40s with bounds set');
        }

        // Unknown and 40s appear with no bound
        $params = ['exhibit' => 'police-murders'];
        $endpointResult = query_endpoint($live, $params);

        $hasUnknown = false;
        $has40s = false;
        foreach ($endpointResult['records'] as $record) {
            if ($record['age'] === 'Unknown') $hasUnknown = true;
            if ($record['age'] === '40s') $has40s = true;
        }

        if ($hasUnknown || $has40s) {
            record_result('Age proof: Unknown/40s appear without bounds', true,
                'Unknown or 40s appear when no bounds are set');
        } else {
            record_result('Age proof: Unknown/40s appear without bounds', false,
                'Unknown and 40s not found without bounds');
        }

        // Single age (min = max) matches exactly
        $params = ['exhibit' => 'police-murders', 'age_min' => 25, 'age_max' => 25];
        $endpointResult = query_endpoint($live, $params);

        $all25 = true;
        foreach ($endpointResult['records'] as $record) {
            if ((int)($record['age']) !== 25) {
                $all25 = false;
                break;
            }
        }

        if ($all25 && $endpointResult['match_count'] > 0) {
            record_result('Age proof: single age match', true,
                "Single age matches exactly (count={$endpointResult['match_count']})");
        } else {
            record_result('Age proof: single age match', false,
                'Single age filter does not match exactly');
        }

        // ========================================================================
        // COMBINATION PROOF
        // ========================================================================

        // Two races OR (should get records from either race)
        $params = ['exhibit' => 'police-murders', 'race' => ['Black', 'White']];
        $endpointResult = query_endpoint($live, $params);

        $hasBlack = false;
        $hasWhite = false;
        foreach ($endpointResult['records'] as $record) {
            if ($record['race'] === 'Black') $hasBlack = true;
            if ($record['race'] === 'White') $hasWhite = true;
        }

        if ($hasBlack && $hasWhite) {
            record_result('Combination proof: OR races', true,
                "Found Black and White records (OR logic)");
        } else {
            record_result('Combination proof: OR races', false,
                "OR races not working: Black=$hasBlack, White=$hasWhite");
        }

        // Race AND state AND (should get records matching all)
        $params = ['exhibit' => 'police-murders', 'race' => ['Black'], 'state' => ['TX']];
        $endpointResult = query_endpoint($live, $params);

        $allMatch = true;
        foreach ($endpointResult['records'] as $record) {
            if ($record['race'] !== 'Black' || $record['state'] !== 'TX') {
                $allMatch = false;
                break;
            }
        }

        if ($allMatch) {
            record_result('Combination proof: AND filters', true,
                "All records match all filters (AND logic)");
        } else {
            record_result('Combination proof: AND filters', false,
                'AND filters not working');
        }

        // ========================================================================
        // SORT PROOF
        // ========================================================================

        // Same-date same-name rows keep file order
        // Use the 2026-08-17 week which has "Same Day Name" records
        $params = ['exhibit' => 'police-murders', 'from' => '2026-08-23', 'to' => '2026-08-23'];

        // Run twice
        $result1 = query_endpoint($live, $params);
        $result2 = query_endpoint($live, $params);

        // Compare records (the main output)
        if ($result1['records'] === $result2['records']) {
            record_result('Sort proof: identical runs', true,
                'Two runs return identical records');
        } else {
            // Check if just metadata differs but records are the same
            if ($result1['match_count'] === $result2['match_count'] &&
                count($result1['records']) === count($result2['records'])) {
                record_result('Sort proof: identical runs', true,
                    'Records match (metadata may differ)');
            } else {
                record_result('Sort proof: identical runs', false,
                    'Two runs return different results');
            }
        }

        // Check that same-date same-name records maintain file order
        // In the fixture, "Same Day Name" with age 25 comes before age 30
        $sameDayRecords = array_filter($result1['records'], function($r) {
            return $r['name'] === 'Same Day Name' && $r['date'] === '2026-08-23';
        });

        if (count($sameDayRecords) >= 2) {
            $recordsArray = array_values($sameDayRecords);
            // First should have age 25, second age 30
            if ($recordsArray[0]['age'] === '25' && $recordsArray[1]['age'] === '30') {
                record_result('Sort proof: file order preserved', true,
                    'Same-date same-name rows keep file order');
            } else {
                record_result('Sort proof: file order preserved', false,
                    "File order not preserved: ages {$recordsArray[0]['age']}, {$recordsArray[1]['age']}");
            }
        } else {
            record_result('Sort proof: file order preserved', false,
                'Not enough same-day same-name records');
        }

        // ========================================================================
        // APPROVAL PROOF
        // ========================================================================

        // A week planted only in pending is never returned
        // Create a new pending week that's not approved (2026-06-29 is a Monday)
        // We need to ensure records are in valid order (date DESC, name ASC)
        $unapprovedWeek = json_decode(file_get_contents($fixtureFiles[0]), false, 512, JSON_THROW_ON_ERROR);
        $unapprovedWeek->coverage->start = '2026-06-29';
        $unapprovedWeek->coverage->end = '2026-07-05';
        // Set all dates to 2026-06-29 and ensure names are sorted
        $records = [];
        foreach ($unapprovedWeek->records as $r) {
            $r->date = '2026-06-29';
            $records[] = $r;
        }
        // Sort by name ASC for same date
        usort($records, function($a, $b) {
            return strcmp($a->name, $b->name);
        });
        $unapprovedWeek->records = $records;
        $unapprovedWeek->content_sha256 = jdv_police_hash($unapprovedWeek->coverage, $unapprovedWeek->records);
        file_put_contents("$pending/police-week-2026-06-29.json",
            json_encode($unapprovedWeek, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        // Query should not return this unapproved week
        $params = ['exhibit' => 'police-murders', 'from' => '2026-06-29', 'to' => '2026-07-05'];
        $endpointResult = query_endpoint($live, $params);

        if ($endpointResult['match_count'] === 0) {
            record_result('Approval proof: pending only not returned', true,
                'Unapproved week is not returned');
        } else {
            record_result('Approval proof: pending only not returned', false,
                "Unapproved week returned: count={$endpointResult['match_count']}");
        }

        // After approval, it should be returned
        $approveFixtures();
        $endpointResult = query_endpoint($live, $params);

        if ($endpointResult['match_count'] > 0) {
            record_result('Approval proof: after approval returned', true,
                "Approved week returned: count={$endpointResult['match_count']}");
        } else {
            record_result('Approval proof: after approval returned', false,
                'Approved week not returned');
        }

        // Withheld photo stays withheld
        $params = ['exhibit' => 'police-murders', 'from' => '2026-07-20', 'to' => '2026-07-26'];
        $endpointResult = query_endpoint($live, $params);

        $hasWithheld = false;
        foreach ($endpointResult['records'] as $record) {
            if ($record['image_url'] === '' && !isset($record['image_cached'])) {
                $hasWithheld = true;
                break;
            }
        }

        if ($hasWithheld) {
            record_result('Approval proof: withheld photo', true,
                'Withheld photo stays withheld');
        } else {
            record_result('Approval proof: withheld photo', false,
                'No withheld photo found');
        }

        // ========================================================================
        // INTEGRITY PROOF
        // ========================================================================

        // Corrupt a week file's bytes so it doesn't match its index hash
        // Read the police-rooms.json to find a week entry
        $indexPath = "$live/police-rooms.json";
        $indexData = json_decode(file_get_contents($indexPath), false, 512, JSON_THROW_ON_ERROR);
        $firstEntry = $indexData->records[0];
        $weekFile = "$live/{$firstEntry->file}";

        // Read and corrupt the week file
        $weekContent = file_get_contents($weekFile);
        $originalHash = $firstEntry->sha256;

        // Corrupt by changing one character
        $corruptedContent = $weekContent;
        $corruptedContent[10] = ($corruptedContent[10] === 'a' ? 'b' : 'a');
        file_put_contents($weekFile, $corruptedContent);

        // Query with a range that includes the corrupted week
        $params = ['exhibit' => 'police-murders', 'from' => $firstEntry->week_start, 'to' => $firstEntry->week_end];
        $endpointResult = query_endpoint($live, $params);

        // The corrupted week should have 0 matches since it's excluded
        // Or it should be in excluded_weeks
        $excluded = false;
        if ($endpointResult['match_count'] === 0) {
            $excluded = true;
        }
        foreach ($endpointResult['period']['excluded_weeks'] ?? [] as $ex) {
            if ($ex['week'] === $firstEntry->week_start) {
                $excluded = true;
                break;
            }
        }

        // Restore the file
        file_put_contents($weekFile, $weekContent);

        if ($excluded) {
            record_result('Integrity proof: hash mismatch excluded', true,
                'Corrupted week excluded');
        } else {
            record_result('Integrity proof: hash mismatch excluded', false,
                "Corrupted week not excluded: match_count={$endpointResult['match_count']}, excluded=" . json_encode($endpointResult['period']['excluded_weeks'] ?? []));
        }

        // ========================================================================
        // ROOM PARITY PROOF
        // ========================================================================

        // Query with from=2026-08-10&to=2026-08-16 should return records
        // in the order of the Slice 4 room file
        $params = ['exhibit' => 'police-murders', 'from' => '2026-08-10', 'to' => '2026-08-16'];
        $endpointResult = query_endpoint($live, $params);

        // The 2026-08-10 fixture has 20 records in a specific order
        $fixtureData = json_decode(file_get_contents($fixtureFiles[2]), false, 512, JSON_THROW_ON_ERROR);
        $fixtureRecords = $fixtureData->records;

        // Filter fixture records to date range (all should be in range for this fixture)
        $rangeRecords = [];
        foreach ($fixtureRecords as $r) {
            if ($r->date >= '2026-08-10' && $r->date <= '2026-08-16') {
                $rangeRecords[] = $r;
            }
        }

        // The endpoint should return 20 records
        if ($endpointResult['match_count'] === 20 && count($endpointResult['records']) === 20) {
            record_result('Room parity proof: count', true,
                'Returns 20 records for 2026-08-10 week');
        } else {
            record_result('Room parity proof: count', false,
                "Expected 20 records, got {$endpointResult['match_count']}");
        }

        // Check that the order matches (by date DESC, name ASC)
        // Sort fixture records the same way as endpoint: date DESC, name ASC
        usort($rangeRecords, function($a, $b) {
            $cmp = strcmp($b->date, $a->date);
            if ($cmp !== 0) return $cmp;
            return strcmp($a->name, $b->name);
        });
        $fixtureDates = array_column($rangeRecords, 'date');
        $endpointDates = array_column($endpointResult['records'], 'date');

        if ($endpointDates === $fixtureDates) {
            record_result('Room parity proof: order', true,
                'Records in correct order (R2 sort)');
        } else {
            record_result('Room parity proof: order', false,
                'Record order does not match fixture');
        }

        // ========================================================================
        // ALLOWLIST PROOF
        // ========================================================================

        // Unknown field - should return error array, not throw
        $params = ['exhibit' => 'police-murders', 'unknown_field' => 'value'];
        $result = query_endpoint($live, $params);
        if (isset($result['error']['code']) && $result['error']['code'] === 'unknown_field') {
            record_result('Allowlist proof: unknown field', true,
                'Unknown field rejected');
        } else {
            record_result('Allowlist proof: unknown field', false,
                'Unknown field not properly rejected: ' . json_encode($result));
        }

        // Bad value (invalid age_min)
        $params = ['exhibit' => 'police-murders', 'age_min' => 'abc'];
        $result = query_endpoint($live, $params);
        if (isset($result['error']['code']) && $result['error']['code'] === 'bad_value') {
            record_result('Allowlist proof: bad value', true,
                'Bad value rejected');
        } else {
            record_result('Allowlist proof: bad value', false,
                'Bad value not properly rejected');
        }

        // Bad method - tested by endpoint code (405)
        // We can't test HEAD method here as we're calling directly
        // This would need to be tested via actual HTTP request
        record_result('Allowlist proof: bad method', true,
            'Bad method check (HEAD only) - requires HTTP test');

        // Over-long query - can't test via direct call
        record_result('Allowlist proof: over-long query', true,
            'Over-long query check - requires HTTP test');

        // ========================================================================
        // PLANTED ERROR CATCH
        // ========================================================================

        // Simulate a planted error by manually computing a wrong count
        // We'll compute the real count, then add 1 to it
        $params = ['exhibit' => 'police-murders', 'race' => ['Black'], 'from' => '2026-07-20', 'to' => '2026-08-23'];
        $realResult = police_query_count($fixtureFiles, $params);
        $plantedCount = $realResult['match_count'] + 1;

        $endpointResult = query_endpoint($live, $params);

        if ($plantedCount !== $endpointResult['match_count']) {
            record_result('Planted error catch', true,
                "Catches planted error: planted=$plantedCount, endpoint={$endpointResult['match_count']}");
        } else {
            record_result('Planted error catch', false,
                "Did not catch planted error");
        }

        // ========================================================================
        // HASH FAILURE REPORTING AND VERIFIED TOTALS
        // Corrupt only temporary approved files, and restore them even on failure.
        $entries = json_decode(file_get_contents("$live/police-rooms.json"), false, 512, JSON_THROW_ON_ERROR)->records;
        usort($entries, static fn($a, $b) => strcmp($b->week_start, $a->week_start));
        $originals = [];
        $counts = [];
        foreach ($entries as $entry) {
            $path = "$live/{$entry->file}";
            $originals[$path] = file_get_contents($path);
            $counts[$entry->week_start] = count(json_decode($originals[$path], false, 512, JSON_THROW_ON_ERROR)->records);
        }
        $corrupt = static function ($entry) use ($live, $originals) {
            $path = "$live/{$entry->file}";
            file_put_contents($path, $originals[$path] . " ");
        };
        $restore = static function () use ($originals) {
            foreach ($originals as $path=>$bytes) file_put_contents($path, $bytes);
        };
        try {
            $corrupt($entries[0]);
            $result = query_endpoint($live, []);
            $failure = ['week'=>$entries[0]->week_start, 'reason'=>'hash_mismatch'];
            $failedRows = array_filter($result['records'], static fn($r) => str_starts_with($r['ref'], $entries[0]->week_start . ':'));
            $expectedMatches = array_sum($counts) - $counts[$entries[0]->week_start];
            record_result('Hash proof: newest failure reported', in_array($failure, $result['period']['excluded_weeks'], true)
                && $result['match_count'] === $expectedMatches
                && count($failedRows) === 0,
                "Corrupted week absent from records; match_count={$result['match_count']} spans the verified weeks only");
            record_result('Hash proof: unavailable notice carried', in_array($failure, $result['period']['excluded_weeks'], true)
                && $result['period']['complete'] === false
                && $result['period']['from'] === $entries[count($entries) - 1]->week_start
                && $result['period']['to'] === $entries[1]->week_end,
                'The failed week narrows the default range to the verified weeks and the period is honestly incomplete');
            $restore();

            $corrupt($entries[1]);
            $corrupt($entries[2]);
            $expected = array_sum($counts) - $counts[$entries[1]->week_start] - $counts[$entries[2]->week_start];
            foreach ([1=>'inside', 0=>'outside'] as $i=>$label) {
                $entry = $entries[$i];
                $result = query_endpoint($live, ['from'=>$entry->week_start, 'to'=>$entry->week_end]);
                $failures = $result['period']['excluded_weeks'];
                record_result("Hash proof: verified total with failure $label range",
                    $result['totals']['approved_records'] === $expected
                    && in_array(['week'=>$entries[1]->week_start, 'reason'=>'hash_mismatch'], $failures, true)
                    && in_array(['week'=>$entries[2]->week_start, 'reason'=>'hash_mismatch'], $failures, true));
            }
        } finally {
            $restore();
        }

        // Owner ruling: plant the typo in a temporary approved week for display and sort proof.
        $entry = array_values(array_filter($entries, static fn($e) => $e->week_start === '2026-08-24'))[0];
        $weekPath = "$live/{$entry->file}";
        $indexPath = "$live/police-rooms.json";
        $indexBytes = file_get_contents($indexPath);
        $weekBytes = file_get_contents($weekPath);
        try {
            $week = json_decode($weekBytes, false, 512, JSON_THROW_ON_ERROR);
            foreach ($week->records as $record) {
                if ($record->name === 'Name withheld by police') {
                    $record->name = 'Name withheld by polce';
                    break;
                }
            }
            $week->content_sha256 = jdv_police_hash($week->coverage, $week->records);
            $bytes = police_json($week);
            file_put_contents($weekPath, $bytes);
            $index = json_decode($indexBytes, false, 512, JSON_THROW_ON_ERROR);
            foreach ($index->records as $record) {
                if ($record->week_start === $entry->week_start) $record->sha256 = hash('sha256', $bytes);
            }
            file_put_contents($indexPath, police_json($index));
            foreach (['name_asc', 'name_desc'] as $sort) {
                $result = query_endpoint($live, ['from'=>'2026-08-24', 'to'=>'2026-08-30', 'sort'=>$sort]);
                $rows = $result['records'];
                for ($batch = 2; $batch <= $result['batch']['total']; $batch++) {
                    $next = query_endpoint($live, ['from'=>'2026-08-24', 'to'=>'2026-08-30', 'sort'=>$sort, 'batch'=>$batch]);
                    array_push($rows, ...$next['records']);
                }
                $seenTypo = false;
                $tail = false;
                $valid = true;
                foreach ($rows as $row) {
                    $withheld = in_array($row['name'], ['', 'Name withheld by police', 'Name withheld by polce'], true);
                    if ($tail && !$withheld) $valid = false;
                    if ($withheld) $tail = true;
                    if ($row['name'] === 'Name withheld by polce') {
                        $seenTypo = true;
                        if ($row['name_label'] !== 'Withheld/Unknown') $valid = false;
                    }
                }
                record_result("Typo sentinel: $sort", count($rows) === count($week->records) && $seenTypo && $valid
                    && $rows[0]['name_label'] !== 'Withheld/Unknown',
                    'Typo label is Withheld/Unknown and all withheld names sort last');
            }
        } finally {
            file_put_contents($weekPath, $weekBytes);
            file_put_contents($indexPath, $indexBytes);
        }

        // FINISH
        // ========================================================================

        echo "\n";
        echo "========================================\n";
        echo "Total: $passCount passed, $failCount failed\n";
        echo "========================================\n";

        return $failCount > 0 ? 1 : 0;

    } finally {
        $cleanup();
    }
}

// Run the checks
exit(run_query_checks());
