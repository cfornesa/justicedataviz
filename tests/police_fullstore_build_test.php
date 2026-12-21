<?php
declare(strict_types=1);

/**
 * Slice 7B — Full-source store build (Issue #71).
 *
 * Fixture checks:
 *   1. Every dated row of the fixture appears in exactly one week file of the
 *      candidate pull; the index totals equal a direct count of the fixture.
 *   2. A photo step stopped part way (simulated kill after one photo) leaves
 *      only the cache; a restart does not refetch the cached photo and
 *      reaches the same result as an uninterrupted build.
 *   3. A corrupt or truncated source replaces nothing: no existing pull, no
 *      approved store file, and no public file changes. A short pull is
 *      written as a candidate and flagged in the manifest, with the diff
 *      counts against the approved store.
 *
 * No run touches the repo's public directory and no run reaches the network.
 */

require_once dirname(__DIR__) . '/scripts/build_police_data.php';
require_once dirname(__DIR__) . '/lib/pipeline.php';

$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/jdv-fullstore-' . bin2hex(random_bytes(8));
mkdir($tmp);
$checks = 0;

function check(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}

function passed(string $message): void
{
    global $checks;
    echo 'PASS ' . ++$checks . ": $message\n";
}

function hashes(string $dir, bool $skipStatus = false): array
{
    if (!is_dir($dir)) return [];
    $out = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $name = substr($f->getPathname(), strlen($dir) + 1);
        if ($skipStatus && str_starts_with($name, 'status/')) continue;
        $out[$name] = hash_file('sha256', $f->getPathname());
    }
    ksort($out);
    return $out;
}

function remove_tree(string $dir): void
{
    if (!is_dir($dir)) return;
    foreach (new FilesystemIterator($dir) as $f) {
        if ($f->isDir() && !$f->isLink()) remove_tree($f->getPathname());
        else unlink($f->getPathname());
    }
    rmdir($dir);
}

function cli(string $script, array $args): array
{
    global $root;
    $cmd = array_merge([PHP_BINARY, "$root/scripts/$script"], $args);
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
    if (!is_resource($proc)) throw new RuntimeException('Cannot start PHP');
    $text = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    return [proc_close($proc), $text];
}

/** Independent scan of a fixture CSV: record keys, dated rows, undated rows. */
function direct_scan(string $path): array
{
    $fh = fopen($path, 'rb');
    if ($fh === false) throw new RuntimeException('Cannot open fixture');
    $headers = fgetcsv($fh, 0, ',', '"', '\\');
    if (!is_array($headers)) throw new RuntimeException('Fixture has no header');
    $headers[0] = ltrim((string) $headers[0], "\xEF\xBB\xBF");
    $idx = [];
    foreach ($headers as $i => $name) $idx[trim((string) $name)] = (int) $i;
    $keys = [];
    $dated = 0;
    $undated = 0;
    while (($row = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
        $get = static function (string $field) use ($row, $idx): string {
            return trim((string) ($row[$idx[$field]] ?? ''));
        };
        $blank = true;
        foreach ($idx as $i) {
            if (trim((string) ($row[$i] ?? '')) !== '') { $blank = false; break; }
        }
        if ($blank) continue;
        $raw = $get('date');
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $raw, new DateTimeZone('UTC'));
        if ($dt === false || $dt->format('Y-m-d') !== $raw) {
            $undated++;
            continue;
        }
        $key = hash('sha256', implode("\n", [$get('name'), $raw, $get('city'), $get('state'), $get('article_url')]));
        $keys[$key] = ($keys[$key] ?? 0) + 1;
        $dated++;
    }
    fclose($fh);
    ksort($keys);
    return ['keys' => $keys, 'dated' => $dated, 'undated' => $undated];
}

function record_key_of(object $record): string
{
    return hash('sha256', implode("\n", [
        (string) $record->name, (string) $record->date, (string) $record->city,
        (string) $record->state, (string) $record->article_url,
    ]));
}

try {
    $repoBefore = hashes("$root/public");

    // Offline fixtures built from the committed approved week.
    $committed = jdv_json(file_get_contents("$root/public/data/police-latest-week.json"));
    $fields = ['name', 'age', 'race', 'gender', 'image_url', 'date', 'city', 'state', 'officers', 'article_url'];
    $rows = [];
    foreach ($committed->records as $record) {
        $row = [];
        foreach ($fields as $field) $row[$field] = (string) ($record->$field ?? '');
        $rows[] = $row;
    }
    $images = [];
    $markerUrl = null;
    foreach ($committed->records as $record) {
        if (property_exists($record, 'image_cached')) {
            $images[(string) $record->image_url] = $root . '/public' . (string) $record->image_cached;
            if ($markerUrl === null) $markerUrl = (string) $record->image_url;
        }
    }
    check(count($images) > 0, 'Committed local photos missing');

    $extra = static function (array $override) use ($fields): array {
        return array_merge(array_fill_keys($fields, ''), $override);
    };
    $rows[] = $extra(['name' => 'Early fixture', 'date' => '2026-08-03', 'city' => 'Fixture city',
        'state' => 'TX', 'article_url' => 'https://example.test/early']);
    $rows[] = $extra(['name' => 'Sunday fixture', 'date' => '2026-08-09', 'city' => 'Fixture city',
        'state' => 'TX', 'article_url' => 'https://example.test/sunday']);
    $rows[] = $extra(['name' => 'Fixture marker', 'date' => '2026-08-17', 'city' => 'Fixture city',
        'state' => 'TX', 'article_url' => 'https://example.test/marker', 'image_url' => $markerUrl]);
    $rows[] = $extra(['name' => 'Undated fixture', 'article_url' => 'https://example.test/undated']);
    $rows[] = $extra(['name' => 'Bad date fixture', 'date' => 'not a date', 'article_url' => 'https://example.test/bad']);

    $writeCsv = static function (string $path, array $outRows) use ($fields): void {
        $fh = fopen($path, 'w');
        fputcsv($fh, $fields, ',', '"', '');
        foreach ($outRows as $row) fputcsv($fh, array_map(static fn($k) => $row[$k] ?? '', $fields), ',', '"', '');
        fclose($fh);
    };
    $fixture = "$tmp/fixture.csv";
    $writeCsv($fixture, $rows);
    $direct = direct_scan($fixture);

    $localCache = static function (string $url, string $dir) use ($images): ?string {
        if (!isset($images[$url])) return null;
        $name = basename($images[$url]);
        if (!is_dir($dir)) mkdir($dir, 0700, true);
        copy($images[$url], "$dir/$name");
        return "/data/img/police/$name";
    };

    $live = "$tmp/live";
    $pending = "$tmp/pending";
    mkdir($live);
    mkdir($pending);

    // ---- Check 1: fixture build places every dated row exactly once ----
    $beforeLive = hashes($live, true);
    $result = jdv_build_police_data($fixture, "$live/police-latest-week.json", $pending, $localCache);
    $pullDir = $result['pull_dir'];
    check(is_dir($pullDir) && is_file("$pullDir/index.json") && is_file("$pullDir/manifest.json"), 'Pull directory incomplete');
    check(preg_match('~pull-[a-f0-9]{16}$~D', $pullDir) === 1 && basename($pullDir) === $result['pull_id'], 'Pull id shape');

    $weekFiles = glob("$pullDir/police-week-*.json") ?: [];
    check(count($weekFiles) === 3, 'Expected three week files');
    $spec = jdv_shape('police-murders');
    $actual = [];
    $weekCounts = [];
    $photoReferences = 0;
    foreach ($weekFiles as $weekFile) {
        $week = jdv_json(file_get_contents($weekFile));
        jdv_validate($week, 'police-murders', $spec, $week->updated);
        check(($week->content_sha256 ?? null) === jdv_police_hash($week->coverage, $week->records), 'Week content hash');
        $start = $week->coverage->start;
        check(gmdate('N', strtotime("$start UTC")) === '1'
            && gmdate('Y-m-d', strtotime("$start +6 days UTC")) === $week->coverage->end, 'Week is Monday to Sunday');
        foreach ($week->records as $record) {
            check($record->date >= $start && $record->date <= $week->coverage->end, 'Record outside its week');
            $key = record_key_of($record);
            $actual[$key] = ($actual[$key] ?? 0) + 1;
            if (property_exists($record, 'image_cached')) {
                check(preg_match('~^/data/img/police/[a-f0-9]{40}\.(jpg|png|webp)$~D', $record->image_cached) === 1
                    && is_file($pending . '/img/' . basename($record->image_cached)), 'Cached photo missing');
                $photoReferences++;
            }
        }
        $weekCounts[$start] = count($week->records);
    }
    ksort($actual);
    check($actual === $direct['keys'], 'Every dated fixture row in exactly one week file');
    check($weekCounts === ['2026-08-03' => 2, '2026-08-10' => 20, '2026-08-17' => 1], 'Week grouping');
    check($photoReferences === 4, 'Four records reference the three distinct photos');

    $index = jdv_json(file_get_contents("$pullDir/index.json"));
    check($index->totals->records === $direct['dated'] && $index->totals->records === count($actual) + 0
        && $index->totals->records === array_sum(array_column($index->records, 'count'))
        && $index->totals->weeks === 3 && count($index->records) === 3, 'Index totals equal a direct count');
    $last = null;
    foreach ($index->records as $entry) {
        check(($last === null || $entry->week_start < $last)
            && hash_file('sha256', "$pullDir/{$entry->file}") === $entry->sha256, 'Index order or hash');
        $week = jdv_json(file_get_contents("$pullDir/{$entry->file}"));
        check(($week->content_sha256 ?? null) === $entry->pull_sha256, 'Index pull hash');
        $last = $entry->week_start;
    }

    $manifest = jdv_json(file_get_contents("$pullDir/manifest.json"));
    $bytes = 0;
    foreach ((array) $manifest->files as $name => $hash) {
        check(is_string($hash) && hash_file('sha256', "$pullDir/$name") === $hash, "Manifest hash for $name");
        $bytes += filesize("$pullDir/$name");
    }
    check($manifest->counts->records === $direct['dated'] && $manifest->counts->records === $index->totals->records
        && $manifest->counts->undated === $direct['undated'] && $manifest->counts->undated === 2
        && $manifest->counts->weeks === 3, 'Manifest counts');
    check($manifest->source->max_incident_date === '2026-08-17' && $manifest->coverage->start === '2026-08-03'
        && $manifest->coverage->end === '2026-08-17', 'Manifest coverage');
    check($manifest->diff->approved_records === 0 && $manifest->diff->added === $direct['dated']
        && $manifest->diff->removed === 0 && $manifest->diff->changed === 0
        && $manifest->diff->short_pull === false, 'Manifest diff against empty approved store');
    check($manifest->photos->count === 3 && $manifest->photos->fetched === 3 && $manifest->photos->failed === 0,
        'Manifest photos');
    check($manifest->total_bytes === $bytes && count((array) $manifest->files) === 4, 'Manifest bytes and file list');
    check(count(glob("$pending/img/*") ?: []) === 3, 'Photo cache holds the distinct photos');
    check(hashes($live, true) === $beforeLive && !is_dir("$live/img"), 'Live store unchanged');
    $status = jdv_status_read($live, 'police-murders');
    check($status->state === 'stale' && $status->stale_reason === 'source_behind'
        && $status->source_newest === '2026-08-17', 'Status behind an old fixture source');
    passed('check 1: every dated row in exactly one week file; index and manifest totals equal the direct count');

    // CLI success path with no photo URLs (offline by construction).
    $plainRows = array_map(static function (array $row): array {
        $row['image_url'] = '';
        return $row;
    }, $rows);
    $plain = "$tmp/plain.csv";
    $writeCsv($plain, $plainRows);
    $plainBefore = hashes($pending);
    [$code, $out] = cli('build_police_data.php', ["--source=$plain", "--output=$live/police-latest-week.json", "--pending=$pending"]);
    check($code === 0 && str_contains($out, 'Wrote pull pull-') && str_contains($out, '23 records in 3 weeks')
        && str_contains($out, '2 undated') && str_contains($out, 'photos 0 (fetched 0, failed 0)')
        && str_contains($out, 'short_pull=no'), 'CLI success line');
    check(count(glob("$pending/pulls/pull-*") ?: []) === 2 && hashes($pending) !== $plainBefore, 'CLI pull written beside the first');
    passed('CLI build: exit 0, pull line, no-photo source');

    // ---- Check 2: stop the photo step, restart, no refetch, same result ----
    $pending2 = "$tmp/pending2";
    $live2 = "$tmp/live2";
    mkdir($pending2);
    mkdir($live2);
    $served = 0;
    $firstUrl = null;
    $killCache = static function (string $url, string $dir) use ($localCache, &$served, &$firstUrl): ?string {
        if ($served >= 1) throw new Error('simulated kill of the photo step');
        $served++;
        $firstUrl = $url;
        return $localCache($url, $dir);
    };
    $aborted = false;
    try {
        jdv_build_police_data($fixture, "$live2/police-latest-week.json", $pending2, $killCache);
    } catch (Error $e) {
        $aborted = true;
    }
    check($aborted, 'Killed photo step did not abort the build');
    check(!is_dir("$pending2/pulls") || glob("$pending2/pulls/*") === [], 'Killed run wrote no pull');
    check(count(glob("$pending2/img/*") ?: []) === 1, 'Killed run left exactly one cached photo');
    $status2 = jdv_status_read($live2, 'police-murders');
    check($status2->state === 'stale' && $status2->stale_reason === 'failed_pull', 'Killed run status');
    $calls = [];
    $restartCache = static function (string $url, string $dir) use ($localCache, &$calls): ?string {
        $calls[$url] = ($calls[$url] ?? 0) + 1;
        return $localCache($url, $dir);
    };
    $restart = jdv_build_police_data($fixture, "$live2/police-latest-week.json", $pending2, $restartCache);
    check(($calls[$firstUrl] ?? 0) === 0 && array_sum($calls) === 2, 'Restart refetched a cached photo');
    check($restart['photos_fetched'] === 2 && $restart['photos_failed'] === 0 && $restart['photos'] === 3,
        'Restart photo counts');
    $pending3 = "$tmp/pending3";
    $live3 = "$tmp/live3";
    mkdir($pending3);
    mkdir($live3);
    $control = jdv_build_police_data($fixture, "$live3/police-latest-week.json", $pending3, $localCache);
    check($control['photos_fetched'] === 3 && $control['photos'] === 3, 'Control photo counts');
    check($restart['pull_id'] === $control['pull_id'] && $restart['pull_id'] === $result['pull_id'],
        'Same source content gives the same pull id');
    $contentHashes = static function (string $dir): array {
        $index = jdv_json(file_get_contents("$dir/index.json"));
        $out = [];
        foreach ($index->records as $entry) $out[$entry->week_start] = $entry->pull_sha256;
        ksort($out);
        return $out;
    };
    check($contentHashes($restart['pull_dir']) === $contentHashes($control['pull_dir'])
        && $contentHashes($control['pull_dir']) === $contentHashes($result['pull_dir']), 'Restart result differs from control');
    check($restart['records'] === $control['records'] && $restart['undated'] === $control['undated']
        && $restart['photos'] === $control['photos'] && $restart['added'] === $control['added'], 'Restart counts differ');
    passed('check 2: killed photo step leaves only the cache; restart fetches only the missing photos; same result');

    // ---- Check 3: corrupt and truncated source replace nothing ----
    // Seed the approved store from the committed approved week, as the gate arranges it.
    $approvedWeek = '2026-08-10';
    check(copy("$root/public/data/police-latest-week.json", "$live/police-week-$approvedWeek.json"), 'Approved week seed');
    $approvedData = jdv_json(file_get_contents("$live/police-week-$approvedWeek.json"));
    $roomsSpec = jdv_shape('police-rooms');
    $now = jdv_now();
    $approvedIndex = jdv_envelope('police-murders', $roomsSpec, [
        'source' => (object) ['name' => 'Mapping Police Violence', 'url' => 'https://mappingpoliceviolence.org/', 'release' => null],
        'credit' => 'Data: Mapping Police Violence',
        'coverage' => (object) ['start' => $approvedWeek, 'end' => $approvedData->coverage->end],
        'totals' => (object) ['rooms' => 1, 'records' => count($approvedData->records)],
        'records' => [(object) [
            'week_start' => $approvedWeek, 'week_end' => $approvedData->coverage->end, 'month' => '2026-08',
            'file' => "police-week-$approvedWeek.json", 'count' => count($approvedData->records),
            'sha256' => hash_file('sha256', "$live/police-week-$approvedWeek.json"),
            'pull_sha256' => jdv_police_hash($approvedData->coverage, $approvedData->records),
            'approved_at' => $now, 'revision' => 1, 'previous_sha256' => null, 'photos_withheld' => 0,
        ]],
    ], $now);
    jdv_validate($approvedIndex, 'police-murders', $roomsSpec, substr($now, 0, 10));
    file_put_contents("$live/police-rooms.json", json_encode($approvedIndex, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    $approvedKeys = [];
    foreach ($approvedData->records as $record) $approvedKeys[record_key_of($record)] = true;

    $beforePending = hashes($pending);
    $beforeLive = hashes($live, true);

    file_put_contents("$tmp/corrupt.xlsx", "PK\x03\x04" . str_repeat('not-a-zip-archive-', 64));
    [$code, $out] = cli('build_police_data.php', ["--source=$tmp/corrupt.xlsx", "--output=$live/police-latest-week.json", "--pending=$pending"]);
    check($code === 1 && str_contains($out, 'ERROR:'), 'Corrupt source accepted');
    check(hashes($pending) === $beforePending, 'Corrupt run changed the pending store');
    check(hashes($live, true) === $beforeLive, 'Corrupt run changed live data');
    check(jdv_status_read($live, 'police-murders')->stale_reason === 'failed_pull', 'Corrupt run status');

    $truncated = "$tmp/truncated.csv";
    $fh = fopen($truncated, 'w');
    fputcsv($fh, $fields, ',', '"', '');
    foreach (array_slice($rows, 0, 9) as $row) fputcsv($fh, array_map(static fn($k) => $row[$k] ?? '', $fields), ',', '"', '');
    fwrite($fh, 'Half row,2026-08-1');
    fclose($fh);
    $truncatedScan = direct_scan($truncated);
    check($truncatedScan['dated'] === 9 && $truncatedScan['undated'] === 1, 'Truncated fixture scan');
    $truncatedResult = jdv_build_police_data($truncated, "$live/police-latest-week.json", $pending, $localCache);
    $oldEntries = [];
    foreach ($beforePending as $name => $hash) {
        if (str_starts_with($name, 'pulls/' . $result['pull_id'] . '/')) $oldEntries[$name] = $hash;
    }
    $afterEntries = [];
    foreach (hashes($pending) as $name => $hash) {
        if (str_starts_with($name, 'pulls/' . $result['pull_id'] . '/')) $afterEntries[$name] = $hash;
    }
    check($oldEntries === $afterEntries && $afterEntries !== [], 'Truncated run replaced the earlier pull');
    check(hashes($live, true) === $beforeLive, 'Truncated run changed live data');
    check($truncatedResult['pull_id'] !== $result['pull_id'], 'Truncated pull shares a pull id');
    $truncatedManifest = jdv_json(file_get_contents($truncatedResult['pull_dir'] . '/manifest.json'));
    check($truncatedManifest->counts->records === 9 && $truncatedManifest->counts->undated === 1
        && $truncatedManifest->counts->weeks === 1, 'Truncated manifest counts');
    $truncatedKeys = array_keys($truncatedScan['keys']);
    $expectedAdded = count(array_diff($truncatedKeys, array_keys($approvedKeys)));
    $expectedRemoved = count(array_diff(array_keys($approvedKeys), $truncatedKeys));
    check($truncatedManifest->diff->approved_records === 20
        && $truncatedManifest->diff->added === $expectedAdded
        && $truncatedManifest->diff->removed === $expectedRemoved
        && $truncatedManifest->diff->changed === 0, 'Truncated manifest diff');
    check($truncatedManifest->diff->short_pull === true, 'Short pull not flagged');
    check($truncatedResult['photos_fetched'] === 0, 'Truncated run refetched cached photos');
    passed('check 3: corrupt source fails closed; truncated source writes a flagged candidate; nothing replaced');

    // One changed field surfaces as changed, not added or removed.
    $changedRows = $rows;
    $changedRows[0]['age'] .= ' fixture';
    $changedCsv = "$tmp/changed.csv";
    $writeCsv($changedCsv, $changedRows);
    $changed = jdv_build_police_data($changedCsv, "$live/police-latest-week.json", $pending, $localCache);
    check($changed['approved_records'] === 20 && $changed['added'] === 3
        && $changed['removed'] === 0 && $changed['changed'] === 1, 'Changed-field diff');
    check($changed['photos_fetched'] === 0 && $changed['photos'] === 3, 'Cross-run photo cache reuse');
    check($changed['pull_id'] !== $result['pull_id'] && $changed['pull_id'] !== $truncatedResult['pull_id'],
        'Changed content gives a new candidate');

    // Re-pulling identical content replaces only that candidate, in place.
    $again = jdv_build_police_data($fixture, "$live/police-latest-week.json", $pending, $localCache);
    check($again['pull_id'] === $result['pull_id'], 'Re-pull pull id');
    check($again['photos_fetched'] === 0 && $again['photos'] === 3, 'Re-pull refetched photos');
    $againManifest = jdv_json(file_get_contents($again['pull_dir'] . '/manifest.json'));
    check($againManifest->counts->records === 23 && $againManifest->counts->undated === 2
        && $againManifest->diff->approved_records === 20 && $againManifest->diff->added === 3
        && $againManifest->diff->removed === 0 && $againManifest->diff->changed === 0
        && $againManifest->diff->short_pull === false, 'Re-pull manifest');
    check(glob("$pending/pulls/.incoming-*") === [] && glob("$pending/pulls/.retired-*") === [],
        'Swap left staging directories behind');
    check(count(glob("$pending/pulls/pull-*") ?: []) === 4, 'Pull count after all runs');
    check(hashes($live, true) === $beforeLive, 'A later run changed live data');
    passed('diff: changed field counts as changed; re-pull replaces only its own candidate');

    check(hashes("$root/public") === $repoBefore, 'A run wrote into the repo public directory');
    passed('no public file written by any run');
} finally {
    remove_tree($tmp);
}
