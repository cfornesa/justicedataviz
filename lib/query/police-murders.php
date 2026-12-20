<?php
require_once dirname(__DIR__) . '/pipeline.php';

function jdv_police_index(string $dataDir): array
{
    $path = "$dataDir/police-rooms.json";
    if (!is_file($path)) return [null, null, [], []];
    $bytes = @file_get_contents($path);
    if ($bytes === false) throw new RuntimeException('Cannot read Police index');
    $index = jdv_json($bytes);
    $spec = jdv_shape('police-rooms');
    $entries = [];
    $excluded = [];
    // Validate entries individually so a damaged entry cannot hide other rooms.
    foreach ($index->records ?? [] as $entry) {
        try {
            $one = clone $index;
            $one->records = [$entry];
            $one->coverage = (object)['start'=>$entry->week_start ?? null, 'end'=>$entry->week_end ?? null];
            $one->totals = (object)['rooms'=>1, 'records'=>$entry->count ?? null];
            jdv_validate($one, 'police-murders', $spec, $one->updated ?? '');
            if (isset($entries[$entry->week_start])) throw new RuntimeException('Duplicate week');
            $entries[$entry->week_start] = $entry;
        } catch (Throwable $e) {
            $excluded[] = ['week'=>$entry->week_start ?? null, 'reason'=>'invalid_index_entry'];
        }
    }
    if (!$entries && !$excluded) throw new RuntimeException('Invalid Police index');
    if (!$excluded) jdv_validate($index, 'police-murders', $spec, $index->updated ?? '');
    krsort($entries, SORT_STRING);
    return [$index, substr(hash('sha256', $bytes), 0, 12), $entries, $excluded];
}

function jdv_police_week_read(string $dataDir, object $entry): object
{
    // The index shape restricts file to police-week-<valid Monday>.json.
    $bytes = @file_get_contents($dataDir . '/' . $entry->file);
    if ($bytes === false) throw new RuntimeException('missing_file');
    if (hash('sha256', $bytes) !== $entry->sha256) throw new RuntimeException('hash_mismatch');
    try {
        $week = jdv_json($bytes);
        jdv_validate($week, 'police-murders', jdv_shape('police-murders'), $week->updated ?? '');
        if ($week->coverage->start !== $entry->week_start || $week->coverage->end !== $entry->week_end
            || count($week->records) !== $entry->count) throw new RuntimeException('Invalid week');
        return $week;
    } catch (Throwable $e) {
        throw new RuntimeException('invalid_week');
    }
}

function jdv_police_store_open(string $dataDir): array
{
    [$index, $version, $entries, $excluded] = jdv_police_index($dataDir);
    $weeks = [];
    foreach ($entries as $start => $entry) {
        try {
            $weeks[$start] = jdv_police_week_read($dataDir, $entry);
        } catch (Throwable $e) {
            $excluded[] = ['week'=>$start, 'reason'=>$e->getMessage()];
        }
    }
    return ['index'=>$index, 'store_version'=>$version, 'weeks'=>$weeks, 'excluded_weeks'=>$excluded];
}

function jdv_police_integer($v, int $min, int $max): ?int
{
    if (!is_int($v) && !(is_string($v) && preg_match('/^[0-9]+$/D', $v))) return null;
    if (is_string($v) && strlen($v) > 10) return null;
    $n = (int)$v;
    return $n >= $min && $n <= $max ? $n : null;
}

function jdv_police_params(array $params): array
{
    $allowed = ['exhibit','from','to','race','gender','state','age_min','age_max','batch','v','meta'];
    foreach ($params as $key => $value) {
        if (!in_array($key, $allowed, true)) return ['error'=>'unknown_field', 'field'=>$key];
    }
    $bad = static fn($key) => ['error'=>'bad_value', 'field'=>$key];
    if (array_key_exists('exhibit', $params) && $params['exhibit'] !== 'police-murders') return $bad('exhibit');
    foreach (['from','to'] as $key) {
        if (array_key_exists($key, $params) && !jdv_date($params[$key])) return $bad($key);
    }
    if (isset($params['from']) !== isset($params['to'])
        || (isset($params['from']) && $params['from'] > $params['to'])) return $bad('from');
    $q = ['from'=>$params['from'] ?? null, 'to'=>$params['to'] ?? null];
    foreach (['race'=>10, 'gender'=>10, 'state'=>60] as $key=>$limit) {
        $values = array_key_exists($key, $params) ? $params[$key] : [];
        if (!is_array($values) || !array_is_list($values) || count($values) > $limit) return $bad($key);
        foreach ($values as $v) {
            if (!is_string($v) || $v === '' || strlen($v) > 128 || preg_match('/[\x00-\x1f\x7f]/', $v)
                || ($key === 'state' && !preg_match('/^[A-Z]{2}$/D', $v))) return $bad($key);
        }
        $q[$key] = $values;
    }
    foreach (['age_min','age_max'] as $key) {
        $q[$key] = null;
        if (array_key_exists($key, $params)) {
            $q[$key] = jdv_police_integer($params[$key], 0, 120);
            if ($q[$key] === null) return $bad($key);
        }
    }
    if ($q['age_min'] !== null && $q['age_max'] !== null && $q['age_min'] > $q['age_max']) return $bad('age_min');
    $batch = array_key_exists('batch', $params) ? jdv_police_integer($params['batch'], 1, PHP_INT_MAX) : 1;
    if ($batch === null) return $bad('batch');
    if (array_key_exists('v', $params) && (!is_string($params['v']) || !preg_match('/^[a-f0-9]{12}$/D', $params['v']))) return $bad('v');
    if (array_key_exists('meta', $params) && !in_array($params['meta'], [1,'1'], true)) return $bad('meta');
    return ['query'=>$q, 'batch'=>$batch, 'meta'=>isset($params['meta'])];
}

function jdv_police_age($age): ?int
{
    return is_string($age) && preg_match('/^\d{1,3}$/D', $age) ? (int)$age : null;
}

function jdv_police_meta(string $dataDir): array
{
    $store = jdv_police_store_open($dataDir);
    $facets = ['race'=>[], 'gender'=>[], 'state'=>[]];
    $min = $max = null;
    $missing = 0;
    $months = [];
    foreach ($store['weeks'] as $start=>$week) {
        $months[substr($start, 0, 7)] = true;
        foreach ($week->records as $r) {
            foreach (array_keys($facets) as $key) {
                $v = $r->$key;
                $facets[$key][$v] = ($facets[$key][$v] ?? 0) + 1;
            }
            $age = jdv_police_age($r->age);
            if ($age === null) $missing++;
            else {
                $min = $min === null ? $age : min($min, $age);
                $max = $max === null ? $age : max($max, $age);
            }
        }
    }
    foreach ($facets as &$values) {
        ksort($values, SORT_STRING);
        $list = [];
        foreach ($values as $value=>$count) $list[] = ['value'=>(string)$value, 'count'=>$count];
        $values = $list;
    }
    unset($values);
    return ['schema'=>'jdv-query/1', 'approved_weeks'=>array_keys($store['weeks']),
        'approved_months'=>array_keys($months), 'facets'=>$facets,
        'age_min'=>$min, 'age_max'=>$max, 'age_missing'=>$missing,
        'excluded_weeks'=>$store['excluded_weeks'], 'store_version'=>$store['store_version']];
}

function jdv_query_police(array $params, string $dataDir): array
{
    $parsed = jdv_police_params($params);
    if (isset($parsed['error'])) return ['schema'=>'jdv-query/1'] + $parsed;
    if ($parsed['meta']) return jdv_police_meta($dataDir);
    [$index, $version, $entries, $excluded] = jdv_police_index($dataDir);
    $q = $parsed['query'];
    $preset = $q['from'] === null ? 'latest' : 'range';
    // Find the newest verified room for the default and source totals.
    $latest = $newest = null;
    foreach ($entries as $start=>$entry) {
        try {
            $newest = jdv_police_week_read($dataDir, $entry);
            $latest = $entry;
            break;
        } catch (Throwable $e) {
            $excluded[] = ['week'=>$start, 'reason'=>$e->getMessage()];
            unset($entries[$start]);
        }
    }
    $from = $q['from'] ?? ($latest->week_start ?? null);
    $to = $q['to'] ?? ($latest->week_end ?? null);
    $weeks = [];
    if ($from !== null) {
        $day = new DateTimeImmutable($from, new DateTimeZone('UTC'));
        $day = $day->modify('monday this week');
        while ($day->format('Y-m-d') <= $to) {
            $weeks[] = $day->format('Y-m-d');
            $day = $day->modify('+7 days');
        }
    }
    $approved = [];
    $periodExcluded = [];
    foreach ($excluded as $failure) {
        if (isset($weekSet[$failure['week'] ?? ''])) $periodExcluded[] = $failure;
    }
    $rows = [];
    $periodCount = 0;
    $weekSet = array_fill_keys($weeks, true);
    $validEntries = $entries;
    // The newest room supplies the source's all-time figures even for an older range.
    foreach ($entries as $start=>$entry) {
        $needed = isset($weekSet[$start]);
        if (!$needed) continue;
        try {
            $week = $start === $latest->week_start ? $newest : jdv_police_week_read($dataDir, $entry);
        } catch (Throwable $e) {
            unset($validEntries[$start]);
            if ($needed) $periodExcluded[] = ['week'=>$start, 'reason'=>$e->getMessage()];
            continue;
        }
        $approved[] = $start;
        foreach ($week->records as $i=>$r) {
            if ($r->date < $from || $r->date > $to) continue;
            $periodCount++;
            foreach (['race','gender','state'] as $key) {
                if ($q[$key] && !in_array($r->$key, $q[$key], true)) continue 2;
            }
            $age = jdv_police_age($r->age);
            if (($q['age_min'] !== null || $q['age_max'] !== null) && ($age === null
                || ($q['age_min'] !== null && $age < $q['age_min'])
                || ($q['age_max'] !== null && $age > $q['age_max']))) continue;
            $row = array_intersect_key((array)$r, array_flip(['name','age','race','gender','image_url','image_cached','date','city','state','officers','article_url']));
            $row['ref'] = $start . ':' . ($i + 1);
            $rows[] = ['row'=>$row, 'position'=>$i];
        }
    }
    usort($rows, static fn($a,$b) => strcmp($b['row']['date'],$a['row']['date'])
        ?: strcmp($a['row']['name'],$b['row']['name']) ?: $a['position'] <=> $b['position']);
    $matches = count($rows);
    $total = (int)ceil($matches / 20);
    $number = min($parsed['batch'], max(1, $total));
    $offset = ($number - 1) * 20;
    $records = array_column(array_slice($rows, $offset, 20), 'row');
    $status = jdv_status_read($dataDir, 'police-murders');
    $stale = $status && ($status->state ?? null) === 'stale' ? [
        'state'=>$status->state, 'reason'=>$status->stale_reason ?? null,
        'last_good_at'=>$status->last_good_at ?? null, 'source_newest'=>$status->source_newest ?? null
    ] : null;
    $starts = array_keys($validEntries);
    $result = [
        'schema'=>'jdv-query/1', 'query'=>$q + ['preset'=>$preset],
        'batch'=>['number'=>$number, 'requested'=>$parsed['batch'], 'size'=>20, 'count'=>count($records),
            'total'=>$total, 'first'=>$matches ? $offset + 1 : 0, 'last'=>$matches ? $offset + count($records) : 0],
        'match_count'=>$matches, 'period_count'=>$periodCount, 'records'=>$records,
        'period'=>['from'=>$from, 'to'=>$to, 'weeks_in_period'=>$weeks, 'approved_weeks'=>$approved,
            'complete'=>count($approved) === count($weeks) && count($weeks) > 0, 'excluded_weeks'=>$periodExcluded],
        'coverage'=>['start'=>$starts ? end($starts) : null, 'end'=>$starts ? $validEntries[reset($starts)]->week_end : null],
        'totals'=>['approved_records'=>array_sum(array_column($validEntries, 'count')),
            'all_time'=>$newest->totals->all_time ?? null, 'all_time_since'=>$newest->totals->all_time_since ?? null,
            'all_time_through'=>$newest->totals->all_time_through ?? null, 'all_time_basis'=>$newest->totals->all_time_basis ?? null],
        'source'=>$index->source ?? null, 'credit'=>$index->credit ?? null, 'updated_at'=>$index->updated_at ?? null,
        'store_version'=>$version, 'stale'=>$stale
    ];
    if (!$validEntries) $result['message'] = 'No approved room yet';
    return $result;
}
