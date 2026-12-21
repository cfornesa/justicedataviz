<?php
declare(strict_types=1);

$repo = dirname(__DIR__);

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function remove_tree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = @scandir($dir);
    if (is_array($items)) {
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path) && !is_link($path)) {
                remove_tree($path);
            } else {
                @unlink($path);
            }
        }
    }
    @rmdir($dir);
}

function run_proc(array $command, array $env, ?string $cwd = null): array
{
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open($command, $descriptors, $pipes, $cwd, $env);
    if (!is_resource($proc)) {
        throw new RuntimeException('Cannot start process');
    }
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    return [$code, (string) $out, (string) $err];
}

function http_get(string $url): array
{
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'ignore_errors' => true,
            'timeout' => 10,
        ],
    ]);
    $body = @file_get_contents($url, false, $context);
    $headers = $http_response_header ?? [];
    $status = 0;
    if (isset($headers[0]) && preg_match('#\s(\d{3})\s#', $headers[0], $m) === 1) {
        $status = (int) $m[1];
    }
    return [$status, is_string($body) ? $body : ''];
}

function tree_snapshot(string $dir): array
{
    if (!is_dir($dir)) {
        return [];
    }
    $result = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($iterator as $entry) {
        $path = $entry->getPathname();
        $relative = substr($path, strlen($dir) + 1);
        if ($entry->isDir()) {
            $result[$relative] = 'dir';
        } else {
            $result[$relative] = hash_file('sha256', $path);
        }
    }
    ksort($result);
    return $result;
}

function nested_keys(array $value): array
{
    $keys = [];
    foreach ($value as $key => $item) {
        $keys[] = (string) $key;
        if (is_array($item)) {
            foreach (nested_keys($item) as $sub) {
                $keys[] = $key . '.' . $sub;
            }
        }
    }
    return $keys;
}

function assert_no_sensitive(array $value, array $words): void
{
    foreach ($value as $item) {
        if (is_array($item)) {
            assert_no_sensitive($item, $words);
        } elseif (is_string($item)) {
            foreach ($words as $word) {
                check(stripos($item, $word) === false, 'Sensitive word in report value');
            }
        }
    }
}

$base = sys_get_temp_dir() . '/jdv-probe-test-' . bin2hex(random_bytes(6));
mkdir($base, 0700, true);

$probeTmp = $base . '/tmp';
mkdir($probeTmp, 0700, true);
$dataDir = $base . '/public/data';
mkdir($dataDir, 0700, true);
file_put_contents($dataDir . '/police-latest-week.json', '{"fixture":true}');
$pendingDir = $base . '/var/pending/police';
mkdir($pendingDir, 0700, true);
file_put_contents($pendingDir . '/police-week-2026-08-10.json', '{"fixture":true}');
$adminDir = $base . '/var/admin';
$configDir = $base . '/config';
mkdir($configDir, 0700, true);
$configFile = $configDir . '/jdv-test-config.php';
file_put_contents(
    $configFile,
    "<?php return ['host'=>'127.0.0.1','database'=>'SENTINEL_DB_X','username'=>'SENTINEL_USER_X',"
    . "'password'=>'SENTINEL_PASS_X','charset'=>'utf8mb4'];\n"
);

$baseEnv = getenv();
if (!is_array($baseEnv)) {
    $baseEnv = [];
}
$probeEnv = static function (array $extra = []) use ($probeTmp, $dataDir, $pendingDir, $adminDir, $configFile, $baseEnv): array {
    return array_merge($baseEnv, [
        'TMPDIR' => $probeTmp,
        'JDV_DB_CONFIG' => $configFile,
        'JDV_PROBE_DATA_DIR' => $dataDir,
        'JDV_PROBE_PENDING_DIR' => $pendingDir,
        'JDV_PROBE_ADMIN_DIR' => $adminDir,
        'JDV_PROBE_CHILD_SLEEP' => '1',
    ], $extra);
};

$probeScript = $repo . '/scripts/probe_refresh_route.php';
$childScript = $repo . '/scripts/probe_child.php';
$server = null;
$passed = 0;

try {
    $topKeys = [
        'sapi', 'php_version', 'max_execution_time', 'memory_limit', 'sys_get_temp_dir',
        'disabled', 'open_basedir', 'cli_binary', 'returned_ms', 'child_survived',
        'writable', 'same_user',
    ];
    sort($topKeys);

    [$code, $out, $err] = run_proc([PHP_BINARY, $probeScript], $probeEnv());
    check($code === 0, 'T1 CLI probe failed: ' . $err);
    $firstRaw = trim($out);
    $first = json_decode($firstRaw, true);
    check(is_array($first), 'T1 report is not valid JSON');
    $firstKeys = array_keys($first);
    sort($firstKeys);
    check($firstKeys === $topKeys, 'T1 top-level keys mismatch');
    check($first['sapi'] === 'cli', 'T1 sapi');
    check($first['php_version'] === PHP_VERSION, 'T1 php_version');
    check(is_int($first['max_execution_time']), 'T1 max_execution_time type');
    check(is_string($first['memory_limit']) && $first['memory_limit'] !== '', 'T1 memory_limit');
    check(is_string($first['sys_get_temp_dir']) && $first['sys_get_temp_dir'] === $probeTmp, 'T1 sys_get_temp_dir');
    check(is_string($first['disabled']), 'T1 disabled type');
    foreach (array_filter(explode(',', $first['disabled'])) as $name) {
        check(in_array($name, ['exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen'], true), 'T1 disabled name');
    }
    check(is_bool($first['open_basedir']), 'T1 open_basedir type');
    check(is_array($first['cli_binary']) && array_keys($first['cli_binary']) === ['exists', 'executable', 'version'], 'T1 cli_binary shape');
    check(is_bool($first['cli_binary']['exists']) && is_bool($first['cli_binary']['executable'])
        && is_string($first['cli_binary']['version']), 'T1 cli_binary types');
    check(is_int($first['returned_ms']) && $first['returned_ms'] >= 0, 'T1 returned_ms');
    check(is_bool($first['child_survived']) && $first['child_survived'] === false, 'T1 first child_survived');
    check(is_array($first['writable']) && array_keys($first['writable']) === ['data', 'pending', 'admin'], 'T1 writable shape');
    check($first['writable'] === ['data' => true, 'pending' => true, 'admin' => true], 'T1 writable values');
    check(is_bool($first['same_user']) && $first['same_user'] === true, 'T1 same_user');
    echo "PASS " . ++$passed . " T1 CLI probe prints valid JSON with every named field\n";

    usleep(1300000);
    [$code, $out2, $err2] = run_proc([PHP_BINARY, $probeScript], $probeEnv());
    check($code === 0, 'T1 second call failed: ' . $err2);
    $second = json_decode(trim($out2), true);
    check(is_array($second) && $second['child_survived'] === true, 'T1 second child_survived');
    check($second['returned_ms'] === $first['returned_ms'], 'T1 second returned_ms preserved');
    check(tree_snapshot($probeTmp) === [], 'T1 marker directory not cleaned');

    $markerDir = $base . '/child-markers';
    mkdir($markerDir, 0700, true);
    $t0 = microtime(true);
    [$code, $out, $err] = run_proc([PHP_BINARY, $childScript, $markerDir, '0.3'], $probeEnv());
    $elapsed = microtime(true) - $t0;
    check($code === 0, 'T2 child exit code: ' . $err);
    check(is_file($markerDir . '/started') && is_file($markerDir . '/finished'), 'T2 missing markers');
    $started = trim((string) file_get_contents($markerDir . '/started'));
    $finished = trim((string) file_get_contents($markerDir . '/finished'));
    check(is_numeric($started) && is_numeric($finished), 'T2 marker timestamps');
    check((float) $finished - (float) $started >= 0.2, 'T2 finish after sleep');
    check($elapsed < 5.0, 'T2 shortened sleep');
    echo "PASS " . ++$passed . " T2 probe_child writes both markers and exits 0 with shortened sleep\n";

    @unlink($configDir . '/jdv-probe-token.sha256');
    $sock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    check(is_resource($sock), 'T3 cannot reserve port');
    $name = stream_socket_get_name($sock, false);
    fclose($sock);
    $port = (int) substr((string) $name, strrpos((string) $name, ':') + 1);
    check($port > 0, 'T3 port');

    $serverLog = $base . '/server.log';
    $server = proc_open(
        [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $repo . '/public'],
        [0 => ['file', '/dev/null', 'r'], 1 => ['file', $serverLog, 'a'], 2 => ['file', $serverLog, 'a']],
        $serverPipes,
        $repo,
        $probeEnv()
    );
    check(is_resource($server), 'T3 cannot start built-in server');
    $ready = false;
    for ($i = 0; $i < 60; $i++) {
        $fp = @fsockopen('127.0.0.1', $port, $e1, $e2, 0.2);
        if (is_resource($fp)) {
            fclose($fp);
            $ready = true;
            break;
        }
        usleep(100000);
    }
    check($ready, 'T3 server not ready');

    $url = 'http://127.0.0.1:' . $port . '/_probe/refresh-route.php';
    [$status, $body] = http_get($url);
    check($status === 404, 'T3 no token file status: ' . $status);
    check(!str_contains($body, 'returned_ms') && !str_contains($body, '"sapi"'), 'T3 no token file body');

    $token = 'local-test-token-' . bin2hex(random_bytes(8));
    check(file_put_contents($configDir . '/jdv-probe-token.sha256', hash('sha256', $token)) !== false, 'T3 token fixture');
    [$status, $body] = http_get($url);
    check($status === 404, 'T3 missing token status: ' . $status);
    check(!str_contains($body, 'returned_ms'), 'T3 missing token body');
    [$status, $body] = http_get($url . '?token=wrong-token');
    check($status === 404, 'T3 wrong token status: ' . $status);
    check(!str_contains($body, 'returned_ms'), 'T3 wrong token body');
    check(tree_snapshot($probeTmp) === [], 'T3 gate wrote to temp');

    [$status, $body] = http_get($url . '?token=' . rawurlencode($token));
    check($status === 200, 'T3 valid token status: ' . $status);
    $webReport = json_decode($body, true);
    if (is_array($webReport)) {
        $webKeys = array_keys($webReport);
        sort($webKeys);
    } else {
        $webKeys = [];
    }
    check(is_array($webReport) && $webKeys === $topKeys, 'T3 web report shape');
    usleep(1300000);
    [$status, $body] = http_get($url . '?token=' . rawurlencode($token));
    check($status === 200, 'T3 second valid token status: ' . $status);
    $webSecond = json_decode($body, true);
    check(is_array($webSecond) && $webSecond['child_survived'] === true, 'T3 web child_survived');
    check(tree_snapshot($probeTmp) === [], 'T3 web marker directory not cleaned');
    echo "PASS " . ++$passed . " T3 web probe answers 404 with no token file, missing token, wrong token\n";

    $allowedKeys = [
        'sapi', 'php_version', 'max_execution_time', 'memory_limit', 'sys_get_temp_dir',
        'disabled', 'open_basedir', 'cli_binary', 'cli_binary.exists', 'cli_binary.executable',
        'cli_binary.version', 'returned_ms', 'child_survived', 'writable', 'writable.data',
        'writable.pending', 'writable.admin', 'same_user',
    ];
    sort($allowedKeys);
    $actualKeys = nested_keys($first);
    sort($actualKeys);
    check($actualKeys === $allowedKeys, 'T4 key outside named list');
    foreach (['password', 'username', 'database'] as $word) {
        check(stripos($firstRaw, $word) === false, 'T4 raw report contains config key word');
    }
    assert_no_sensitive($first, ['SENTINEL_DB_X', 'SENTINEL_USER_X', 'SENTINEL_PASS_X', 'password', 'username', 'database']);
    assert_no_sensitive($webReport, ['SENTINEL_DB_X', 'SENTINEL_USER_X', 'SENTINEL_PASS_X', 'password', 'username', 'database']);
    echo "PASS " . ++$passed . " T4 report holds only named keys and no config key words or values\n";

    $t5 = $base . '/t5';
    $t5Tmp = $t5 . '/tmp';
    $t5Data = $t5 . '/public/data';
    $t5Pending = $t5 . '/var/pending/police';
    $t5Admin = $t5 . '/var/admin';
    $t5ConfigDir = $t5 . '/config';
    mkdir($t5Tmp, 0700, true);
    mkdir($t5Data, 0700, true);
    mkdir($t5Pending, 0700, true);
    mkdir($t5ConfigDir, 0700, true);
    file_put_contents($t5Data . '/police-latest-week.json', '{"fixture":true}');
    file_put_contents($t5Pending . '/police-week-2026-08-10.json', '{"fixture":true}');
    $t5Config = $t5ConfigDir . '/jdv-test-config.php';
    file_put_contents($t5Config, "<?php return ['host'=>'127.0.0.1'];\n");
    $t5Env = array_merge($baseEnv, [
        'TMPDIR' => $t5Tmp,
        'JDV_DB_CONFIG' => $t5Config,
        'JDV_PROBE_DATA_DIR' => $t5Data,
        'JDV_PROBE_PENDING_DIR' => $t5Pending,
        'JDV_PROBE_ADMIN_DIR' => $t5Admin,
        'JDV_PROBE_CHILD_SLEEP' => '0.5',
    ]);
    $repoAdminBefore = file_exists($repo . '/var/admin');
    $before = tree_snapshot($t5);
    [$code, $out, $err] = run_proc([PHP_BINARY, $probeScript], $t5Env);
    check($code === 0, 'T5 first call failed: ' . $err);
    usleep(800000);
    [$code, $out, $err] = run_proc([PHP_BINARY, $probeScript], $t5Env);
    check($code === 0, 'T5 second call failed: ' . $err);
    $after = tree_snapshot($t5);
    check($before === $after, 'T5 temp tree or named directories changed');
    check(tree_snapshot($t5Tmp) === [], 'T5 temp tree not empty');
    check(!is_dir($t5Admin), 'T5 created admin dir left behind');
    check(file_exists($repo . '/var/admin') === $repoAdminBefore, 'T5 wrote var/admin in repo');
    echo "PASS " . ++$passed . " T5 no write remains outside the named directories or marker directory\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: ' . $e->getMessage() . "\n");
    if ($server !== null && is_resource($server)) {
        @proc_terminate($server);
        @proc_close($server);
    }
    remove_tree($base);
    exit(1);
}

if ($server !== null && is_resource($server)) {
    @proc_terminate($server);
    @proc_close($server);
}
remove_tree($base);
exit(0);
