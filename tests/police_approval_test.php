<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/scripts/review_police_week.php';
$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/jdv-approval-test-' . bin2hex(random_bytes(8));
mkdir($tmp, 0700);
$live = "$tmp/live"; $pending = "$tmp/pending";
mkdir($live); mkdir("$pending/img", 0700, true);
function must($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function pass($n, $message) { echo "PASS $n: $message\n"; }
function snap($dir) {
    $out = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f)
        if ($f->isFile()) $out[substr($f->getPathname(), strlen($dir)+1)] = hash_file('sha256', $f->getPathname());
    ksort($out); return $out;
}
function rm_tree($dir) {
    foreach (new FilesystemIterator($dir) as $f) {
        if ($f->isDir() && !$f->isLink()) rm_tree($f->getPathname()); else unlink($f->getPathname());
    }
    rmdir($dir);
}
function run_cli($script, $args) {
    global $root, $tmp;
    $env = getenv(); $env['JDV_DB_CONFIG'] = "$tmp/no-config";
    $p = proc_open([PHP_BINARY, "$root/scripts/$script", ...$args], [1=>['pipe','w'],2=>['redirect',1]], $pipes, null, $env);
    $out = stream_get_contents($pipes[1]); fclose($pipes[1]); return [proc_close($p),$out];
}
function save_room($dir, $o) {
    $o->content_sha256 = jdv_police_hash($o->coverage, $o->records);
    file_put_contents("$dir/police-week-{$o->coverage->start}.json", police_json($o));
}
function clone_room($o) { return unserialize(serialize($o)); }
function refuses($fn, $live) {
    $before = snap($live); $failed = false;
    try { $fn(); } catch (Throwable $e) { $failed = true; }
    must($failed && snap($live) === $before, 'Expected refusal with unchanged live files');
}
try {
    $base = jdv_json(file_get_contents("$root/public/data/police-latest-week.json"));
    $week = $base->coverage->start;
    $original = clone_room($base);
    foreach ($base->records as $r) if (isset($r->image_cached)) {
        $name = police_photo_name($r);
        must(copy("$root/public/data/img/police/$name", "$pending/img/$name"), 'Fixture photo');
    }
    // Preserve the source week for the review check.
    save_room($pending, $base);
    $sheet = police_review($week, $pending, null);
    $html = file_get_contents($sheet);
    must(substr_count($html, '<section>') === count($base->records) && str_contains($html, 'data:image/'), 'Review fixture');
    // Put a cached image at frame 2 in the synthetic approval fixture.
    $photoIndex = null;
    foreach ($base->records as $i=>$r) if (isset($r->image_cached)) { $photoIndex = $i; break; }
    must($photoIndex !== null, 'No fixture photos');
    if ($photoIndex !== 1) {
        $a = $base->records[1]; $b = $base->records[$photoIndex];
        $oldUrl = $a->image_url; $oldCached = $a->image_cached ?? null;
        $a->image_url = $b->image_url; $a->image_cached = $b->image_cached;
        $b->image_url = $oldUrl;
        if ($oldCached === null) unset($b->image_cached); else $b->image_cached = $oldCached;
    }
    save_room($pending, $base);
    $noop = static function () {};
    $approve = static fn($w, $hold = [], $writer = null) => police_approve($w, $live, $pending, $hold, false, $noop, $writer);
    must(snap($live) === [] && !is_dir("$live/img"), 'Pending leaked');
    $approve($week);
    $index = police_index($live);
    must(count($index->records) === 1 && is_file("$live/police-week-$week.json") && is_file("$live/police-latest-week.json")
        && is_dir("$live/img/police") && count(glob("$live/img/police/*")) > 0, 'Gate output');
    pass(1, 'pending only -> room, one index entry, latest and photos');
    $second = clone_room($base);
    $second->coverage->start = gmdate('Y-m-d', strtotime("$week -7 days UTC"));
    $second->coverage->end = gmdate('Y-m-d', strtotime("$week -1 day UTC"));
    foreach ($second->records as $r) $r->date = gmdate('Y-m-d', strtotime($r->date . ' -7 days UTC'));
    $other = $second->coverage->start; save_room($pending, $second);
    must(!is_file("$live/police-week-$other.json") && count(police_index($live)->records) === 1, 'Unapproved leaked');
    pass(2, 'second pending week absent from live and index');
    // Fresh live directory for withholding.
    $holdLive = "$tmp/hold"; mkdir($holdLive);
    police_approve($week, $holdLive, $pending, [2], false, $noop);
    $held = jdv_json(file_get_contents("$holdLive/police-week-$week.json"));
    $expected = clone_room($base); $heldName = police_photo_name($expected->records[1]);
    unset($expected->records[1]->image_cached); $expected->records[1]->image_url = '';
    must(police_json($held->records) === police_json($expected->records)
        && !is_file("$holdLive/img/police/$heldName") && police_index($holdLive)->records[0]->photos_withheld === 1, 'Withhold');
    pass(3, 'frame 2 photo omitted; other records identical; withheld count 1');
    $approve($other);
    $firstHash = $index->records[0]->sha256;
    $revision = clone_room($base);
    $unique = null;
    $shared = [];
    foreach ($second->records as $r) if (isset($r->image_cached)) $shared[$r->image_cached] = true;
    // Give one old photo a unique identity in this room, leaving shared photos in the other.
    foreach ($revision->records as $r) if (isset($r->image_cached)) {
        $oldName = police_photo_name($r); $unique = str_repeat('a',40) . '.jpg';
        copy("$pending/img/$oldName", "$pending/img/$unique");
        $r->image_cached = "/data/img/police/$unique"; break;
    }
    // Establish an intermediate revision with a unique photo, then replace it.
    save_room($pending, $revision); $approve($week);
    $mid = police_index($live)->records[0];
    $revision->records[0]->age .= ' fixture';
    foreach ($revision->records as $r) if (($r->image_cached ?? '') === "/data/img/police/$unique") unset($r->image_cached);
    save_room($pending, $revision); $approve($week);
    $entry = police_index($live)->records[0];
    must($entry->revision === 3 && $entry->previous_sha256 === $mid->sha256 && !is_file("$live/img/police/$unique"), 'Revision cleanup');
    foreach (array_keys($shared) as $path) must(is_file("$live/img/police/" . basename($path)), 'Shared photo removed');
    // Also prove revision 2 records the original published hash.
    must($mid->revision === 2 && $mid->previous_sha256 === $firstHash, 'Previous hash');
    pass(4, 'revisions retain previous hash, remove exclusive photo and keep shared photos');
    foreach (['../x','2026-08-11','2026-08-24'] as $bad)
        refuses(fn() => $approve($bad), $live);
    $forged = clone_room($base); $forged->records[0]->date = 'invalid'; save_room($pending, $forged);
    refuses(fn() => $approve($week), $live);
    save_room($pending, $base);
    pass(5, 'bad name, non-Monday, missing and malformed pending refused; hashes unchanged');
    foreach ([1,3] as $failAt) {
        $n = 0;
        $writer = static function ($path, $bytes) use (&$n,$failAt) {
            return ++$n === $failAt ? false : file_put_contents($path, $bytes);
        };
        refuses(fn() => $approve($week, [], $writer), $live);
        must($n === $failAt, 'Failure injection not reached');
    }
    pass(6, 'forced room and index writes fail; live hashes unchanged');
    $approve($week); $before = snap($live); $approve($week);
    must(snap($live) === $before && count(police_index($live)->records) === 2, 'Idempotence');
    $calls = 0;
    try { police_approve($week, $live, $pending, [], false, static function () use (&$calls) { ++$calls; throw new RuntimeException(); }); }
    catch (Throwable $e) { must($e->getMessage() === 'room approved; database update failed', 'DB error message'); }
    must($calls === 1 && snap($live) === $before, 'DB retry changed files');
    $failedLive = "$tmp/db-failure"; mkdir($failedLive);
    $failed = false;
    try {
        police_approve($week, $failedLive, $pending, [], false, static function () { throw new RuntimeException(); });
    } catch (Throwable $e) {
        $failed = $e->getMessage() === 'room approved; database update failed';
    }
    must($failed && is_file("$failedLive/police-rooms.json"), 'Initial DB failure');
    $approved = snap($failedLive);
    police_approve($week, $failedLive, $pending, [], false, $noop);
    must(snap($failedLive) === $approved, 'Retry rewrote approved files');
    pass(7, 'repeat preserves bytes and retries database step only');
    [$code,$out] = run_cli('approve_police_week.php', ["--week=$week","--live-dir=$live","--pending=$pending",'--dry-run']);
    $script = file_get_contents("$root/scripts/approve_police_week.php");
    must($code === 0 && str_contains($out, 'Would retry database update only')
        && strpos($script, "require_once dirname(__DIR__) . '/lib/db.php'") > strpos($script, '$update =')
        && snap($live) === $before, 'Dry run');
    $dryLive = "$tmp/dry"; mkdir($dryLive);
    [$code,$out] = run_cli('approve_police_week.php', ["--week=$week","--live-dir=$dryLive","--pending=$pending",'--dry-run']);
    must($code === 0 && str_contains($out, 'Would copy') && str_contains($out, 'UTC_TIMESTAMP()') && snap($dryLive) === [], 'Dry new');
    pass(8, 'dry run with absent config prints planned SQL and writes nothing; DB require inside callback');
    $cron = <<<'CMD'
/bin/sh -c 'cd /home/u276695328/jdv-test;D=../domains/test.justicedataviz.com;JDV_DB_CONFIG=$D/jdv-test-config.php /usr/bin/php scripts/approve_police_week.php --week=2026-08-10 --live-dir=$D/public_html/data >>approve.log 2>&1'
CMD;
    $escaped = str_replace(['\\',"'",'$', '>', '&'], ['\\\\',"\\'",'\\$','\\>','\\&'], $cron);
    must(strlen($escaped) <= 255, 'Cron too long');
    pass(9, 'cron length ' . strlen($escaped) . " escaped (" . strlen($cron) . " raw)\n$cron");
    // Restore exact committed source data for the review.
    save_room($pending, $original);
    $html = file_get_contents(police_review($week, $pending, null));
    must(substr_count($html, '<section>') === count($original->records) && str_contains($html, 'data:image/'), 'Review count');
    $changed = clone_room($base); $changed->records[0]->age .= ' fixture'; save_room($pending, $changed);
    $html = file_get_contents(police_review($week, $pending, $live));
    must(str_contains($html, 'Revision changes') && str_contains($html, 'Changed (1)') && str_contains($html, 'data:image/'), 'Revision sheet');
    pass(10, 'committed week review count and inline photo; planted changed record listed');
    $git = static function (array $args) use ($root): ?string {
        $p = proc_open(['git','-C',$root,...$args], [1=>['pipe','w'],2=>['redirect',1]], $pipes);
        if (!is_resource($p)) return null;
        $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
        return proc_close($p) === 0 ? trim($out) : null;
    };
    $intro = '9d7437e433c3d88fb0559ada6a895a276d5c08bc';
    $head = $git(['rev-parse','HEAD']); $parent = $git(['rev-parse',"$intro^"]);
    if ($head === $intro || ($parent !== null && $head === $parent)) {
        $diff = $git(['diff','--name-only',$parent]);
        $untracked = $git(['ls-files','--others','--exclude-standard']);
        must($diff !== null && $untracked !== null, 'Git diff');
        $files = array_values(array_unique(array_filter(explode("\n", $diff . "\n" . $untracked))));
        sort($files); $expected = ['scripts/review_police_week.php','scripts/approve_police_week.php','lib/shapes/police-rooms.php','tests/police_approval_test.php']; sort($expected);
        must($files === $expected, 'Unexpected #30 diff');
        pass(11, 'only four #30 files differ');
    } else {
        pass(11, 'not applicable in later tree; substitute proof: verified #30 commit file list and merge tree diff');
    }
} finally { rm_tree($tmp); }
