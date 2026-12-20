<?php
declare(strict_types=1);

/**
 * Slice 4D — Gate and Exhibit Checks (Issue #31, Milestone 5)
 *
 * Black-box attacks on scratch folders for Police Murders Exhibit.
 * Runs with PHP CLI, no database, no network.
 *
 * Builds a scratch live folder and a scratch pending store from the
 * committed Police fixtures and runs the real scripts from Issues #28
 * and #29 against them.
 *
 * NEVER reads the repo's public/data as a write target.
 *
 * Usage: php tests/police_gate_check.php
 *
 * Output: 10 check results (PASS/FAIL) with defect reports.
 */

// ---- Configuration ----------------------------------------------------------

const JDV_ROOT = __DIR__ . '/..';
const JDV_FIXTURE_WEEK = '2026-08-10'; // The committed Police week
const JDV_POLICE_FIELDS = [
    'name', 'age', 'race', 'gender', 'image_url', 'date', 'city', 'state', 'officers', 'article_url',
];

// ---- Helper functions --------------------------------------------------------

/**
 * Copy a file, preserving permissions.
 */
function copy_fixture(string $source, string $dest): void
{
    if (!is_file($source)) {
        throw new RuntimeException("Fixture missing: $source");
    }
    $dir = dirname($dest);
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException("Cannot create directory: $dir");
    }
    if (!copy($source, $dest)) {
        throw new RuntimeException("Cannot copy: $source -> $dest");
    }
}

/**
 * Recursively remove a directory.
 */
function rm_tree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS);
    $files = new RecursiveCallbackFilterIterator($it, function ($file) {
        if ($file->isLink()) {
            unlink($file->getPathname());
            return false;
        }
        return true;
    });
    foreach ($files as $file) {
        if ($file->isDir()) {
            rm_tree($file->getPathname());
        } else {
            unlink($file->getPathname());
        }
    }
    rmdir($dir);
}

/**
 * Get SHA-256 hashes of all files in a directory.
 */
function dir_hashes(string $dir): array
{
    $result = [];
    if (!is_dir($dir)) {
        return $result;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)
    );
    foreach ($it as $file) {
        $path = $file->getPathname();
        $rel = substr($path, strlen($dir) + 1);
        $result[$rel] = hash_file('sha256', $path);
    }
    ksort($result);
    return $result;
}

/**
 * Use jdv_police_hash from build_police_data.php which we already require.
 */
// jdv_police_hash is available from require_once above

/**
 * Validate a Police data envelope.
 */
function validate_police_envelope(object $data, string $expectedWeek): bool
{
    // Check required fields
    $required = ['schema', 'exhibit', 'layer', 'updated', 'updated_at', 'source', 'credit', 'coverage', 'totals', 'records'];
    foreach ($required as $field) {
        if (!property_exists($data, $field)) {
            return false;
        }
    }
    if ($data->schema !== 'jdv-data/1') {
        return false;
    }
    if ($data->exhibit !== 'police-murders') {
        return false;
    }
    if ($data->layer !== 'week') {
        return false;
    }
    if (!property_exists($data->coverage, 'start') || !property_exists($data->coverage, 'end')) {
        return false;
    }
    if ($data->coverage->start !== $expectedWeek) {
        return false;
    }
    $end = date('Y-m-d', strtotime($expectedWeek . ' +6 days'));
    if ($data->coverage->end !== $end) {
        return false;
    }
    if (!is_array($data->records) || count($data->records) === 0) {
        return false;
    }
    // Check each record has required fields
    foreach ($data->records as $record) {
        foreach (JDV_POLICE_FIELDS as $field) {
            if (!property_exists($record, $field)) {
                return false;
            }
        }
    }
    return true;
}

/**
 * Run a PHP script via CLI.
 */
function run_cli(string $script, array $args, string $cwd): array
{
    $cmd = [PHP_BINARY, JDV_ROOT . '/scripts/' . $script, ...$args];
    $descriptors = [
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open($cmd, $descriptors, $pipes, $cwd, []);
    if (!is_resource($proc)) {
        throw new RuntimeException("Cannot start: " . implode(' ', $cmd));
    }
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($proc);
    return [$exit, $stdout, $stderr];
}

// ---- Main check function -----------------------------------------------------

/**
 * Run all 10 checks and return results.
 */
function run_all_checks(): array
{
    $results = [];
    $tmp = sys_get_temp_dir() . '/jdv-4d-check-' . bin2hex(random_bytes(8));

    try {
        // Setup scratch directories
        mkdir($tmp, 0700);
        $live = "$tmp/live";
        $pending = "$tmp/pending";
        mkdir($live, 0700);
        mkdir($pending, 0700);
        mkdir("$pending/img", 0700);

        // Load committed fixture
        $fixturePath = JDV_ROOT . '/public/data/police-latest-week.json';
        if (!is_file($fixturePath)) {
            throw new RuntimeException("Committed fixture not found: $fixturePath");
        }
        $fixtureJson = file_get_contents($fixturePath);
        $fixture = json_decode($fixtureJson, false, 512, JSON_THROW_ON_ERROR);

        // Copy fixture photos if present
        // The image_cached path is like /data/img/police/NAME.jpg
        // The actual file is at JDV_ROOT/public/data/img/police/NAME.jpg
        foreach ($fixture->records as $record) {
            if (isset($record->image_cached) && is_string($record->image_cached)) {
                $cachedPath = str_replace('/data/', JDV_ROOT . '/public/data/', $record->image_cached);
                if (is_file($cachedPath)) {
                    $name = basename($cachedPath);
                    copy($cachedPath, "$pending/img/$name");
                }
            }
        }

        // Build a good pending week from fixture
        // Add content_sha256 to make it a valid pending file
        $week = JDV_FIXTURE_WEEK;

        // We need to use the actual jdv_police_hash function from build_police_data.php
        require_once JDV_ROOT . '/scripts/build_police_data.php';

        $goodWeek = clone $fixture;
        $goodWeek->content_sha256 = jdv_police_hash($goodWeek->coverage, $goodWeek->records);
        file_put_contents("$pending/police-week-$week.json", json_encode($goodWeek, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        // Also store the hash for later use
        $correctHash = $goodWeek->content_sha256;

        // Also create a plain copy for build tests
        file_put_contents("$pending/police-week-$week.json.bak", $fixtureJson);

        // =====================================================================
        // CHECK 1: Gate refuses approval without valid pending file
        // =====================================================================
        $check = ['id' => 1, 'name' => 'Gate refuses missing pending', 'status' => 'FAIL', 'defect' => null];
        try {
            $badPending = "$tmp/bad-pending";
            mkdir($badPending, 0700);

            // Try to approve a week that doesn't exist in pending
            require_once JDV_ROOT . '/scripts/approve_police_week.php';

            $failed = false;
            try {
                police_approve('2026-01-01', $live, $badPending, [], false, function() {});
            } catch (Throwable $e) {
                $failed = true;
            }

            if ($failed) {
                $check['status'] = 'PASS';
            } else {
                $check['defect'] = 'Gate accepted missing pending file';
            }
        } catch (Throwable $e) {
            $check['defect'] = $e->getMessage();
        }
        $results[] = $check;

        // =====================================================================
        // CHECK 2: Gate refuses approval with invalid week (non-Monday)
        // =====================================================================
        $check = ['id' => 2, 'name' => 'Gate refuses non-Monday week', 'status' => 'FAIL', 'defect' => null];
        try {
            $failed = false;
            try {
                police_approve('2026-08-11', $live, $pending, [], false, function() {});
            } catch (Throwable $e) {
                $failed = true;
            }

            if ($failed) {
                $check['status'] = 'PASS';
            } else {
                $check['defect'] = 'Gate accepted non-Monday week';
            }
        } catch (Throwable $e) {
            $check['defect'] = $e->getMessage();
        }
        $results[] = $check;

        // =====================================================================
        // CHECK 3: Gate refuses corrupted pending file
        // =====================================================================
        $check = ['id' => 3, 'name' => 'Gate refuses corrupted pending', 'status' => 'FAIL', 'defect' => null];
        try {
            $badPending2 = "$tmp/bad-pending2";
            mkdir($badPending2, 0700);
            file_put_contents("$badPending2/police-week-$week.json", 'corrupted json');

            $failed = false;
            try {
                police_approve($week, $live, $badPending2, [], false, function() {});
            } catch (Throwable $e) {
                $failed = true;
            }

            if ($failed) {
                $check['status'] = 'PASS';
            } else {
                $check['defect'] = 'Gate accepted corrupted pending file';
            }
        } catch (Throwable $e) {
            $check['defect'] = $e->getMessage();
        }
        $results[] = $check;

        // =====================================================================
        // CHECK 4: Gate refuses when pending file has wrong content hash
        // =====================================================================
        $check = ['id' => 4, 'name' => 'Gate refuses bad content hash', 'status' => 'FAIL', 'defect' => null];
        try {
            // Create a pending file with wrong content_sha256
            $badHashWeek = clone $goodWeek;
            $badHashWeek->content_sha256 = '0000000000000000000000000000000000000000000000000000000000000000';
            file_put_contents("$pending/police-week-$week.json", json_encode($badHashWeek, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

            $failed = false;
            try {
                police_approve($week, $live, $pending, [], false, function() {});
            } catch (Throwable $e) {
                $failed = true;
            }

            if ($failed) {
                $check['status'] = 'PASS';
            } else {
                $check['defect'] = 'Gate accepted pending with wrong content hash';
            }

            // Restore good pending
            file_put_contents("$pending/police-week-$week.json", json_encode($goodWeek, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } catch (Throwable $e) {
            $check['defect'] = $e->getMessage();
        }
        $results[] = $check;

        // =====================================================================
        // CHECK 5: Gate approves valid pending and writes correct files
        // =====================================================================
        $check = ['id' => 5, 'name' => 'Gate approves valid pending', 'status' => 'FAIL', 'defect' => null];
        try {
            $before = dir_hashes($live);

            police_approve($week, $live, $pending, [], false, function() {});

            $after = dir_hashes($live);

            // Should have written: police-week-2026-08-10.json, police-latest-week.json, police-rooms.json
            $expectedFiles = [
                "police-week-$week.json",
                'police-latest-week.json',
                'police-rooms.json',
            ];

            $allPresent = true;
            foreach ($expectedFiles as $f) {
                if (!is_file("$live/$f")) {
                    $allPresent = false;
                    break;
                }
            }

            // Check police-rooms.json structure
            $indexPath = "$live/police-rooms.json";
            if (is_file($indexPath)) {
                $indexJson = file_get_contents($indexPath);
                $index = json_decode($indexJson, false, 512, JSON_THROW_ON_ERROR);

                $hasWeek = false;
                foreach ($index->records ?? [] as $entry) {
                    if ($entry->week_start === $week) {
                        $hasWeek = true;
                        break;
                    }
                }

                if ($allPresent && $hasWeek && $before !== $after) {
                    $check['status'] = 'PASS';
                } else {
                    $check['defect'] = 'Missing files or week not in index';
                }
            } else {
                $check['defect'] = 'police-rooms.json not created';
            }
        } catch (Throwable $e) {
            $check['defect'] = $e->getMessage();
        }
        $results[] = $check;

        // =====================================================================
        // CHECK 6: Index entry points to existing file
        // =====================================================================
        $check = ['id' => 6, 'name' => 'Index file existence', 'status' => 'FAIL', 'defect' => null];
        try {
            $indexPath = "$live/police-rooms.json";
            if (!is_file($indexPath)) {
                $check['defect'] = 'Index not found';
            } else {
                $indexJson = file_get_contents($indexPath);
                $index = json_decode($indexJson, false, 512, JSON_THROW_ON_ERROR);

                $allFilesExist = true;
                foreach ($index->records as $entry) {
                    $filePath = "$live/$entry->file";
                    if (!is_file($filePath)) {
                        $allFilesExist = false;
                        $check['defect'] = "Index entry file missing: $entry->file";
                        break;
                    }
                }

                if ($allFilesExist) {
                    $check['status'] = 'PASS';
                }
            }
        } catch (Throwable $e) {
            $check['defect'] = $e->getMessage();
        }
        $results[] = $check;

        // =====================================================================
        // CHECK 7: Index entry SHA-256 matches file content
        // =====================================================================
        $check = ['id' => 7, 'name' => 'Index SHA-256 integrity', 'status' => 'FAIL', 'defect' => null];
        try {
            $indexPath = "$live/police-rooms.json";
            $indexJson = file_get_contents($indexPath);
            $index = json_decode($indexJson, false, 512, JSON_THROW_ON_ERROR);

            $allHashesValid = true;
            foreach ($index->records as $entry) {
                $filePath = "$live/$entry->file";
                if (is_file($filePath)) {
                    $actualHash = hash_file('sha256', $filePath);
                    if ($actualHash !== $entry->sha256) {
                        $allHashesValid = false;
                        $check['defect'] = "SHA-256 mismatch for $entry->file: expected $entry->sha256, got $actualHash";
                        break;
                    }
                }
            }

            if ($allHashesValid) {
                $check['status'] = 'PASS';
            }
        } catch (Throwable $e) {
            $check['defect'] = $e->getMessage();
        }
        $results[] = $check;

        // =====================================================================
        // CHECK 8: Record has required date field
        // =====================================================================
        $check = ['id' => 8, 'name' => 'Record date completeness', 'status' => 'FAIL', 'defect' => null];
        try {
            $weekFile = "$live/police-week-$week.json";
            if (!is_file($weekFile)) {
                $check['defect'] = 'Week file not found';
            } else {
                $weekJson = file_get_contents($weekFile);
                $weekData = json_decode($weekJson, false, 512, JSON_THROW_ON_ERROR);

                $allHaveDate = true;
                foreach ($weekData->records as $record) {
                    if (!property_exists($record, 'date') || empty($record->date)) {
                        $allHaveDate = false;
                        $check['defect'] = 'Record missing date field';
                        break;
                    }
                }

                if ($allHaveDate) {
                    $check['status'] = 'PASS';
                }
            }
        } catch (Throwable $e) {
            $check['defect'] = $e->getMessage();
        }
        $results[] = $check;

        // =====================================================================
        // CHECK 9: Cached photo paths stay within img/police/
        // =====================================================================
        $check = ['id' => 9, 'name' => 'Photo path safety', 'status' => 'FAIL', 'defect' => null];
        try {
            $weekFile = "$live/police-week-$week.json";
            $weekJson = file_get_contents($weekFile);
            $weekData = json_decode($weekJson, false, 512, JSON_THROW_ON_ERROR);

            $allPathsSafe = true;
            foreach ($weekData->records as $record) {
                if (isset($record->image_cached) && is_string($record->image_cached)) {
                    $path = $record->image_cached;
                    // Must start with /data/img/police/ and contain only safe characters
                    if (!str_starts_with($path, '/data/img/police/')) {
                        $allPathsSafe = false;
                        $check['defect'] = "Photo path outside img/police/: $path";
                        break;
                    }
                    // Check it's a valid cached photo name
                    if (!preg_match('~^/data/img/police/[a-f0-9]{40}\.(?:jpg|png|webp)$~', $path)) {
                        $allPathsSafe = false;
                        $check['defect'] = "Photo path has invalid format: $path";
                        break;
                    }
                }
            }

            if ($allPathsSafe) {
                $check['status'] = 'PASS';
            }
        } catch (Throwable $e) {
            $check['defect'] = $e->getMessage();
        }
        $results[] = $check;

        // =====================================================================
        // CHECK 10: Revision pull detection - changed record
        // =====================================================================
        $check = ['id' => 10, 'name' => 'Revision change detection', 'status' => 'FAIL', 'defect' => null];
        try {
            // Create a modified version of the pending week
            $modifiedWeek = clone $goodWeek;
            // Change a record
            if (count($modifiedWeek->records) > 0) {
                $modifiedWeek->records[0]->name = 'MODIFIED_' . $modifiedWeek->records[0]->name;
                $modifiedWeek->content_sha256 = jdv_police_hash($modifiedWeek->coverage, $modifiedWeek->records);
                file_put_contents("$pending/police-week-$week.json", json_encode($modifiedWeek, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            }

            // Try to approve - should detect as revision
            $beforeLive = dir_hashes($live);
            police_approve($week, $live, $pending, [], false, function() {});
            $afterLive = dir_hashes($live);

            // Check that the index now shows revision > 1
            $indexPath = "$live/police-rooms.json";
            $indexJson = file_get_contents($indexPath);
            $index = json_decode($indexJson, false, 512, JSON_THROW_ON_ERROR);

            $foundRevision = false;
            foreach ($index->records as $entry) {
                if ($entry->week_start === $week) {
                    if ($entry->revision >= 2) {
                        $foundRevision = true;
                    }
                    break;
                }
            }

            if ($foundRevision && $beforeLive !== $afterLive) {
                $check['status'] = 'PASS';
            } else {
                $check['defect'] = 'Revision not detected or files unchanged';
            }
        } catch (Throwable $e) {
            $check['defect'] = $e->getMessage();
        }
        $results[] = $check;

        // CHECK 11: Exercise every planted fixture, including the valid reference room.
        $check = ['id' => 11, 'name' => 'Planted Police fixtures', 'status' => 'FAIL', 'defect' => null];
        try {
            $expected = [
                'police-rooms-bad-hash.json' => 'SHA-256 mismatch',
                'police-rooms-missing-file.json' => 'missing file',
                'week-bad-photo-path.json' => 'invalid cached photo path',
                'week-missing-date.json' => "missing 'date' field",
                'week-revision.json' => 'revision',
                'unapproved-week-2026-08-10.json' => 'unapproved',
                'police-week-2026-08-10.json' => 'valid reference',
            ];
            $files = glob(JDV_ROOT . '/tests/planted/police/*.json');
            if (!$files) throw new RuntimeException('No planted fixtures');
            $notes = [];
            foreach ($files as $file) {
                $name = basename($file);
                if (!isset($expected[$name])) throw new RuntimeException("Unknown fixture: $name");
                $proc = proc_open([PHP_BINARY, JDV_ROOT . '/tests/validate_data_files.php', $file],
                    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                if (!is_resource($proc)) throw new RuntimeException("Cannot validate $name");
                $out = stream_get_contents($pipes[1]);
                $err = stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                $exit = proc_close($proc);
                preg_match_all('/^  ERROR: (.+)$/m', $out, $matches);
                $errors = $matches[1];
                $want = $expected[$name];
                if ($want === 'revision' || $want === 'unapproved' || $want === 'valid reference' || $want === 'invalid cached photo path') {
                    if ($exit !== 0 || $errors || $err !== '') throw new RuntimeException("$name failed shape validation: $out $err");
                    $data = json_decode(file_get_contents($file), false, 512, JSON_THROW_ON_ERROR);
                    if ($want === 'invalid cached photo path') {
                        $invalid = 0;
                        foreach ($data->records as $record) {
                            try {
                                police_photo_name($record);
                            } catch (RuntimeException $e) {
                                if ($e->getMessage() !== 'Invalid cached photo path') throw $e;
                                $invalid++;
                            }
                        }
                        if ($invalid !== 1) throw new RuntimeException('Expected exactly one invalid cached photo path');
                    } elseif ($want === 'revision') {
                        $approved = json_decode($fixtureJson, false, 512, JSON_THROW_ON_ERROR);
                        $changes = 0;
                        foreach ($data->records as $i => $record) {
                            if (!isset($approved->records[$i]) || $record != $approved->records[$i]) $changes++;
                        }
                        if (count($data->records) !== count($approved->records) || $changes !== 1
                            || jdv_police_hash($data->coverage, $data->records) === jdv_police_hash($approved->coverage, $approved->records))
                            throw new RuntimeException('Expected one changed record detected as revision');
                    } elseif ($want === 'unapproved') {
                        // A pending pull carries its content hash and has no approved room entry.
                        if (($data->content_sha256 ?? null) !== jdv_police_hash($data->coverage, $data->records)
                            || is_file("$tmp/live/$name"))
                            throw new RuntimeException('Expected unapproved pending pull');
                    } elseif (isset($data->content_sha256) || $data != json_decode($fixtureJson, false, 512, JSON_THROW_ON_ERROR)) {
                        throw new RuntimeException('Reference differs from approved room');
                    }
                } elseif ($exit === 0 || count($errors) !== 1 || !str_contains($errors[0], $want) || $err !== '') {
                    throw new RuntimeException("$name expected only $want: $out $err");
                }
                $notes[] = "$name — $want";
                unset($expected[$name]);
            }
            if ($expected) throw new RuntimeException('Missing fixtures: ' . implode(', ', array_keys($expected)));
            $check['status'] = 'PASS';
            $check['notes'] = $notes;
        } catch (Throwable $e) {
            $check['defect'] = $e->getMessage();
        }
        $results[] = $check;

    } finally {
        // Cleanup
        rm_tree($tmp);
    }

    return $results;
}

// ---- Output formatting --------------------------------------------------------

function format_results(array $results): string
{
    $lines = [];
    $passCount = 0;
    $failCount = 0;

    $lines[] = '# Slice 4D — Gate and Exhibit Checks (Issue #31)';
    $lines[] = '';
    $lines[] = 'Tool: Mistral Vibe, mistral-medium-3.5, reasoning High';
    $lines[] = 'Date: ' . gmdate('Y-m-d H:i:s \U\T\C') . '';
    $lines[] = '';
    $lines[] = '## Check Results';
    $lines[] = '';

    foreach ($results as $check) {
        $status = $check['status'];
        $id = $check['id'];
        $name = $check['name'];

        if ($status === 'PASS') {
            $passCount++;
            $lines[] = "✓ Check $id: $name — **PASS**";
            foreach ($check['notes'] ?? [] as $note) $lines[] = "  $note";
        } else {
            $failCount++;
            $lines[] = "✗ Check $id: $name — **FAIL**";
            if ($check['defect']) {
                $lines[] = "  Defect: {$check['defect']}";
            }
        }
    }

    $lines[] = '';
    $lines[] = "## Summary: $passCount passed, $failCount failed";
    $lines[] = '';

    return implode("\n", $lines);
}

// ---- CLI entrypoint ----------------------------------------------------------

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        $results = run_all_checks();
        echo format_results($results) . "\n";

        $failCount = count(array_filter($results, fn($r) => $r['status'] === 'FAIL'));
        exit($failCount > 0 ? 1 : 0);
    } catch (Throwable $e) {
        fwrite(STDERR, "ERROR: " . $e->getMessage() . "\n");
        exit(1);
    }
}
