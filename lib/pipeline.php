<?php
require_once __DIR__ . '/shapes/_registry.php';

function jdv_now(): string
{
    return gmdate('Y-m-d\TH:i:s\Z');
}

function jdv_json(string $text): object
{
    $data = json_decode($text, false, 512, JSON_THROW_ON_ERROR);
    if (!is_object($data)) {
        throw new RuntimeException('Expected JSON object');
    }
    return $data;
}

function jdv_date($value, bool $year = false): bool
{
    if (!is_string($value)) return false;
    if ($year) return (bool) preg_match('/^\d{4}$/D', $value);
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m)) return false;
    return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
}

function jdv_validate(object $data, string $slug, array $spec, string $date): void
{
    foreach (array_merge(['schema','exhibit','layer','updated','updated_at','source','credit','coverage','totals','records'], $spec['required_fields']) as $key) {
        if (!property_exists($data, $key)) throw new RuntimeException("Missing field: $key");
    }
    if ($data->schema !== 'jdv-data/1' || $data->exhibit !== $slug || $data->layer !== $spec['layer']
        || $data->updated !== $date || !jdv_date($data->updated)) {
        throw new RuntimeException('Invalid envelope identity or date');
    }
    if (!is_string($data->updated_at) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?Z$/D', $data->updated_at)
        || strtotime($data->updated_at) === false || substr($data->updated_at, 0, 10) !== $date) {
        throw new RuntimeException('Invalid updated_at');
    }
    if (!is_object($data->source) || !isset($data->source->name, $data->source->url)
        || !is_string($data->source->name) || !is_string($data->source->url)
        || !property_exists($data->source, 'release') || !(is_string($data->source->release) || $data->source->release === null)
        || !is_string($data->credit) || !is_object($data->coverage) || !is_object($data->totals)
        || !is_array($data->records) || count($data->records) === 0) {
        throw new RuntimeException('Invalid envelope fields');
    }
    foreach (['start','end'] as $key) {
        $mode = $spec['coverage_required'][$key] ?? 'date';
        if (!property_exists($data->coverage, $key)) throw new RuntimeException('Missing coverage');
        $v = $data->coverage->$key;
        if ($v === null && $mode === 'nullable') continue;
        if (!jdv_date($v, $mode === 'year')) throw new RuntimeException('Invalid coverage');
    }
    foreach ($spec['totals_required'] as $key) {
        if (!property_exists($data->totals, $key)) throw new RuntimeException("Missing total: $key");
    }
    foreach ($data->records as $record) {
        if (!is_object($record)) throw new RuntimeException('Invalid record');
        foreach ($spec['record_required_fields'] as $key) {
            if (!property_exists($record, $key)) throw new RuntimeException("Missing record field: $key");
        }
    }
    ($spec['validate'])($data);
}

function jdv_envelope(string $slug, array $spec, array $parts, string $now): object
{
    return (object) array_merge($parts, [
        'schema' => 'jdv-data/1', 'exhibit' => $slug, 'layer' => $spec['layer'],
        'updated' => substr($now, 0, 10), 'updated_at' => $now
    ]);
}

// The optional writer permits interruption simulation in the CLI test.
function jdv_atomic(string $path, string $json, callable $validate, ?callable $writer = null): void
{
    $tmp = dirname($path) . '/.tmp-' . bin2hex(random_bytes(12));
    try {
        $n = $writer ? $writer($tmp, $json) : @file_put_contents($tmp, $json);
        if ($n === false || $n !== strlen($json)) throw new RuntimeException('Temporary write failed');
        $read = @file_get_contents($tmp);
        if ($read === false) throw new RuntimeException('Temporary read failed');
        $validate(jdv_json($read));
        if (!@rename($tmp, $path)) throw new RuntimeException('Rename failed');
    } finally {
        if (is_file($tmp)) @unlink($tmp);
    }
}

function jdv_safe_error(string $message): string
{
    $message = preg_replace('~(https?://[^\s?#]+)[?#][^\s]*~i', '$1', $message);
    $message = preg_replace('~(?:(?<![\w])[A-Za-z]:[\\\\/]|(?<![\w:/])/(?!/))[^\s,;]+~', '[path]', $message);
    $message = preg_replace('/[\r\n]+/', ' ', $message);
    return function_exists('mb_substr') ? mb_substr($message, 0, 300) : substr($message, 0, 300);
}

function jdv_status_read(string $dir, string $slug): ?object
{
    $path = "$dir/status/$slug.json";
    return is_file($path) ? jdv_json(file_get_contents($path)) : null; // null = not recorded
}

function jdv_status_write(string $dir, string $slug, array $status): void
{
    $folder = "$dir/status";
    if (!is_dir($folder) && !@mkdir($folder, 0775, true) && !is_dir($folder)) throw new RuntimeException('Status directory unavailable');
    jdv_atomic("$folder/$slug.json", json_encode($status, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), function ($o) {
        if (($o->schema ?? null) !== 'jdv-status/1') throw new RuntimeException('Invalid status');
    });
}

function jdv_run(string $slug, string $dir, array $spec, callable $pull, array $options = []): int
{
    if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) throw new RuntimeException('Invalid exhibit slug');
    $file = $options['output_file'] ?? "$slug.json";
    if (!is_string($file) || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*\.json$/D', $file)) {
        throw new RuntimeException('Invalid output file name');
    }
    $now = $options['now'] ?? jdv_now();
    $lock = @fopen("$dir/.lock-$slug", 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        if ($lock) fclose($lock);
        jdv_log("$slug locked");
        return 1;
    }
    $published = false;
    $previous = null;
    try {
        $target = "$dir/$file";
        if (file_exists($target) || is_link($target)) {
            try {
                $contents = @file_get_contents($target);
                if ($contents === false) throw new RuntimeException('Unreadable target');
                $owner = jdv_json($contents)->exhibit ?? null;
            } catch (Throwable $e) {
                $owner = null;
            }
            if ($owner !== $slug) {
                jdv_log("$slug refused: target ownership not confirmed");
                return 1;
            }
        }
        $previous = jdv_status_read($dir, $slug);
        $value = $pull($options['source'] ?? null);
        $data = !empty($options['candidate']) ? $value : jdv_envelope($slug, $spec, $value, $now);
        $validate = function ($o) use ($slug, $spec, $now) { jdv_validate($o, $slug, $spec, substr($now, 0, 10)); };
        $validate($data);
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        jdv_atomic("$dir/$file", $json, $validate, $options['writer'] ?? null);
        $published = true;
        $files = $previous->files ?? [];
        if (!in_array($file, $files, true)) $files[] = $file;
        $state = [
            'schema'=>'jdv-status/1', 'exhibit'=>$slug, 'state'=>'ok', 'stale_reason'=>null,
            'last_good_at'=>$now, 'last_attempt_at'=>$now, 'last_error'=>null,
            'source_newest'=>$options['source_newest'] ?? null, 'files'=>$files,
            'run_place'=>$options['run_place'] ?? 'host'
        ];
        if (isset($options['source_newest'], $options['max_age_days'])
            && strtotime($options['source_newest']) < strtotime(substr($now, 0, 10) . ' UTC') - $options['max_age_days'] * 86400) {
            $state['state'] = 'stale';
            $state['stale_reason'] = 'source_behind';
        }
        jdv_status_write($dir, $slug, $state);
        jdv_log("$slug published");
        return 0;
    } catch (Throwable $e) {
        if ($published) {
            jdv_log("$slug data published, status not updated");
            return 1;
        }
        $error = jdv_safe_error($e->getMessage());
        try {
            jdv_status_write($dir, $slug, [
                'schema'=>'jdv-status/1', 'exhibit'=>$slug, 'state'=>'stale', 'stale_reason'=>'failed_pull',
                'last_good_at'=>$previous->last_good_at ?? null, 'last_attempt_at'=>$now, 'last_error'=>$error,
                'source_newest'=>$previous->source_newest ?? null, 'files'=>$previous->files ?? [],
                'run_place'=>$options['run_place'] ?? 'host'
            ]);
        } catch (Throwable $statusError) {
            jdv_log("$slug status not updated");
        }
        jdv_log("$slug failed: $error");
        return 1;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function jdv_log(string $line): void
{
    fwrite(STDOUT, $line . PHP_EOL);
    fwrite(STDERR, $line . PHP_EOL);
}
