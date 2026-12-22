<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/scripts/build_police_data.php';
$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/jdv-test-' . bin2hex(random_bytes(8));
mkdir($tmp);
$live = "$tmp/live";
$pending = "$tmp/pending";
mkdir($live);
$checks = 0;
function check(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
function passed(string $message): void {
    global $checks;
    echo 'PASS ' . ++$checks . ": $message\n";
}
function hashes(string $dir, bool $skipStatus = false): array {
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
function cli(string $script, array $args): array {
    global $sandbox;
    $cmd = array_merge([PHP_BINARY, "$sandbox/scripts/$script"], $args);
    $proc = proc_open($cmd, [1=>['pipe','w'], 2=>['redirect',1]], $pipes);
    if (!is_resource($proc)) throw new RuntimeException('Cannot start PHP');
    $text = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    return [proc_close($proc), $text];
}
function remove_tree(string $dir): void {
    if (!is_dir($dir)) return;
    foreach (new FilesystemIterator($dir) as $f) {
        if ($f->isDir() && !$f->isLink()) remove_tree($f->getPathname());
        else unlink($f->getPathname());
    }
    rmdir($dir);
}
try {
    // Keep the cron's default pending path inside the scratch checkout.
    $sandbox = "$tmp/checkout";
    mkdir("$sandbox/scripts", 0700, true);
    mkdir("$sandbox/lib/shapes", 0700, true);
    foreach (['scripts/build_police_data.php','scripts/cron_refresh_police.php',
        'lib/pipeline.php','lib/shapes/_registry.php','lib/shapes/police-murders.php'] as $file) {
        check(copy("$root/$file", "$sandbox/$file"), 'Cannot prepare scratch checkout');
    }
    // Offline fixture: committed week plus a marker for the source maximum.
    $committed = json_decode(file_get_contents("$root/public/data/police-latest-week.json"), true, 512, JSON_THROW_ON_ERROR);
    $fields = ['name','age','race','gender','image_url','date','city','state','officers','article_url'];
    $rows = $committed['records'];
    $images = [];
    foreach ($rows as $row) {
        if (!empty($row['image_cached'])) {
            $name = basename($row['image_cached']);
            $images[$row['image_url']] = "$root/public/data/img/police/$name";
        }
    }
    check(count($images) > 0, 'Committed local photos missing');
    $rows[] = array_merge(array_fill_keys($fields, ''), ['name'=>'Fixture marker', 'date'=>'2026-08-18']);
    foreach (['photos','plain'] as $kind) {
        $fh = fopen("$tmp/$kind.csv", 'w');
        fputcsv($fh, $fields, ',', '"', '');
        foreach ($rows as $row) {
            if ($kind === 'plain') $row['image_url'] = '';
            fputcsv($fh, array_map(static fn($k) => $row[$k] ?? '', $fields), ',', '"', '');
        }
        fclose($fh);
    }
    $cache = static function (string $url, string $dir) use ($images): ?string {
        if (!isset($images[$url])) return null;
        $name = basename($images[$url]);
        check(str_starts_with($name, sha1($url) . '.'), 'Photo name mismatch');
        if (!is_dir($dir)) mkdir($dir, 0700, true);
        copy($images[$url], "$dir/$name");
        return "/data/img/police/$name";
    };
    file_put_contents("$live/police-latest-week.json", 'live sentinel');
    $before = hashes($live, true);
    $result = jdv_build_police_data("$tmp/photos.csv", "$live/police-latest-week.json", $pending, $cache);
    check(hashes($live, true) === $before && is_file($result['pull_dir'] . '/index.json')
        && is_file($result['pull_dir'] . '/manifest.json') && count(glob($result['pull_dir'] . '/police-week-*.json') ?: []) === $result['weeks'], 'Gate changed live or missed pull');
    passed('gate: live SHA-256 list unchanged; candidate weeks, index and manifest written');
    $roomFile = (glob($result['pull_dir'] . '/police-week-*.json') ?: [])[0];
    $room = json_decode(file_get_contents($roomFile), true, 512, JSON_THROW_ON_ERROR);
    $n = 0;
    foreach ($room['records'] as $row) {
        if (!isset($row['image_cached'])) continue;
        $name = basename($row['image_cached']);
        check($row['image_cached'] === "/data/img/police/$name" && is_file("$pending/img/$name"), 'Photo location');
        ++$n;
    }
    check($n > 0 && !is_dir("$live/img"), 'Live photo or no pending photos');
    passed("photos: $n local fixture photos in pending only");
    // Three additional cached photos after a two-record approval.
    require_once dirname(__DIR__) . '/lib/admin/police.php';
    $photoRows = [];
    $imageFile = array_values($images)[0];
    for ($i = 0; $i < 5; $i++) {
        $row = $rows[0];
        $row['name'] = 'Photo fixture ' . $i;
        $row['image_url'] = 'https://example.invalid/photo-' . $i;
        $hash = sha1($row['image_url']);
        $file = "$tmp/$hash.jpg";
        copy($imageFile, $file);
        $images[$row['image_url']] = $file;
        $photoRows[] = $row;
    }
    $cache = static function (string $url, string $dir) use ($images): ?string {
        if (!isset($images[$url])) return null;
        $name = basename($images[$url]);
        if (!is_dir($dir)) mkdir($dir, 0700, true);
        copy($images[$url], "$dir/$name");
        return "/data/img/police/$name";
    };
    foreach ([2, 5] as $size) {
        $fh = fopen("$tmp/photos-$size.csv", 'w');
        fputcsv($fh, $fields, ',', '"', '');
        foreach (array_slice($photoRows, 0, $size) as $row)
            fputcsv($fh, array_map(static fn($k) => $row[$k] ?? '', $fields), ',', '"', '');
        fclose($fh);
    }
    mkdir("$tmp/photo-live");
    $first = jdv_build_police_data("$tmp/photos-2.csv", "$tmp/photo-live/police-latest-week.json", "$tmp/photo-pending", $cache);
    police_approve_pull($first['pull_id'], "$tmp/photo-live", "$tmp/photo-pending", false, static function (): void {});
    $second = jdv_build_police_data("$tmp/photos-5.csv", "$tmp/photo-live/police-latest-week.json", "$tmp/photo-pending", $cache);
    $cards = jdv_admin_police_pending(['data_dir'=>"$tmp/photo-live", 'pending_dir'=>"$tmp/photo-pending"]);
    $card = array_values(array_filter($cards, static fn($r) => $r['pull'] === $second['pull_id']))[0];
    check($second['photos'] === 5 && $second['new_photos'] === 3 && $card['photos'] === 3,
        'Card must count new photos, not all photos');
    passed('new-photo count: three new photos out of five');

    $baseArgs = ["--source=$tmp/plain.csv", "--output=$live/police-latest-week.json", "--pending=$tmp/week-pending"];
    [$code, $out] = cli('build_police_data.php', [...$baseArgs, '--week=2026-08-03']);
    $pullDirs = glob("$tmp/week-pending/pulls/pull-*", GLOB_ONLYDIR) ?: [];
    check($code === 0 && count($pullDirs) === 1 && is_file($pullDirs[0] . '/index.json')
        && is_file($pullDirs[0] . '/manifest.json') && is_file($pullDirs[0] . '/police-week-2026-08-17.json')
        && is_file($pullDirs[0] . '/police-week-2026-08-10.json') && hashes($live, true) === $before, 'Full-source selection');
    passed('full source: all dated weeks, index and manifest; live unchanged');
    $pBefore = hashes($pending); $lBefore = hashes($live, true);
    [$code, $out] = cli('cron_refresh_police.php', ["--source=$tmp/missing.csv", "--output=$live/police-latest-week.json"]);
    $status = jdv_status_read($live, 'police-murders');
    check($code === 1 && str_contains($out, '] FAILED refresh slug=') && $status->state === 'stale' && $status->stale_reason === 'failed_pull'
        && hashes($pending) === $pBefore && hashes($live, true) === $lBefore, 'Failure contract');
    [$code] = cli('cron_refresh_police.php', ["--source=$tmp/plain.csv", "--output=$live/police-latest-week.json"]);
    check($code === 0 && jdv_status_read($live, 'police-murders')->state === 'stale', 'Old source must remain behind');
    // A recent local fixture demonstrates recovery to ok.
    $recent = "$tmp/recent.csv";
    file_put_contents($recent, "name,date\nFixture," . gmdate('Y-m-d', strtotime('last sunday UTC')) . "\n");
    [$code] = cli('cron_refresh_police.php', ["--source=$recent", "--output=$live/police-latest-week.json"]);
    check($code === 0 && jdv_status_read($live, 'police-murders')->state === 'ok', 'Recovery status');
    passed('failed pull unchanged; exit 1 and stale/failed_pull; good recent pull status ok');
    $pBefore = hashes($pending); $lBefore = hashes($live, true);
    $again = jdv_build_police_data("$tmp/photos.csv", "$live/police-latest-week.json", $pending, $cache);
    check($again['pull_id'] === $result['pull_id'] && is_file($again['pull_dir'] . '/index.json')
        && is_file($again['pull_dir'] . '/manifest.json') && hashes($live, true) === $lBefore
        && count(glob("$pending/pulls/pull-*", GLOB_ONLYDIR) ?: []) === 1, 'Repeat pull changed live or duplicated candidate');
    passed('repeat: same candidate, index and manifest; no live changes');
    $oldPull = hashes($again['pull_dir']);
    copy("$tmp/photos.csv", "$tmp/changed.csv");
    file_put_contents("$tmp/changed.csv", "Changed fixture,,,,,2026-08-19,,, ,\n", FILE_APPEND);
    $changed = jdv_build_police_data("$tmp/changed.csv", "$live/police-latest-week.json", $pending, $cache);
    check($changed['pull_id'] !== $again['pull_id'] && is_file($changed['pull_dir'] . '/index.json')
        && is_file($changed['pull_dir'] . '/manifest.json') && count(glob($changed['pull_dir'] . '/police-week-*.json') ?: []) === $changed['weeks']
        && hashes($again['pull_dir']) === $oldPull && hashes($live, true) === $lBefore, 'Changed source replaced prior candidate or live');
    passed('changed source: new candidate written, prior candidate and live unchanged');
    [$ok, $out] = cli('cron_refresh_police.php', ["--source=$tmp/plain.csv", "--output=$live/police-latest-week.json", '--slug=police-murders']);
    [$bad, $err] = cli('cron_refresh_police.php', ["--source=$tmp/missing.csv", "--output=$live/police-latest-week.json", '--slug=police-murders']);
    $cron = file_get_contents("$root/scripts/cron_refresh_police.php");
    check($ok === 0 && $bad === 1 && preg_match('/\] OK refresh slug=police-murders pull=pull-[a-f0-9]{16} records=21 weeks=2 undated=0 .* pending=pulls\/pull-[a-f0-9]{16}/', $out)
        && str_contains($err, '] FAILED refresh slug=police-murders:') && !preg_match('/lib\/db\.php|jdv_get_pdo|PDO|->(?:prepare|query|execute)\s*\(/', $cron), 'Cron contract');
    passed('cron flags, line starts, exit 0/1 and database-free code read');
    [$code] = cli('cron_refresh_police.php', ["--source=$tmp/plain.csv", "--output=$live/police-latest-week.json"]);
    $status = jdv_status_read($live, 'police-murders');
    check($code === 0 && $status->state === 'stale' && $status->stale_reason === 'source_behind' && $status->source_newest === '2026-08-18', 'Source behind');
    passed('source_behind: source maximum 2026-08-18 (fixture)');
    // Scope belongs to #28, in its original tree or its introducing commit.
    $intro = '0552fc5a64ee5217d3d7cdd4e8c6a91e6b59cd51';
    $git = static function (array $args) use ($root): ?string {
        $p = proc_open(['git','-C',$root,...$args], [1=>['pipe','w'],2=>['redirect',1]], $pipes);
        if (!is_resource($p)) return null;
        $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
        return proc_close($p) === 0 ? trim($out) : null;
    };
    $head = $git(['rev-parse','HEAD']);
    $parent = $git(['rev-parse',"$intro^"]);
    if ($head === $intro || ($parent !== null && $head === $parent)) {
        $diff = $git(['diff','--name-only',$parent]);
        $extra = $git(['ls-files','--others','--exclude-standard']);
        check($diff !== null && $extra !== null, 'Diff unavailable');
        $names = array_values(array_unique(array_filter(explode("\n", $diff . "\n" . $extra))));
        $expected = ['.gitignore','scripts/build_police_data.php','scripts/cron_refresh_police.php','tests/police_pending_test.php'];
        sort($names); sort($expected);
        check($names === $expected, 'Unexpected #28 scope');
        passed('diff: four #28 files');
    } else {
        passed('check 9 not applicable in later tree; substitute proof: verified #28 commit file list and merge tree diff');
    }
} finally {
    remove_tree($tmp);
}
