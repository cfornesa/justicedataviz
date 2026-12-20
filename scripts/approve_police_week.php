<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/scripts/build_police_data.php';
require_once dirname(__DIR__) . '/lib/pipeline.php';

function police_week(string $week): string
{
    if (!jdv_date($week) || gmdate('N', strtotime($week . ' UTC')) !== '1')
        throw new RuntimeException('Week must be a valid Monday');
    return gmdate('Y-m-d', strtotime($week . ' +6 days UTC'));
}

function police_json($data): string
{
    return json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

function police_read_week(string $pending, string $week): object
{
    $end = police_week($week);
    $path = "$pending/police-week-$week.json";
    if (!is_file($path)) throw new RuntimeException('Pending week missing');
    $o = jdv_json(file_get_contents($path));
    jdv_validate($o, 'police-murders', jdv_shape('police-murders'), $o->updated ?? '');
    if ($o->coverage->start !== $week || $o->coverage->end !== $end
        || ($o->content_sha256 ?? null) !== jdv_police_hash($o->coverage, $o->records)
        || $o->totals->window < 1)
        throw new RuntimeException('Invalid pending content hash or week');
    foreach ($o->records as $r) police_photo_name($r);
    return $o;
}

function police_photo_name(object $r): ?string
{
    if (!property_exists($r, 'image_cached')) return null;
    if (!is_string($r->image_cached) || !preg_match('~^/data/img/police/([a-f0-9]{40}\.(?:jpg|png|webp))$~D', $r->image_cached, $m))
        throw new RuntimeException('Invalid cached photo path');
    return $m[1];
}

function police_index(string $live): ?object
{
    $path = "$live/police-rooms.json";
    if (!file_exists($path)) return null;
    $o = jdv_json(file_get_contents($path));
    jdv_validate($o, 'police-murders', jdv_shape('police-rooms'), $o->updated ?? '');
    return $o;
}

function police_name_guard(string $file): void
{
    if (!preg_match('/^police-(latest-week|week-\d{4}-\d{2}-\d{2})\.json$/D', $file))
        throw new RuntimeException('Refused Police target');
}

// Keep original bytes until the index is committed. Restore in reverse order on failure.
function police_approve(string $week, string $live, string $pending, array $withhold, bool $dry, callable $update, ?callable $writer = null): string
{
    police_week($week);
    if (!is_dir($live)) throw new RuntimeException('Live directory missing');
    $lock = fopen(sys_get_temp_dir() . '/jdv-approve-' . hash('sha256', realpath($live)), 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Approval locked');
    $undo = []; $dirs = []; $committed = false;
    try {
        $data = police_read_week($pending, $week);
        $pullHash = $data->content_sha256;
        $index = police_index($live);
        $entries = $index->records ?? [];
        $old = null;
        foreach ($entries as $e) if ($e->week_start === $week) $old = $e;
        foreach ($withhold as $n) {
            if (!is_int($n) || $n < 1 || $n > count($data->records)) throw new RuntimeException('Invalid frame number');
        }
        $withhold = array_unique($withhold);
        if ($old && $old->pull_sha256 === $pullHash && $old->photos_withheld === count($withhold)) {
            // Compare the actual approved bytes as withholding choices can differ.
            $existing = "$live/" . $old->file;
            if (!is_file($existing) || hash_file('sha256', $existing) !== $old->sha256)
                throw new RuntimeException('Approved room integrity failed');
            $probe = unserialize(serialize($data));
            foreach ($withhold as $n) {
                unset($probe->records[$n-1]->image_cached);
                $probe->records[$n-1]->image_url = '';
            }
            $prior = jdv_json(file_get_contents($existing));
            if (police_json($probe->records) === police_json($prior->records)) {
                if ($dry) return 'Would retry database update only';
                try { $update(); } catch (Throwable $e) { throw new RuntimeException('room approved; database update failed'); }
                return 'Already approved; database updated';
            }
        }
        foreach ($withhold as $n) {
            unset($data->records[$n-1]->image_cached);
            $data->records[$n-1]->image_url = '';
        }
        $photos = [];
        foreach ($data->records as $r) {
            $name = police_photo_name($r);
            if ($name !== null) {
                $bytes = @file_get_contents("$pending/img/$name");
                if ($bytes === false || $bytes === '') throw new RuntimeException('Pending photo missing');
                $photos[$name] = $bytes;
            }
        }
        $json = police_json($data);
        $now = jdv_now();
        $entry = (object) [
            'week_start'=>$week, 'week_end'=>$data->coverage->end, 'month'=>substr($week,0,7),
            'file'=>"police-week-$week.json", 'count'=>count($data->records), 'sha256'=>hash('sha256',$json),
            'pull_sha256'=>$pullHash, 'approved_at'=>$now, 'revision'=>($old->revision ?? 0)+1,
            'previous_sha256'=>$old->sha256 ?? null, 'photos_withheld'=>count($withhold)
        ];
        $entries = array_values(array_filter($entries, static fn($e) => $e->week_start !== $week));
        $entries[] = $entry;
        usort($entries, static fn($a,$b) => strcmp($b->week_start,$a->week_start));
        $spec = jdv_shape('police-rooms');
        $next = jdv_envelope('police-murders', $spec, [
            'source'=>(object)['name'=>'Mapping Police Violence','url'=>'https://mappingpoliceviolence.org/','release'=>null],
            'credit'=>'Data: Mapping Police Violence',
            'coverage'=>(object)['start'=>$entries[count($entries)-1]->week_start,'end'=>$entries[0]->week_end],
            'totals'=>(object)['rooms'=>count($entries),'records'=>array_sum(array_column($entries,'count'))],
            'records'=>$entries
        ], $now);
        $checkIndex = static fn($o) => jdv_validate($o, 'police-murders', $spec, substr($now,0,10));
        $checkIndex($next);
        $weekSpec = jdv_shape('police-murders');
        $checkWeek = static fn($o) => jdv_validate($o, 'police-murders', $weekSpec, $data->updated);
        police_name_guard($entry->file);
        police_name_guard('police-latest-week.json');
        $obsolete = [];
        if ($old) {
            $oldPath = "$live/{$old->file}";
            if (!is_file($oldPath) || hash_file('sha256', $oldPath) !== $old->sha256)
                throw new RuntimeException('Approved room integrity failed');
            $oldRoom = jdv_json(file_get_contents($oldPath));
            $keep = [];
            foreach ($entries as $e) {
                if ($e->week_start === $week) $room = $data;
                else {
                    $roomPath = "$live/{$e->file}";
                    if (!is_file($roomPath) || hash_file('sha256', $roomPath) !== $e->sha256)
                        throw new RuntimeException('Approved room integrity failed');
                    $room = jdv_json(file_get_contents($roomPath));
                }
                foreach ($room->records as $r) if (($n = police_photo_name($r)) !== null) $keep[$n] = true;
            }
            foreach ($oldRoom->records as $r) {
                $n = police_photo_name($r);
                if ($n !== null && !isset($keep[$n])) $obsolete[$n] = true;
            }
        }
        if ($dry) return "Would copy " . count($photos) . " photos; write {$entry->file}"
            . ($entries[0]->week_start === $week ? ', police-latest-week.json' : '')
            . ", police-rooms.json; revision={$entry->revision}; photos_withheld={$entry->photos_withheld}; "
            . "UPDATE exhibits SET updated_at = UTC_TIMESTAMP() WHERE slug = 'police-murders'";
        $remember = static function ($path) use (&$undo) {
            if (is_link($path)) throw new RuntimeException('Refused symbolic link');
            $oldBytes = file_exists($path) ? @file_get_contents($path) : null;
            if ($oldBytes === false) throw new RuntimeException('Cannot back up target');
            $undo[$path] = $oldBytes;
        };
        $ensure = static function ($dir) use (&$dirs) {
            if (is_dir($dir)) return;
            $parent = dirname($dir);
            if (!is_dir($parent)) throw new RuntimeException('Missing parent directory');
            if (!@mkdir($dir, 0755)) throw new RuntimeException('Cannot create directory');
            $dirs[] = $dir;
        };
        if ($photos) {
            $ensure("$live/img"); $ensure("$live/img/police");
            foreach ($photos as $name=>$bytes) {
                $path = "$live/img/police/$name"; $remember($path);
                if (@file_put_contents($path, $bytes, LOCK_EX) !== strlen($bytes))
                    throw new RuntimeException('Photo write failed');
            }
        }
        $path = "$live/{$entry->file}"; $remember($path);
        jdv_atomic($path, $json, $checkWeek, $writer);
        if ($entries[0]->week_start === $week) {
            $path = "$live/police-latest-week.json"; $remember($path);
            jdv_atomic($path, $json, $checkWeek, $writer);
        }
        $path = "$live/police-rooms.json"; $remember($path);
        jdv_atomic($path, police_json($next), $checkIndex, $writer);
        $committed = true;
        foreach (array_keys($obsolete) as $n) if (is_file("$live/img/police/$n")) @unlink("$live/img/police/$n");
        try { $update(); } catch (Throwable $e) { throw new RuntimeException('room approved; database update failed'); }
        return 'Room approved; database updated';
    } catch (Throwable $e) {
        if (!$committed) {
            foreach (array_reverse($undo, true) as $path=>$bytes) {
                if ($bytes === null) { if (is_file($path)) @unlink($path); }
                else @file_put_contents($path, $bytes);
            }
            foreach (array_reverse($dirs) as $dir) @rmdir($dir);
        }
        throw $e;
    } finally {
        flock($lock, LOCK_UN); fclose($lock);
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $opts = getopt('', ['week:', 'live-dir:', 'pending:', 'withhold:', 'dry-run']);
    try {
        if (empty($opts['week']) || empty($opts['live-dir'])) throw new RuntimeException('Specify --week and --live-dir');
        $list = [];
        if (isset($opts['withhold'])) {
            if (!is_string($opts['withhold']) || !preg_match('/^[1-9]\d*(?:,[1-9]\d*)*$/D', $opts['withhold']))
                throw new RuntimeException('Invalid withhold list');
            $list = array_map('intval', explode(',', $opts['withhold']));
        }
        $update = static function () {
            require_once dirname(__DIR__) . '/lib/db.php';
            $pdo = jdv_get_pdo();
            $stmt = $pdo->prepare('UPDATE exhibits SET updated_at = UTC_TIMESTAMP() WHERE slug = ?');
            $stmt->execute(['police-murders']);
        };
        echo police_approve($opts['week'], $opts['live-dir'], $opts['pending'] ?? dirname(__DIR__) . '/var/pending/police',
            $list, isset($opts['dry-run']), $update) . PHP_EOL;
    } catch (Throwable $e) {
        fwrite(STDERR, jdv_safe_error($e->getMessage()) . PHP_EOL);
        exit(1);
    }
}
