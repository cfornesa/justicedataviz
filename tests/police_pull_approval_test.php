<?php
declare(strict_types=1);
ini_set('memory_limit', '1024M');

require_once dirname(__DIR__) . '/scripts/build_police_data.php';
require_once dirname(__DIR__) . '/scripts/approve_police_week.php';
require_once dirname(__DIR__) . '/lib/query/police-murders.php';
require_once dirname(__DIR__) . '/lib/admin/police.php';

$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/jdv-pull-approval-' . bin2hex(random_bytes(8));
mkdir($tmp, 0700);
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

function rm_tree(string $dir): void
{
    if (!is_dir($dir)) return;
    foreach (new FilesystemIterator($dir) as $f) {
        if ($f->isDir() && !$f->isLink()) rm_tree($f->getPathname());
        else @unlink($f->getPathname());
    }
    @rmdir($dir);
}

function full_copy(string $source, string $target): bool
{
    if (is_file($source)) return @copy($source, $target);
    if (!is_dir($source)) return false;
    @mkdir($target, 0700, true);
    foreach (new FilesystemIterator($source) as $f)
        if (!full_copy($f->getPathname(), $target . '/' . $f->getFilename())) return false;
    return true;
}

function snap(string $dir, bool $skipStatus = false): array
{
    $out = [];
    if (!is_dir($dir)) return $out;
    foreach (new FilesystemIterator($dir, FilesystemIterator::SKIP_DOTS) as $f) {
        if ($skipStatus && $f->getFilename() === "status" && $f->isDir() && !$f->isLink()) continue;
        $name = $f->getFilename();
        if ($f->isLink()) { $out[$name] = 'L:' . $f->getLinkTarget(); continue; }
        if ($f->isDir()) { foreach (snap($f->getPathname()) as $k => $v) $out[$name . '/' . $k] = $v; continue; }
        $out[$name] = 'F:' . hash_file('sha256', $f->getPathname());
    }
    ksort($out);
    return $out;
}

function store_records(string $live): array
{
    $out = [];
    foreach (glob("$live/police-week-*.json") ?: [] as $path) {
        $week = jdv_json(file_get_contents($path));
        foreach ($week->records as $record)
            $out[] = ['record'=>$record, 'key'=>police_record_key($record)];
    }
    return $out;
}

function photo_served(string $live, string $name): bool
{
    foreach (store_records($live) as $row)
        if (basename((string)($row['record']->image_cached ?? '')) === $name) return true;
    return false;
}

function check_photo_files(string $live, array $targets): void
{
    clearstatcache(true);
    foreach ($targets as $target)
        check(is_file("$live/img/police/" . $target['name']) === photo_served($live, $target['name']),
            'Photo file does not match published references');
}

function store_keys(array $records): array
{
    $keys = [];
    foreach ($records as $row) $keys[$row['key']] = ($keys[$row['key']] ?? 0) + 1;
    return $keys;
}

function query_full(string $live): array
{
    $params = ['exhibit'=>'police-murders', 'from'=>'2013-01-01', 'to'=>'2026-12-31'];
    $result = jdv_query_police($params + ['batch'=>1], $live);
    $rows = [];
    foreach ($result['records'] as $row) $rows[] = $row;
    for ($b = 2; $b <= $result['batch']['total']; $b++) {
        $next = jdv_query_police($params + ['batch'=>$b], $live);
        foreach ($next['records'] as $row) $rows[] = $row;
    }
    return [$result, $rows];
}

function query_count(string $live): int
{
    [$result] = query_full($live);
    return $result['match_count'];
}

function query_names(array $rows, string $name): int
{
    $n = 0;
    foreach ($rows as $row) if (($row['name'] ?? null) === $name) $n++;
    return $n;
}

function run_cli(string $script, array $args): array
{
    global $root, $tmp;
    $env = getenv();
    $env['JDV_DB_CONFIG'] = "$tmp/no-config";
    $proc = proc_open([PHP_BINARY, "$root/scripts/$script", ...$args],
        [1=>['pipe','w'], 2=>['redirect',1]], $pipes, null, $env);
    if (!is_resource($proc)) throw new RuntimeException('Cannot start PHP');
    $text = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    return [proc_close($proc), $text];
}

$server = null;
try {
    $fields = ['name','age','race','gender','image_url','date','city','state','officers','article_url'];
    $base = jdv_json(file_get_contents("$root/public/data/police-latest-week.json"));
    $rows = [];
    $images = [];
    foreach ($base->records as $record) {
        $row = [];
        foreach ($fields as $field) $row[$field] = (string)($record->$field ?? '');
        $rows[] = $row;
        if (isset($record->image_cached)) $images[$row['image_url']] = $root . '/public' . $record->image_cached;
    }
    check(count($images) === 3, 'Committed fixture photos missing');
    $photoUrls = array_keys($images);
    $extra = static function (array $override) use ($fields): array {
        return array_merge(array_fill_keys($fields, ''), $override);
    };
    $rowsA = array_merge($rows, [
        $extra(['name'=>'Early fixture', 'date'=>'2026-08-03', 'city'=>'Fixture city', 'state'=>'TX',
            'article_url'=>'https://example.test/early', 'image_url'=>$photoUrls[0]]),
        $extra(['name'=>'Sunday fixture', 'date'=>'2026-08-09', 'city'=>'Fixture city', 'state'=>'TX',
            'article_url'=>'https://example.test/sunday']),
        $extra(['name'=>'Fixture marker', 'date'=>'2026-08-17', 'city'=>'Fixture city', 'state'=>'TX',
            'article_url'=>'https://example.test/marker', 'image_url'=>$photoUrls[1]]),
    ]);
    $writeCsv = static function (string $path, array $outRows) use ($fields): void {
        $fh = fopen($path, 'w');
        fputcsv($fh, $fields, ',', '"', '');
        foreach ($outRows as $row) fputcsv($fh, array_map(static fn($k) => $row[$k] ?? '', $fields), ',', '"', '');
        fclose($fh);
    };
    $localCache = static function (string $url, string $dir) use ($images): ?string {
        if (!isset($images[$url])) return null;
        $name = basename($images[$url]);
        if (!is_dir($dir)) mkdir($dir, 0700, true);
        copy($images[$url], "$dir/$name");
        return "/data/img/police/$name";
    };
    $photoTargets = [];
    foreach ($rowsA as $row) {
        $key = hash('sha256', implode("\n", [$row['name'], $row['date'], $row['city'], $row['state'], $row['article_url']]));
        if (isset($images[$row['image_url']]) && count($photoTargets) < 2)
            $photoTargets[] = ['key'=>$key, 'row'=>$row, 'name'=>basename($images[$row['image_url']]),
                'path'=>$images[$row['image_url']]];
    }
    check(count($photoTargets) === 2 && $photoTargets[0]['name'] !== $photoTargets[1]['name'], 'Withhold targets missing');
    $thirdPhoto = null;
    foreach ($images as $path) if (basename($path) !== $photoTargets[0]['name'] && basename($path) !== $photoTargets[1]['name'])
        $thirdPhoto = basename($path);
    check($thirdPhoto !== null, 'Third photo missing');

    $live = "$tmp/live";
    $pending = "$tmp/pending";
    mkdir($live);
    mkdir($pending);
    $noop = static function (): void {};

    // Two distinct records share a cached photo. Withholding one must preserve the other.
    $sharedLive = "$tmp/live-shared";
    $sharedPending = "$tmp/pending-shared";
    mkdir($sharedLive);
    mkdir($sharedPending);
    $sharedRows = [];
    foreach (['Fixture Alpha', 'Fixture Beta'] as $name)
        $sharedRows[] = $extra(['name'=>$name, 'date'=>'2026-08-04', 'city'=>'Fixture city',
            'state'=>'TX', 'article_url'=>'https://example.test/' . rawurlencode($name), 'image_url'=>$photoUrls[2]]);
    $writeCsv("$tmp/shared.csv", $sharedRows);
    $sharedPull = jdv_build_police_data("$tmp/shared.csv", "$sharedLive/police-latest-week.json", $sharedPending, $localCache);
    police_approve_pull($sharedPull['pull_id'], $sharedLive, $sharedPending, false, $noop);
    $sharedKey = null;
    foreach (store_records($sharedLive) as $row)
        if ($row['record']->name === 'Fixture Alpha') $sharedKey = $row['key'];
    check(is_string($sharedKey), 'Shared Alpha key missing');
    $sharedName = basename($images[$photoUrls[2]]);
    check(is_file("$sharedLive/img/police/$sharedName"), 'Shared photo missing before withhold');
    police_withhold_apply($sharedLive, $sharedPending,
        [(object)['kind'=>'photo', 'key'=>$sharedKey, 'label'=>'Fixture Alpha']], [], false, $noop);
    $weekRows = [];
    foreach (store_records($sharedLive) as $row) $weekRows[$row['record']->name] = $row['record'];
    $allRows = array_column(jdv_json(file_get_contents("$sharedLive/police-all-records.json"))->records, null, 'name');
    check(isset($weekRows['Fixture Alpha'], $weekRows['Fixture Beta'])
        && !isset($weekRows['Fixture Alpha']->image_cached)
        && ($weekRows['Fixture Beta']->image_cached ?? null) === "/data/img/police/$sharedName",
        'Shared photo references incorrect');
    foreach (['Fixture Alpha', 'Fixture Beta'] as $name) {
        check(isset($allRows[$name]), 'Shared all-records row missing');
        [$monday, $position] = explode(':', $allRows[$name]->ref);
        $week = jdv_json(file_get_contents("$sharedLive/police-week-$monday.json"));
        check($week->records[(int)$position - 1]->name === $name, 'Shared all-records reference incorrect');
    }
    check(is_file("$sharedLive/img/police/$sharedName"), 'Shared photo file missing for Beta');
    passed('shared photo: Alpha stripped; Beta reference and file remain in week and all-records outputs');

    $writeCsv("$tmp/a.csv", $rowsA);
    $pullA = jdv_build_police_data("$tmp/a.csv", "$live/police-latest-week.json", $pending, $localCache);
    $idA = $pullA['pull_id'];
    check(snap($live, true) === [], 'Empty store changed before approval');
    check(police_approve_pull($idA, $live, $pending, false, $noop) === 'Pull approved; database updated',
        'Approval message');
    $index = police_index($live);
    $stored = store_records($live);
    check(count($stored) === 23 && $index->totals->rooms === 3 && $index->totals->records === 23, 'Store counts');
    $manifest = jdv_json(file_get_contents($pullA['pull_dir'] . '/manifest.json'));
    check($manifest->counts->records === 23 && $manifest->counts->weeks === 3
        && $index->totals->records === $manifest->counts->records
        && array_sum(array_column($index->records, 'count')) === $manifest->counts->records, 'Counts do not match the manifest');
    [$query] = query_full($live);
    check($query['match_count'] === 23 && $query['totals']['approved_records'] === 23, 'Endpoint counts');
    $photoCount = 0;
    foreach ($stored as $row)
        if (property_exists($row['record'], 'image_cached')) {
            check(is_file($live . '/img/police/' . basename($row['record']->image_cached)), 'Published photo missing');
            $photoCount++;
        }
    check($photoCount === 5, 'Photo count');
    foreach (glob("$live/police-week-*.json") ?: [] as $path)
        check(!str_contains((string)file_get_contents($path), 'data:image/'), 'Store bytes hold photo data');
    $gen = (string)readlink("$live/police-gens/current");
    check($gen !== '' && jdv_json(file_get_contents("$live/police-gens/$gen/publish.json"))->pull_id === $idA,
        'Pointer and publish record');
    check(count(glob("$live/police-gens/gen-*", GLOB_ONLYDIR) ?: []) === 1, 'First publish kept extra generations');
    check(hash_file('sha256', "$live/police-latest-week.json") === $index->records[0]->sha256, 'Latest week is not the newest week');
    passed('check 1: fixture pull approved; all records and photos public; counts match the manifest');

    $before = snap($live);
    check(police_approve_pull($idA, $live, $pending, false, $noop) === 'Already approved; database updated', 'Idempotence message');
    check(snap($live) === $before, 'Idempotent approval changed bytes');
    passed('idempotent re-approval republishes nothing');

    $withholds = [
        (object)['kind'=>'photo', 'key'=>$photoTargets[0]['key'], 'label'=>$photoTargets[0]['row']['name']],
        (object)['kind'=>'record', 'key'=>$photoTargets[1]['key'], 'label'=>$photoTargets[1]['row']['name']],
    ];
    check(police_withhold_apply($live, $pending, $withholds, [], false, $noop) === 'Withholds applied; database updated',
        'Withhold apply message');
    $stored = store_records($live);
    $keys = store_keys($stored);
    check(!isset($keys[$photoTargets[1]['key']]), 'Withheld record still in store bytes');
    $heldRow = null;
    foreach ($stored as $row) if ($row['key'] === $photoTargets[0]['key']) $heldRow = $row;
    check($heldRow !== null && !property_exists($heldRow['record'], 'image_cached')
        && $heldRow['record']->image_url === '', 'Withheld photo still attached');
    [$query, $rows] = query_full($live);
    check($query['match_count'] === 22, 'Endpoint count after withhold');
    check(query_names($rows, $photoTargets[1]['row']['name']) === 0, 'Withheld record served by endpoint');
    $heldServed = null;
    foreach ($rows as $r) if (($r['name'] ?? null) === $photoTargets[0]['row']['name']) $heldServed = $r;
    check($heldServed !== null && !isset($heldServed['image_cached']), 'Withheld photo served by endpoint');
    check_photo_files($live, $photoTargets);
    check(is_file($live . '/img/police/' . $thirdPhoto), 'Kept photo removed');
    $list = police_withholds_read($pending);
    check(count($list->entries) === 2, 'Withhold list entries');
    passed('check 2: withheld record and photo gone from store, endpoint and web root');

    $rowsB = array_merge($rowsA, [$extra(['name'=>'Next build fixture', 'date'=>'2026-08-18', 'city'=>'Fixture city',
        'state'=>'TX', 'article_url'=>'https://example.test/next'])]);
    $writeCsv("$tmp/b.csv", $rowsB);
    $pullB = jdv_build_police_data("$tmp/b.csv", "$live/police-latest-week.json", $pending, $localCache);
    check(police_approve_pull($pullB['pull_id'], $live, $pending, false, $noop) === 'Pull approved; database updated',
        'Second approval message');
    $stored = store_records($live);
    $keys = store_keys($stored);
    check(count($stored) === 23 && !isset($keys[$photoTargets[1]['key']]), 'Withheld record returned after re-approval');
    $heldRow = null;
    foreach ($stored as $row) if ($row['key'] === $photoTargets[0]['key']) $heldRow = $row;
    check($heldRow !== null && !property_exists($heldRow['record'], 'image_cached') && $heldRow['record']->image_url === '',
        'Withheld photo returned after re-approval');
    check_photo_files($live, $photoTargets);
    [$query, $rows] = query_full($live);
    check($query['match_count'] === 23 && query_names($rows, 'Next build fixture') === 1, 'New record missing after re-approval');
    $summary = jdv_admin_police_pending(['data_dir'=>$live, 'pending_dir'=>$pending]);
    $summaryRow = null;
    foreach ($summary as $row) if ($row['pull'] === $pullB['pull_id']) $summaryRow = $row;
    check($summaryRow !== null && $summaryRow['hold_records'] === 1 && $summaryRow['hold_photos'] === 1
        && $summaryRow['records'] === 24 && $summaryRow['added'] === 2, 'Pull summary withhold lines');
    passed('check 2: withholds persist through the next build and approval');

    $rowsC = $rowsB;
    foreach ($rowsC as &$row) if ($row['name'] === $photoTargets[1]['row']['name']) $row['name'] .= ' edited';
    unset($row);
    $writeCsv("$tmp/c.csv", $rowsC);
    $pullC = jdv_build_police_data("$tmp/c.csv", "$live/police-latest-week.json", $pending, $localCache);
    $before = snap($live);
    $beforeQuery = query_full($live);
    $blocked = false;
    try {
        police_approve_pull($pullC['pull_id'], $live, $pending, false, $noop);
    } catch (RuntimeException $e) {
        $blocked = str_contains($e->getMessage(), 'Approval blocked: 1 withhold key(s) match no record')
            && str_contains($e->getMessage(), $photoTargets[1]['row']['name']);
    }
    check($blocked, 'Edited withheld record did not block approval');
    check(snap($live) === $before && json_encode(query_full($live)) === json_encode($beforeQuery),
        'Blocked approval changed the store');
    passed('check 3: editing a withheld record blocks approval and says why');

    check(police_withhold_apply($live, $pending, [], [$photoTargets[1]['key']], false, $noop)
        === 'Withhold resolved; database updated', 'Resolve message');
    [$query, $rows] = query_full($live);
    check($query['match_count'] === 24 && query_names($rows, $photoTargets[1]['row']['name']) === 1,
        'Resolved record not restored');
    check(police_approve_pull($pullC['pull_id'], $live, $pending, false, $noop) === 'Pull approved; database updated',
        'Approval after resolve message');
    [$query, $rows] = query_full($live);
    check($query['match_count'] === 24 && query_names($rows, $photoTargets[1]['row']['name'] . ' edited') === 1,
        'Edited record missing after approval');
    passed('resolve unblocks approval and restores the withheld record');

    $rowsD = array_merge($rowsC, [$extra(['name'=>'D fixture', 'date'=>'2026-08-05', 'city'=>'Fixture city',
        'state'=>'TX', 'article_url'=>'https://example.test/d'])]);
    $writeCsv("$tmp/d.csv", $rowsD);
    $pullD = jdv_build_police_data("$tmp/d.csv", "$live/police-latest-week.json", $pending, $localCache);
    $before = snap($live);
    $beforeQuery = query_full($live);
    foreach ([2, 5] as $failAt) {
        $n = 0;
        $writer = static function ($path, $bytes) use (&$n, $failAt) {
            return ++$n === $failAt ? false : file_put_contents($path, $bytes);
        };
        $failed = false;
        try {
            police_approve_pull($pullD['pull_id'], $live, $pending, false, $noop, $writer);
        } catch (RuntimeException $e) {
            $failed = str_contains($e->getMessage(), 'Temporary write failed');
        }
        check($failed && $n === $failAt, "Forced publish failure at write $failAt did not refuse");
        check(snap($live) === $before, "Forced failure at write $failAt changed the store");
    }
    check(json_encode(query_full($live)) === json_encode($beforeQuery), 'Old generation not served after forced failure');
    check(glob("$live/police-gens/.staging-*") === [], 'Staging left behind');
    check(police_approve_pull($pullD['pull_id'], $live, $pending, false, $noop) === 'Pull approved; database updated',
        'Approval after forced failures');
    check(query_count($live) === 25, 'Store count after final approval');
    $keptGens = glob("$live/police-gens/gen-*", GLOB_ONLYDIR) ?: [];
    check(count($keptGens) === 2, 'Generation cleanup kept wrong count');
    passed('check 4: mid-publish failure keeps the old generation served, hashes intact');

    $liveDup = "$tmp/live-dup";
    $pendingDup = "$tmp/pending-dup";
    mkdir($liveDup);
    mkdir($pendingDup);
    $dupRow = $extra(['name'=>'Duplicate fixture', 'date'=>'2026-08-04', 'city'=>'Fixture city', 'state'=>'TX',
        'article_url'=>'https://example.test/dup', 'image_url'=>$photoUrls[2]]);
    $rowsE = array_merge($rowsA, [$dupRow, $dupRow]);
    $writeCsv("$tmp/e.csv", $rowsE);
    $pullE = jdv_build_police_data("$tmp/e.csv", "$liveDup/police-latest-week.json", $pendingDup, $localCache);
    $dupKey = hash('sha256', implode("\n", [$dupRow['name'], $dupRow['date'], $dupRow['city'], $dupRow['state'], $dupRow['article_url']]));
    $facts = police_pull_read($pendingDup, $pullE['pull_id']);
    check($facts['records'] === 25 && $facts['duplicates'] === 1, 'Duplicate rows not carried by the manifest');
    $summary = jdv_admin_police_pending(['data_dir'=>$liveDup, 'pending_dir'=>$pendingDup]);
    check($summary[0]['duplicates'] === 1 && $summary[0]['records'] === 25, 'Duplicate collision not named in the pull summary');
    police_approve_pull($pullE['pull_id'], $liveDup, $pendingDup, false, $noop);
    $keys = store_keys(store_records($liveDup));
    check(($keys[$dupKey] ?? 0) === 2, 'Duplicate rows not both published');
    check(query_count($liveDup) === 25, 'Duplicate endpoint count');
    check(police_withhold_apply($liveDup, $pendingDup,
        [(object)['kind'=>'record', 'key'=>$dupKey, 'label'=>'Duplicate fixture']], [], false, $noop)
        === 'Withholds applied; database updated', 'Duplicate withhold message');
    $keys = store_keys(store_records($liveDup));
    check(!isset($keys[$dupKey]) && query_count($liveDup) === 23, 'Duplicate rows not both withheld');
    passed('duplicate-key check: both rows carried, counted as the manifest counts them, named in the summary, withheld together');

    $liveCarry = "$tmp/live-carry";
    $pendingCarry = "$tmp/pending-carry";
    mkdir($liveCarry);
    mkdir($pendingCarry . '/img', 0700, true);
    $writeCsv("$tmp/carry.csv", $rowsA);
    $pullCarry = jdv_build_police_data("$tmp/carry.csv", "$liveCarry/police-latest-week.json", $pendingCarry, $localCache);
    $pullWeek = jdv_json(file_get_contents($pullCarry['pull_dir'] . '/police-week-2026-08-10.json'));
    $carryKey = null;
    foreach ($pullWeek->records as $record) {
        if (police_photo_name($record) !== null) { $carryKey = police_record_key($record); break; }
    }
    check($carryKey !== null, 'Carry target missing');
    $carryWeek = unserialize(serialize($pullWeek));
    foreach ($carryWeek->records as $record)
        if (police_record_key($record) === $carryKey) { unset($record->image_cached); $record->image_url = ''; }
    $carryWeek->content_sha256 = jdv_police_hash($carryWeek->coverage, $carryWeek->records);
    $carryBytes = police_json($carryWeek);
    file_put_contents($liveCarry . '/police-week-2026-08-10.json', $carryBytes);
    $now = jdv_now();
    $legacyIndex = jdv_envelope('police-murders', jdv_shape('police-rooms'), [
        'source'=>(object)['name'=>'Mapping Police Violence', 'url'=>'https://mappingpoliceviolence.org/', 'release'=>null],
        'credit'=>'Data: Mapping Police Violence',
        'coverage'=>(object)['start'=>'2026-08-10', 'end'=>'2026-08-16'],
        'totals'=>(object)['rooms'=>1, 'records'=>count($carryWeek->records)],
        'records'=>[(object)['week_start'=>'2026-08-10', 'week_end'=>'2026-08-16', 'month'=>'2026-08',
            'file'=>'police-week-2026-08-10.json', 'count'=>count($carryWeek->records),
            'sha256'=>hash('sha256', $carryBytes),
            'pull_sha256'=>jdv_police_hash($pullWeek->coverage, $pullWeek->records),
            'approved_at'=>$now, 'revision'=>1, 'previous_sha256'=>null, 'photos_withheld'=>1]],
    ], $now);
    file_put_contents($liveCarry . '/police-rooms.json', police_json($legacyIndex));
    copy($root . '/public/data/police-latest-week.json', $liveCarry . '/police-latest-week.json');
    copy($pullCarry['pull_dir'] . '/police-week-2026-08-10.json', $pendingCarry . '/police-week-2026-08-10.json');
    check(!is_file(police_withholds_path($pendingCarry)), 'Carry list already exists');
    check(police_approve_pull($pullCarry['pull_id'], $liveCarry, $pendingCarry, false, $noop) === 'Pull approved; database updated',
        'Carry approval message');
    $list = police_withholds_read($pendingCarry);
    check(count($list->entries) === 1 && $list->entries[0]->kind === 'photo' && $list->entries[0]->key === $carryKey,
        'Carried withhold entry missing');
    $stored = store_records($liveCarry);
    $keys = store_keys($stored);
    check(($keys[$carryKey] ?? 0) === 1, 'Carried record lost');
    $carriedRow = null;
    foreach ($stored as $row) if ($row['key'] === $carryKey) $carriedRow = $row;
    check($carriedRow !== null && !property_exists($carriedRow['record'], 'image_cached')
        && $carriedRow['record']->image_url === '', 'Carried photo not stripped');
    foreach (glob($liveCarry . '/img/police/*') ?: [] as $file)
        check(photo_served($liveCarry, basename($file)), 'Unreferenced carried photo published');
    $entry = null;
    foreach (police_index($liveCarry)->records as $e) if ($e->week_start === '2026-08-10') $entry = $e;
    check($entry->photos_withheld === 1, 'Carried photos_withheld count');
    check(query_count($liveCarry) === 23, 'Carry endpoint count');
    passed('carried withhold: an already-withheld photo enters the canonical list at first run and stays withheld');

    $before = snap($live);
    foreach (['../x', '2026-08-10', 'pull-zzzzzzzzzzzzzzzz', 'pull-' . substr($idA, 5) . 'x'] as $bad) {
        $failed = false;
        try { police_approve_pull($bad, $live, $pending, false, $noop); }
        catch (RuntimeException $e) { $failed = str_contains($e->getMessage(), 'Refused Police pull id'); }
        check($failed, "Bad pull id accepted: $bad");
    }
    $copyBase = "$tmp/pending-copy";
    rm_tree($copyBase);
    mkdir("$copyBase/pulls", 0700, true);
    full_copy("$pending/pulls/$idA", "$copyBase/pulls/$idA");
    mkdir("$copyBase/img", 0700, true);
    foreach (glob("$pending/img/*") ?: [] as $img) copy($img, "$copyBase/img/" . basename($img));
    $case = 0;
    $refuse = static function (callable $tamper, string $needle) use ($copyBase, $live, &$case, $before, $idA, $noop, $tmp): void {
        $dir = "$tmp/pending-corrupt-$case";
        rm_tree($dir);
        check(full_copy($copyBase, $dir), 'Corrupt case copy');
        $tamper($dir);
        $failed = false;
        try { police_approve_pull($idA, $live, $dir, false, $noop); }
        catch (RuntimeException $e) { $failed = str_contains($e->getMessage(), $needle); }
        check($failed, "Corrupt pull accepted (expected $needle)");
        check(snap($live) === $before, 'Corrupt pull changed the store');
        rm_tree($dir);
        $case++;
    };
    $refuse(static function (string $dir) use ($idA): void {
        file_put_contents("$dir/pulls/$idA/police-week-2026-08-10.json", 'corrupted');
    }, 'Pull index hash mismatch');
    $refuse(static function (string $dir) use ($idA): void {
        @unlink("$dir/pulls/$idA/police-week-2026-08-10.json");
    }, 'Pull index hash mismatch');
    $refuse(static function (string $dir) use ($idA): void {
        $manifest = jdv_json(file_get_contents("$dir/pulls/$idA/manifest.json"));
        $manifest->files->{'index.json'} = str_repeat('0', 64);
        file_put_contents("$dir/pulls/$idA/manifest.json", police_json($manifest));
    }, 'Manifest hash mismatch');
    $refuse(static function (string $dir) use ($photoTargets): void {
        @unlink("$dir/img/" . $photoTargets[0]['name']);
    }, 'Pending photo missing');
    passed('refusals: bad ids and corrupt candidate pulls rejected with the live store unchanged');

    $lockPath = sys_get_temp_dir() . '/jdv-approve-' . hash('sha256', realpath($live));
    $lock = fopen($lockPath, 'c');
    check(flock($lock, LOCK_EX | LOCK_NB), 'Hold approval lock');
    $locked = false;
    try { police_approve_pull($idA, $live, $pending, false, $noop); }
    catch (RuntimeException $e) { $locked = $e->getMessage() === 'Approval locked'; }
    check($locked, 'Approval not locked');
    flock($lock, LOCK_UN);
    fclose($lock);
    passed('concurrent approval refuses while locked');

    $liveStamp = "$tmp/live-stamp";
    mkdir($liveStamp);
    $calls = 0;
    $out = jdv_admin_approve($idA, ['data_dir'=>$liveStamp, 'pending_dir'=>$pending], static function () use (&$calls): void {
        $calls++;
        throw new RuntimeException('stamp');
    }, static function (): void {});
    check($out['result'] === 'fail' && $out['message'] === 'pull published; database stamp failed; press Retry'
        && $out['retry'] === true && $calls === 1, 'Stamp failure mapping');
    check(is_file($liveStamp . '/police-rooms.json'), 'Stamp failure did not publish');
    $stampSnap = snap($liveStamp);
    $out = jdv_admin_approve($idA, ['data_dir'=>$liveStamp, 'pending_dir'=>$pending], $noop, static function (): void {});
    check($out['result'] === 'noop' && $out['message'] === 'Already approved; database updated' && snap($liveStamp) === $stampSnap,
        'Stamp retry mapping');
    passed('database stamp failure reports Retry; retry re-stamps only');

    $liveDry = "$tmp/live-dry";
    mkdir($liveDry);
    $dryBefore = snap($liveDry);
    [$code, $out] = run_cli('approve_police_week.php', ["--pull=$idA", "--live-dir=$liveDry", "--pending=$pending", '--dry-run']);
    check($code === 0 && str_contains($out, 'Would publish 3 weeks') && str_contains($out, 'UTC_TIMESTAMP()')
        && snap($liveDry) === $dryBefore, 'CLI dry run');
    $gateSource = file_get_contents("$root/scripts/approve_police_week.php");
    check(strpos($gateSource, "require_once dirname(__DIR__) . '/lib/db.php'") > strpos($gateSource, '$update ='),
        'Database require outside callback');
    passed('CLI dry run plans and writes nothing; database require stays inside the callback');

    $adminLive = "$tmp/live-admin";
    $adminPending = "$tmp/pending-admin";
    mkdir($adminLive);
    mkdir($adminPending . '/img', 0700, true);
    $writeCsv("$tmp/admin.csv", $rowsA);
    $pullW = jdv_build_police_data("$tmp/admin.csv", "$adminLive/police-latest-week.json", $adminPending, $localCache);
    $adminConfig = ['data_dir'=>$adminLive, 'pending_dir'=>$adminPending];
    $logs = [];
    $log = static function (string $action, string $target, string $result, ?string $detail) use (&$logs): void {
        $logs[] = [$action, $target, $result, $detail];
    };
    $firstKey = $photoTargets[0]['key'];
    $out = jdv_admin_approve($pullW['pull_id'], $adminConfig, $noop, $log);
    check($out['result'] === 'ok' && $out['message'] === 'Pull approved; database updated' && $out['retry'] === false
        && $logs === [['approve', $pullW['pull_id'], 'ok', null]], 'Admin approve gate reuse');
    $out = jdv_admin_approve($pullW['pull_id'], $adminConfig, $noop, $log);
    check($out['result'] === 'noop' && count($logs) === 2 && $logs[1][2] === 'noop', 'Admin approve noop');
    $out = jdv_admin_withhold('photo', $firstKey, $pullW['pull_id'], $adminConfig, $noop, $log);
    check($out['result'] === 'ok' && $out['message'] === 'Withholds applied; database updated'
        && $logs[2][0] === 'withhold' && $logs[2][1] === 'photo ' . substr($firstKey, 0, 12)
        && is_file($adminLive . '/img/police/' . $photoTargets[0]['name']) === photo_served($adminLive, $photoTargets[0]['name']), 'Admin withhold gate reuse');
    $out = jdv_admin_resolve($firstKey, $adminConfig, $noop, $log);
    check($out['result'] === 'ok' && is_file($adminLive . '/img/police/' . $photoTargets[0]['name'])
        && $logs[3][0] === 'resolve', 'Admin resolve gate reuse');
    $out = jdv_admin_withhold('bogus', $firstKey, $pullW['pull_id'], $adminConfig, $noop, $log);
    check($out['result'] === 'fail' && count($logs) === 5 && $logs[4][2] === 'fail', 'Admin withhold validation');
    passed('admin wrappers reuse the one gate: approve, withhold, resolve, noop, invalid kind');

    $stampFailure = static function (): void { throw new RuntimeException('stamp'); };
    $next = jdv_build_police_data("$tmp/b.csv", "$adminLive/police-latest-week.json", $adminPending, $localCache);
    $entry = (object)['kind'=>'record', 'key'=>$firstKey, 'label'=>'Fixture'];
    try {
        police_withhold_apply($adminLive, $adminPending, [$entry], [], false, $stampFailure);
        throw new LogicException('Withhold stamp did not throw');
    } catch (RuntimeException $e) {
        check($e->getMessage() === 'Withhold recorded; public files updated; database stamp failed; press Retry',
            'Withhold stamp result');
    }
    check(in_array($firstKey, array_column(police_withholds_read($adminPending)->entries, 'key'), true),
        'Withhold lost on stamp failure');
    police_approve_pull($next['pull_id'], $adminLive, $adminPending, false, $noop);
    check(!isset(store_keys(store_records($adminLive))[$firstKey]), 'Withheld record returned on approval');
    $all = (string)file_get_contents("$adminLive/police-all-records.json");
    $csv = (string)file_get_contents("$adminLive/police-all-records.csv");
    check(!str_contains($all, $photoTargets[0]['row']['name']) && !str_contains($csv, $photoTargets[0]['row']['name']),
        'Withheld record returned in all-records files');
    passed('B1 withhold stamp failure retains the entry through the next approval');

    try {
        police_withhold_apply($adminLive, $adminPending, [], [$firstKey], false, $stampFailure);
        throw new LogicException('Resolve stamp did not throw');
    } catch (RuntimeException $e) {
        check($e->getMessage() === 'Resolve recorded; public files updated; database stamp failed; press Retry',
            'Resolve stamp result');
    }
    check(!in_array($firstKey, array_column(police_withholds_read($adminPending)->entries, 'key'), true),
        'Resolve lost on stamp failure');
    police_approve_pull($next['pull_id'], $adminLive, $adminPending, false, $noop);
    check(isset(store_keys(store_records($adminLive))[$firstKey]), 'Resolved record missing after approval');
    passed('B1 resolve stamp failure removes the entry through the next approval');


    $password = bin2hex(random_bytes(20));
    $hash = password_hash($password, PASSWORD_DEFAULT);
    file_put_contents("$tmp/config.php", "<?php return ['admin'=>['password_hash'=>getenv('PP_HASH'),"
        . "'code_root'=>getenv('PP_ROOT'),'data_dir'=>getenv('PP_LIVE'),'pending_dir'=>getenv('PP_PENDING'),"
        . "'php_binary'=>PHP_BINARY]];");
    $sock = stream_socket_server('tcp://127.0.0.1:0');
    check($sock !== false, 'Socket');
    $addr = stream_socket_get_name($sock, false);
    fclose($sock);
    $env = array_merge(getenv(), ['JDV_DB_CONFIG'=>"$tmp/config.php", 'PP_HASH'=>$hash, 'PP_ROOT'=>$tmp,
        'PP_LIVE'=>$live, 'PP_PENDING'=>$pending]);
    $server = proc_open([PHP_BINARY, '-d', 'memory_limit=1024M', '-d', 'display_errors=0', '-S', $addr, '-t', "$root/public"],
        [0=>['file', '/dev/null', 'r'], 1=>['file', "$tmp/server.log", 'a'], 2=>['file', "$tmp/server.log", 'a']],
        $pipes, $root, $env);
    check(is_resource($server), 'Server start');
    for ($i = 0; $i < 100; $i++) {
        $probe = @stream_socket_client("tcp://$addr", $errno, $errstr, 0.1);
        if ($probe) { fclose($probe); break; }
        usleep(20000);
    }
    $http = static function (string $path, string $method = 'GET', array $data = [], string $cookie = '', string $origin = '') use ($addr): array {
        $headers = ['Content-Type: application/x-www-form-urlencoded'];
        if ($cookie !== '') $headers[] = "Cookie: $cookie";
        if ($origin !== '') $headers[] = "Origin: $origin";
        $ctx = stream_context_create(['http'=>['method'=>$method, 'header'=>implode("\r\n", $headers),
            'content'=>http_build_query($data), 'ignore_errors'=>true, 'follow_location'=>0, 'timeout'=>90]]);
        $body = @file_get_contents("http://$addr$path", false, $ctx);
        preg_match('/\s(\d{3})\s/', $http_response_header[0] ?? '', $m);
        return [(int)($m[1] ?? 0), $body === false ? '' : $body, $http_response_header ?? []];
    };
    $sweepBefore = snap($live) + snap($pending);
    [$status, $body] = $http('/owner-admin/');
    check($status === 200 && str_contains($body, 'type="password"'), 'Login page');
    $signedOut = [
        ['/owner-admin/?v=pending', 'GET'],
        ['/owner-admin/?v=photos&pull=' . $idA, 'GET'],
        ['/owner-admin/?v=photo&pull=' . $idA . '&name=' . $photoTargets[0]['name'], 'GET'],
        ['/owner-admin/?v=week&week=2026-08-10', 'GET'],
        ['/owner-admin/?v=photos&pull=' . $idA . '&evil=1', 'GET'],
        ['/owner-admin/?v=photo&pull=../x&name=x.jpg', 'GET'],
        ['/owner-admin/?v=pending&token=fake123', 'GET'],
        ['/owner-admin/?test=1', 'GET'],
        ['/owner-admin/', 'HEAD'],
        ['/owner-admin/', 'PATCH'],
    ];
    foreach ($signedOut as [$path, $method]) {
        [$status] = $http($path, $method);
        check($status === 404, "Signed-out $method $path served $status");
    }
    foreach ([['approve', ['pull'=>$idA]], ['withhold', ['kind'=>'record', 'key'=>$firstKey, 'pull'=>$idA]],
        ['resolve', ['key'=>$firstKey]], ['unknown', []]] as [$action, $data]) {
        [$status] = $http('/owner-admin/', 'POST', ['action'=>$action] + $data);
        check($status === 404, "Signed-out POST $action served $status");
    }
    check($sweepBefore === snap($live) + snap($pending), 'Signed-out sweep changed state');
    passed('check 5: signed out, every admin path is the plain 404 with zero state change');

    [$status, $body, $headers] = $http('/owner-admin/');
    $cookie = '';
    foreach ($headers as $h) if (preg_match('/^Set-Cookie: (jdv_admin=[^;]+)/i', $h, $m)) $cookie = $m[1];
    preg_match('/name="csrf" value="([a-f0-9]+)"/', $body, $m);
    $csrf = $m[1] ?? '';
    check($cookie !== '' && $csrf !== '', 'Login form parse');
    [$status, $body, $headers] = $http('/owner-admin/', 'POST',
        ['action'=>'login', 'csrf'=>$csrf, 'password'=>$password], $cookie, "http://$addr");
    check($status === 200, 'Login POST');
    foreach ($headers as $h) if (preg_match('/^Set-Cookie: (jdv_admin=[^;]+)/i', $h, $m)) $cookie = $m[1];
    [$status, $body] = $http('/owner-admin/', 'GET', [], $cookie);
    preg_match('/name="csrf" value="([a-f0-9]+)"/', $body, $m);
    $csrf = $m[1] ?? '';
    check($status === 200 && $csrf !== '' && str_contains($body, 'Pending'), 'Authenticated shell');
    [$status] = $http('/owner-admin/', 'POST', ['action'=>'approve', 'pull'=>$idA, 'csrf'=>'wrong'], $cookie, "http://$addr");
    check($status === 404, 'Invalid CSRF accepted');
    [$status] = $http('/owner-admin/', 'POST', ['action'=>'withhold', 'kind'=>'photo', 'key'=>$firstKey,
        'pull'=>$idA, 'csrf'=>$csrf], $cookie, 'http://evil.example');
    check($status === 404, 'Foreign origin accepted');
    [$status] = $http('/owner-admin/', 'POST', ['action'=>'approve', 'pull'=>$idA, 'csrf'=>$csrf], $cookie);
    check($status === 404, 'Missing origin accepted');
    passed('authenticated CSRF and origin checks hold');

    [$status, $body] = $http('/owner-admin/?v=pending', 'GET', [], $cookie);
    check($status === 200 && str_contains($body, 'Pending Police pulls') && str_contains($body, $idA)
        && str_contains($body, 'Withhold list') && str_contains($body, $photoTargets[0]['row']['name'])
        && str_contains($body, 'Resolve'), 'Pending page');
    [$status, $body] = $http('/owner-admin/?v=photos&pull=' . $idA, 'GET', [], $cookie);
    check($status === 200 && str_contains($body, 'New and changed photos: 2') && substr_count($body, '<img') === 2
        && str_contains($body, 'withheld') && str_contains($body, 'Withhold record'), 'Photos browse page');
    [$status, $body] = $http('/owner-admin/?v=photos&pull=' . $idA . '&page=2', 'GET', [], $cookie);
    check($status === 200 && str_contains($body, 'page 1 of 1'), 'Out-of-range photos page clamps to page 1');
    [$status, $body] = $http('/owner-admin/?v=photo&pull=' . $idA . '&name=' . $photoTargets[0]['name'], 'GET', [], $cookie);
    check($status === 200 && $body === file_get_contents($photoTargets[0]['path']), 'Photo view');
    foreach (['../' . $photoTargets[0]['name'], substr($photoTargets[0]['name'], 0, 40) . '.gif',
        str_repeat('f', 40) . '.jpg'] as $bad) {
        [$status] = $http('/owner-admin/?v=photo&pull=' . $idA . '&name=' . rawurlencode($bad), 'GET', [], $cookie);
        check($status === 404, "Authenticated bad photo name served: $bad");
    }
    [$status] = $http('/owner-admin/?v=photo&pull=pull-' . str_repeat('b', 16) . '&name=' . $photoTargets[0]['name'], 'GET', [], $cookie);
    check($status === 404, 'Photo view for foreign pull served');
    [$status] = $http('/owner-admin/?v=week&week=2026-08-10', 'GET', [], $cookie);
    check($status === 404, 'Removed week view served');
    passed('authenticated pages: pull summary, lazy 20-per-page browse, photo bytes, refusals');

    [$status, $body] = $http('/owner-admin/?v=pending', 'GET', [], $cookie);
    check($status === 200 && str_contains($body, 'Find a record to withhold')
        && !str_contains($body, 'Withhold record</button>') && !str_contains($body, 'Matches: '),
        'Records listed before search');
    [$status, $body] = $http('/owner-admin/?v=pending&search=1', 'GET', [], $cookie);
    check($status === 200 && substr_count($body, 'Withhold record</button>') === 20
        && str_contains($body, 'batch 1 of 2') && str_contains($body, 'Next batch'), 'First search batch');
    [$status, $body] = $http('/owner-admin/?v=pending&search=1&batch=2', 'GET', [], $cookie);
    check($status === 200 && substr_count($body, 'Withhold record</button>') === 5
        && str_contains($body, 'batch 2 of 2'), 'Second search batch');
    $filtered = jdv_admin_police_matches($live, 'fixture', 'TX', '2026-08-03', '2026-08-09', 'date', 'desc');
    check(count($filtered) === 3 && $filtered[0]['record']->date >= $filtered[2]['record']->date,
        'Search filters and date sort');
    $ascending = jdv_admin_police_matches($live, '', '', '', '', 'name', 'asc');
    $descending = jdv_admin_police_matches($live, '', '', '', '', 'name', 'desc');
    check(mb_strtolower($ascending[0]['record']->name) === mb_strtolower($descending[count($descending)-1]['record']->name),
        'Name sort directions');
    passed('withhold search opens empty, filters and sorts, and reaches the second batch of 20');

    $noPhoto = null;
    foreach (store_records($live) as $row)
        if (!isset($row['record']->image_cached) && $row['record']->image_url === '') {
            $noPhoto = $row['record']->name;
            break;
        }
    check($noPhoto !== null, 'No approved no-photo fixture');
    $nextRows = array_merge($rowsD, [$extra(['name'=>'Reach publish fixture', 'date'=>'2026-08-06',
        'city'=>'Fixture city', 'state'=>'TX', 'article_url'=>'https://example.test/reach'])]);
    $uniqueUrl = 'https://example.test/unique-photo';
    $uniqueName = sha1($uniqueUrl) . '.' . pathinfo($photoTargets[0]['path'], PATHINFO_EXTENSION);
    foreach ($nextRows as &$row) if ($row['name'] === 'Early fixture') $row['image_url'] = $uniqueUrl;
    unset($row);
    $reachCache = static function (string $url, string $dir) use ($uniqueUrl, $uniqueName, $photoTargets, $localCache): ?string {
        if ($url !== $uniqueUrl) return $localCache($url, $dir);
        if (!is_dir($dir)) mkdir($dir, 0700, true);
        copy($photoTargets[0]['path'], "$dir/$uniqueName");
        return "/data/img/police/$uniqueName";
    };
    $writeCsv("$tmp/reach.csv", $nextRows);
    $reachPull = jdv_build_police_data("$tmp/reach.csv", "$live/police-latest-week.json", $pending, $reachCache);
    police_approve_pull($reachPull['pull_id'], $live, $pending, false, $noop);
    $nextIds = [$reachPull['pull_id'], $pullD['pull_id']];
    // Submit the actual forms from the approved-record search and withhold list.
    $formFields = static function (string $html, string $button, string $key, ?string $kind = null): array {
        preg_match_all('~<form\\b[^>]*>(.*?)</form>~s', $html, $forms);
        foreach ($forms[1] as $form) {
            if (!str_contains($form, '>' . $button . '</button>')) continue;
            preg_match_all('~<input type="hidden" name="([^"]+)" value="([^"]*)">~', $form, $inputs, PREG_SET_ORDER);
            $fields = [];
            foreach ($inputs as $input) $fields[$input[1]] = html_entity_decode($input[2], ENT_QUOTES, 'UTF-8');
            if (($fields['key'] ?? '') === $key && ($kind === null || ($fields['kind'] ?? '') === $kind)) return $fields;
        }
        throw new RuntimeException("Missing rendered $button form");
    };
    $photoName = 'Early fixture';
    $photoKey = null;
    foreach (store_records($live) as $row) if ($row['record']->name === $photoName) $photoKey = $row['key'];
    check(is_string($photoKey), 'Approved photo key missing');
    $photoUrl = $uniqueUrl;
    $photoFile = "$live/img/police/$uniqueName";
    [$status, $body] = $http('/owner-admin/?v=pending&search=1&term=' . rawurlencode($photoName), 'GET', [], $cookie);
    check($status === 200 && is_file($photoFile), 'Approved photo fixture');
    $photoForm = $formFields($body, 'Withhold photo', $photoKey, 'photo');
    $recordForm = $formFields($body, 'Withhold record', $photoKey, 'record');
    [$status] = $http('/owner-admin/', 'POST', $photoForm, $cookie, "http://$addr");
    check($status === 303, 'Photo withhold redirect');
    $assertPhoto = static function (bool $held) use ($live, $photoKey, $photoName, $photoFile, $photoUrl): void {
        clearstatcache(true);
        $records = array_values(array_filter(store_records($live), static fn($r) => $r['key'] === $photoKey));
        check(count($records) === 1, 'Photo-only act removed the record');
        $record = $records[0]['record'];
        check($held ? (!isset($record->image_cached) && $record->image_url === '') : isset($record->image_cached),
            'Photo fields do not match hold');
        check(is_file($photoFile) === !$held, 'Public photo file does not match hold');
        [, $rows] = query_full($live);
        $served = array_values(array_filter($rows, static fn($row) => $row['name'] === $photoName));
        check(count($served) === 1 && isset($served[0]['image_cached']) === !$held, 'Query photo does not match hold');
        foreach (['json', 'csv'] as $ext) {
            $export = file_get_contents("$live/police-all-records.$ext");
            check(str_contains($export, $photoName), 'Record missing from all-records');
            check(!$held || !str_contains($export, $photoUrl), 'Withheld photo URL remains');
        }
    };
    $assertPhoto(true);
    police_approve_pull($reachPull['pull_id'], $live, $pending, false, $noop);
    $assertPhoto(true);
    passed('approved photo only: rendered act removes photo, keeps record and exports through next approval');

    // Both kinds may share a key. Resolving the record must leave the photo held.
    [$status] = $http('/owner-admin/', 'POST', $recordForm, $cookie, "http://$addr");
    clearstatcache(true);
    check($status === 303 && !isset(store_keys(store_records($live))[$photoKey]) && !is_file($photoFile),
        'Record hold must remove both');
    [$status, $body] = $http('/owner-admin/?v=pending', 'GET', [], $cookie);
    $resolveRecord = $formFields($body, 'Resolve', $photoKey, 'record');
    $resolvePhoto = $formFields($body, 'Resolve', $photoKey, 'photo');
    [$status] = $http('/owner-admin/', 'POST', $resolveRecord, $cookie, "http://$addr");
    check($status === 303, 'Record resolve redirect');
    $assertPhoto(true);
    [$status] = $http('/owner-admin/', 'POST', $resolvePhoto, $cookie, "http://$addr");
    check($status === 303, 'Photo resolve redirect');
    $assertPhoto(false);
    police_approve_pull($reachPull['pull_id'], $live, $pending, false, $noop);
    $assertPhoto(false);
    passed('record hold removes both; kind-specific resolves preserve the other hold and restore photo on next approval');
    foreach (['Early fixture', $noPhoto] as $name) {
        $target = array_values(array_filter(store_records($live), static fn($row) => $row['record']->name === $name));
        check(count($target) === 1, 'Unique fixture');
        $key = $target[0]['key'];
        [$status, $body] = $http('/owner-admin/?v=pending&search=1&term=' . rawurlencode($name), 'GET', [], $cookie);
        check($status === 200 && substr_count($body, 'Withhold record</button>') === 1
            && str_contains($body, 'name="key" value="' . $key . '"'), 'Reach ' . $name);
        check(isset($target[0]['record']->image_cached) === ($name === 'Early fixture'), 'Photo fixture distinction');
        [$status, $unused, $headers] = $http('/owner-admin/', 'POST',
            ['action'=>'withhold', 'kind'=>'record', 'key'=>$key, 'pending'=>'1', 'csrf'=>$csrf], $cookie, "http://$addr");
        check($status === 303 && in_array('Location: /owner-admin/?v=pending', $headers, true), 'Pending withhold redirect');
        clearstatcache(true);
        if (isset(store_keys(store_records($live))[$key])) {
            [, $failureBody] = $http('/owner-admin/?v=pending', 'GET', [], $cookie);
            preg_match('/<p role="(?:alert|status)">([^<]*)<\/p>/', $failureBody, $failure);
            throw new RuntimeException('Withheld record remains in store: ' . ($failure[1] ?? 'no result'));
        }
        foreach (['json', 'csv'] as $ext)
            check(!str_contains(file_get_contents("$live/police-all-records.$ext"), $name), 'Withheld record remains in all-records');
        police_approve_pull(array_shift($nextIds), $live, $pending, false, $noop);
        clearstatcache(true);
        check(!isset(store_keys(store_records($live))[$key]), 'Withheld record returned on next approval');
        foreach (['json', 'csv'] as $ext)
            check(!str_contains(file_get_contents("$live/police-all-records.$ext"), $name), 'Withheld export returned on approval');
        [$status, $body] = $http('/owner-admin/?v=pending', 'GET', [], $cookie);
        check($status === 200 && str_contains($body, $name)
            && str_contains($body, 'name="key" value="' . $key . '"')
            && str_contains($body, '>Resolve</button>'), 'Withheld record and Resolve listed');
        [$status] = $http('/owner-admin/', 'POST', ['action'=>'resolve', 'key'=>$key, 'csrf'=>$csrf], $cookie, "http://$addr");
        clearstatcache(true);
        check($status === 303 && isset(store_keys(store_records($live))[$key]), 'Admin Resolve did not restore record');
    }
    passed('rendered admin withholds and resolves approved photo and no-photo records; next approval keeps both exports and store clear');

    $lock = fopen(sys_get_temp_dir() . '/jdv-approve-' . hash('sha256', realpath($live)), 'c');
    check($lock !== false && flock($lock, LOCK_EX | LOCK_NB), 'Hold withhold lock');
    try {
        [$status] = $http('/owner-admin/', 'POST', ['action'=>'withhold', 'kind'=>'record',
            'key'=>$firstKey, 'pull'=>$idA, 'csrf'=>$csrf], $cookie, "http://$addr");
        check($status === 303, 'Failed withhold redirect');
        [$status, $body] = $http('/owner-admin/?v=photos&pull=' . $idA, 'GET', [], $cookie);
        check($status === 200 && str_contains($body, 'Withhold not recorded; press Retry')
            && str_contains($body, '>Retry</button>') && str_contains($body, 'name="action" value="withhold"')
            && str_contains($body, 'name="key" value="' . $firstKey . '"'), 'Withhold retry screen');
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    [$status] = $http('/owner-admin/', 'POST', ['action'=>'withhold', 'kind'=>'record',
        'key'=>$firstKey, 'pull'=>$idA, 'csrf'=>$csrf], $cookie, "http://$addr");
    check($status === 303 && in_array($firstKey, array_column(police_withholds_read($pending)->entries, 'key'), true),
        'Withhold retry did not record');
    [$status, $body] = $http('/owner-admin/?v=photos&pull=' . $idA, 'GET', [], $cookie);
    check($status === 200 && str_contains($body, 'Withhold recorded; public files updated; database stamp failed; press Retry')
        && str_contains($body, '>Retry</button>'), 'Database outage hid retry');
    passed('rendered withhold failure and retry survive a lock and database outage');


    $fh = fopen("$tmp/big.csv", 'w');
    fputcsv($fh, $fields, ',', '"', '');
    $n = 0;
    for ($w = 0; $w < 690; $w++) {
        $monday = gmdate('Y-m-d', strtotime('2026-12-21 UTC -' . ($w * 7) . ' days'));
        $count = 22 + ($w < 370 ? 1 : 0);
        for ($j = 0; $j < $count; $j++) {
            $n++;
            $row = array_fill_keys($fields, '');
            $row['name'] = "Fixture person $n";
            if ($n === 1) $row['name'] = 'Name withheld by police';
            if ($n === 2) $row['name'] = 'Name withheld by polce';
            $row['date'] = gmdate('Y-m-d', strtotime("$monday UTC +" . ($j % 7) . ' days'));
            $row['city'] = 'Fixture City';
            $row['state'] = 'TX';
            $row['article_url'] = "https://example.test/big-$n";
            if ($n % 20 === 1) $row['image_url'] = $photoUrls[$n % 3];
            fputcsv($fh, array_map(static fn($k) => $row[$k] ?? '', $fields), ',', '"', '');
        }
    }
    fclose($fh);
    check($n === 15550, 'Big fixture row count');
    $pullBig = jdv_build_police_data("$tmp/big.csv", "$live/police-latest-week.json", $pending, $localCache);
    check($pullBig['records'] === 15550 && $pullBig['weeks'] === 690, 'Big pull build');
    foreach (glob("$pending/img/*") ?: [] as $imgFile) chmod($imgFile, 0000);
    $started = microtime(true);
    [$status, $body] = $http('/owner-admin/?v=pending', 'GET', [], $cookie);
    check($status === 200 && str_contains($body, '15550') && str_contains($body, 'New photo count')
        && str_contains($body, 'Approve and publish this pull') && substr_count($body, '<img') === 0,
        'Pending page with 15,550 records');
    $blocks = array_map(static fn($id) => strpos($body, 'id="pull-' . $id . '"'), ['status', 'summary', 'limits', 'diff', 'approve']);
    $sorted = $blocks;
    sort($sorted);
    check(!in_array(false, $blocks, true) && $blocks === $sorted
        && substr_count($body, '>Approve and publish this pull</button>') === 1
        && !preg_match('~<(dd|td)\\b[^>]*>\\s*</\\1>~', $body), 'Pending page block order, one approval button, no empty value');
    [$status, $body] = $http('/owner-admin/?v=photos&pull=' . $pullBig['pull_id'] . '&page=2', 'GET', [], $cookie);
    check($status === 200 && substr_count($body, '<img') === 20 && str_contains($body, 'page 2 of '),
        'Big pull photos page 2 lazy');
    foreach (glob("$pending/img/*") ?: [] as $imgFile) chmod($imgFile, 0600);
    check(microtime(true) - $started < 60, 'Big pages too slow');
    passed('check 6: pending page loads 15,550 records with zero photo reads or embeds; browse stays 20 per page');
    // Undated rows: the build stores them and the pending page lists every one.
    sleep(1); // newest by run time, which has one-second resolution
    $undatedRows = [];
    for ($i = 1; $i <= 52; $i++)
        $undatedRows[] = $extra(['name'=>sprintf('Undated fixture %02d', $i), 'date'=>$i === 1 ? 'not a date' : '',
            'city'=>'Fixture city', 'state'=>'TX', 'article_url'=>"https://example.test/undated-$i"]);
    $writeCsv("$tmp/undated.csv", array_merge($rowsA, $undatedRows));
    $pullU = jdv_build_police_data("$tmp/undated.csv", "$live/police-latest-week.json", $pending, $localCache);
    $manifestPath = $pullU['pull_dir'] . '/manifest.json';
    $manifestU = jdv_json(file_get_contents($manifestPath));
    $first = $undatedRows[0];
    check($manifestU->counts->undated === 52 && count($manifestU->undated_rows ?? []) === 52
        && $manifestU->undated_rows[0]->name === $first['name']
        && $manifestU->undated_rows[0]->key === hash('sha256',
            implode("\n", [$first['name'], '', $first['city'], $first['state'], $first['article_url']])),
        'Build did not store the undated rows');
    [$status, $body] = $http('/owner-admin/?v=pending', 'GET', [], $cookie);
    [$status2, $body2] = $http('/owner-admin/?v=pending&up=2', 'GET', [], $cookie);
    preg_match_all('~Undated fixture \d\d~', $body . $body2, $listed);
    check($status === 200 && $status2 === 200 && str_contains($body, 'Undated rows: 52 counted, 52 listed')
        && str_contains($body, 'Showing 1 to 50 of 52') && str_contains($body2, 'Showing 51 to 52 of 52')
        && count(array_unique($listed[0])) === 52, 'Pending page does not list every undated row');
    // A pull made before the list was stored has the count only.
    unset($manifestU->undated_rows);
    file_put_contents($manifestPath, police_json($manifestU));
    [$status, $body] = $http('/owner-admin/?v=pending', 'GET', [], $cookie);
    check($status === 200 && str_contains($body, 'Undated rows: 52.')
        && str_contains($body, 'made before undated rows were stored') && !str_contains($body, 'Undated fixture')
        && str_contains($body, 'Approve and publish this pull'), 'Old-shape pull does not state the limit');
    passed('undated rows: stored by the build, every one listed; a count-only pull states the limit');

    $bigLive = "$tmp/live-big-approved";
    $bigPending = "$tmp/pending-big-approved";
    mkdir($bigLive);
    check(full_copy("$pending/pulls/" . $pullBig['pull_id'], "$bigPending/pulls/" . $pullBig['pull_id'])
        && full_copy("$pending/img", "$bigPending/img"), 'Full-size isolated pending copy');
    police_approve_pull($pullBig['pull_id'], $bigLive, $bigPending, false, $noop);
    $started = hrtime(true);
    $matches = jdv_admin_police_matches($bigLive, '', '', '', '', 'name', 'asc');
    $elapsed = (hrtime(true) - $started) / 1e6;
    check(count($matches) === 15550, 'Full-size approved search count');
    echo sprintf("Full-size approved search: %.2f ms (15,550 synthetic records)\n", $elapsed);
    $unknown = jdv_admin_police_matches($bigLive, 'Name withheld', 'TX', '', '', 'date', 'asc');
    check(count($unknown) === 2 && $unknown[0]['key'] !== $unknown[1]['key'], 'Stored withheld-name terms');
    passed('full-size approved search reaches all records');
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    foreach (array_merge(glob("$tmp/pending*/img/*") ?: [], glob("$tmp/pending-*/*") ?: []) as $imgFile)
        if (is_file($imgFile)) @chmod($imgFile, 0600);
    rm_tree($tmp);
}
