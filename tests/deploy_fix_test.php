<?php
require_once __DIR__ . '/../lib/pipeline.php';

function verify_deploy($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
}
function deploy_command($args) {
    exec(implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1', $out, $code);
    return [$code, implode("\n", $out)];
}
function deploy_clean($dir) {
    foreach (new DirectoryIterator($dir) as $entry) {
        if ($entry->isDot()) continue;
        if ($entry->isDir() && !$entry->isLink()) deploy_clean($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($dir);
}
$tmp = sys_get_temp_dir() . '/jdv-deploy-' . bin2hex(random_bytes(8));
mkdir($tmp);
mkdir("$tmp/public/data", 0777, true);
$dir = "$tmp/public/data";
try {
    // Load the actual read function with __DIR__ pointing at the scratch public folder.
    $index = file_get_contents(__DIR__ . '/../public/index.php');
    $start = strpos($index, 'function jdv_read_exhibit_json(');
    $end = strpos($index, "\nfunction jdv_render_404(", $start);
    verify_deploy($start !== false && $end !== false, 'Read function not found');
    file_put_contents("$tmp/public/read.php", "<?php\n" . substr($index, $start, $end - $start));
    require "$tmp/public/read.php";
    $records = [['name'=>'A'], ['name'=>'B'], ['name'=>'C']];
    file_put_contents("$dir/police.json", json_encode(['schema'=>'jdv-data/1','exhibit'=>'police','records'=>$records]));
    verify_deploy(jdv_read_exhibit_json('/data/police.json') === $records, 'Envelope rows');
    echo "1 PASS envelope unwrap\n";
    file_put_contents("$dir/bare.json", json_encode(array_slice($records, 0, 2)));
    verify_deploy(jdv_read_exhibit_json('/data/bare.json') === array_slice($records, 0, 2), 'Bare rows');
    echo "2 PASS bare list\n";
    file_put_contents("$dir/bad.json", '{');
    verify_deploy(jdv_read_exhibit_json('/data/missing.json') === null
        && jdv_read_exhibit_json('/data/bad.json') === null, 'Failure paths');
    echo "3 PASS missing and invalid JSON\n";

    $at = '2026-01-02T03:04:05Z';
    $envelope = ['schema'=>'jdv-data/1','exhibit'=>'incarceration-landscape','updated_at'=>$at];
    file_put_contents("$dir/vera-jail-2010.json", json_encode($envelope));
    file_put_contents("$dir/wrong.json", json_encode(array_merge($envelope, ['exhibit'=>'wrong'])));
    file_put_contents("$dir/invalid.json", json_encode(array_merge($envelope, ['updated_at'=>'bad'])));
    $cli = [PHP_BINARY, __DIR__ . '/../scripts/touch_exhibit.php', '--exhibit', 'incarceration',
        '--shape-slug', 'incarceration-landscape', '--output-dir', $dir];
    $snapshot = function () use ($dir) {
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
            $files[$f->getPathname()] = hash_file('sha256', $f->getPathname());
        }
        ksort($files);
        return $files;
    };
    $before = $snapshot();
    foreach (['../escape.json', 'wrong.json', 'invalid.json'] as $file) {
        [$code] = deploy_command([...$cli, '--file', $file]);
        verify_deploy($code !== 0 && $snapshot() === $before, "Refusal: $file");
    }
    echo "4 PASS traversal, identity and timestamp refusals\n";
    [$code, $out] = deploy_command([...$cli, '--file', 'vera-jail-2010.json', '--dry-run']);
    $status = json_decode(substr($out, strpos($out, '{')), true);
    verify_deploy($code === 0 && str_contains($out, 'updated_at=2026-01-02 03:04:05')
        && $status['files'] === ['vera-jail-2010.json'] && $status['last_good_at'] === $at
        && $status['run_place'] === 'off-host' && $snapshot() === $before, 'Dry run');
    echo "5 PASS dry-run value and status, no writes\n";
    mkdir("$dir/status");
    file_put_contents("$dir/status/incarceration.json", json_encode($status));
    file_put_contents("$dir/vera-prison-2010.json", json_encode($envelope));
    $before = $snapshot();
    [$code, $out] = deploy_command([...$cli, '--file', 'vera-prison-2010.json', '--dry-run']);
    $union = json_decode(substr($out, strpos($out, '{')), true);
    verify_deploy($code === 0 && $union['files'] === ['vera-jail-2010.json','vera-prison-2010.json']
        && $snapshot() === $before, 'Status union');
    echo "6 PASS status union through dry-run\n";
    [$code, $out] = deploy_command([PHP_BINARY, __DIR__ . '/pipeline_core_test.php']);
    verify_deploy($code === 0, "Core suite failed: $out");
    copy(__DIR__ . '/../public/data/police-latest-week.json', "$dir/police.json");
    [$code, $out] = deploy_command([PHP_BINARY, __DIR__ . '/../scripts/touch_exhibit.php',
        '--exhibit', 'police', '--output-dir', $dir, '--dry-run']);
    $police = json_decode(file_get_contents("$dir/police.json"));
    verify_deploy($code === 0 && str_contains($out, 'updated_at=' . str_replace(['T','Z'], [' ',''], $police->updated_at)), 'Police dry-run');
    echo "7 PASS core suite and default Police dry-run\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: " . $e->getMessage() . "\n");
    exit(1);
} finally {
    deploy_clean($tmp);
}
