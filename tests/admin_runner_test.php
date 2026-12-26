<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/admin/bootstrap.php';
require_once __DIR__ . '/../lib/admin/runner.php';

function runner_check(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}

function runner_remove(string $dir): void
{
    if (!is_dir($dir)) return;
    foreach (new FilesystemIterator($dir) as $entry) {
        if ($entry->isDir() && !$entry->isLink()) runner_remove($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($dir);
}

function runner_status(string $dir): object
{
    return jdv_status_read($dir, 'gaza');
}

function runner_result(PDO $db, int $id, string $state): array
{
    $job = jdv_admin_job($db, $id);
    runner_check($job !== null && $job['state'] === $state, "Expected job $state");
    return $job;
}

function runner_http(string $address, string $path, string $method, array $data = []): array
{
    $context = stream_context_create(['http'=>[
        'method'=>$method, 'content'=>http_build_query($data), 'ignore_errors'=>true,
        'header'=>"Content-Type: application/x-www-form-urlencoded\r\nOrigin: http://$address",
        'timeout'=>5
    ]]);
    $body = @file_get_contents("http://$address$path", false, $context);
    preg_match('/\s(\d{3})\s/', $http_response_header[0] ?? '', $match);
    return [(int)($match[1] ?? 0), $body];
}

$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/jdv-runner-test-' . bin2hex(random_bytes(10));
mkdir($tmp, 0700);
$server = null;
$oldConfig = getenv('JDV_DB_CONFIG');
$oldSource = getenv('MPV_SOURCE');
try {
    $code = "$tmp/code";
    $data = "$tmp/data";
    mkdir("$code/scripts", 0700, true);
    mkdir("$code/lib/shapes", 0700, true);
    mkdir("$code/var/admin", 0700, true);
    mkdir($data, 0700);
    foreach (['scripts/cron_refresh_police.php','scripts/build_police_data.php','scripts/pull_gaza.php',
        'lib/pipeline.php','lib/shapes/_registry.php','lib/shapes/police-murders.php'] as $file) {
        runner_check(copy("$root/$file", "$code/$file"), 'Copy fixture code');
    }
    foreach (glob("$root/lib/shapes/gaza-*.php") as $file)
        runner_check(copy($file, "$code/lib/shapes/" . basename($file)), 'Copy Gaza shape');
    // The wrapper supplies a local counts fixture to the unchanged pipeline.
    rename("$code/scripts/pull_gaza.php", "$code/scripts/gaza_fixture_pipeline.php");
    file_put_contents("$tmp/counts.json", json_encode([[
        'report_date'=>'2026-12-20','killed'=>2,'killed_cum'=>10,
        'injured'=>3,'injured_cum'=>20,'report_source'=>'fixture'
    ]], JSON_THROW_ON_ERROR));
    $wrapper = '<?php $args = array_slice($argv, 1); $args = array_values(array_filter($args, '
        . 'static fn($a) => !str_starts_with($a, "--layer="))); $args[] = "--layer=counts"; '
        . 'if (!array_filter($args, static fn($a) => str_starts_with($a, "--source="))) '
        . '$args[] = ' . var_export("--source=file://$tmp/counts.json", true) . '; '
        . '$p = proc_open([PHP_BINARY, __DIR__ . "/gaza_fixture_pipeline.php", ...$args], '
        . '[0=>STDIN,1=>STDOUT,2=>STDERR], $pipes); exit(proc_close($p));';
    file_put_contents("$code/scripts/pull_gaza.php", $wrapper);
    $configPath = "$tmp/config.php";
    file_put_contents($configPath, '<?php return [];');
    putenv("JDV_DB_CONFIG=$configPath");
    $config = ['code_root'=>$code, 'data_dir'=>$data, 'pending_dir'=>"$code/var/pending/police",
        'php_binary'=>PHP_BINARY];
    $db = class_exists('Pdo\\Sqlite')
        ? new Pdo\Sqlite("sqlite:$tmp/jobs.sqlite", null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION])
        : new PDO("sqlite:$tmp/jobs.sqlite", null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    if (method_exists($db, 'createFunction'))
        $db->createFunction('UTC_TIMESTAMP', static fn() => gmdate('Y-m-d H:i:s'));
    else $db->sqliteCreateFunction('UTC_TIMESTAMP', static fn() => gmdate('Y-m-d H:i:s'));
    $db->exec("CREATE TABLE admin_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, slug TEXT, kind TEXT,
        state TEXT, route TEXT, requested_at TEXT, started_at TEXT, finished_at TEXT, exit_code INTEGER, summary TEXT)");
    $db->exec("CREATE TABLE admin_actions (id INTEGER PRIMARY KEY AUTOINCREMENT, `at` TEXT, actor TEXT,
        action TEXT, slug TEXT, target TEXT, result TEXT, detail TEXT)");
    $start = static function (int $id): void {};
    $request = static fn(string $slug) => jdv_admin_refresh_request($db, $config, $slug, $start);
    $run = static function (int $id) use ($db, $config): void { jdv_admin_run_job($db, $config, $id); };

    $id = $request('gaza')['id'];
    $run($id);
    $job = runner_result($db, $id, 'ok');
    $file = "$data/gaza-daily-counts.json";
    runner_check(is_file($file) && runner_status($data)->state === 'ok' &&
        str_contains($job['summary'], 'last good:'), 'R1 data and status');
    echo "R1 PASS\n";

    $before = file_get_contents($file);
    touch("$code/var/admin/drill-gaza");
    $id = $request('gaza')['id'];
    $run($id);
    $job = runner_result($db, $id, 'failed');
    $status = runner_status($data);
    runner_check(file_get_contents($file) === $before && $status->state === 'stale' &&
        $status->stale_reason === 'failed_pull' && str_contains($job['summary'], $status->last_good_at) &&
        str_contains($job['summary'], 'last good data kept') && str_contains($job['summary'], 'stale: failed_pull'),
        'R2 last good and status');
    unlink("$code/var/admin/drill-gaza");
    echo "R2 PASS\n";

    $lock = fopen("$data/.lock-gaza", 'c');
    runner_check(flock($lock, LOCK_EX | LOCK_NB), 'Hold lock');
    $id = $request('gaza')['id'];
    $run($id);
    $job = runner_result($db, $id, 'locked');
    runner_check($job['summary'] === 'a run is already in progress', 'R3 message');
    flock($lock, LOCK_UN);
    fclose($lock);
    echo "R3 PASS\n";

    $id = $request('gaza')['id'];
    $count = (int)$db->query('SELECT COUNT(*) FROM admin_jobs')->fetchColumn();
    runner_check($request('gaza')['state'] === 'noop' &&
        (int)$db->query('SELECT COUNT(*) FROM admin_jobs')->fetchColumn() === $count, 'R4 duplicate');
    $db->exec("UPDATE admin_jobs SET state='running' WHERE id=" . (int)$id);
    runner_check($request('gaza')['state'] === 'noop' &&
        (int)$db->query('SELECT COUNT(*) FROM admin_jobs')->fetchColumn() === $count, 'R4 running duplicate');
    $db->exec("UPDATE admin_jobs SET state='queued' WHERE id=" . (int)$id);
    $run($id);
    runner_result($db, $id, 'ok');
    echo "R4 PASS\n";

    foreach (['ice','government-killings','incarceration','unknown'] as $slug)
        runner_check($request($slug)['state'] === 'refused', 'R5 refused');
    runner_check((int)$db->query("SELECT COUNT(*) FROM admin_actions WHERE result='fail' AND detail='refused'")
        ->fetchColumn() === 4, 'R5 audit');
    echo "R5 PASS\n";

    $command = jdv_admin_job_command($config, 'gaza');
    runner_check($command === [PHP_BINARY, "$code/scripts/pull_gaza.php", '--layer=all', "--output-dir=$data"],
        'R6 registry command');
    runner_check(jdv_admin_job_command($config, 'media-mentions') ===
        [PHP_BINARY, "$code/scripts/pull_media.php", "--output-dir=$data"], 'R6 media command');
    runner_check(jdv_admin_job_command($config, 'police-murders') ===
        [PHP_BINARY, "$code/scripts/cron_refresh_police.php", "--output=$data/police-latest-week.json"], 'R6 Police command');
    foreach (['lib/admin/runner.php','scripts/admin_run.php'] as $fileName) {
        $source = file_get_contents("$root/$fileName");
        runner_check(!preg_match('/\b(?:shell_exec|system)\s*\(/i', $source), 'R6 shell function');
        foreach (token_get_all($source) as $token)
            runner_check($token !== chr(96), 'R6 shell backticks');
    }
    echo "R6 PASS\n";

    $fields = ['name','age','race','gender','image_url','date','city','state','officers','article_url'];
    $csv = fopen("$tmp/police.csv", 'w');
    fputcsv($csv, $fields, ',', '"', '');
    foreach (['2026-12-07','2026-12-08','2026-12-15'] as $date) {
        $row = array_fill_keys($fields, '');
        $row['name'] = 'Fixture record';
        $row['date'] = $date;
        fputcsv($csv, array_values($row), ',', '"', '');
    }
    fclose($csv);
    putenv("MPV_SOURCE=$tmp/police.csv");
    file_put_contents("$data/police-latest-week.json", 'live sentinel');
    $id = $request('police-murders')['id'];
    $run($id);
    $job = runner_result($db, $id, 'ok');
    runner_check(file_get_contents("$data/police-latest-week.json") === 'live sentinel' &&
        count($pulls = glob("$code/var/pending/police/pulls/pull-*", GLOB_ONLYDIR) ?: []) === 1 &&
        is_file($pulls[0] . '/index.json') && is_file($pulls[0] . '/manifest.json') &&
        count(glob($pulls[0] . '/police-week-*.json') ?: []) === 2 &&
        $job['summary'] === 'pending week built; approve it in Pending', 'R7 pending only');
    echo "R7 PASS\n";

    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    runner_check($socket !== false, 'Free port');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    file_put_contents($configPath, '<?php return ' . var_export(['admin'=>$config +
        ['password_hash'=>password_hash(bin2hex(random_bytes(20)), PASSWORD_DEFAULT)]], true) . ';');
    $server = proc_open([PHP_BINARY, '-d', 'display_errors=0', '-S', $address, '-t', "$root/public"],
        [0=>['file','/dev/null','r'],1=>['file',"$tmp/server.log",'a'],2=>['file',"$tmp/server.log",'a']],
        $pipes, $root, getenv());
    runner_check(is_resource($server), 'Server start');
    for ($i = 0; $i < 100; $i++) {
        $probe = @stream_socket_client("tcp://$address", $errno, $errstr, 0.1);
        if ($probe) { fclose($probe); break; }
        usleep(20000);
    }
    $count = (int)$db->query('SELECT COUNT(*) FROM admin_jobs')->fetchColumn();
    [$http, $body] = runner_http($address, '/owner-admin/', 'POST', ['action'=>'refresh','slug'=>'gaza']);
    runner_check($http === 404 && str_contains((string)$body, '404 — Not Found') &&
        (int)$db->query('SELECT COUNT(*) FROM admin_jobs')->fetchColumn() === $count, 'R8 signed out');
    echo "R8 PASS\n";

    foreach ([
        '4f7aedff3812e4960a710c9d434e1e2d8bc06bec' => ['scripts/pull_gaza.php','scripts/pull_media.php','lib/pipeline.php'],
        'bccf9007c73b808db0916954858fb75fd5893795' => ['scripts/cron_refresh_police.php'],
    ] as $pin => $files) {
        $proc = proc_open(['git','diff',$pin,'--',...$files],
            [1=>['pipe','w'],2=>['redirect',1]], $pipes, $root);
        runner_check(is_resource($proc), 'R9 git');
        $diff = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        runner_check(proc_close($proc) === 0 && $diff === '', 'R9 unchanged pipelines');
    }
    // The build script changed by owner ruling (#102: store undated rows). Pinned by
    // content, so a squash merge cannot strand the pin.
    runner_check(hash_file('sha256', "$root/scripts/build_police_data.php")
        === 'aff498cb906be04c37d3ae2fdf6f4aa90d15ec356478df48cd790248749f8da9', 'R9 unchanged pipelines');
    echo "R9 PASS\n";
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    $oldConfig === false ? putenv('JDV_DB_CONFIG') : putenv("JDV_DB_CONFIG=$oldConfig");
    $oldSource === false ? putenv('MPV_SOURCE') : putenv("MPV_SOURCE=$oldSource");
    runner_remove($tmp);
}
