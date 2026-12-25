<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/scripts/build_police_data.php';
require_once dirname(__DIR__) . '/lib/pipeline.php';
require_once dirname(__DIR__) . '/lib/query/police-murders.php';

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

function police_record_key(object $record): string
{
    return hash('sha256', implode("\n", [
        (string)$record->name, (string)$record->date, (string)$record->city,
        (string)$record->state, (string)($record->article_url ?? ''),
    ]));
}

function police_record_label(object $record): string
{
    $label = (string)$record->name . ' · ' . (string)$record->date . ' · ' . (string)$record->city;
    if ((string)$record->state !== '') $label .= ', ' . (string)$record->state;
    return mb_substr($label, 0, 200);
}

function police_pull_guard(string $pullId): void
{
    if (!is_string($pullId) || !preg_match('/^pull-[a-f0-9]{16}$/D', $pullId))
        throw new RuntimeException('Refused Police pull id');
}

function police_current_gen(string $live): ?object
{
    $link = "$live/police-gens/current";
    if (!is_link($link)) return null;
    $gen = readlink($link);
    if (!is_string($gen) || $gen === '' || str_contains($gen, '/') || str_contains($gen, '..'))
        throw new RuntimeException('Invalid store pointer');
    $publish = "$live/police-gens/$gen/publish.json";
    if (!is_file($publish)) return null;
    $o = jdv_json(file_get_contents($publish));
    if (($o->schema ?? null) !== 'jdv-publish/1' || !is_string($o->pull_id ?? null)
        || !preg_match('/^pull-[a-f0-9]{16}$/D', $o->pull_id)
        || !is_string($o->withhold_sha256 ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $o->withhold_sha256)
        || !is_string($o->published_at ?? null) || strtotime($o->published_at) === false)
        throw new RuntimeException('Invalid publish record');
    return (object)['gen'=>$gen, 'publish'=>$o];
}

function police_current_pull(string $live): ?string
{
    $current = police_current_gen($live);
    return $current === null ? null : $current->publish->pull_id;
}

function police_withholds_path(string $pending): string
{
    return "$pending/withholds.json";
}

function police_withholds_read(string $pending): ?object
{
    $path = police_withholds_path($pending);
    if (!is_file($path)) return null;
    $o = jdv_json(file_get_contents($path));
    if (($o->schema ?? null) !== 'jdv-withhold/1' || ($o->exhibit ?? null) !== 'police-murders'
        || !is_array($o->entries ?? null)) throw new RuntimeException('Invalid withhold list');
    return $o;
}

function police_withholds_entries(object $list): array
{
    $out = [];
    foreach ($list->entries as $entry) {
        if (!is_object($entry) || !in_array($entry->kind ?? null, ['record', 'photo'], true)
            || !is_string($entry->key ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $entry->key)
            || !is_string($entry->label ?? null) || $entry->label === '' || mb_strlen($entry->label) > 200
            || !is_string($entry->added_at ?? null) || strtotime($entry->added_at) === false)
            throw new RuntimeException('Invalid withhold entry');
        $out[] = $entry;
    }
    return $out;
}

function police_withholds_write(string $pending, array $entries): object
{
    $list = (object)['schema'=>'jdv-withhold/1', 'exhibit'=>'police-murders',
        'updated_at'=>jdv_now(), 'entries'=>array_values($entries)];
    jdv_atomic(police_withholds_path($pending), police_json($list), static function ($o): void {
        if (($o->schema ?? null) !== 'jdv-withhold/1' || ($o->exhibit ?? null) !== 'police-murders'
            || !is_array($o->entries ?? null)) throw new RuntimeException('Invalid withhold list');
        foreach ($o->entries as $entry)
            if (!in_array($entry->kind ?? null, ['record', 'photo'], true)
                || !is_string($entry->key ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $entry->key))
                throw new RuntimeException('Invalid withhold entry');
    });
    return $list;
}

function police_withholds_hash(array $entries): string
{
    $pairs = [];
    foreach ($entries as $entry) $pairs[] = $entry->kind . ':' . $entry->key;
    sort($pairs, SORT_STRING);
    return hash('sha256', implode("\n", $pairs));
}

function police_withholds_seed(string $pending, string $live): object
{
    $existing = police_withholds_read($pending);
    if ($existing !== null) return $existing;
    $entries = [];
    $seen = [];
    $index = police_index($live);
    if ($index !== null) {
        foreach ($index->records as $entry) {
            if (($entry->photos_withheld ?? 0) < 1) continue;
            $path = "$live/{$entry->file}";
            if (!is_file($path) || hash_file('sha256', $path) !== $entry->sha256)
                throw new RuntimeException('Approved room integrity failed');
            $week = jdv_json(file_get_contents($path));
            $original = null;
            $pendingWeek = "$pending/police-week-{$entry->week_start}.json";
            if (is_file($pendingWeek)) {
                try {
                    $candidate = police_read_week($pending, $entry->week_start);
                    if ($candidate->content_sha256 === $entry->pull_sha256) $original = $candidate;
                } catch (Throwable) {
                    $original = null;
                }
            }
            foreach ($week->records as $record) {
                if (property_exists($record, 'image_cached') || (string)($record->image_url ?? '') !== '') continue;
                $key = police_record_key($record);
                if ($original !== null) {
                    $hadPhoto = false;
                    foreach ($original->records as $source)
                        if (police_record_key($source) === $key) $hadPhoto = police_photo_name($source) !== null;
                    if (!$hadPhoto) continue;
                }
                if (isset($seen['photo:' . $key])) continue;
                $seen['photo:' . $key] = true;
                $entries[] = (object)['kind'=>'photo', 'key'=>$key,
                    'label'=>police_record_label($record), 'added_at'=>jdv_now()];
            }
        }
    }
    return police_withholds_write($pending, $entries);
}

function police_pull_read(string $pending, string $pullId): array
{
    police_pull_guard($pullId);
    $dir = "$pending/pulls/$pullId";
    if (!is_dir($dir)) throw new RuntimeException('Candidate pull missing');
    $manifest = jdv_json(file_get_contents("$dir/manifest.json"));
    $index = jdv_json(file_get_contents("$dir/index.json"));
    if (($manifest->schema ?? null) !== 'jdv-pull-manifest/1' || ($index->schema ?? null) !== 'jdv-pull-index/1'
        || ($manifest->pull_id ?? null) !== $pullId || ($index->pull_id ?? null) !== $pullId
        || ($manifest->exhibit ?? null) !== 'police-murders' || ($index->exhibit ?? null) !== 'police-murders'
        || !is_array($index->records ?? null) || !$index->records)
        throw new RuntimeException('Invalid pull identity');
    $spec = jdv_shape('police-murders');
    $weeks = [];
    $keys = [];
    $rows = 0;
    $last = null;
    foreach ($index->records as $entry) {
        if (!jdv_date($entry->week_start ?? null) || !jdv_date($entry->week_end ?? null)
            || ($entry->file ?? null) !== 'police-week-' . $entry->week_start . '.json'
            || ($last !== null && $entry->week_start >= $last))
            throw new RuntimeException('Invalid pull index entry');
        $last = $entry->week_start;
        $path = "$dir/{$entry->file}";
        if (!is_file($path) || hash_file('sha256', $path) !== $entry->sha256)
            throw new RuntimeException('Pull index hash mismatch');
        $week = jdv_json(file_get_contents($path));
        jdv_validate($week, 'police-murders', $spec, $week->updated ?? '');
        if (!is_int($entry->count) || count($week->records) !== $entry->count
            || ($week->content_sha256 ?? null) !== $entry->pull_sha256
            || ($week->content_sha256 ?? null) !== jdv_police_hash($week->coverage, $week->records))
            throw new RuntimeException('Pull week mismatch');
        foreach ($week->records as $record) {
            $name = police_photo_name($record);
            if ($name !== null && !is_file("$pending/img/$name")) throw new RuntimeException('Pending photo missing');
            $keys[police_record_key($record)] = true;
            $rows++;
        }
        $weeks[$entry->week_start] = $week;
    }
    $files = (array)$manifest->files;
    if (!isset($files['index.json']) || count($files) !== count($index->records) + 1)
        throw new RuntimeException('Invalid manifest file list');
    foreach ($files as $name => $hash) {
        if (!is_string($name) || !preg_match('/^(?:police-week-\d{4}-\d{2}-\d{2}|index)\.json$/D', $name)
            || !is_string($hash) || !is_file("$dir/$name") || hash_file('sha256', "$dir/$name") !== $hash)
            throw new RuntimeException('Manifest hash mismatch');
    }
    if (($manifest->counts->records ?? null) !== $index->totals->records
        || $manifest->counts->records !== $rows
        || ($manifest->counts->weeks ?? null) !== count($index->records)
        || $manifest->counts->weeks !== $index->totals->weeks
        || $manifest->counts->records !== array_sum(array_column($index->records, 'count')))
        throw new RuntimeException('Manifest counts mismatch');
    return [
        'pull_id'=>$pullId, 'dir'=>$dir, 'manifest'=>$manifest, 'index'=>$index,
        'weeks'=>$weeks, 'rows'=>$rows, 'duplicates'=>$rows - count($keys),
        'records'=>$manifest->counts->records, 'undated'=>$manifest->counts->undated,
        'weeks_count'=>count($index->records),
        'coverage_start'=>$manifest->coverage->start, 'coverage_end'=>$manifest->coverage->end,
        'diff'=>$manifest->diff, 'photos'=>$manifest->photos->count,
        'photos_fetched'=>$manifest->photos->fetched, 'photos_failed'=>$manifest->photos->failed,
    ];
}

function police_pull_summary(string $pending, string $pullId): array
{
    police_pull_guard($pullId);
    $dir = "$pending/pulls/$pullId";
    if (!is_dir($dir)) throw new RuntimeException('Candidate pull missing');
    $index = jdv_json(file_get_contents("$dir/index.json"));
    if (($index->schema ?? null) !== 'jdv-pull-index/1' || ($index->pull_id ?? null) !== $pullId
        || !is_array($index->records ?? null) || !$index->records)
        throw new RuntimeException('Invalid pull index');
    $map = [];
    foreach ($index->records as $entry) {
        if (!jdv_date($entry->week_start ?? null) || !is_string($entry->pull_sha256 ?? null))
            throw new RuntimeException('Invalid pull index entry');
        $map[$entry->week_start] = $entry->pull_sha256;
    }
    return ['pull_id'=>$pullId, 'weeks'=>count($index->records),
        'records'=>(int)$index->totals->records, 'map'=>$map];
}

function police_store_migrate(string $live): void
{
    $gens = "$live/police-gens";
    if (!is_dir($gens) && !@mkdir($gens, 0755, true) && !is_dir($gens))
        throw new RuntimeException('Store generation directory unavailable');
    $names = [];
    foreach (['police-rooms.json', 'police-latest-week.json'] as $name)
        if (is_file("$live/$name") && !is_link("$live/$name")) $names[] = $name;
    foreach (glob("$live/police-week-*.json") ?: [] as $path)
        if (!is_link($path)) $names[] = basename($path);
    if (!is_link("$gens/current") && $names) {
        $gen = 'gen-legacy-' . gmdate('YmdHis') . '-' . bin2hex(random_bytes(4));
        if (!@mkdir("$gens/$gen", 0755, true) && !is_dir("$gens/$gen"))
            throw new RuntimeException('Unable to stage legacy generation');
        try {
            foreach ($names as $name) {
                if (!@copy("$live/$name", "$gens/$gen/$name")
                    || hash_file('sha256', "$live/$name") !== hash_file('sha256', "$gens/$gen/$name"))
                    throw new RuntimeException('Legacy generation copy failed');
            }
            $tmp = "$gens/.current-" . bin2hex(random_bytes(6));
            if (!symlink($gen, $tmp) || !rename($tmp, "$gens/current"))
                throw new RuntimeException('Unable to place store pointer');
        } catch (Throwable $e) {
            if (is_dir("$gens/$gen") && $gen !== basename((string)@readlink("$gens/current")))
                jdv_police_remove_tree("$gens/$gen");
            throw $e;
        }
    }
    if (is_link("$gens/current")) {
        $gen = readlink("$gens/current");
        foreach ($names as $name) {
            if (!is_file("$gens/$gen/$name")) continue;
            $tmp = "$live/.link-" . bin2hex(random_bytes(6));
            if (!symlink("police-gens/current/$name", $tmp) || !rename($tmp, "$live/$name"))
                throw new RuntimeException('Unable to link store file');
            if (hash_file('sha256', "$live/$name") !== hash_file('sha256', "$gens/$gen/$name"))
                throw new RuntimeException('Legacy conversion changed bytes');
        }
    }
}

// One cell rule for every CSV this site writes: a value that could read as a
// spreadsheet formula gets a leading quote so no downloader's sheet executes it.
function police_csv_cell(string $value): string
{
    if ($value !== '' && strpbrk($value[0], '=+-@') !== false) $value = "'" . $value;
    return $value;
}

function police_csv_row(array $cells): string
{
    $out = [];
    foreach ($cells as $cell) {
        $out[] = '"' . str_replace('"', '""', police_csv_cell((string) $cell)) . '"';
    }
    return implode(',', $out);
}

function police_csv_parse(string $csv): array
{
    $rows = [];
    $row = [];
    $cell = '';
    $quoted = false;
    $length = strlen($csv);
    for ($i = 0; $i < $length; $i++) {
        $ch = $csv[$i];
        if ($quoted) {
            if ($ch === '"') {
                if ($i + 1 < $length && $csv[$i + 1] === '"') { $cell .= '"'; $i++; }
                else $quoted = false;
            } else $cell .= $ch;
            continue;
        }
        if ($ch === '"') $quoted = true;
        elseif ($ch === ',') { $row[] = $cell; $cell = ''; }
        elseif ($ch === "\r" || $ch === "\n") {
            if ($ch === "\r" && $i + 1 < $length && $csv[$i + 1] === "\n") $i++;
            $row[] = $cell;
            $cell = '';
            if (count($row) > 1 || $row[0] !== '') $rows[] = $row;
            $row = [];
        } else $cell .= $ch;
    }
    if ($cell !== '' || $row !== []) { $row[] = $cell; $rows[] = $row; }
    return $rows;
}

// The all-records rows: the published (withhold-filtered) weeks in page order,
// with the same display labels the page applies, and a ref in the page's form.
function police_all_records_rows(array $out): array
{
    $rows = [];
    foreach ($out as $monday => $week) {
        $position = 0;
        foreach ($week->records as $record) {
            $position++;
            $rows[] = [
                'name' => (string) $record->name,
                'name_label' => jdv_police_label('name', (string) $record->name),
                'age' => (string) $record->age,
                'date' => (string) $record->date,
                'city' => (string) $record->city,
                'state' => (string) $record->state,
                'race' => (string) $record->race,
                'race_label' => jdv_police_label('race', (string) $record->race),
                'gender' => (string) $record->gender,
                'officers' => (string) $record->officers,
                'article_url' => (string) $record->article_url,
                'ref' => $monday . ':' . $position,
            ];
        }
    }
    return $rows;
}

function police_all_records_csv(array $rows): string
{
    $lines = [police_csv_row([
        'Name', 'Age', 'Date of incident', 'City', 'State', 'Race',
        'Gender as recorded', 'Officers involved', 'Story link',
    ])];
    foreach ($rows as $row) {
        $lines[] = police_csv_row([
            $row['name_label'], $row['age'], $row['date'], $row['city'], $row['state'],
            $row['race_label'], $row['gender'], $row['officers'], $row['article_url'],
        ]);
    }
    return implode("\r\n", $lines) . "\r\n";
}

function police_store_clean(string $live, array $keepGens, array $keepNames, array $withheldPhotos): void
{
    foreach (glob("$live/police-week-*.json") ?: [] as $path)
        if (!isset($keepNames[basename($path)])) @unlink($path);
    $keep = array_fill_keys($keepGens, true);
    foreach (glob("$live/police-gens/gen-*", GLOB_ONLYDIR) ?: [] as $dir)
        if (!isset($keep[basename($dir)])) jdv_police_remove_tree($dir);
    $referenced = [];
    $currentReferences = [];
    foreach ($keepGens as $gen) {
        foreach (glob("$live/police-gens/$gen/police-week-*.json") ?: [] as $weekFile) {
            try {
                $week = jdv_json((string)@file_get_contents($weekFile));
            } catch (Throwable) {
                if ($gen === $keepGens[0]) throw new RuntimeException('Published week unreadable during cleanup');
                continue;
            }
            foreach ($week->records ?? [] as $record)
                if (property_exists($record, 'image_cached') && is_string($record->image_cached)) {
                    $name = basename($record->image_cached);
                    $referenced[$name] = true;
                    if ($gen === $keepGens[0]) $currentReferences[$name] = true;
                }
        }
    }
    foreach ($withheldPhotos as $name) {
        if (isset($currentReferences[$name])) continue;
        $path = "$live/img/police/$name";
        if (is_file($path) && !@unlink($path) && is_file($path))
            throw new RuntimeException('Withheld photo removal failed');
    }
    foreach (glob("$live/img/police/*") ?: [] as $path)
        if (!isset($referenced[basename($path)])) @unlink($path);
}

function police_publish(string $live, string $pending, string $pullId, array $weeks, array $entries,
    bool $dry, string $okMessage, callable $update, ?callable $writer = null): string
{
    if (!is_dir($live)) throw new RuntimeException('Live directory missing');
    $recordHolds = [];
    $photoHolds = [];
    foreach ($entries as $entry) {
        if ($entry->kind === 'record') $recordHolds[$entry->key] = true;
        elseif ($entry->kind === 'photo') $photoHolds[$entry->key] = true;
    }
    $prevIndex = police_index($live);
    $prevEntries = [];
    foreach ($prevIndex->records ?? [] as $entry) $prevEntries[$entry->week_start] = $entry;
    $spec = jdv_shape('police-murders');
    $roomsSpec = jdv_shape('police-rooms');
    $now = jdv_now();
    $out = [];
    $pullHashes = [];
    $withheldPhotos = [];
    $withheldRecords = 0;
    $withheldStripped = 0;
    foreach ($weeks as $monday => $week) {
        $pullHashes[$monday] = $week->content_sha256;
        $kept = [];
        $photosWithheld = 0;
        foreach ($week->records as $record) {
            $key = police_record_key($record);
            if (isset($recordHolds[$key])) {
                $withheldRecords++;
                $name = police_photo_name($record);
                if ($name !== null) $withheldPhotos[$name] = true;
                continue;
            }
            if (isset($photoHolds[$key])) {
                $withheldStripped++;
                $photosWithheld++;
                $name = police_photo_name($record);
                if ($name !== null) $withheldPhotos[$name] = true;
                unset($record->image_cached);
                $record->image_url = '';
            }
            $kept[] = $record;
        }
        if (!$kept) continue;
        $week->records = $kept;
        $week->totals->window = count($kept);
        $week->content_sha256 = jdv_police_hash($week->coverage, $week->records);
        $out[$monday] = $week;
    }
    if (!$out) throw new RuntimeException('Every record is withheld; refusing to publish an empty store');
    if ($dry) {
        $photosNeeded = 0;
        $photoNames = [];
        foreach ($out as $week)
            foreach ($week->records as $record)
                if (($name = police_photo_name($record)) !== null && !isset($photoNames[$name])) {
                    $photoNames[$name] = true;
                    $photosNeeded++;
                }
        return sprintf('Would publish %d weeks, %d records (withheld: %d records, %d photos); copy %d photos'
            . ', switch police-gens/current; UPDATE exhibits SET updated_at = UTC_TIMESTAMP() WHERE slug = \'police-murders\'',
            count($out), array_sum(array_map(static fn($w) => count($w->records), $out)),
            $withheldRecords, $withheldStripped, $photosNeeded);
    }
    police_store_migrate($live);
    $gens = "$live/police-gens";
    $prevGen = is_link("$gens/current") ? (string)readlink("$gens/current") : null;
    foreach (glob("$gens/.staging-*") ?: [] as $stale) jdv_police_remove_tree($stale);
    $gen = 'gen-' . gmdate('YmdHis') . '-' . bin2hex(random_bytes(4));
    $staging = "$gens/.staging-" . bin2hex(random_bytes(6));
    if (!mkdir($staging, 0755, true)) throw new RuntimeException('Unable to stage generation');
    $placed = false;
    $createdLinks = [];
    try {
        $entries2 = [];
        $weekBytes = [];
        foreach ($out as $monday => $week) {
            $json = police_json($week);
            $file = 'police-week-' . $monday . '.json';
            jdv_atomic("$staging/$file", $json, static function ($o) use ($spec): void {
                jdv_validate($o, 'police-murders', $spec, $o->updated ?? '');
            }, $writer);
            $weekBytes[$monday] = $json;
            $hash = hash_file('sha256', "$staging/$file");
            $prev = $prevEntries[$monday] ?? null;
            $carried = $prev !== null && $prev->sha256 === $hash;
            $entries2[] = (object)[
                'week_start'=>$monday, 'week_end'=>$week->coverage->end, 'month'=>substr($monday, 0, 7),
                'file'=>$file, 'count'=>count($week->records), 'sha256'=>$hash,
                'pull_sha256'=>$pullHashes[$monday],
                'approved_at'=>$carried ? $prev->approved_at : $now,
                'revision'=>$carried ? $prev->revision : (($prev->revision ?? 0) + 1),
                'previous_sha256'=>$carried ? $prev->previous_sha256 : ($prev->sha256 ?? null),
                'photos_withheld'=>$carried ? $prev->photos_withheld : 0,
            ];
        }
        $photoWithheldByWeek = [];
        foreach ($out as $monday => $week) {
            $count = 0;
            foreach ($week->records as $record)
                if (isset($photoHolds[police_record_key($record)])) $count++;
            if ($count > 0) $photoWithheldByWeek[$monday] = $count;
        }
        foreach ($entries2 as $entry)
            if (isset($photoWithheldByWeek[$entry->week_start])) $entry->photos_withheld = $photoWithheldByWeek[$entry->week_start];
        $rooms = jdv_envelope('police-murders', $roomsSpec, [
            'source'=>(object)['name'=>'Mapping Police Violence', 'url'=>'https://mappingpoliceviolence.org/', 'release'=>null],
            'credit'=>'Data: Mapping Police Violence',
            'coverage'=>(object)['start'=>$entries2[count($entries2) - 1]->week_start, 'end'=>$entries2[0]->week_end],
            'totals'=>(object)['rooms'=>count($entries2), 'records'=>array_sum(array_column($entries2, 'count'))],
            'records'=>$entries2,
        ], $now);
        $roomsCheck = static function ($o) use ($roomsSpec, $now): void {
            jdv_validate($o, 'police-murders', $roomsSpec, substr($now, 0, 10));
        };
        $roomsCheck($rooms);
        $roomsJson = police_json($rooms);
        jdv_atomic("$staging/police-rooms.json", $roomsJson, $roomsCheck, $writer);
        $newest = $entries2[0]->week_start;
        jdv_atomic("$staging/police-latest-week.json", $weekBytes[$newest], static function ($o) use ($spec): void {
            jdv_validate($o, 'police-murders', $spec, $o->updated ?? '');
        }, $writer);
        $allRows = police_all_records_rows($out);
        $allCoverage = (object)[
            'start'=>$entries2[count($entries2) - 1]->week_start,
            'end'=>$entries2[0]->week_end,
        ];
        $all = jdv_envelope('police-murders', ['layer'=>'all_records'], [
            'source'=>(object)['name'=>'Mapping Police Violence', 'url'=>'https://mappingpoliceviolence.org/', 'release'=>null],
            'credit'=>'Data: Mapping Police Violence',
            'coverage'=>$allCoverage,
            'totals'=>(object)['records'=>count($allRows)],
            'records'=>array_map(static fn (array $row): object => (object) $row, $allRows),
        ], $now);
        $allCheck = static function (object $o) use ($recordHolds, $entries2, $allCoverage): void {
            if (($o->schema ?? null) !== 'jdv-data/1' || ($o->exhibit ?? null) !== 'police-murders'
                || ($o->layer ?? null) !== 'all_records' || !is_array($o->records ?? null) || !$o->records)
                throw new RuntimeException('Invalid all-records identity');
            if ((int)($o->totals->records ?? -1) !== count($o->records)
                || (int)$o->totals->records !== array_sum(array_column($entries2, 'count')))
                throw new RuntimeException('All-records count mismatch');
            if ($o->coverage->start !== $allCoverage->start || $o->coverage->end !== $allCoverage->end)
                throw new RuntimeException('All-records coverage mismatch');
            $lastDate = null;
            $lastName = null;
            foreach ($o->records as $row) {
                foreach (['name','name_label','age','date','city','state','race','race_label','gender',
                    'officers','article_url','ref'] as $field)
                    if (!property_exists($row, $field) || !is_string($row->$field))
                        throw new RuntimeException('All-records field missing: ' . $field);
                if ($row->name_label !== jdv_police_label('name', $row->name)
                    || $row->race_label !== jdv_police_label('race', $row->race))
                    throw new RuntimeException('All-records label mismatch');
                if (!jdv_date($row->date) || $row->date < $o->coverage->start || $row->date > $o->coverage->end)
                    throw new RuntimeException('All-records date outside coverage');
                if (isset($recordHolds[police_record_key($row)]))
                    throw new RuntimeException('Withheld record present in all-records');
                if ($lastDate !== null && ($row->date > $lastDate
                    || ($row->date === $lastDate && strcmp($row->name, $lastName) < 0)))
                    throw new RuntimeException('All-records order violated');
                $lastDate = $row->date;
                $lastName = $row->name;
            }
        };
        $allCheck($all);
        $allJson = police_json($all);
        jdv_atomic("$staging/police-all-records.json", $allJson, $allCheck, $writer);
        $allCsv = police_all_records_csv($allRows);
        if (@file_put_contents("$staging/police-all-records.csv", $allCsv) === false
            || hash_file('sha256', "$staging/police-all-records.csv") !== hash('sha256', $allCsv))
            throw new RuntimeException('All-records CSV staging failed');
        $allCsvExpected = [[
            'Name', 'Age', 'Date of incident', 'City', 'State', 'Race',
            'Gender as recorded', 'Officers involved', 'Story link',
        ]];
        foreach ($allRows as $row) {
            $allCsvExpected[] = array_map(police_csv_cell(...), [
                $row['name_label'], $row['age'], $row['date'], $row['city'], $row['state'],
                $row['race_label'], $row['gender'], $row['officers'], $row['article_url'],
            ]);
        }
        if (police_csv_parse((string) file_get_contents("$staging/police-all-records.csv")) !== $allCsvExpected)
            throw new RuntimeException('All-records CSV round-trip mismatch');
        $publish = (object)['schema'=>'jdv-publish/1', 'pull_id'=>$pullId,
            'withhold_sha256'=>police_withholds_hash($entries), 'published_at'=>$now];
        jdv_atomic("$staging/publish.json", police_json($publish), static function ($o): void {
            if (($o->schema ?? null) !== 'jdv-publish/1' || !preg_match('/^pull-[a-f0-9]{16}$/D', (string)($o->pull_id ?? ''))
                || !preg_match('/^[a-f0-9]{64}$/D', (string)($o->withhold_sha256 ?? ''))) throw new RuntimeException('Invalid publish record');
        }, $writer);
        foreach ($entries2 as $entry)
            if (!is_file("$staging/{$entry->file}") || hash_file('sha256', "$staging/{$entry->file}") !== $entry->sha256)
                throw new RuntimeException('Staged week hash mismatch');
        if (hash_file('sha256', "$staging/police-latest-week.json") !== $entries2[0]->sha256
            || hash_file('sha256', "$staging/police-rooms.json") !== hash('sha256', $roomsJson)
            || hash_file('sha256', "$staging/police-all-records.json") !== hash('sha256', $allJson))
            throw new RuntimeException('Staged index hash mismatch');
        $photoDir = "$live/img/police";
        if (!is_dir($photoDir) && !@mkdir($photoDir, 0755, true) && !is_dir($photoDir))
            throw new RuntimeException('Live photo directory unavailable');
        foreach ($out as $week)
            foreach ($week->records as $record) {
                $name = police_photo_name($record);
                if ($name === null) continue;
                if (!is_file("$pending/img/$name")) throw new RuntimeException('Pending photo missing');
                if (is_file("$photoDir/$name") && sha1_file("$photoDir/$name") === sha1_file("$pending/img/$name")) continue;
                $tmp = "$photoDir/.tmp-" . bin2hex(random_bytes(6));
                if (!@copy("$pending/img/$name", $tmp) || !@rename($tmp, "$photoDir/$name")
                    || sha1_file("$photoDir/$name") !== sha1_file("$pending/img/$name"))
                    throw new RuntimeException('Photo write failed');
            }
        $keepNames = ['police-rooms.json'=>true, 'police-latest-week.json'=>true,
            'police-all-records.json'=>true, 'police-all-records.csv'=>true];
        foreach ($entries2 as $entry) $keepNames[$entry->file] = true;
        foreach (array_keys($keepNames) as $name) {
            if (is_link("$live/$name")) continue;
            $tmp = "$live/.link-" . bin2hex(random_bytes(6));
            if (!symlink("police-gens/current/$name", $tmp) || !rename($tmp, "$live/$name"))
                throw new RuntimeException('Unable to link store file');
            if (!isset($prevEntries[substr($name, 12, -5)])) $createdLinks[] = "$live/$name";
        }
        if (!rename($staging, "$gens/$gen")) throw new RuntimeException('Unable to place generation');
        $placed = true;
        $tmp = "$gens/.current-" . bin2hex(random_bytes(6));
        if (!symlink($gen, $tmp) || !rename($tmp, "$gens/current"))
            throw new RuntimeException('Unable to switch store pointer');
    } catch (Throwable $e) {
        if (!$placed) jdv_police_remove_tree($staging);
        foreach ($createdLinks as $path) if (is_link($path) && !is_file($path)) @unlink($path);
        throw $e;
    }
    $keepGens = array_values(array_unique([$gen, $prevGen]));
    police_store_clean($live, $keepGens, $keepNames, array_keys($withheldPhotos));
    try { $update(); } catch (Throwable $e) { throw new RuntimeException('pull published; database stamp failed; press Retry'); }
    return $okMessage;
}

function police_approve_pull(string $pullId, string $live, string $pending, bool $dry,
    callable $update, ?callable $writer = null): string
{
    police_pull_guard($pullId);
    if (!is_dir($live)) throw new RuntimeException('Live directory missing');
    $lock = fopen(sys_get_temp_dir() . '/jdv-approve-' . hash('sha256', realpath($live)), 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Approval locked');
    try {
        $pull = police_pull_read($pending, $pullId);
        $list = $dry ? (police_withholds_read($pending)
            ?? (object)['schema'=>'jdv-withhold/1', 'exhibit'=>'police-murders', 'entries'=>[]]) : police_withholds_seed($pending, $live);
        $entries = police_withholds_entries($list);
        $candidateKeys = [];
        foreach ($pull['weeks'] as $week)
            foreach ($week->records as $record) $candidateKeys[police_record_key($record)] = true;
        $stale = [];
        foreach ($entries as $entry)
            if (!isset($candidateKeys[$entry->key])) $stale[] = $entry;
        if ($stale && !$dry) {
            $labels = array_column($stale, 'label');
            throw new RuntimeException('Approval blocked: ' . count($stale) . ' withhold key(s) match no record in this pull'
                . ' (first: ' . ($labels[0] ?? $stale[0]->key) . '); resolve them first');
        }
        $hash = police_withholds_hash($entries);
        $current = police_current_gen($live);
        if (!$dry && $current !== null && $current->publish->pull_id === $pullId
            && $current->publish->withhold_sha256 === $hash) {
            $keepNames = ['police-rooms.json'=>true, 'police-latest-week.json'=>true];
            $index = police_index($live);
            $entryMap = [];
            foreach ($index->records ?? [] as $entry) {
                $keepNames[$entry->file] = true;
                $entryMap[$entry->week_start] = $entry->pull_sha256;
            }
            $pullMap = [];
            foreach ($pull['index']->records as $entry) $pullMap[$entry->week_start] = $entry->pull_sha256;
            if ($entryMap === $pullMap) {
                $withheld = [];
                $recordHolds = [];
                $photoHolds = [];
                foreach ($entries as $entry)
                    if ($entry->kind === 'record') $recordHolds[$entry->key] = true;
                    else $photoHolds[$entry->key] = true;
                foreach ($pull['weeks'] as $week)
                    foreach ($week->records as $record) {
                        $key = police_record_key($record);
                        if (isset($recordHolds[$key]) || isset($photoHolds[$key])) {
                            $name = police_photo_name($record);
                            if ($name !== null) $withheld[$name] = true;
                        }
                    }
                $keepGens = [$current->gen];
                $published = [];
                foreach (glob("$live/police-gens/gen-*", GLOB_ONLYDIR) ?: [] as $dir) {
                    $publishFile = "$dir/publish.json";
                    if (!is_file($publishFile)) continue;
                    try {
                        $o = jdv_json((string)@file_get_contents($publishFile));
                    } catch (Throwable) {
                        continue;
                    }
                    if (basename($dir) !== $current->gen) $published[basename($dir)] = (string)($o->published_at ?? '');
                }
                arsort($published);
                $keepGens[] = (string)array_key_first($published);
                police_store_clean($live, array_values(array_unique($keepGens)), $keepNames, array_keys($withheld));
                try { $update(); } catch (Throwable $e) { throw new RuntimeException('pull published; database stamp failed; press Retry'); }
                return 'Already approved; database updated';
            }
        }
        return police_publish($live, $pending, $pullId, $pull['weeks'], $entries, $dry,
            'Pull approved; database updated', $update, $writer);
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function police_withhold_apply(string $live, string $pending, array $add, array $remove, bool $dry,
    callable $update, ?callable $writer = null, ?string $removeKind = null): string
{
    if (!is_dir($live)) throw new RuntimeException('Live directory missing');
    if ($removeKind !== null && !in_array($removeKind, ['record', 'photo'], true))
        throw new RuntimeException('Invalid withhold kind');
    $lock = fopen(sys_get_temp_dir() . '/jdv-approve-' . hash('sha256', realpath($live)), 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Approval locked');
    try {
        $list = police_withholds_seed($pending, $live);
        $entries = police_withholds_entries($list);
        $removeKeys = [];
        foreach ($remove as $key)
            if (!is_string($key) || !preg_match('/^[a-f0-9]{64}$/D', $key))
                throw new RuntimeException('Invalid withhold key');
            else $removeKeys[$key] = true;
        $newEntries = [];
        $seen = [];
        foreach ($entries as $entry)
            if (!isset($removeKeys[$entry->key]) || ($removeKind !== null && $entry->kind !== $removeKind)) {
                $newEntries[] = $entry;
                $seen[$entry->kind . ':' . $entry->key] = true;
            }
        foreach ($add as $entry) {
            if (!is_object($entry) || !in_array($entry->kind ?? null, ['record', 'photo'], true)
                || !is_string($entry->key ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $entry->key))
                throw new RuntimeException('Invalid withhold entry');
            if (isset($seen[$entry->kind . ':' . $entry->key])) continue;
            $seen[$entry->kind . ':' . $entry->key] = true;
            $newEntries[] = (object)['kind'=>$entry->kind, 'key'=>$entry->key,
                'label'=>mb_substr((string)($entry->label ?? 'key ' . substr($entry->key, 0, 12)), 0, 200),
                'added_at'=>jdv_now()];
        }
        $message = $remove ? 'Withhold resolved' : 'Withholds applied';
        $pullId = police_current_pull($live);
        if ($pullId === null) {
            if ($dry) return 'Would update the withhold list (' . count($newEntries) . ' entries)';
            try {
                police_withholds_write($pending, $newEntries);
            } catch (Throwable $e) {
                throw new RuntimeException(($remove ? 'Resolve' : 'Withhold') . ' not recorded; press Retry', 0, $e);
            }
            return 'Withhold list updated; it applies at the next approval';
        }
        $pull = police_pull_read($pending, $pullId);
        if ($dry) return sprintf('Would update the withhold list (%d entries) and republish pull %s from the current generation',
            count($newEntries), $pullId);
        // The list is the authority for this and every later approval.
        // Persist it before switching the public generation, even if publishing fails.
        $action = $remove ? 'Resolve' : 'Withhold';
        try {
            police_withholds_write($pending, $newEntries);
        } catch (Throwable $e) {
            throw new RuntimeException($action . ' not recorded; press Retry', 0, $e);
        }
        try {
            return police_publish($live, $pending, $pullId, $pull['weeks'], $newEntries, $dry,
                $message . '; database updated', $update, $writer);
        } catch (Throwable $e) {
            if ($e->getMessage() === 'pull published; database stamp failed; press Retry')
                throw new RuntimeException($action . ' recorded; public files updated; database stamp failed; press Retry', 0, $e);
            throw new RuntimeException($action . ' recorded; publication incomplete; press Retry', 0, $e);
        }
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $opts = getopt('', ['pull:', 'live-dir:', 'pending:', 'dry-run']);
    try {
        if (empty($opts['pull']) || empty($opts['live-dir'])) throw new RuntimeException('Specify --pull and --live-dir');
        $update = static function (): void {
            require_once dirname(__DIR__) . '/lib/db.php';
            $stmt = jdv_get_pdo()->prepare('UPDATE exhibits SET updated_at = UTC_TIMESTAMP() WHERE slug = ?');
            $stmt->execute(['police-murders']);
        };
        echo police_approve_pull($opts['pull'], $opts['live-dir'],
            $opts['pending'] ?? dirname(__DIR__) . '/var/pending/police', isset($opts['dry-run']), $update) . PHP_EOL;
    } catch (Throwable $e) {
        fwrite(STDERR, jdv_safe_error($e->getMessage()) . PHP_EOL);
        exit(1);
    }
}
