<?php
declare(strict_types=1);

const JDV_PROBE_FUNCTIONS = ['exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen'];
const JDV_PROBE_MARKER_PREFIX = 'jdv-refresh-probe-';

function jdv_probe_disabled_list(): array
{
    $raw = (string) ini_get('disable_functions');
    $items = array_map('trim', explode(',', $raw));
    $disabled = [];
    foreach (JDV_PROBE_FUNCTIONS as $name) {
        if (in_array($name, $items, true)) {
            $disabled[] = $name;
        }
    }
    return $disabled;
}

function jdv_probe_function_allowed(string $name): bool
{
    return function_exists($name) && !in_array($name, jdv_probe_disabled_list(), true);
}

function jdv_probe_config_path(): ?string
{
    $env = getenv('JDV_DB_CONFIG');
    if (is_string($env) && $env !== '' && is_file($env) && is_readable($env)) {
        return $env;
    }

    $db = dirname(__DIR__) . '/lib/db.php';
    if (is_file($db)) {
        require_once $db;
        if (function_exists('jdv_find_config_path')) {
            try {
                return jdv_find_config_path();
            } catch (Throwable) {
                return null;
            }
        }
    }

    $root = dirname(__DIR__);
    $candidates = [];
    $home = $_SERVER['HOME'] ?? getenv('HOME') ?: '';
    if (is_string($home) && $home !== '') {
        $candidates[] = rtrim($home, '/') . '/jdv-test-config.php';
    }
    $candidates[] = dirname($root) . '/jdv-test-config.php';
    foreach (glob(dirname($root) . '/domains/*/jdv-test-config.php') ?: [] as $candidate) {
        $candidates[] = $candidate;
    }
    foreach ($candidates as $candidate) {
        if (is_file($candidate) && is_readable($candidate)) {
            return $candidate;
        }
    }

    return null;
}

function jdv_probe_data_dir(): string
{
    $env = getenv('JDV_PROBE_DATA_DIR');
    if (is_string($env) && $env !== '') {
        return rtrim($env, '/');
    }

    $docRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
    if (is_string($docRoot) && $docRoot !== '' && is_dir($docRoot . '/data')) {
        return rtrim($docRoot, '/') . '/data';
    }

    $root = dirname(__DIR__);
    $config = jdv_probe_config_path();
    if ($config !== null) {
        $candidate = dirname($config) . '/public_html/data';
        if (is_dir($candidate)) {
            return $candidate;
        }
    }

    $repoCandidate = $root . '/public/data';
    if (is_dir($repoCandidate)) {
        return $repoCandidate;
    }

    $domainCandidates = glob(dirname($root) . '/domains/*/public_html/data', GLOB_ONLYDIR) ?: [];
    $preferred = [];
    foreach ($domainCandidates as $candidate) {
        if (is_file(dirname(dirname($candidate)) . '/jdv-test-config.php')) {
            $preferred[] = $candidate;
        }
    }
    if (count($preferred) === 1) {
        return $preferred[0];
    }
    if (count($domainCandidates) === 1) {
        return $domainCandidates[0];
    }

    return $repoCandidate;
}

function jdv_probe_pending_dir(): string
{
    $env = getenv('JDV_PROBE_PENDING_DIR');
    if (is_string($env) && $env !== '') {
        return rtrim($env, '/');
    }
    return dirname(__DIR__) . '/var/pending/police';
}

function jdv_probe_admin_dir(): string
{
    $env = getenv('JDV_PROBE_ADMIN_DIR');
    if (is_string($env) && $env !== '') {
        return rtrim($env, '/');
    }
    return dirname(__DIR__) . '/var/admin';
}

function jdv_probe_child_sleep(): float
{
    $env = getenv('JDV_PROBE_CHILD_SLEEP');
    if (is_string($env) && $env !== '' && is_numeric($env) && (float) $env >= 0) {
        return (float) $env;
    }
    return 8.0;
}

/**
 * @return array{ok: bool, owner: int|false}
 */
function jdv_probe_write_check(string $dir, bool $create): array
{
    if (!is_dir($dir)) {
        if (!$create) {
            return ['ok' => false, 'owner' => false];
        }
        if (!@mkdir($dir, 0700, true) && !is_dir($dir)) {
            return ['ok' => false, 'owner' => false];
        }
    }

    $path = rtrim($dir, '/') . '/.probe-' . bin2hex(random_bytes(8));
    $ok = false;
    $owner = false;
    $handle = @fopen($path, 'x');
    if (is_resource($handle)) {
        $ok = @fwrite($handle, 'ok') === 2;
        @fclose($handle);
        if (is_file($path)) {
            $owner = @fileowner($path);
        }
        @unlink($path);
        if (is_file($path)) {
            $ok = false;
        }
    }
    return ['ok' => $ok, 'owner' => $owner];
}

function jdv_probe_remove_dir(string $dir): void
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
                jdv_probe_remove_dir($path);
            } else {
                @unlink($path);
            }
        }
    }
    @rmdir($dir);
}

function jdv_probe_existing_owner(string $dataDir, string $pendingDir): int|false
{
    $candidates = [
        $dataDir . '/police-latest-week.json',
        $dataDir . '/status/police-murders.json',
    ];
    foreach ([$dataDir, $pendingDir] as $dir) {
        if (!is_dir($dir)) {
            continue;
        }
        $items = @scandir($dir);
        if (is_array($items)) {
            foreach ($items as $item) {
                if ($item === '.' || $item === '..' || str_starts_with($item, '.probe-')) {
                    continue;
                }
                $candidates[] = $dir . '/' . $item;
            }
        }
    }
    foreach ($candidates as $candidate) {
        if (is_file($candidate) && !str_starts_with(basename($candidate), '.probe-')) {
            $owner = @fileowner($candidate);
            if ($owner !== false) {
                return $owner;
            }
        }
    }
    return false;
}

function jdv_probe_first_line(string $command): string
{
    $line = '';
    if (jdv_probe_function_allowed('shell_exec')) {
        $out = @shell_exec($command . ' 2>/dev/null');
        if (is_string($out) && $out !== '') {
            $line = strtok($out, "\r\n");
            $line = is_string($line) ? $line : '';
        }
    } elseif (jdv_probe_function_allowed('exec')) {
        $out = [];
        $code = 1;
        @exec($command . ' 2>/dev/null', $out, $code);
        $line = isset($out[0]) && is_string($out[0]) ? $out[0] : '';
    } elseif (jdv_probe_function_allowed('proc_open')) {
        $proc = @proc_open($command . ' 2>/dev/null', [1 => ['pipe', 'w']], $pipes);
        if (is_resource($proc)) {
            $out = stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            proc_close($proc);
            if (is_string($out) && $out !== '') {
                $line = strtok($out, "\r\n");
                $line = is_string($line) ? $line : '';
            }
        }
    }
    $line = preg_replace('/[\r\n]+/', ' ', $line) ?? '';
    return substr($line, 0, 160);
}

function jdv_probe_cli_binary(): array
{
    $path = '/usr/bin/php';
    $exists = is_file($path);
    $executable = $exists && is_executable($path);
    $version = '';
    if ($executable) {
        $version = jdv_probe_first_line(escapeshellarg($path) . ' -v');
    }
    return [
        'exists' => $exists,
        'executable' => $executable,
        'version' => $version,
    ];
}

function jdv_probe_marker_dirs(): array
{
    $dirs = glob(rtrim(sys_get_temp_dir(), '/') . '/' . JDV_PROBE_MARKER_PREFIX . '*', GLOB_ONLYDIR) ?: [];
    $dirs = array_values(array_filter($dirs, static fn (string $dir): bool => is_dir($dir)
        && str_starts_with(basename($dir), JDV_PROBE_MARKER_PREFIX)));
    usort($dirs, static function (string $a, string $b): int {
        $ma = @filemtime($a) ?: 0;
        $mb = @filemtime($b) ?: 0;
        return $mb <=> $ma;
    });
    return $dirs;
}

function jdv_probe_read_timestamp(string $path): ?float
{
    if (!is_file($path)) {
        return null;
    }
    $raw = @file_get_contents($path);
    if (!is_string($raw)) {
        return null;
    }
    $raw = trim($raw);
    return is_numeric($raw) ? (float) $raw : null;
}

function jdv_probe_min_gap(float $sleep): float
{
    if ($sleep >= 7.0) {
        return $sleep - 1.0;
    }
    if ($sleep <= 0.0) {
        return 0.05;
    }
    return max(0.1, $sleep * 0.5);
}

/**
 * @return array{returned_ms: int, child_survived: bool}
 */
function jdv_probe_detach(): array
{
    $existing = jdv_probe_marker_dirs();
    if ($existing !== []) {
        $dir = $existing[0];
        $meta = [];
        $metaPath = $dir . '/meta.json';
        if (is_file($metaPath)) {
            $raw = @file_get_contents($metaPath);
            if (is_string($raw)) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $meta = $decoded;
                }
            }
        }
        $returned = isset($meta['returned_ms']) && is_numeric($meta['returned_ms'])
            ? (int) $meta['returned_ms'] : 0;
        $sleep = isset($meta['sleep']) && is_numeric($meta['sleep'])
            ? (float) $meta['sleep'] : 8.0;

        $started = jdv_probe_read_timestamp($dir . '/started');
        $finished = jdv_probe_read_timestamp($dir . '/finished');
        $survived = false;
        if ($started !== null && $finished !== null && $finished > $started) {
            $survived = ($finished - $started) >= jdv_probe_min_gap($sleep);
        }
        jdv_probe_remove_dir($dir);
        return ['returned_ms' => max(0, $returned), 'child_survived' => $survived];
    }

    $markerDir = rtrim(sys_get_temp_dir(), '/') . '/' . JDV_PROBE_MARKER_PREFIX . bin2hex(random_bytes(8));
    if (!@mkdir($markerDir, 0700, true) && !is_dir($markerDir)) {
        return ['returned_ms' => -1, 'child_survived' => false];
    }

    $sleep = jdv_probe_child_sleep();
    $sleepArg = rtrim(rtrim(number_format($sleep, 3, '.', ''), '0'), '.');
    if ($sleepArg === '') {
        $sleepArg = '0';
    }

    $phpBinary = is_file('/usr/bin/php') && is_executable('/usr/bin/php') ? '/usr/bin/php' : PHP_BINARY;
    $child = __DIR__ . '/probe_child.php';
    $outputFile = $markerDir . '/output.log';
    $baseCommand = escapeshellarg($phpBinary) . ' ' . escapeshellarg($child) . ' '
        . escapeshellarg($markerDir) . ' ' . escapeshellarg($sleepArg);
    $command = $baseCommand . ' >> ' . escapeshellarg($outputFile) . ' 2>&1 &';

    $descriptors = [
        0 => ['file', '/dev/null', 'r'],
        1 => ['file', $outputFile, 'a'],
        2 => ['file', $outputFile, 'a'],
    ];
    $order = ['proc_open', 'exec', 'shell_exec', 'system', 'passthru', 'popen'];
    $started = false;
    $t0 = microtime(true);

    foreach ($order as $fn) {
        if (!jdv_probe_function_allowed($fn)) {
            continue;
        }
        if ($fn === 'proc_open') {
            $proc = @proc_open($command, $descriptors, $pipes);
            if (is_resource($proc)) {
                @proc_close($proc);
                $started = true;
            }
        } elseif ($fn === 'exec') {
            $out = [];
            $code = 1;
            @exec($command, $out, $code);
            $started = true;
        } elseif ($fn === 'shell_exec') {
            @shell_exec($command);
            $started = true;
        } elseif ($fn === 'system') {
            @system($command);
            $started = true;
        } elseif ($fn === 'passthru') {
            @passthru($command);
            $started = true;
        } elseif ($fn === 'popen') {
            $handle = @popen($command, 'r');
            if (is_resource($handle)) {
                @pclose($handle);
            }
            $started = true;
        }
        if ($started) {
            break;
        }
    }

    $ms = (int) round((microtime(true) - $t0) * 1000);
    if (!$started) {
        jdv_probe_remove_dir($markerDir);
        return ['returned_ms' => -1, 'child_survived' => false];
    }

    @file_put_contents($markerDir . '/meta.json', json_encode([
        'returned_ms' => max(0, $ms),
        'sleep' => $sleep,
    ], JSON_UNESCAPED_SLASHES));

    return ['returned_ms' => max(0, $ms), 'child_survived' => false];
}

function jdv_probe_run(): array
{
    $disabledList = jdv_probe_disabled_list();
    $openBasedir = ini_get('open_basedir');

    $dataDir = jdv_probe_data_dir();
    $pendingDir = jdv_probe_pending_dir();
    $adminDir = jdv_probe_admin_dir();
    $adminExisted = is_dir($adminDir);
    $adminParent = dirname($adminDir);
    $adminParentExisted = is_dir($adminParent);

    $dataCheck = jdv_probe_write_check($dataDir, false);
    $pendingCheck = jdv_probe_write_check($pendingDir, false);
    $adminCheck = jdv_probe_write_check($adminDir, true);

    if (!$adminExisted) {
        jdv_probe_remove_dir($adminDir);
        if (!$adminParentExisted) {
            @rmdir($adminParent);
        }
    }

    $existingOwner = jdv_probe_existing_owner($dataDir, $pendingDir);
    $sameUser = $dataCheck['owner'] !== false && $existingOwner !== false
        && $dataCheck['owner'] === $existingOwner;

    $detach = jdv_probe_detach();

    return [
        'sapi' => PHP_SAPI,
        'php_version' => PHP_VERSION,
        'max_execution_time' => (int) ini_get('max_execution_time'),
        'memory_limit' => (string) ini_get('memory_limit'),
        'sys_get_temp_dir' => sys_get_temp_dir(),
        'disabled' => implode(',', $disabledList),
        'open_basedir' => is_string($openBasedir) && $openBasedir !== '',
        'cli_binary' => jdv_probe_cli_binary(),
        'returned_ms' => $detach['returned_ms'],
        'child_survived' => $detach['child_survived'],
        'writable' => [
            'data' => $dataCheck['ok'],
            'pending' => $pendingCheck['ok'],
            'admin' => $adminCheck['ok'],
        ],
        'same_user' => $sameUser,
    ];
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    try {
        $report = jdv_probe_run();
        echo json_encode($report, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        exit(0);
    } catch (Throwable) {
        fwrite(STDERR, "probe failed\n");
        exit(1);
    }
}
