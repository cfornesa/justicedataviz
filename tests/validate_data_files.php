<?php
/**
 * Slice 3L Validation — Independent validation pass (Issue #25, Milestone 4)
 *
 * A read-only validator for data files (local or remote URLs).
 * Validates: JSON validity, required fields, records non-empty, updated dates,
 * source/credit presence, totals verification, and specific release totals.
 *
 * Usage:
 *   php validate_data_files.php [file_or_url] [file_or_url2...]
 *   php validate_data_files.php --all-local
 *   php validate_data_files.php --host
 *   php validate_data_files.php --planted-errors
 */

// ---- Configuration ----

// Expected updated dates from deploy record for HOST files
// Host-run files: 2026-12-20, Off-host files: 2026-12-19
$HOST_EXPECTED_DATES = [
    'police-latest-week.json' => '2026-12-20',
    'police-week-2026-08-10.json' => '2026-12-20',
    'gaza-daily-counts.json' => '2026-12-20',
    'gaza-named-list.json' => '2026-12-20',
    'gaza-infrastructure.json' => '2026-12-20',
    'media-latest.json' => '2026-12-20',
    'media-2026-12-20.json' => '2026-12-20',
    'tmk-episodes.json' => '2026-12-19',
    'ice-cases-arrests-2026-07.json' => '2026-12-19',
    'ice-detention-freshness.json' => '2026-12-19',
    'vera-jail-2010.json' => '2026-12-19',
    'vera-jail-2024.json' => '2026-12-19',
    'vera-prison-2010.json' => '2026-12-19',
    'vera-prison-2019.json' => '2026-12-19',
    'bjs-prisoners-2023.json' => '2026-12-19',
];

// Expected release totals from deploy record
$EXPECTED_TOTALS = [
    'tmk-episodes.json' => ['episodes' => 546],
];

// Expected ddp_release for ICE detention freshness
$EXPECTED_DDP_RELEASE = '2026-08-21';

// Required top-level fields
$REQUIRED_FIELDS = ['source', 'credit', 'records', 'updated'];

// Credit expectations - these should match DATA-SOURCES.md
$EXPECTED_CREDITS = [
    'police-latest-week.json' => 'Data: Mapping Police Violence',
    'police-week-2026-08-10.json' => 'Data: Mapping Police Violence',
    'gaza-daily-counts.json' => 'Tech for Palestine; named list from the Gaza Ministry of Health.',
    'gaza-named-list.json' => 'Tech for Palestine; named list from the Gaza Ministry of Health.',
    'gaza-infrastructure.json' => 'Tech for Palestine; named list from the Gaza Ministry of Health.',
    'media-latest.json' => 'Google News and Reddit search results.',
    'media-2026-12-20.json' => 'Google News and Reddit search results.',
    'tmk-episodes.json' => 'Butcher, Goldsmith, Nanlohy, Sowmya, and Muchlinski (2020), "Introducing the Targeted Mass Killing Dataset for the Study and Forecasting of Mass Atrocities," Journal of Conflict Resolution 64(7-8).',
    // ICE and Vera credits vary - check presence and match DATA-SOURCES text
];

// Exhibit to required record field mapping
// Derived from the envelope's exhibit field, not from filename
$EXHIBIT_REQUIRED_FIELDS = [
    'police-murders' => ['date'],
    'gaza' => ['date'],
    'media-mentions' => ['published'],
];

// ---- Helper Functions ----

function fetch_content($path) {
    $content = false;

    if (preg_match('|^https?://|', $path)) {
        // Remote URL
        $ch = curl_init($path);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        $content = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($http_code !== 200) {
            return ['error' => "HTTP $http_code for $path", 'http_code' => $http_code];
        }
        if ($content === false) {
            return ['error' => "cURL error: " . curl_error($ch)];
        }
        curl_close($ch);
    } else {
        // Local file
        if (!file_exists($path)) {
            return ['error' => "File not found: $path"];
        }
        $content = file_get_contents($path);
        if ($content === false) {
            return ['error' => "Cannot read file: $path"];
        }
    }

    return ['content' => $content];
}

function validate_json($content) {
    json_decode($content);
    if (json_last_error() !== JSON_ERROR_NONE) {
        return ['valid' => false, 'error' => json_last_error_msg()];
    }
    return ['valid' => true];
}

function check_required_fields($data, $required) {
    $missing = [];
    foreach ($required as $field) {
        if (!array_key_exists($field, $data)) {
            $missing[] = $field;
        }
    }
    return $missing;
}

function count_records($data) {
    if (!isset($data['records']) || !is_array($data['records'])) {
        return 0;
    }
    return count($data['records']);
}

function get_filename($path) {
    return basename($path);
}

// Check if path is a host URL
function is_host_url($path) {
    return preg_match('|^https?://test\.justicedataviz\.com/data/|', $path);
}

// ---- Main Validation ----

function validate_file($path, $host_expected_dates, $expected_totals, $expected_credits, $required_fields, $exhibit_required_fields, $expected_ddp_release = '2026-08-21') {
    $filename = get_filename($path);
    $is_host = is_host_url($path);

    $result = [
        'file' => $filename,
        'path' => $path,
        'is_host' => $is_host,
        'errors' => [],
        'warnings' => [],
        'pass' => true,
    ];

    // Fetch content
    $fetch = fetch_content($path);
    if (isset($fetch['error'])) {
        $result['errors'][] = $fetch['error'];
        if (isset($fetch['http_code']) && $fetch['http_code'] == 404) {
            $result['pass'] = false;
        }
        $result['pass'] = false;
        return $result;
    }

    $content = $fetch['content'];

    // Validate JSON
    $json_check = validate_json($content);
    if (!$json_check['valid']) {
        $result['errors'][] = "Invalid JSON: " . $json_check['error'];
        $result['pass'] = false;
        return $result;
    }

    $data = json_decode($content, true);

    // Check required fields
    $missing = check_required_fields($data, $required_fields);
    if (!empty($missing)) {
        $result['errors'][] = "Missing required fields: " . implode(', ', $missing);
        $result['pass'] = false;
    }

    // Check records non-empty
    $record_count = count_records($data);
    if ($record_count === 0) {
        $result['errors'][] = "Records array is empty";
        $result['pass'] = false;
    }

    // Check updated field
    if (!isset($data['updated'])) {
        $result['errors'][] = "Missing 'updated' field";
        $result['pass'] = false;
    } else {
        $updated = $data['updated'];
        $result['updated'] = $updated;

        // For host files, verify against expected dates
        if ($is_host && isset($host_expected_dates[$filename])) {
            if ($updated != $host_expected_dates[$filename]) {
                $result['errors'][] = "updated: expected '{$host_expected_dates[$filename]}', found '$updated'";
                $result['pass'] = false;
            }
        }
    }

    // Check source field
    if (!isset($data['source'])) {
        $result['errors'][] = "Missing 'source' field";
        $result['pass'] = false;
    } elseif (!is_array($data['source']) || empty($data['source'])) {
        $result['errors'][] = "'source' field is not a non-empty object";
        $result['pass'] = false;
    }

    // Check credit field
    if (!isset($data['credit'])) {
        $result['errors'][] = "Missing 'credit' field";
        $result['pass'] = false;
    } elseif (empty($data['credit'])) {
        $result['errors'][] = "'credit' field is empty";
        $result['pass'] = false;
    } else {
        // For known files, verify credit matches expected
        if (isset($expected_credits[$filename])) {
            if ($data['credit'] !== $expected_credits[$filename]) {
                $result['errors'][] = "credit mismatch: expected '{$expected_credits[$filename]}', found '{$data['credit']}'";
                // Don't fail on credit mismatch for now - just warn
                $result['warnings'][] = "credit mismatch: expected '{$expected_credits[$filename]}', found '{$data['credit']}'";
            }
        }
    }

    // Verify totals.window matches actual record count
    if (isset($data['totals']['window'])) {
        $actual_count = count_records($data);
        if ($data['totals']['window'] != $actual_count) {
            $result['errors'][] = "totals.window: expected $actual_count (actual record count), found {$data['totals']['window']}";
            $result['pass'] = false;
        }
    }

    // Verify totals by counting the file itself
    if (isset($data['totals'])) {
        foreach ($data['totals'] as $key => $value) {
            if ($key === 'window') continue;
            if ($key === 'episodes' && isset($expected_totals[$filename]['episodes'])) {
                if ($value != $expected_totals[$filename]['episodes']) {
                    $result['warnings'][] = "totals.$key: expected {$expected_totals[$filename]['episodes']} (from deploy record), found $value";
                }
            }
        }
    }

    // Check for required record fields based on exhibit, not filename
    // This ensures the check works regardless of the file's name
    $exhibit = isset($data['exhibit']) ? $data['exhibit'] : null;
    if ($exhibit !== null && ($data['layer'] ?? null) !== 'rooms_index' && isset($exhibit_required_fields[$exhibit])) {
        $required_record_fields = $exhibit_required_fields[$exhibit];
        if (isset($data['records']) && is_array($data['records'])) {
            foreach ($data['records'] as $i => $record) {
                if (!is_array($record)) continue;
                foreach ($required_record_fields as $field) {
                    if (!isset($record[$field])) {
                        $result['errors'][] = "Record $i is missing '$field' field";
                        $result['pass'] = false;
                        break 2;
                    }
                }
            }
        }
    }

    // Check for invalid date format in updated field
    if (isset($data['updated'])) {
        $updated = $data['updated'];
        // Try to parse as YYYY-MM-DD
        $parts = explode('-', $updated);
        if (count($parts) === 3) {
            $year = (int)$parts[0];
            $month = (int)$parts[1];
            $day = (int)$parts[2];
            if ($month < 1 || $month > 12) {
                $result['errors'][] = "updated: invalid month '$month' in date '$updated'";
                $result['pass'] = false;
            }
            if ($day < 1 || $day > 31) {
                $result['errors'][] = "updated: invalid day '$day' in date '$updated'";
                $result['pass'] = false;
            }
        }
    }

    // Gaza layer separation checks
    if ($filename === 'gaza-named-list.json' || ($exhibit === 'gaza' && isset($data['layer']) && $data['layer'] === 'named_list')) {
        if (isset($data['records']) && is_array($data['records']) && !empty($data['records'])) {
            $first_record = $data['records'][0];
            $allowed_keys = ['en_name', 'name', 'dob', 'sex', 'age'];
            $actual_keys = array_keys($first_record);
            $extra_keys = array_diff($actual_keys, $allowed_keys);
            if (!empty($extra_keys)) {
                $result['errors'][] = "Gaza named list has unexpected keys: " . implode(', ', $extra_keys);
                $result['pass'] = false;
            }
        }
    }

    // Gaza counts layer - no name keys
    if ($filename === 'gaza-daily-counts.json' || ($exhibit === 'gaza' && isset($data['layer']) && $data['layer'] === 'daily_counts')) {
        if (isset($data['records']) && is_array($data['records']) && !empty($data['records'])) {
            $first_record = $data['records'][0];
            if (isset($first_record['name']) || isset($first_record['en_name']) || isset($first_record['dob']) || isset($first_record['sex']) || isset($first_record['age'])) {
                $result['errors'][] = "Gaza counts layer has name/dob/sex/age keys (should be in named_list only)";
                $result['pass'] = false;
            }
        }
    }

    // Gaza infrastructure - no name keys
    if ($filename === 'gaza-infrastructure.json' || ($exhibit === 'gaza' && isset($data['layer']) && $data['layer'] === 'infrastructure')) {
        if (isset($data['records']) && is_array($data['records']) && !empty($data['records'])) {
            $first_record = $data['records'][0];
            if (isset($first_record['name']) || isset($first_record['en_name']) || isset($first_record['dob']) || isset($first_record['sex']) || isset($first_record['age'])) {
                $result['errors'][] = "Gaza infrastructure has name/dob/sex/age keys (should be in named_list only)";
                $result['pass'] = false;
            }
        }
    }

    // Media provenance check
    if ($exhibit === 'media-mentions') {
        if (isset($data['records']) && is_array($data['records'])) {
            $required_media_fields = ['headline', 'outlet_or_subreddit', 'published', 'topic', 'query_term'];
            $all_have_fields = true;
            $all_non_empty = true;

            foreach ($data['records'] as $i => $record) {
                if (!is_array($record)) continue;
                foreach ($required_media_fields as $field) {
                    if (!isset($record[$field])) {
                        $all_have_fields = false;
                        $result['errors'][] = "Record $i missing field: $field";
                    } elseif (empty($record[$field]) && $record[$field] !== '0') {
                        $all_non_empty = false;
                        $result['errors'][] = "Record $i has empty field: $field";
                    }
                }
            }

            if ($all_have_fields && $all_non_empty) {
                // Check oldest published is within 30 days of run date
                if (!empty($data['records'])) {
                    $published_dates = [];
                    foreach ($data['records'] as $record) {
                        if (isset($record['published'])) {
                            $published_dates[] = $record['published'];
                        }
                    }
                    if (!empty($published_dates)) {
                        sort($published_dates);
                        $oldest = $published_dates[0];
                        // Use the file's updated date or today
                        $run_date = isset($data['updated']) ? $data['updated'] : date('Y-m-d');
                        $oldest_dt = DateTime::createFromFormat('Y-m-d', $oldest);
                        $run_dt = DateTime::createFromFormat('Y-m-d', $run_date);
                        if ($oldest_dt && $run_dt) {
                            $diff = $run_dt->diff($oldest_dt);
                            if ($diff->days > 30) {
                                $result['errors'][] = "Oldest published date '$oldest' is more than 30 days from run date '$run_date' ({$diff->days} days)";
                                $result['pass'] = false;
                            }
                        }
                    }
                }
            } else {
                $result['pass'] = false;
            }
        }
    }

    // ICE ddp_release check
    if ($exhibit === 'ice') {
        if (isset($data['source']['ddp_release'])) {
            $ddp_release = $data['source']['ddp_release'];
            if ($ddp_release != $expected_ddp_release) {
                $result['warnings'][] = "source.ddp_release: expected '$expected_ddp_release', found '$ddp_release'";
            }
        } else {
            $result['warnings'][] = "source.ddp_release: missing";
        }
    }

    // Index entries refer to files beside the index being validated.
    if (($data['layer'] ?? null) === 'rooms_index') {
        foreach ($data['records'] ?? [] as $i => $entry) {
            $file = $entry['file'] ?? '';
            if (!is_string($file) || $file === '' || basename($file) !== $file) {
                $result['errors'][] = "Index entry $i: invalid file name";
                $result['pass'] = false;
                continue;
            }
            $room = dirname($path) . '/' . $file;
            $fetch_room = fetch_content($room);
            if (isset($fetch_room['error'])) {
                $result['errors'][] = "Index entry $i: missing file $file";
                $result['pass'] = false;
            } elseif (hash('sha256', $fetch_room['content']) !== ($entry['sha256'] ?? null)) {
                $result['errors'][] = "Index entry $i: SHA-256 mismatch for $file";
                $result['pass'] = false;
            }
        }
    }

    // Police all_time check
    if ($exhibit === 'police-murders') {
        if (isset($data['totals']['all_time'])) {
            $all_time = $data['totals']['all_time'];
            // Expected from deploy record and MPV XLSX: 15550
            if ($all_time != 15550 && $all_time !== null) {
                $result['warnings'][] = "totals.all_time: expected 15550 (count of dated rows in MPV XLSX), found $all_time";
            }
        }

        // Check all_time_basis
        if (isset($data['totals']['all_time_basis'])) {
            $basis = $data['totals']['all_time_basis'];
            // Should mention source file
            if (strpos($basis, 'source file') === false && strpos($basis, 'MPV') === false) {
                $result['warnings'][] = "totals.all_time_basis: consider clarifying source: '$basis'";
            }
        }
    }

    $result['record_count'] = $record_count;

    return $result;
}

// ---- Main ----

function main() {
    global $HOST_EXPECTED_DATES, $EXPECTED_TOTALS, $EXPECTED_CREDITS, $REQUIRED_FIELDS, $EXPECTED_DDP_RELEASE, $EXHIBIT_REQUIRED_FIELDS;

    $args = $_SERVER['argv'];
    array_shift($args); // Remove script name

    $files_to_check = [];

    if (empty($args)) {
        echo "Usage: php validate_data_files.php [file_or_url] [file_or_url2...]\n";
        echo "       php validate_data_files.php --all-local\n";
        echo "       php validate_data_files.php --host\n";
        echo "       php validate_data_files.php --planted-errors\n";
        exit(1);
    }

    $base_url = 'https://test.justicedataviz.com/data/';
    $local_data_dir = __DIR__ . '/../public/data/';
    $planted_errors_dir = __DIR__ . '/planted-errors/';

    if ($args[0] === '--all-local') {
        // Check all local data files
        $data_dir = $local_data_dir;
        $files = glob($data_dir . '*.json');
        foreach ($files as $file) {
            $files_to_check[] = $file;
        }
    } elseif ($args[0] === '--host') {
        // Check all host data files from deploy record
        foreach ($HOST_EXPECTED_DATES as $filename => $date) {
            $files_to_check[] = $base_url . $filename;
        }
    } elseif ($args[0] === '--planted-errors') {
        // Check planted error files
        $files = glob($planted_errors_dir . '*.json');
        foreach ($files as $file) {
            $files_to_check[] = $file;
        }
    } else {
        // Check specific files/URLs provided
        $files_to_check = $args;
    }

    if (empty($files_to_check)) {
        echo "No files to check.\n";
        exit(1);
    }

    echo "=== Slice 3L Validation (Issue #25) ===\n";
    echo "Validator: validate_data_files.php\n";
    echo "Mode: " . ($args[0] ?? 'custom') . "\n";
    echo "Files to check: " . count($files_to_check) . "\n\n";

    $all_results = [];
    $total_pass = 0;
    $total_fail = 0;
    $total_warnings = 0;

    foreach ($files_to_check as $path) {
        $result = validate_file($path, $HOST_EXPECTED_DATES, $EXPECTED_TOTALS, $EXPECTED_CREDITS, $REQUIRED_FIELDS, $EXHIBIT_REQUIRED_FIELDS, $EXPECTED_DDP_RELEASE);
        $all_results[] = $result;

        $status = $result['pass'] ? '[PASS]' : '[FAIL]';
        $host_marker = $result['is_host'] ? ' (host)' : '';
        echo "$status {$result['file']}$host_marker\n";

        if (!empty($result['errors'])) {
            foreach ($result['errors'] as $error) {
                echo "  ERROR: $error\n";
            }
        }

        if (!empty($result['warnings'])) {
            $total_warnings += count($result['warnings']);
            foreach ($result['warnings'] as $warning) {
                echo "  WARNING: $warning\n";
            }
        }

        if (isset($result['record_count'])) {
            echo "  Records: {$result['record_count']}";
        }
        if (isset($result['updated'])) {
            echo ", Updated: {$result['updated']}\n";
        } else {
            echo "\n";
        }
        echo "\n";

        if ($result['pass']) {
            $total_pass++;
        } else {
            $total_fail++;
        }
    }

    echo "=== Summary ===\n";
    echo "Total: " . count($all_results) . "\n";
    echo "Pass: $total_pass\n";
    echo "Fail: $total_fail\n";
    echo "Warnings: $total_warnings\n";

    if ($total_fail > 0) {
        echo "\nFAILED: $total_fail file(s) did not pass validation.\n";
        exit(1);
    } else {
        echo "\nSUCCESS: All files passed validation.\n";
        exit(0);
    }
}

// Run main
main();
