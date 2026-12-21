<?php
declare(strict_types=1);

require_once __DIR__ . '/store.php';
require_once __DIR__ . '/exhibits.php';
require_once __DIR__ . '/../db.php';

function jdv_admin_refresh_log(PDO $db, ?string $slug, string $result, string $detail, ?int $id = null): void
{
    if (!in_array($result, ['ok', 'noop', 'fail'], true) ||
        !in_array($detail, ['queued', 'finished', 'already running', 'refused', 'start failed'], true)) {
        throw new InvalidArgumentException('Invalid refresh audit entry.');
    }
    $table = jdv_admin_table('admin_actions');
    $q = $db->prepare("INSERT INTO $table (`at`, actor, action, slug, target, result, detail)
        VALUES (UTC_TIMESTAMP(), ?, 'refresh', ?, ?, ?, ?)");
    $q->execute([$detail === 'finished' || $detail === 'start failed' ? 'system' : 'owner',
        $slug, $id === null ? null : (string)$id, $result, $detail]);
}

function jdv_admin_job(PDO $db, int $id): ?array
{
    $table = jdv_admin_table('admin_jobs');
    $q = $db->prepare("SELECT * FROM $table WHERE id = ?");
    $q->execute([$id]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

function jdv_admin_latest_job(PDO $db, string $slug): ?array
{
    $table = jdv_admin_table('admin_jobs');
    $q = $db->prepare("SELECT * FROM $table WHERE slug = ? AND kind = 'refresh' ORDER BY id DESC LIMIT 1");
    $q->execute([$slug]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Serialize requests across web processes using the private jobs directory. */
function jdv_admin_refresh_request(PDO $db, array $config, string $slug, callable $start): array
{
    $spec = jdv_admin_exhibits()[$slug] ?? null;
    if ($spec === null || $spec['place'] !== 'host') {
        jdv_admin_refresh_log($db, $spec === null ? null : $slug, 'fail', 'refused');
        return ['state'=>'refused', 'id'=>null];
    }
    $dir = rtrim($config['code_root'], '/') . '/var/admin/jobs';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir))
        throw new RuntimeException('Job storage unavailable.');
    $lock = fopen($dir, 'r');
    if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('Job storage unavailable.');
    try {
        $table = jdv_admin_table('admin_jobs');
        $q = $db->prepare("SELECT id FROM $table WHERE slug = ? AND kind = 'refresh' AND state IN ('queued','running') LIMIT 1");
        $q->execute([$slug]);
        if ($q->fetchColumn() !== false) {
            jdv_admin_refresh_log($db, $slug, 'noop', 'already running');
            return ['state'=>'noop', 'id'=>null];
        }
        $db->beginTransaction();
        try {
            $q = $db->prepare("INSERT INTO $table (slug, kind, state, route, requested_at)
                VALUES (?, 'refresh', 'queued', 'r1', UTC_TIMESTAMP())");
            $q->execute([$slug]);
            $id = (int)$db->lastInsertId();
            jdv_admin_refresh_log($db, $slug, 'ok', 'queued', $id);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        try {
            $start($id);
        } catch (Throwable) {
            $q = $db->prepare("UPDATE $table SET state = 'failed', finished_at = UTC_TIMESTAMP(),
                summary = 'Unable to start refresh' WHERE id = ? AND state = 'queued'");
            $q->execute([$id]);
            jdv_admin_refresh_log($db, $slug, 'fail', 'start failed', $id);
        }
        return ['state'=>'queued', 'id'=>$id];
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function jdv_admin_start_job(array $config, int $id): void
{
    $root = rtrim($config['code_root'], '/');
    $log = "$root/var/admin/jobs/$id.log";
    $env = getenv();
    $env['JDV_DB_CONFIG'] = jdv_find_config_path();
    $proc = proc_open([$config['php_binary'], "$root/scripts/admin_run.php", "--job=$id"], [
        0=>['file', '/dev/null', 'r'], 1=>['file', $log, 'a'], 2=>['file', $log, 'a']
    ], $pipes, $root, $env);
    if (!is_resource($proc)) throw new RuntimeException('Unable to start refresh.');
    // Releasing the process resource lets the CLI worker continue independently.
    unset($proc);
}

/** Construct the command from the registry and trusted configuration only. */
function jdv_admin_job_command(array $config, string $slug): array
{
    $spec = jdv_admin_exhibits()[$slug] ?? null;
    if ($spec === null || $spec['place'] !== 'host') throw new InvalidArgumentException('Invalid refresh.');
    $root = rtrim($config['code_root'], '/');
    $dir = rtrim($config['data_dir'], '/');
    $args = [$config['php_binary'], "$root/" . $spec['script'], ...$spec['args']];
    $args[] = $spec['gate'] ? "--output=$dir/police-latest-week.json" : "--output-dir=$dir";
    if (is_file("$root/var/admin/drill-$slug")) {
        if ($slug === 'gaza') {
            $args = array_values(array_filter($args, static fn($arg) => !str_starts_with($arg, '--layer=')));
            $args[] = '--layer=counts';
        }
        $args[] = '--source=file:///jdv-drill-missing';
    }
    return $args;
}

/** Check the same lock files used by the pipelines. Release before starting them. */
function jdv_admin_refresh_locked(array $config, string $slug): bool
{
    $dir = rtrim($config['data_dir'], '/');
    $paths = ["$dir/.lock-$slug"];
    if ($slug === 'police-murders') {
        $pending = rtrim($config['code_root'], '/') . '/var/pending/police';
        $paths[] = sys_get_temp_dir() . '/jdv-police-lock-' . hash('sha256', $dir . "\0" . $pending);
    }
    foreach ($paths as $path) {
        $lock = @fopen($path, 'c');
        if (!$lock) throw new RuntimeException('Refresh lock unavailable.');
        $available = flock($lock, LOCK_EX | LOCK_NB);
        if ($available) flock($lock, LOCK_UN);
        fclose($lock);
        if (!$available) return true;
    }
    return false;
}

function jdv_admin_refresh_text(array $config, string $slug, string $state): string
{
    if ($state === 'locked') return 'a run is already in progress';
    if ($state === 'queued' || $state === 'running') return $state;
    $spec = jdv_admin_exhibits()[$slug] ?? null;
    if ($spec === null) return 'Refresh unavailable';
    try {
        $status = jdv_status_read($config['data_dir'], $spec['status']);
    } catch (Throwable) {
        $status = null;
    }
    if ($state === 'ok') {
        if ($spec['gate']) return 'pending week built; approve it in Pending';
        return 'success; last good: ' . ($status->last_good_at ?? 'not recorded');
    }
    $tail = '; last good data kept; last good: ' . ($status->last_good_at ?? 'not recorded')
        . '; stale: ' . ($status->stale_reason ?? 'not recorded');
    $error = jdv_safe_error((string)($status->last_error ?? 'Refresh failed'));
    return jdv_safe_error('failure: ' . substr($error, 0, max(0, 291 - strlen($tail))) . $tail);
}

/** Claim once, run the pipeline, and persist its own status in the job summary. */
function jdv_admin_run_job(PDO $db, array $config, int $id): void
{
    $table = jdv_admin_table('admin_jobs');
    $q = $db->prepare("UPDATE $table SET state = 'running', started_at = UTC_TIMESTAMP()
        WHERE id = ? AND state = 'queued' AND route = 'r1'");
    $q->execute([$id]);
    if ($q->rowCount() !== 1) return;
    $job = jdv_admin_job($db, $id);
    $slug = $job['slug'];
    $state = 'failed';
    $code = null;
    $summary = 'Refresh failed';
    try {
        $command = jdv_admin_job_command($config, $slug);
        if (jdv_admin_refresh_locked($config, $slug)) {
            $state = 'locked';
        } else {
            $output = tmpfile();
            if (!$output) throw new RuntimeException('Refresh output unavailable.');
            try {
                $env = getenv();
                $env['JDV_DB_CONFIG'] = jdv_find_config_path();
                $proc = proc_open($command, [0=>['file','/dev/null','r'], 1=>$output, 2=>$output],
                    $pipes, $config['code_root'], $env);
                if (!is_resource($proc)) throw new RuntimeException('Unable to start refresh.');
                $code = proc_close($proc);
                rewind($output);
                $text = stream_get_contents($output, 8192);
                if ($code !== 0 && preg_match('/(?:gaza locked|media-mentions locked|Police output is locked)/i', (string)$text))
                    $state = 'locked';
                else
                    $state = $code === 0 ? 'ok' : 'failed';
            } finally {
                fclose($output);
            }
        }
        $summary = jdv_admin_refresh_text($config, $slug, $state);
    } catch (Throwable) {
        // Avoid recording paths or process environment in the job.
    }
    $q = $db->prepare("UPDATE $table SET state = ?, finished_at = UTC_TIMESTAMP(), exit_code = ?, summary = ? WHERE id = ?");
    $q->execute([$state, $code, jdv_safe_error($summary), $id]);
    jdv_admin_refresh_log($db, $slug, $state === 'ok' ? 'ok' : ($state === 'locked' ? 'noop' : 'fail'), 'finished', $id);
}
