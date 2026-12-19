<?php
ini_set('memory_limit', '512M');
require_once __DIR__ . '/../lib/pipeline.php';

const GAZA_BASE = 'https://data.techforpalestine.org';
const GAZA_FILES = [
    'counts'=>'gaza-daily-counts.json',
    'named'=>'gaza-named-list.json',
    'infrastructure'=>'gaza-infrastructure.json'
];
const GAZA_PATHS = [
    'counts'=>'/api/v2/casualties_daily.json',
    'named'=>'/api/v2/killed-in-gaza.json',
    'infrastructure'=>'/api/v3/infrastructure-damaged.json'
];

function gaza_fetch(string $url): string
{
    if (str_starts_with($url, 'file://')) {
        $data = @file_get_contents($url);
        if ($data === false) throw new RuntimeException('Fixture read failed');
        return $data;
    }
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_FOLLOWLOCATION=>true,
        CURLOPT_MAXREDIRS=>3, CURLOPT_CONNECTTIMEOUT=>20, CURLOPT_TIMEOUT=>120,
        CURLOPT_FAILONERROR=>true, CURLOPT_USERAGENT=>'JusticeDataViz/1.0']);
    $data = curl_exec($c);
    $error = curl_error($c);
    if ($data === false) throw new RuntimeException('Source request failed: ' . $error);
    return $data;
}

function gaza_parts(string $layer, array $rows, ?string $release): array
{
    $records = []; $duplicates = 0;
    foreach ($rows as $r) {
        if (!is_array($r)) throw new RuntimeException('Invalid source row');
        if ($layer === 'named') {
            $record = [];
            foreach (['en_name','name','dob','sex','age'] as $key) $record[$key] = $r[$key] ?? null;
            $records[] = $record;
        } else {
            $date = $r['report_date'] ?? null;
            if (!jdv_date($date)) throw new RuntimeException('Invalid source date');
            if (isset($records[$date])) $duplicates++;
            $record = ['date'=>$date];
            if ($layer === 'counts') {
                foreach (['killed','killed_cum','injured','injured_cum','report_source'] as $key)
                    $record[$key] = $r[$key] ?? null;
            } else {
                foreach (['residential','educational_buildings','places_of_worship','civic_buildings'] as $key)
                    if (array_key_exists($key, $r)) $record[$key] = $r[$key];
            }
            $records[$date] = $record;
        }
    }
    if ($layer !== 'named') {
        ksort($records);
        $records = array_values($records);
    }
    if (!$records) throw new RuntimeException('Empty source list');
    if ($duplicates) jdv_log("gaza $layer duplicate dates: $duplicates (last row retained)");
    $first = $records[0]; $last = $records[count($records)-1];
    $totals = match ($layer) {
        'counts'=>['days'=>count($records), 'sum_daily_killed'=>array_sum(array_column($records, 'killed')),
            'latest_killed_cum'=>$last['killed_cum'], 'latest_date'=>$last['date']],
        'named'=>['records'=>count($records)],
        default=>['days'=>count($records)]
    };
    return ['source'=>(object)['name'=>'Tech for Palestine', 'url'=>GAZA_BASE . GAZA_PATHS[$layer], 'release'=>$release],
        'credit'=>'Tech for Palestine; named list from the Gaza Ministry of Health.',
        'coverage'=>(object)['start'=>$layer === 'named' ? null : $first['date'], 'end'=>$layer === 'named' ? null : $last['date']],
        'totals'=>(object)$totals, 'records'=>array_map(fn($r)=>(object)$r, $records)];
}

function gaza_status(string $dir, string $layer, ?string $error, string $now, ?string $newest): void
{
    $status = jdv_status_read($dir, 'gaza') ?? (object)['layers'=>(object)[]];
    $layers = (array)($status->layers ?? (object)[]);
    $old = $layers[$layer] ?? null;
    $layers[$layer] = [
        'state'=>$error === null ? 'ok' : 'stale', 'stale_reason'=>$error === null ? null : 'failed_pull',
        'last_good_at'=>$error === null ? $now : ($old->last_good_at ?? null),
        'last_attempt_at'=>$now, 'last_error'=>$error, 'source_newest'=>$error === null ? $newest : ($old->source_newest ?? null)
    ];
    $bad = null; $good = null; $latest = null;
    foreach ($layers as $entry) {
        $entry = (object)$entry;
        if ($entry->state === 'stale') $bad = $entry;
        if ($entry->last_good_at !== null && ($good === null || $entry->last_good_at > $good)) $good = $entry->last_good_at;
        if ($entry->source_newest !== null && ($latest === null || $entry->source_newest > $latest)) $latest = $entry->source_newest;
    }
    jdv_status_write($dir, 'gaza', [
        'schema'=>'jdv-status/1', 'exhibit'=>'gaza', 'state'=>$bad ? 'stale' : 'ok',
        'stale_reason'=>$bad ? 'failed_pull' : null, 'last_good_at'=>$good, 'last_attempt_at'=>$now,
        'last_error'=>$bad->last_error ?? null, 'source_newest'=>$latest,
        'files'=>array_values(GAZA_FILES), 'run_place'=>'host', 'layers'=>(object)$layers
    ]);
}

function gaza_run_layer(string $layer, string $dir, ?string $override, ?string $summaryUrl): int
{
    $now = jdv_now();
    $stage = sys_get_temp_dir() . '/jdv-gaza-' . bin2hex(random_bytes(12));
    try {
        $shapeName = substr(GAZA_FILES[$layer], 0, -5);
        $spec = jdv_shape($shapeName);
        $url = $override ?? GAZA_BASE . GAZA_PATHS[$layer];
        $release = null; $raw = null;
        if ($layer === 'named') {
            $summary = json_decode(gaza_fetch($summaryUrl ?? GAZA_BASE . '/api/v2/summary.json'), true, 512, JSON_THROW_ON_ERROR);
            $count = $summary['killedInGazaListCount'] ?? null;
            if (!is_int($count) || $count < 1) throw new RuntimeException('Invalid named list count');
            $existing = is_file("$dir/" . GAZA_FILES[$layer])
                ? jdv_json(file_get_contents("$dir/" . GAZA_FILES[$layer])) : null;
            $sameCount = $existing && ($existing->totals->records ?? null) === $count;
            if ($sameCount && gmdate('N') !== '1') {
                gaza_status($dir, $layer, null, $now, null);
                jdv_log('named list unchanged');
                return 0;
            }
            $raw = gaza_fetch($url);
            $release = 'sha256:' . hash('sha256', $raw);
            if ($sameCount && ($existing->source->release ?? null) === $release) {
                gaza_status($dir, $layer, null, $now, null);
                jdv_log('named list unchanged');
                return 0;
            }
        }
        if ($raw === null) $raw = gaza_fetch($url);
        $rows = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($rows) || !array_is_list($rows)) throw new RuntimeException('Expected source list');
        if ($layer === 'named' && count($rows) !== $count) throw new RuntimeException('Named list and summary counts differ');
        // Decode infrastructure objects without converting nested empty objects to arrays.
        if ($layer === 'infrastructure') {
            $objects = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
            foreach ($rows as $i=>&$row)
                foreach (['residential','educational_buildings','places_of_worship','civic_buildings'] as $key)
                    if (isset($objects[$i]->$key)) $row[$key] = $objects[$i]->$key;
            unset($row);
        }
        $parts = gaza_parts($layer, $rows, $release);
        if (!mkdir($stage, 0700)) throw new RuntimeException('Staging unavailable');
        $code = jdv_run('gaza', $stage, $spec, fn()=>$parts, ['now'=>$now]);
        if ($code !== 0) {
            $s = jdv_status_read($stage, 'gaza');
            throw new RuntimeException($s->last_error ?? 'Core publish failed');
        }
        $json = file_get_contents("$stage/gaza.json");
        jdv_atomic("$dir/" . GAZA_FILES[$layer], $json, fn($o)=>jdv_validate($o, 'gaza', $spec, substr($now, 0, 10)));
        gaza_status($dir, $layer, null, $now, $parts['coverage']->end);
        jdv_log("gaza $layer published: " . count($parts['records']) . ' records');
        if ($layer === 'named') jdv_log("named source length=" . count($rows) . " summary=$count");
        return 0;
    } catch (Throwable $e) {
        $error = jdv_safe_error($e->getMessage());
        gaza_status($dir, $layer, $error, $now, null);
        jdv_log("gaza $layer failed: $error");
        return 1;
    } finally {
        if (is_dir($stage)) {
            foreach (glob("$stage/*") ?: [] as $f) {
                if (is_file($f)) unlink($f);
            }
            foreach (glob("$stage/.*") ?: [] as $f) {
                if (is_file($f)) unlink($f);
            }
            if (is_file("$stage/status/gaza.json")) unlink("$stage/status/gaza.json");
            if (is_dir("$stage/status")) rmdir("$stage/status");
            rmdir($stage);
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    $opts = getopt('', ['layer:', 'source:', 'summary:', 'output-dir:']);
    $layer = $opts['layer'] ?? 'all';
    $dir = $opts['output-dir'] ?? __DIR__ . '/../public/data';
    if (!in_array($layer, ['all','counts','named','infrastructure'], true) || !is_dir($dir)) {
        fwrite(STDERR, "Invalid layer or output directory\n"); exit(1);
    }
    $lock = @fopen("$dir/.lock-gaza", 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { jdv_log('gaza locked'); exit(1); }
    $code = 0;
    try {
        foreach ($layer === 'all' ? array_keys(GAZA_FILES) : [$layer] as $one)
            $code = max($code, gaza_run_layer($one, $dir, $opts['source'] ?? null, $opts['summary'] ?? null));
    } finally {
        flock($lock, LOCK_UN); fclose($lock);
    }
    exit($code);
}
