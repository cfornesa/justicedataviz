<?php
require_once __DIR__ . '/../lib/pipeline.php';

function check(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
function command(array $args): array {
    $line = implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1';
    exec($line, $out, $code);
    return [$code, implode("\n", $out)];
}
function clean_tree(string $dir): void {
    foreach (new DirectoryIterator($dir) as $entry) {
        if ($entry->isDot()) continue;
        if ($entry->isDir() && !$entry->isLink()) clean_tree($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($dir);
}
$tmp = sys_get_temp_dir() . '/jdv-core-' . bin2hex(random_bytes(8));
mkdir($tmp);
mkdir("$tmp/data");
mkdir("$tmp/app");
mkdir("$tmp/app/lib");
mkdir("$tmp/app/lib/shapes");
mkdir("$tmp/app/scripts");
copy(__DIR__ . '/../lib/pipeline.php', "$tmp/app/lib/pipeline.php");
copy(__DIR__ . '/../lib/shapes/_registry.php', "$tmp/app/lib/shapes/_registry.php");
foreach (['publish_candidate.php','touch_exhibit.php'] as $file) copy(__DIR__ . "/../scripts/$file", "$tmp/app/scripts/$file");
file_put_contents("$tmp/app/lib/shapes/synthetic.php", <<<'SPEC'
<?php
return [
    'layer'=>'sample', 'required_fields'=>[], 'record_required_fields'=>['value'],
    'coverage_required'=>['start'=>'date','end'=>'date'], 'totals_required'=>['count'],
    'validate'=>function ($data) {
        if ($data->totals->count !== count($data->records)) throw new RuntimeException('Count mismatch');
    }
];
SPEC
);
$spec = jdv_shape('synthetic', "$tmp/app/lib/shapes");
$dir = "$tmp/data";
$now = jdv_now();
$date = substr($now, 0, 10);
$parts = function ($value) use ($date) {
    return [
        'source'=>(object)['name'=>'Synthetic','url'=>'https://example.test','release'=>null],
        'credit'=>'Synthetic fixture', 'coverage'=>(object)['start'=>$date,'end'=>$date],
        'totals'=>(object)['count'=>1], 'records'=>[(object)['value'=>$value]]
    ];
};
$run = function ($pull, $opts = []) use ($dir, $spec, $now) {
    return jdv_run('synthetic', $dir, $spec, $pull, $opts + ['now'=>$now]);
};
$live = "$dir/synthetic.json";
$status = function () use ($dir) { return jdv_status_read($dir, 'synthetic'); };
$hash = function () use ($live) { return hash_file('sha256', $live); };
$passed = 0;
try {
    check($status() === null, 'missing status must be not recorded');
    check($run(fn()=>$parts(1)) === 0 && is_file($live), 'good run');
    check(jdv_json(file_get_contents($live))->updated === $date && $status()->state === 'ok', 'good date/status');
    echo "1 PASS good run\n"; $passed++;
    $before = $hash();
    check($run(function () { throw new RuntimeException('pull failed'); }) === 1, 'failed pull exit');
    check($hash() === $before && $status()->state === 'stale' && $status()->stale_reason === 'failed_pull', 'failed pull preservation');
    check(!glob("$dir/.tmp-*") && !glob("$dir/status/.tmp-*"), 'temporary files remain');
    echo "2 PASS failed pull preserves SHA-256\n"; $passed++;
    check($run(fn()=>$parts(2)) === 0 && $status()->state === 'ok' && $hash() !== $before, 'recovery');
    echo "3 PASS recovery\n"; $passed++;
    $before = $hash();
    $valid = jdv_envelope('synthetic', $spec, $parts(3), $now);
    foreach (['empty','missing','wrong'] as $case) {
        $bad = clone $valid;
        if ($case === 'empty') $bad->records = [];
        if ($case === 'missing') unset($bad->updated);
        if ($case === 'wrong') $bad->updated = '2000-01-01';
        check($run(fn()=>$bad, ['candidate'=>true]) === 1 && $hash() === $before && $status()->state === 'stale', "invalid $case");
    }
    echo "4 PASS empty, missing and wrong dates rejected\n"; $passed++;
    check($run(fn()=>$parts(4), ['writer'=>function ($path, $json) { file_put_contents($path, substr($json, 0, 5)); return false; }]) === 1
        && $hash() === $before && !glob("$dir/.tmp-*"), 'interrupted write');
    echo "5 PASS interrupted write preserves SHA-256\n"; $passed++;
    $lock = fopen("$dir/.lock-synthetic", 'c');
    check(flock($lock, LOCK_EX | LOCK_NB), 'hold lock');
    try {
        $oldStatus = file_get_contents("$dir/status/synthetic.json");
        check($run(fn()=>$parts(5)) === 1 && $hash() === $before
            && file_get_contents("$dir/status/synthetic.json") === $oldStatus, 'lock contention');
    } finally { flock($lock, LOCK_UN); fclose($lock); }
    echo "6 PASS held lock preserves data and status\n"; $passed++;
    file_put_contents("$tmp/good.json", json_encode($valid));
    $bad = clone $valid; $bad->records = [];
    file_put_contents("$tmp/bad.json", json_encode($bad));
    $cli = [PHP_BINARY, "$tmp/app/scripts/publish_candidate.php", '--exhibit', 'synthetic', '--output-dir', $dir, '--candidate'];
    [$code] = command([...$cli, "$tmp/good.json"]);
    check($code === 0 && $status()->state === 'ok', 'good candidate');
    $before = $hash();
    [$code] = command([...$cli, "$tmp/bad.json"]);
    check($code === 1 && $hash() === $before && $status()->state === 'stale', 'bad candidate');
    echo "7 PASS candidate CLI good/bad\n"; $passed++;
    [$code, $out] = command([PHP_BINARY, "$tmp/app/scripts/touch_exhibit.php", '--exhibit', 'synthetic', '--output-dir', $dir, '--dry-run']);
    check($code === 0 && strpos($out, str_replace(['T','Z'], [' ',''], $now)) !== false, 'dry run');
    echo "8 PASS dry-run: $out\n"; $passed++;
    check($run(function () { throw new RuntimeException('failed /private/example/file.csv https://example.test/data?token=secret'); }) === 1, 'error run');
    $err = $status()->last_error;
    check(strpos($err, '/private') === false && strpos($err, '?') === false && strpos($err, 'secret') === false && strlen($err) <= 300, 'error sanitization');
    echo "9 PASS error sanitized\n"; $passed++;
    $named = ['output_file'=>'first-layer.json'];
    check($run(fn()=>$parts(10), $named) === 0, 'first named publish');
    $firstHash = hash_file('sha256', "$dir/first-layer.json");
    check($run(fn()=>$parts(11), ['output_file'=>'second-layer.json']) === 0, 'second named publish');
    check(is_file("$dir/second-layer.json") && hash_file('sha256', "$dir/first-layer.json") === $firstHash
        && $status()->state === 'ok' && $status()->files === ['synthetic.json','first-layer.json','second-layer.json'],
        'named files preserved and listed');
    check($run(fn()=>$parts(10), $named) === 0
        && $status()->files === ['synthetic.json','first-layer.json','second-layer.json'], 'unique status names');
    echo "10 PASS named publishes preserve first hash and accumulate unique names\n";
    $oldStatus = file_get_contents("$dir/status/synthetic.json");
    $oldFiles = array_values(array_diff(scandir($dir), ['.','..']));
    foreach (['sub/file.json','../escape.json','bad.name.json','Upper.json'] as $name) {
        try {
            $run(fn()=>$parts(12), ['output_file'=>$name]);
            throw new RuntimeException('unsafe name accepted');
        } catch (RuntimeException $e) {
            check($e->getMessage() === 'Invalid output file name', 'unexpected name result');
        }
        check(file_get_contents("$dir/status/synthetic.json") === $oldStatus
            && array_values(array_diff(scandir($dir), ['.','..'])) === $oldFiles, 'unsafe name wrote files');
    }
    echo "11 PASS unsafe names leave files and status untouched\n";
    $secondHash = hash_file('sha256', "$dir/second-layer.json");
    $bad = clone $valid; $bad->records = [];
    check($run(fn()=>$bad, ['candidate'=>true,'output_file'=>'third-layer.json']) === 1
        && !file_exists("$dir/third-layer.json") && hash_file('sha256', "$dir/first-layer.json") === $firstHash
        && hash_file('sha256', "$dir/second-layer.json") === $secondHash
        && $status()->state === 'stale' && $status()->stale_reason === 'failed_pull'
        && $status()->files === ['synthetic.json','first-layer.json','second-layer.json'], 'named failure preservation');
    echo "12 PASS named failure preserves files and status list\n";

    $publish = function ($slug, $value, $file = null) use ($dir, $spec, $parts, $now) {
        $options = ['now'=>$now];
        if ($file !== null) $options['output_file'] = $file;
        return jdv_run($slug, $dir, $spec, fn()=>$parts($value), $options);
    };
    check($publish('tmk', 20, 'tmk-episodes.json') === 0
        && $publish('ice', 21) === 0, 'ownership setup');
    $target = "$dir/tmk-episodes.json";
    $tmkHash = hash_file('sha256', $target);
    $tmkStatus = file_get_contents("$dir/status/tmk.json");
    $iceStatus = file_get_contents("$dir/status/ice.json");
    check($publish('ice', 22, 'tmk-episodes.json') === 1
        && hash_file('sha256', $target) === $tmkHash
        && file_get_contents("$dir/status/tmk.json") === $tmkStatus
        && file_get_contents("$dir/status/ice.json") === $iceStatus, 'cross-exhibit refusal');
    echo "13 PASS cross-exhibit refusal preserves target hash and both statuses\n";
    check($publish('tmk', 23, 'tmk-episodes.json') === 0
        && hash_file('sha256', $target) !== $tmkHash
        && jdv_status_read($dir, 'tmk')->files === ['tmk-episodes.json'], 'own refresh');
    echo "14 PASS own refresh lists name once\n";
    check($publish('tmk', 24, 'new-layer.json') === 0 && is_file("$dir/new-layer.json"), 'new name');
    echo "15 PASS new name\n";
    foreach (['not JSON', '{}', '{"exhibit":null}'] as $invalid) {
        file_put_contents("$dir/unknown.json", $invalid);
        $old = file_get_contents("$dir/status/tmk.json");
        check($publish('tmk', 25, 'unknown.json') === 1
            && file_get_contents("$dir/unknown.json") === $invalid
            && file_get_contents("$dir/status/tmk.json") === $old, 'unknown ownership');
    }
    echo "16 PASS undecodable or missing ownership preserves target and status\n";
    check($publish('police', 26) === 0 && is_file("$dir/police.json")
        && jdv_json(file_get_contents("$dir/police.json"))->exhibit === 'police', 'default path');
    echo "17 PASS default police path\n";
    file_put_contents("$dir/police.json", file_get_contents($target));
    $old = file_get_contents("$dir/status/police.json");
    $policeHash = hash_file('sha256', "$dir/police.json");
    check($publish('police', 27) === 1 && hash_file('sha256', "$dir/police.json") === $policeHash
        && file_get_contents("$dir/status/police.json") === $old, 'default ownership refusal');
    echo "18 PASS default path refuses another owner\n";

} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: " . $e->getMessage() . "\n");
} finally {
    clean_tree($tmp);
}
exit($passed === 9 ? 0 : 1);
