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
    $allowed = ['exhibit','from','to','race','gender','state','age_min','age_max','sort','batch','v','meta'];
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
    $sorts = ['date_desc','date_asc','name_asc','name_desc','age_asc','age_desc'];
    if (array_key_exists('sort', $params)
        && (!is_string($params['sort']) || !in_array($params['sort'], $sorts, true))) return $bad('sort');
    $q['sort'] = array_key_exists('sort', $params) ? $params['sort'] : 'date_desc';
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

// One display-label rule for every surface. The source holds one literal per field
// ('Name withheld by police', 'Unknown race') and cannot separate withheld from
// unknown, so that literal and an empty value read 'Withheld/Unknown' for name and
// for race. Any other value is itself; other fields pass through unchanged.
function jdv_police_label(string $field, string $value): string
{
    $literals = $field === 'name' ? ['Name withheld by police', 'Name withheld by polce'] : ($field === 'race' ? ['Unknown race'] : null);
    return $literals !== null && ($value === '' || in_array($value, $literals, true)) ? 'Withheld/Unknown' : $value;
}

// Name sort key: case-insensitive on the full source string; a withheld literal or
// an empty name sorts last in both directions.
function jdv_police_name_parts(string $name): array
{
    return [jdv_police_label('name', $name) === 'Withheld/Unknown' ? 1 : 0, mb_strtolower($name)];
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
    foreach ($facets as $key=>&$values) {
        ksort($values, SORT_STRING);
        $list = [];
        foreach ($values as $value=>$count)
            $list[] = ['value'=>(string)$value, 'label'=>jdv_police_label($key, (string)$value), 'count'=>$count];
        $values = $list;
    }
    unset($values);
    $starts = array_keys($store['weeks']);
    $newest = $starts ? $store['weeks'][$starts[0]] : null;
    $entries = $store['index']->records ?? [];
    return ['schema'=>'jdv-query/2', 'approved_weeks'=>$starts,
        'approved_months'=>array_keys($months),
        'coverage'=>['start'=>$starts ? end($starts) : null, 'end'=>$newest->coverage->end ?? null],
        'source_max_date'=>$newest->source->max_incident_date ?? null,
        'pulled_at'=>$newest->updated_at ?? null,
        'approved_at'=>$entries ? max(array_column($entries, 'approved_at')) : null,
        'facets'=>$facets, 'facets_basis'=>'counts over all approved records',
        'age_min'=>$min, 'age_max'=>$max, 'age_missing'=>$missing,
        'excluded_weeks'=>$store['excluded_weeks'], 'store_version'=>$store['store_version']];
}

function jdv_query_police(array $params, string $dataDir): array
{
    $parsed = jdv_police_params($params);
    if (isset($parsed['error'])) return ['schema'=>'jdv-query/2'] + $parsed;
    if ($parsed['meta']) return jdv_police_meta($dataDir);
    [$index, $version, $entries, $excluded] = jdv_police_index($dataDir);
    $verified = [];
    foreach ($entries as $start=>$entry) {
        try {
            $verified[$start] = jdv_police_week_read($dataDir, $entry);
        } catch (Throwable $e) {
            $excluded[] = ['week'=>$start, 'reason'=>$e->getMessage()];
        }
    }
    $validEntries = array_intersect_key($entries, $verified);
    $q = $parsed['query'];
    $starts = array_keys($validEntries);
    // No from/to means the whole approved range, not one week.
    $from = $q['from'] ?? ($starts ? end($starts) : null);
    $to = $q['to'] ?? ($starts ? $validEntries[$starts[0]]->week_end : null);
    $preset = $q['from'] === null ? 'all' : 'range';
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
    $periodExcluded = $excluded;
    $rows = [];
    $periodCount = 0;
    $seq = 0;
    $weekSet = array_fill_keys($weeks, true);
    foreach ($verified as $start=>$week) {
        if (!isset($weekSet[$start])) continue;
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
            $row = ['name'=>(string)$r->name, 'age'=>(string)$r->age, 'race'=>(string)$r->race,
                'gender'=>(string)$r->gender, 'image_url'=>(string)$r->image_url];
            if (property_exists($r, 'image_cached')) $row['image_cached'] = (string)$r->image_cached;
            $row += ['date'=>(string)$r->date, 'city'=>(string)$r->city, 'state'=>(string)$r->state,
                'officers'=>(string)$r->officers, 'article_url'=>(string)$r->article_url];
            $row['ref'] = $start . ':' . ($i + 1);
            $row['name_label'] = jdv_police_label('name', $row['name']);
            $row['race_label'] = jdv_police_label('race', $row['race']);
            [$flag, $lc] = jdv_police_name_parts($row['name']);
            $rows[] = ['row'=>$row, 'flag'=>$flag, 'lc'=>$lc, 'age'=>$age, 'seq'=>$seq++];
        }
    }
    $byName = static fn(array $a, array $b): int => $a['flag'] <=> $b['flag'] ?: strcmp($a['lc'], $b['lc']);
    $byDateDesc = static fn(array $a, array $b): int => strcmp($b['row']['date'], $a['row']['date']);
    $sort = $q['sort'];
    usort($rows, static function (array $a, array $b) use ($sort, $byName, $byDateDesc): int {
        // Chosen key, then the fixed chain: date descending, name ascending, store position.
        switch ($sort) {
            case 'date_asc':
                $cmp = strcmp($a['row']['date'], $b['row']['date']);
                break;
            case 'name_asc':
                $cmp = $byName($a, $b);
                break;
            case 'name_desc':
                $cmp = ($a['flag'] <=> $b['flag']) ?: strcmp($b['lc'], $a['lc']);
                break;
            case 'age_asc':
                $cmp = (($a['age'] === null) <=> ($b['age'] === null)) ?: ($a['age'] <=> $b['age']);
                break;
            case 'age_desc':
                $cmp = (($a['age'] === null) <=> ($b['age'] === null)) ?: ($b['age'] <=> $a['age']);
                break;
            default:
                $cmp = $byDateDesc($a, $b);
        }
        return $cmp !== 0 ? $cmp : ($byDateDesc($a, $b) ?: $byName($a, $b) ?: ($a['seq'] <=> $b['seq']));
    });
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
    $newest = $starts ? $verified[$starts[0]] : null;
    $result = [
        'schema'=>'jdv-query/2', 'query'=>$q + ['preset'=>$preset],
        'batch'=>['number'=>$number, 'requested'=>$parsed['batch'], 'size'=>20, 'count'=>count($records),
            'total'=>$total, 'first'=>$matches ? $offset + 1 : 0, 'last'=>$matches ? $offset + count($records) : 0],
        'match_count'=>$matches, 'period_count'=>$periodCount, 'records'=>$records,
        'period'=>['from'=>$from, 'to'=>$to, 'weeks_in_period'=>count($weeks), 'approved_weeks'=>count($approved),
            'complete'=>count($approved) === count($weeks) && count($weeks) > 0, 'excluded_weeks'=>$periodExcluded],
        'coverage'=>['start'=>$starts ? end($starts) : null, 'end'=>$starts ? $validEntries[$starts[0]]->week_end : null],
        'totals'=>['approved_records'=>array_sum(array_column($validEntries, 'count')),
            'all_time'=>$newest->totals->all_time ?? null, 'all_time_since'=>$newest->totals->all_time_since ?? null,
            'all_time_through'=>$newest->totals->all_time_through ?? null, 'all_time_basis'=>$newest->totals->all_time_basis ?? null],
        'source'=>$index->source ?? null, 'credit'=>$index->credit ?? null, 'updated_at'=>$index->updated_at ?? null,
        'store_version'=>$version, 'stale'=>$stale
    ];
    if (!$validEntries) $result['message'] = 'No approved room yet';
    return $result;
}
