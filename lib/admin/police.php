<?php
declare(strict_types=1);

require_once __DIR__ . '/store.php';
require_once __DIR__ . '/view.php';
require_once __DIR__ . '/../../scripts/approve_police_week.php';

function jdv_admin_police_pending(array $config): array
{
    $index = @police_index($config['data_dir']);
    $approved = [];
    foreach ($index->records ?? [] as $entry) $approved[$entry->week_start] = $entry->pull_sha256;
    $list = police_withholds_read($config['pending_dir'])
        ?? (object)['schema'=>'jdv-withhold/1', 'exhibit'=>'police-murders', 'entries'=>[]];
    $holds = [];
    try {
        foreach (police_withholds_entries($list) as $entry) $holds[$entry->key][] = $entry->kind;
    } catch (Throwable) {
        $holds = [];
    }
    $approvedRecords = jdv_police_approved_records($config['data_dir']);
    $rows = [];
    foreach (glob($config['pending_dir'] . '/pulls/pull-*', GLOB_ONLYDIR) ?: [] as $dir) {
        $pullId = basename($dir);
        $row = ['pull'=>$pullId, 'records'=>null, 'weeks'=>null, 'coverage'=>null, 'state'=>'new',
            'added'=>null, 'removed'=>null, 'changed'=>null, 'approved_records'=>null, 'short_pull'=>null,
            'photos'=>null, 'duplicates'=>0, 'hold_records'=>0, 'hold_photos'=>0, 'error'=>null];
        try {
            $pull = police_pull_read($config['pending_dir'], $pullId);
            $map = [];
            foreach ($pull['index']->records as $entry) $map[$entry->week_start] = $entry->pull_sha256;
            $row['records'] = $pull['records'];
            $row['weeks'] = $pull['weeks_count'];
            $row['coverage'] = $pull['coverage_start'] . ' to ' . $pull['coverage_end'];
            $row['added'] = $pull['diff']->added;
            $row['removed'] = $pull['diff']->removed;
            $row['changed'] = $pull['diff']->changed;
            $row['approved_records'] = $pull['diff']->approved_records;
            $row['short_pull'] = $pull['diff']->short_pull;
            $row['duplicates'] = $pull['duplicates'];
            $row = array_replace($row, jdv_admin_police_pull_facts($pull, $approvedRecords, $holds));
            if ($map === $approved && $map) $row['state'] = 'approved';
        } catch (Throwable $e) {
            $row['error'] = jdv_safe_error($e->getMessage());
        }
        $rows[] = $row;
    }
    usort($rows, static fn($a, $b) => strcmp($b['pull'], $a['pull']));
    return $rows;
}

/** New photos and withholds that apply to one read pull. $holds is key => list of kinds. */
function jdv_admin_police_pull_facts(array $pull, array $approvedRecords, array $holds): array
{
    $facts = ['photos'=>0, 'hold_records'=>0, 'hold_photos'=>0];
    foreach ($pull['weeks'] as $week)
        foreach ($week->records as $record) {
            if (police_photo_name($record) !== null
                && jdv_police_change_kind((array)$record, $approvedRecords) !== null) $facts['photos']++;
            foreach ($holds[police_record_key($record)] ?? [] as $kind)
                $facts[$kind === 'record' ? 'hold_records' : 'hold_photos']++;
        }
    return $facts;
}

function jdv_admin_police_log(PDO $db, string $action, string $target, string $result, ?string $detail): void
{
    if (!in_array($action, ['approve', 'withhold', 'resolve'], true))
        throw new InvalidArgumentException('Invalid police action.');
    $table = jdv_admin_table('admin_actions');
    $stmt = $db->prepare("INSERT INTO $table (`at`, actor, action, slug, target, result, detail) VALUES (UTC_TIMESTAMP(), 'owner', ?, 'police-murders', ?, ?, ?)");
    $stmt->execute([$action, $target, $result, $detail === null ? null : jdv_safe_error($detail)]);
}

function jdv_admin_gate_result(array $out): array
{
    $retry = in_array($out['message'], ['Approval locked; press Retry',
        'pull published; database stamp failed; press Retry'], true);
    if ($out['message'] === 'Already approved; database updated') $out['result'] = 'noop';
    elseif (in_array($out['message'], ['Pull approved; database updated',
        'Withholds applied; database updated', 'Withhold resolved; database updated',
        'Withhold list updated; it applies at the next approval'], true)) $out['result'] = 'ok';
    else {
        $out['result'] = 'fail';
        if (!$retry && $out['message'] === 'Approval locked')
            $out['message'] = 'Approval locked; press Retry';
    }
    $out['retry'] = $retry;
    return $out;
}

function jdv_admin_approve(string $pullId, ?array $config = null, ?callable $update = null, ?callable $log = null): array
{
    $config ??= jdv_admin_config();
    $update ??= static function (): void {
        $stmt = jdv_get_pdo()->prepare("UPDATE exhibits SET updated_at = UTC_TIMESTAMP() WHERE slug = 'police-murders'");
        $stmt->execute();
    };
    $log ??= static fn($action, $target, $result, $detail) => jdv_admin_police_log(jdv_get_pdo(), $action, $target, $result, $detail);
    try {
        $message = police_approve_pull($pullId, $config['data_dir'], $config['pending_dir'], false, $update);
        $out = jdv_admin_gate_result(['message'=>$message]);
    } catch (Throwable $e) {
        $out = jdv_admin_gate_result(['message'=>jdv_safe_error($e->getMessage())]);
    }
    $log('approve', $pullId, $out['result'], $out['result'] === 'fail' ? $out['message'] : null);
    return $out;
}

// A database outage must not hide the result of the file operation.
function jdv_admin_withhold_result(string $action, string $target, callable $operation, callable $log): array
{
    try {
        $out = jdv_admin_gate_result(['message'=>$operation()]);
    } catch (Throwable $e) {
        $out = jdv_admin_gate_result(['message'=>jdv_safe_error($e->getMessage())]);
    }
    if ($out['result'] === 'fail') {
        if (!in_array($out['message'], [
            'Withhold not recorded; press Retry', 'Resolve not recorded; press Retry',
            'Withhold recorded; publication incomplete; press Retry', 'Resolve recorded; publication incomplete; press Retry',
            'Withhold recorded; public files updated; database stamp failed; press Retry',
            'Resolve recorded; public files updated; database stamp failed; press Retry',
        ], true))
            $out['message'] = ($action === 'resolve' ? 'Resolve' : 'Withhold') . ' not recorded; press Retry';
        $out['retry'] = true;
    }
    try {
        $log($action, $target, $out['result'], $out['result'] === 'fail' ? $out['message'] : null);
    } catch (Throwable) {
        if ($out['result'] !== 'fail') $out['message'] .= '; audit log unavailable';
    }
    return $out;
}

function jdv_admin_withhold(string $kind, string $key, string $pullId, ?array $config = null,
    ?callable $update = null, ?callable $log = null): array
{
    $config ??= jdv_admin_config();
    $update ??= static function (): void {
        $stmt = jdv_get_pdo()->prepare("UPDATE exhibits SET updated_at = UTC_TIMESTAMP() WHERE slug = 'police-murders'");
        $stmt->execute();
    };
    $log ??= static fn($action, $target, $result, $detail) => jdv_admin_police_log(jdv_get_pdo(), $action, $target, $result, $detail);
    $label = null;
    try {
        $weeks = $pullId === '' ? jdv_admin_police_approved_weeks($config['data_dir'])
            : police_pull_read($config['pending_dir'], $pullId)['weeks'];
        foreach ($weeks as $week)
            foreach ($week->records as $record)
                if (police_record_key($record) === $key) { $label = police_record_label($record); break 2; }
    } catch (Throwable) {
    }
    $entry = (object)['kind'=>$kind, 'key'=>$key, 'label'=>$label ?? ('key ' . substr($key, 0, 12))];
    return jdv_admin_withhold_result('withhold', $kind . ' ' . substr($key, 0, 12),
        static fn() => police_withhold_apply($config['data_dir'], $config['pending_dir'], [$entry], [], false, $update),
        static fn($action, $target, $result, $detail) => $log($action, $target, $result,
            $entry->label . ($detail === null ? '' : ' · ' . $detail)));
}

// Read the same indexed, approved weeks that serve the exhibit.
function jdv_admin_police_approved_weeks(string $dataDir): Generator
{
    [, , $entries, $excluded] = jdv_police_index($dataDir);
    if ($excluded) throw new RuntimeException('Approved index is incomplete');
    foreach ($entries as $entry) yield jdv_police_week_read($dataDir, $entry);
}

function jdv_admin_police_matches(string $dataDir, string $term, string $state, string $from,
    string $to, string $sort, string $direction, ?string $pendingDir = null): array
{
    $matches = [];
    $term = mb_strtolower($term);
    $weeks = iterator_to_array(jdv_admin_police_approved_weeks($dataDir), false);
    // Published weeks omit withheld records. Recover their original fields from the
    // approved pull so the owner can resolve them in the same search and batch.
    if ($pendingDir !== null) {
        $holds = jdv_admin_police_holds($pendingDir);
        $pull = police_current_pull($dataDir);
        if ($holds && $pull !== null) {
            $seen = [];
            foreach ($weeks as $week)
                foreach ($week->records as $record) $seen[police_record_key($record)] = true;
            foreach (police_pull_read($pendingDir, $pull)['weeks'] as $week) {
                $records = [];
                foreach ($week->records as $record) {
                    $key = police_record_key($record);
                    if (isset($holds[$key]) && !isset($seen[$key])) {
                        $records[] = $record;
                        $seen[$key] = true;
                    }
                }
                if ($records) $weeks[] = (object)['records'=>$records];
            }
        }
    }
    foreach ($weeks as $week) {
        foreach ($week->records as $record) {
            if ($term !== '' && !str_contains(mb_strtolower((string)$record->name), $term)) continue;
            if ($state !== '' && mb_strtolower((string)$record->state) !== mb_strtolower($state)) continue;
            if ($from !== '' && $record->date < $from) continue;
            if ($to !== '' && $record->date > $to) continue;
            $matches[] = ['record'=>$record, 'key'=>police_record_key($record)];
        }
    }
    usort($matches, static function ($a, $b) use ($sort, $direction): int {
        $cmp = $sort === 'date' ? strcmp($a['record']->date, $b['record']->date)
            : strcmp(mb_strtolower($a['record']->name), mb_strtolower($b['record']->name));
        if ($direction === 'desc') $cmp = -$cmp;
        return $cmp ?: strcmp($a['key'], $b['key']);
    });
    return $matches;
}

// Only local, known admin views can be returned to after a write.
function jdv_admin_police_return(array $query): string
{
    $view = $query['v'] ?? 'pending';
    if ($view === 'photos') {
        $pull = $query['pull'] ?? '';
        if (!is_string($pull) || !preg_match('/^pull-[a-f0-9]{16}$/D', $pull)) return 'v=pending';
        $page = $query['page'] ?? '1';
        return http_build_query(['v'=>'photos', 'pull'=>$pull,
            'page'=>is_string($page) && preg_match('/^[1-9][0-9]{0,8}$/D', $page) ? $page : '1']);
    }
    $out = ['v'=>'pending'];
    foreach (['search', 'term', 'state', 'from', 'to', 'sort', 'direction', 'batch'] as $key)
        if (isset($query[$key]) && is_string($query[$key])) $out[$key] = $query[$key];
    return http_build_query($out);
}

function jdv_admin_police_return_field(string $return): string
{
    return '<input type="hidden" name="return" value="' . jdv_admin_escape($return) . '">';
}

function jdv_admin_police_holds(string $pending): array
{
    $holds = [];
    $list = police_withholds_read($pending);
    foreach ($list === null ? [] : police_withholds_entries($list) as $entry)
        $holds[$entry->key][$entry->kind] = true;
    return $holds;
}

function jdv_admin_police_act(string $key, string $kind, bool $held, string $return, string $csrf, string $pull = ''): string
{
    $body = '<form method="post" action="/owner-admin/" data-police-act>'
        . '<input type="hidden" name="action" value="' . ($held ? 'resolve' : 'withhold') . '">'
        . '<input type="hidden" name="csrf" value="' . $csrf . '">'
        . '<input type="hidden" name="kind" value="' . $kind . '">'
        . '<input type="hidden" name="key" value="' . jdv_admin_escape($key) . '">'
        . jdv_admin_police_return_field($return);
    if ($pull !== '') $body .= '<input type="hidden" name="pull" value="' . jdv_admin_escape($pull) . '">';
    else $body .= '<input type="hidden" name="pending" value="1">';
    if ($held) $body .= '<span>Withheld</span> ';
    return $body . '<button type="submit">' . ($held ? 'Resolve' : 'Withhold ' . $kind) . '</button></form>';
}

function jdv_admin_police_progress(): string
{
    return '<p>Browser cache can still show a withheld photo to the person who withheld it.</p>'
        . '<p id="police-progress" role="status" hidden>Updating public files. Please wait.</p>'
        . '<script>
        document.addEventListener("submit", function (event) {
          if (!event.target.matches("form[data-police-act]")) return;
          if (document.body.dataset.policeBusy) { event.preventDefault(); return; }
          document.body.dataset.policeBusy = "1";
          document.getElementById("police-progress").hidden = false;
          event.target.querySelectorAll("button").forEach(function (button) { button.disabled = true; });
        });
        window.addEventListener("pageshow", function () {
          delete document.body.dataset.policeBusy;
          var progress = document.getElementById("police-progress");
          if (progress) progress.hidden = true;
          document.querySelectorAll("form[data-police-act] button").forEach(function (button) { button.disabled = false; });
        });
        </script>';
}

function jdv_admin_police_reach(string $dataDir, array $query, ?string $pendingDir = null): string
{
    $read = static fn(string $key, string $default = ''): string =>
        isset($query[$key]) && is_string($query[$key]) ? trim($query[$key]) : $default;
    $term = $read('term');
    $state = $read('state');
    $from = $read('from');
    $to = $read('to');
    $sort = $read('sort', 'name');
    $direction = $read('direction', 'asc');
    $body = '<section class="pending-card" id="withhold"><h2>Find a record to withhold</h2>'
        . '<form method="get" action="/owner-admin/"><input type="hidden" name="v" value="pending">'
        . '<label>Name <input name="term" value="' . jdv_admin_escape($term) . '"></label> '
        . '<label>State <input name="state" value="' . jdv_admin_escape($state) . '"></label> '
        . '<label>From <input type="date" name="from" value="' . jdv_admin_escape($from) . '"></label> '
        . '<label>To <input type="date" name="to" value="' . jdv_admin_escape($to) . '"></label> '
        . '<label>Sort <select name="sort">';
    foreach (['name'=>'Name', 'date'=>'Date'] as $value => $label)
        $body .= '<option value="' . $value . '"' . ($sort === $value ? ' selected' : '') . '>' . $label . '</option>';
    $body .= '</select></label> <label>Direction <select name="direction">';
    foreach (['asc'=>'Ascending', 'desc'=>'Descending'] as $value => $label)
        $body .= '<option value="' . $value . '"' . ($direction === $value ? ' selected' : '') . '>' . $label . '</option>';
    $body .= '</select></label> <button type="submit" name="search" value="1">Show records</button></form>';
    if ($read('search') !== '1') return $body . '</section>';
    $page = $read('batch', '1');
    if (!in_array($sort, ['name', 'date'], true) || !in_array($direction, ['asc', 'desc'], true)
        || ($from !== '' && !jdv_date($from)) || ($to !== '' && !jdv_date($to))
        || ($from !== '' && $to !== '' && $from > $to) || !preg_match('/^[1-9][0-9]{0,8}$/D', $page))
        return $body . '<p role="alert">Invalid search terms.</p></section>';
    try {
        $matches = jdv_admin_police_matches($dataDir, $term, $state, $from, $to, $sort, $direction, $pendingDir);
    } catch (Throwable $e) {
        return $body . '<p role="alert">Approved records unavailable: '
            . jdv_admin_escape(jdv_safe_error($e->getMessage())) . '</p></section>';
    }
    $total = count($matches);
    $pages = max(1, (int)ceil($total / 20));
    $number = min((int)$page, $pages);
    $body .= '<p>Matches: ' . $total . ' · batch ' . $number . ' of ' . $pages . '</p>';
    $csrf = jdv_admin_escape(jdv_admin_csrf());
    $holds = jdv_admin_police_holds($pendingDir ?? jdv_admin_config()['pending_dir']);
    $return = jdv_admin_police_return($query);
    foreach (array_slice($matches, ($number - 1) * 20, 20) as $item) {
        $body .= '<section class="pending-card"><h3>' . jdv_admin_escape(police_record_label($item['record'])) . '</h3>';
        $kinds = police_photo_name($item['record']) === null ? ['record'] : ['photo', 'record'];
        foreach ($kinds as $kind) {
            $body .= jdv_admin_police_act($item['key'], $kind, isset($holds[$item['key']][$kind]), $return, $csrf);
        }
        $body .= '</section>';
    }
    foreach (['Previous batch'=>$number - 1, 'Next batch'=>$number + 1] as $label => $target) {
        if ($target < 1 || $target > $pages) continue;
        $url = '/owner-admin/?' . http_build_query(['v'=>'pending', 'search'=>'1', 'term'=>$term,
            'state'=>$state, 'from'=>$from, 'to'=>$to, 'sort'=>$sort, 'direction'=>$direction, 'batch'=>$target]);
        $body .= '<p><a href="' . jdv_admin_escape($url) . '">' . $label . '</a></p>';
    }
    return $body . '</section>';
}

function jdv_admin_resolve(string $key, ?array $config = null, ?callable $update = null, ?callable $log = null,
    ?string $kind = null): array
{
    $config ??= jdv_admin_config();
    $update ??= static function (): void {
        $stmt = jdv_get_pdo()->prepare("UPDATE exhibits SET updated_at = UTC_TIMESTAMP() WHERE slug = 'police-murders'");
        $stmt->execute();
    };
    $log ??= static fn($action, $target, $result, $detail) => jdv_admin_police_log(jdv_get_pdo(), $action, $target, $result, $detail);
    $labels = [];
    try {
        $list = police_withholds_read($config['pending_dir']);
        foreach ($list === null ? [] : police_withholds_entries($list) as $entry)
            if ($entry->key === $key && ($kind === null || $entry->kind === $kind)) $labels[] = $entry->label;
    } catch (Throwable) {
    }
    $label = $labels ? implode(' / ', array_unique($labels)) : 'key ' . substr($key, 0, 12);
    return jdv_admin_withhold_result('resolve', substr($key, 0, 12),
        static fn() => police_withhold_apply($config['data_dir'], $config['pending_dir'], [], [$key], false, $update, null, $kind),
        static fn($action, $target, $result, $detail) => $log($action, $target, $result,
            $label . ($detail === null ? '' : ' · ' . $detail)));
}

function jdv_admin_photo_path(array $config, string $pull, string $name): ?string
{
    if (!preg_match('/^[a-f0-9]{40}\.(jpg|png|webp)$/D', $name)) return null;
    try {
        $pullData = police_pull_read($config['pending_dir'], $pull);
        $found = false;
        foreach ($pullData['weeks'] as $week)
            foreach ($week->records as $record)
                if (police_photo_name($record) === $name) $found = true;
        $dir = realpath($config['pending_dir'] . '/img');
        $path = realpath($config['pending_dir'] . '/img/' . $name);
        if (!$found || $dir === false || $path === false || dirname($path) !== $dir || basename($path) !== $name || !is_file($path)) return null;
        return $path;
    } catch (Throwable) {
        return null;
    }
}

function jdv_admin_police_retry_form(array $flash): string
{
    if ($flash['result'] !== 'fail' || empty($flash['retry']) || empty($flash['retry_fields'])) return '';
    $body = '<form method="post" action="/owner-admin/" data-police-act><input type="hidden" name="csrf" value="'
        . jdv_admin_escape(jdv_admin_csrf()) . '">';
    foreach ($flash['retry_fields'] as $name => $value)
        $body .= '<input type="hidden" name="' . jdv_admin_escape($name) . '" value="' . jdv_admin_escape($value) . '">';
    return $body . '<button type="submit">Retry</button></form>';
}

const JDV_ADMIN_POLICE_LIST_SIZE = 50;

/** A value from the source, or words when the source left it empty. */
function jdv_admin_police_word($value, string $missing = 'not stated'): string
{
    $value = trim((string)($value ?? ''));
    return $value === '' ? $missing : $value;
}

/** "1 extra row", "2 extra rows". */
function jdv_admin_police_count(int $n, string $one, string $many): string
{
    return $n . ' ' . ($n === 1 ? $one : $many);
}

/** One person, the same fields in the same order for everyone. Plain text. */
function jdv_admin_police_person(object $record): string
{
    return jdv_admin_police_word($record->name ?? '', 'Name not stated')
        . ' · age ' . jdv_admin_police_word($record->age ?? '')
        . ' · ' . jdv_admin_police_word($record->date ?? '', 'date not stated')
        . ' · ' . jdv_admin_police_word($record->city ?? '', 'city not stated')
        . ', ' . jdv_admin_police_word($record->state ?? '', 'state not stated');
}

/** Date newest first, then name. No other ordering is ever applied to people. */
function jdv_admin_police_order(object $a, object $b): int
{
    return strcmp((string)$b->date, (string)$a->date) ?: strcmp((string)$a->name, (string)$b->name);
}

/** A source link. Anything that is not http(s) is shown as text, never as a link. */
function jdv_admin_police_link($url, string $label): string
{
    $url = trim((string)($url ?? ''));
    if ($url === '') return $label . ': not stated';
    if (!preg_match('~^https?://~i', $url)) return $label . ': ' . jdv_admin_escape($url);
    return $label . ': <a href="' . jdv_admin_escape($url) . '" rel="noopener noreferrer">' . jdv_admin_escape($url) . '</a>';
}

/**
 * A capped list that can be paged to its last item. $items are plain text.
 * $param is the query key that holds this list's page.
 */
function jdv_admin_police_list(array $items, string $param, array $query): string
{
    $total = count($items);
    if ($total === 0) return '<p>None.</p>';
    $pages = (int)ceil($total / JDV_ADMIN_POLICE_LIST_SIZE);
    $raw = $query[$param] ?? '1';
    $page = is_string($raw) && preg_match('/^[1-9][0-9]{0,8}$/D', $raw) ? min((int)$raw, $pages) : 1;
    $from = ($page - 1) * JDV_ADMIN_POLICE_LIST_SIZE;
    $slice = array_slice($items, $from, JDV_ADMIN_POLICE_LIST_SIZE);
    $html = '<p class="admin-note">Showing ' . ($from + 1) . ' to ' . ($from + count($slice)) . ' of ' . $total . '.</p><ul>';
    foreach ($slice as $item) $html .= '<li>' . jdv_admin_escape($item) . '</li>';
    $html .= '</ul>';
    foreach (['Previous'=>$page - 1, 'Next'=>$page + 1] as $label => $target) {
        if ($target < 1 || $target > $pages) continue;
        $html .= '<p><a href="?v=pending&amp;' . $param . '=' . $target . '#list-' . $param . '">'
            . $label . ' ' . JDV_ADMIN_POLICE_LIST_SIZE . '</a></p>';
    }
    return $html;
}

/** Collapsed list under a summary line that stays visible. Opens when its page was asked for. */
function jdv_admin_police_section(string $summary, array $items, string $param, array $query): string
{
    return '<details class="admin-disclosure" id="list-' . $param . '"' . (isset($query[$param]) ? ' open' : '')
        . '><summary>' . jdv_admin_escape($summary) . '</summary>' . jdv_admin_police_list($items, $param, $query)
        . '</details>';
}

/** Every pull, newest run first, read from its manifest and index only. */
function jdv_admin_police_pull_list(array $config): array
{
    $index = police_index($config['data_dir']);
    $approved = [];
    foreach ($index->records ?? [] as $entry) $approved[$entry->week_start] = $entry->pull_sha256;
    $pulls = [];
    foreach (glob($config['pending_dir'] . '/pulls/pull-*', GLOB_ONLYDIR) ?: [] as $dir) {
        $pull = ['pull'=>basename($dir), 'run'=>null, 'records'=>null, 'weeks'=>null, 'approved'=>false,
            'error'=>null, 'mtime'=>(int)filemtime($dir)];
        try {
            $manifest = jdv_json((string)@file_get_contents("$dir/manifest.json"));
            if (is_string($manifest->pulled_at ?? null)) $pull['run'] = $manifest->pulled_at;
            $summary = police_pull_summary($config['pending_dir'], $pull['pull']);
            $pull['records'] = $summary['records'];
            $pull['weeks'] = $summary['weeks'];
            $pull['approved'] = $approved && $summary['map'] === $approved;
        } catch (Throwable $e) {
            $pull['error'] = jdv_safe_error($e->getMessage());
        }
        $pulls[] = $pull;
    }
    // Pull ids are source hashes, so they carry no order.
    usort($pulls, static fn($a, $b) => strcmp($b['run'] ?? '', $a['run'] ?? '')
        ?: ($b['mtime'] <=> $a['mtime']) ?: strcmp($b['pull'], $a['pull']));
    return $pulls;
}

/** The newest unapproved pull in a jdv_admin_police_pull_list(), or null. */
function jdv_admin_police_waiting(array $pulls): ?array
{
    foreach ($pulls as $pull)
        if (!$pull['approved']) return $pull;
    return null;
}

/** Holds as key => list of kinds. */
function jdv_admin_police_hold_kinds(array $entries): array
{
    $holds = [];
    foreach ($entries as $entry) $holds[$entry->key][] = $entry->kind;
    return $holds;
}

/** The pull compared with what is approved now. Computed at view time. */
function jdv_admin_police_diff(array $pull, array $approved): array
{
    $unique = [];
    $repeats = [];
    $failed = [];
    foreach ($pull['weeks'] as $week)
        foreach ($week->records as $record) {
            $key = police_record_key($record);
            if (isset($unique[$key])) $repeats[$key] = ($repeats[$key] ?? 1) + 1;
            $unique[$key] = $record;
            if (trim((string)($record->image_url ?? '')) !== '' && police_photo_name($record) === null)
                $failed[] = $record;
        }
    uasort($unique, 'jdv_admin_police_order');
    usort($failed, 'jdv_admin_police_order');
    $fields = ['name', 'age', 'race', 'gender', 'image_url', 'date', 'city', 'state', 'officers', 'article_url'];
    $names = ['age'=>'age', 'race'=>'race', 'gender'=>'gender', 'image_url'=>'photo source link', 'officers'=>'officers'];
    $added = [];
    $changed = [];
    foreach ($unique as $key => $record) {
        $kind = jdv_police_change_kind((array)$record, $approved);
        if ($kind === 'new') $added[$key] = $record;
        elseif ($kind === 'changed') {
            $old = array_combine($fields, explode("\x1f", $approved[$key]));
            $parts = [];
            foreach ($names as $field => $label)
                if ($old[$field] !== (string)($record->$field ?? ''))
                    $parts[] = $label . ' was ' . jdv_admin_police_word($old[$field])
                        . ', now ' . jdv_admin_police_word($record->$field ?? '');
            $changed[$key] = [$record, implode('; ', $parts)];
        }
    }
    $removed = [];
    foreach (array_diff_key($approved, $unique) as $key => $signature)
        $removed[$key] = (object)array_combine($fields, explode("\x1f", $signature));
    uasort($removed, 'jdv_admin_police_order');
    return ['unique'=>$unique, 'repeats'=>$repeats, 'failed'=>$failed, 'added'=>$added,
        'changed'=>$changed, 'removed'=>$removed,
        'short'=>count($approved) > 0 && count($unique) < count($approved) * 0.99];
}

function jdv_admin_police_block(string $id, string $heading, string $body): string
{
    return '<section class="pending-card police-review" id="' . $id . '"><h2>' . $heading . '</h2>' . $body . '</section>';
}

/** Gaps no code closes. Stated as limits wherever photos are approved or reviewed. */
function jdv_admin_police_gaps(): array
{
    return ['No check can tell whether a photo shows the right person.',
        'No check can tell whether an image is graphic.'];
}

/** The five blocks, in order, for the newest unapproved pull. */
function jdv_admin_police_review(array $config, array $listed, ?object $status, array $holdEntries,
    ?string $holdError, array $query): string
{
    $runFailed = ($status->stale_reason ?? null) === 'failed_pull';
    $pullId = $listed['pull'] ?? null;
    $pull = null;
    $error = null;
    if ($pullId !== null) {
        try {
            $pull = police_pull_read($config['pending_dir'], $pullId);
        } catch (Throwable $e) {
            $error = jdv_safe_error($e->getMessage());
        }
    }
    $holds = jdv_admin_police_hold_kinds($holdEntries);
    if ($pull !== null) {
        $approved = jdv_police_approved_records($config['data_dir']);
        $diff = jdv_admin_police_diff($pull, $approved);
        $facts = jdv_admin_police_pull_facts($pull, $approved, $holds);
        $manifest = $pull['manifest'];
    }

    // 1. Status in words.
    $partial = $pull !== null && ($pull['photos_failed'] > 0 || $diff['failed']
        || $pull['undated'] > 0 || $diff['short'] || $pull['diff']->short_pull);
    $word = $runFailed || $pull === null ? 'Failed' : ($partial ? 'Partial' : 'Complete');
    $body = '';
    if ($runFailed) {
        $body .= '<p>The latest run failed at ' . jdv_admin_escape(jdv_admin_police_word($status->last_attempt_at ?? '', 'a time that was not recorded'))
            . ': ' . jdv_admin_escape(jdv_admin_police_word($status->last_error ?? '', 'no reason was recorded')) . '.</p>';
        $body .= $pullId === null ? '<p>A failed run leaves no pull.</p>'
            : '<p>Everything below describes an earlier run, not the failed one.</p>';
    }
    if ($error !== null)
        $body .= '<p role="alert">Invalid: ' . jdv_admin_escape($error) . '</p><p>This pull cannot be read, so it cannot be approved.</p>';
    if ($pull !== null)
        $body .= '<p>' . ($partial ? 'The pull has at least one photo failure, undated row, or short count. See the limits below.'
            : 'The pull has no photo failure, no undated row, and is not short.') . '</p>';
    $html = jdv_admin_police_block('pull-status', 'Status: ' . jdv_admin_status_word($word), $body);

    // 2. Summary list.
    if ($pull === null) {
        $body = '<p>No readable pull, so there is nothing to summarise.</p>';
        $heading = 'Summary: no readable pull';
    } else {
        $heading = 'Summary: ' . $pull['records'] . ' records in ' . $pull['weeks_count'] . ' weeks';
        $body = jdv_admin_summary([
            ['Pull', $pullId],
            ['Source', jdv_admin_police_word($manifest->source->name ?? '') . ' (' . jdv_admin_police_word($manifest->source->route ?? '', 'route not stated') . ' file)'],
            ['Run time', jdv_admin_police_word($manifest->pulled_at ?? '')],
            ['Run duration', 'not recorded'],
            ['Records', $pull['records']],
            ['Weeks', $pull['weeks_count']],
            ['Date range', $pull['coverage_start'] . ' to ' . $pull['coverage_end']],
            ['Photos fetched this run (distinct links)', $pull['photos_fetched']],
            ['Photos reused from cache (distinct links)', max(0, $pull['photos'] - $pull['photos_fetched'])],
            ['Photos failed (distinct links, counted at build)', $pull['photos_failed']],
            ['New photo count', $facts['photos']],
        ]) . '<p><a href="?v=photos&amp;pull=' . rawurlencode($pullId) . '">Photo review: new and changed records ('
            . $facts['photos'] . ')</a></p>';
    }
    $html .= jdv_admin_police_block('pull-summary', $heading, $body);

    // 3. Limits and failures.
    $body = '';
    if ($holdError !== null) $body .= '<p role="alert">Withhold list unreadable: ' . jdv_admin_escape($holdError) . '</p>';
    if (($status->stale_reason ?? null) === 'source_behind')
        $body .= '<p>The source is behind: its newest incident date is ' . jdv_admin_escape(jdv_admin_police_word($status->source_newest ?? '')) . '.</p>';
    if ($pull !== null) {
        try {
            $current = police_current_pull($config['data_dir']);
            if ($current !== null && $current !== $pullId) {
                $currentRun = jdv_json((string)@file_get_contents($config['pending_dir'] . "/pulls/$current/manifest.json"))->pulled_at ?? '';
                if (strcmp((string)($manifest->pulled_at ?? ''), (string)$currentRun) < 0)
                    $body .= '<p>This pull ran before the pull that is approved now. Approving it goes back to older data.</p>';
            }
        } catch (Throwable) {
            $body .= '<p>The run time of the approved pull is not available, so which pull is newer is not known.</p>';
        }
        $body .= jdv_admin_police_section('Failed photo fetches: ' . count($diff['failed'])
            . ' records with a photo link and no cached photo; ' . $pull['photos_failed'] . ' distinct links failed at build',
            array_map('jdv_admin_police_person', $diff['failed']), 'fp', $query);
        $repeated = [];
        foreach ($diff['repeats'] as $key => $times)
            $repeated[] = jdv_admin_police_person($diff['unique'][$key]) . ' · ' . jdv_admin_police_count($times, 'row', 'rows');
        $body .= jdv_admin_police_section('Duplicate rows: '
            . jdv_admin_police_count($pull['duplicates'], 'extra row', 'extra rows')
            . ' with the same name, date, place and story link as another; each is published unless withheld', $repeated, 'dp', $query);
        $stored = $manifest->undated_rows ?? null;
        if ($pull['undated'] === 0) {
            $body .= '<p>Undated rows: 0.</p>';
        } elseif (is_array($stored)) {
            usort($stored, static fn($a, $b) => strcmp((string)$a->name, (string)$b->name));
            $body .= jdv_admin_police_section('Undated rows: ' . $pull['undated'] . ' counted, ' . count($stored)
                . ' listed; none is published',
                array_map(static fn($row) => jdv_admin_police_person($row), $stored), 'up', $query);
        } else {
            $body .= '<p>Undated rows: ' . $pull['undated'] . '. None is published. This pull was made before undated rows '
                . 'were stored, so only the count exists and they cannot be listed here. A new pull stores them.</p>';
        }
        $body .= '<p>Short pull: ' . ($diff['short'] ? 'yes, records dropped over 1% against the approved store' : 'no, against the approved store')
            . ' (' . count($diff['unique']) . ' distinct records here, ' . count($approved) . ' approved now). At build time: '
            . ($pull['diff']->short_pull ? 'flagged short' : 'not flagged') . '.</p>';
        $withheld = [];
        $orphans = [];
        foreach ($holdEntries as $entry) {
            $line = $entry->kind . ' · ' . $entry->label;
            if (isset($diff['unique'][$entry->key])) $withheld[] = $line;
            else $orphans[] = $line;
        }
        $body .= jdv_admin_police_section('Withholds in this pull: '
            . jdv_admin_police_count($facts['hold_records'], 'record row', 'record rows') . ', '
            . jdv_admin_police_count($facts['hold_photos'], 'photo row', 'photo rows'), $withheld, 'wp', $query);
        if ($orphans)
            $body .= jdv_admin_police_section('Approval will be blocked: withholds that match no record in this pull: '
                . count($orphans), $orphans, 'op', $query);
    }
    $absent = array_merge(jdv_admin_police_gaps(), [
        'No check confirms that any record is true. That rests with the source organisations.',
        'Run duration is not recorded.',
    ]);
    $body .= '<p>Checks that do not exist:</p><ul>';
    foreach ($absent as $line) $body .= '<li>' . jdv_admin_escape($line) . '</li>';
    $body .= '</ul>';
    $html .= jdv_admin_police_block('pull-limits', 'Limits and failures', $body);

    // 4. Diff against the approved store.
    if ($pull === null) {
        $heading = 'Changes: no readable pull to compare';
        $body = '<p>Nothing to compare with the approved store.</p>';
    } else {
        $heading = 'Changes: ' . count($diff['added']) . ' added, ' . count($diff['changed']) . ' changed, '
            . count($diff['removed']) . ' removed';
        $label = static function (string $key, object $record) use ($holds): string {
            return jdv_admin_police_person($record) . (isset($holds[$key]) ? ' · withheld ' . implode(' and ', $holds[$key]) : '');
        };
        $added = [];
        foreach ($diff['added'] as $key => $record) $added[] = $label($key, $record);
        $changed = [];
        foreach ($diff['changed'] as $key => [$record, $what]) $changed[] = $label($key, $record) . ' · ' . $what;
        $removed = [];
        foreach ($diff['removed'] as $key => $record) $removed[] = $label($key, $record);
        $body = '<p class="admin-note">Compared now with the ' . count($approved) . ' distinct approved records. Newest date first, then name. '
            . 'A withheld record or photo is absent from the approved store, so it can show as added or changed.</p>'
            . jdv_admin_police_section('Added: ' . jdv_admin_police_count(count($added), 'person', 'people') . ' not in the approved store', $added, 'ap', $query)
            . jdv_admin_police_section('Changed: ' . jdv_admin_police_count(count($changed), 'record', 'records') . ' with different details', $changed, 'cp', $query)
            . jdv_admin_police_section('Removed: ' . jdv_admin_police_count(count($removed), 'approved record', 'approved records') . ' not in this pull', $removed, 'rp', $query);
    }
    $html .= jdv_admin_police_block('pull-diff', $heading, $body);

    // 5. Consequence and the one approval act.
    if ($pull === null) {
        $body = '<p>There is nothing to approve.</p>';
    } else {
        $body = '<p>Approving publishes this whole pull, records and photos, in place of what is public now. '
            . 'Withheld records and photos stay out. A wrong photo can publish unseen; withhold it afterwards.</p>'
            . '<p>Approval says the pull ran, the machine checks passed, the changes look plausible, and the limits above were shown. '
            . 'It does not say that any record is true.</p>'
            . '<form method="post" action="/owner-admin/"><input type="hidden" name="action" value="approve">'
            . '<input type="hidden" name="csrf" value="' . jdv_admin_escape(jdv_admin_csrf()) . '">'
            . '<input type="hidden" name="pull" value="' . jdv_admin_escape($pullId) . '">'
            . jdv_admin_button('Approve and publish this pull', 'primary') . '</form>';
    }
    return $html . jdv_admin_police_block('pull-approve', 'Approval', $body);
}

/** Page styles. Status marks reuse the admin palette; prose keeps a readable measure. */
function jdv_admin_police_style(): string
{
    return '<style>.police-review p,.police-review li{max-inline-size:66ch}'
        . '.admin-status-complete{--jdv-admin-mark:var(--jdv-admin-fresh)}.admin-status-complete .admin-status-mark{border-radius:50%}'
        . '.admin-status-partial{--jdv-admin-mark:var(--jdv-admin-stale)}.admin-status-partial .admin-status-mark{clip-path:polygon(50% 0,100% 100%,0 100%)}'
        . '@media (forced-colors:active){.admin-status-complete,.admin-status-partial{--jdv-admin-mark:CanvasText}}'
        . '.police-photo{display:block;inline-size:10rem;block-size:10rem;object-fit:contain;margin-block-end:.75rem}</style>';
}

function jdv_admin_pending_page(array $config): void
{
    $body = jdv_admin_police_style() . '<h1>Pending Police pulls</h1><p><a href="/owner-admin/">Admin home</a></p>'
        . '<p>Pending covers Police pulls only. The other datasets are checked from their exhibit cards, which also '
        . 'refresh the ones that run on this host: <a href="/owner-admin/?v=cards">Exhibit cards</a>.</p>';
    $flash = $_SESSION['police_result'] ?? null;
    unset($_SESSION['police_result']);
    if ($flash !== null) {
        $body .= '<p role="' . ($flash['result'] === 'fail' ? 'alert' : 'status') . '">'
            . jdv_admin_escape($flash['message']) . '</p>';
        $body .= jdv_admin_police_retry_form($flash);
        if ($flash['result'] === 'fail' && $flash['retry'] && empty($flash['retry_fields'])) {
            $body .= '<form method="post" action="/owner-admin/"><input type="hidden" name="action" value="approve">'
                . '<input type="hidden" name="csrf" value="' . jdv_admin_escape(jdv_admin_csrf()) . '">'
                . '<input type="hidden" name="pull" value="' . jdv_admin_escape($flash['pull']) . '">'
                . '<button type="submit">Retry</button></form>';
        }
    }
    $body .= jdv_admin_police_progress();

    $holdEntries = [];
    $holdError = null;
    try {
        $list = police_withholds_read($config['pending_dir']);
        if ($list !== null) $holdEntries = police_withholds_entries($list);
    } catch (Throwable $e) {
        $list = null;
        $holdError = jdv_safe_error($e->getMessage());
    }
    try {
        $status = jdv_status_read($config['data_dir'], 'police-murders');
    } catch (Throwable) {
        $status = null;
        $body .= '<p role="alert">The run status file is unreadable, so whether the latest run failed is not known.</p>';
    }
    $pulls = jdv_admin_police_pull_list($config);
    $newest = jdv_admin_police_waiting($pulls);
    $body .= '<p id="photo-review">' . ($newest === null
        ? 'Photo review: no pull is waiting for approval, so there are no new photos to review.'
        : ($newest['error'] !== null ? 'Photo review: the waiting pull cannot be read, so its photos cannot be shown.'
            : '<a href="?v=photos&amp;pull=' . rawurlencode($newest['pull']) . '">Photo review</a>: photos of new and '
                . 'changed records in the waiting pull.'))
        . '</p><p><a href="#withhold">Withhold a record or photo</a></p>';
    if ($newest !== null || ($status->stale_reason ?? null) === 'failed_pull')
        $body .= jdv_admin_police_review($config, $newest ?? [], $status, $holdEntries, $holdError, $_GET);
    else
        $body .= '<p>No pull is waiting for approval.</p>';

    $others = array_values(array_filter($pulls, static fn($p) => $newest === null || $p['pull'] !== $newest['pull']));
    if ($others) {
        $body .= '<section class="pending-card"><h2>Other pulls: ' . count($others) . '</h2>';
        if (count($others) > 20) $body .= '<p class="admin-note">Showing the newest 20 of ' . count($others) . '.</p>';
        $body .= '<ul>';
        foreach (array_slice($others, 0, 20) as $pull) {
            $body .= '<li><a href="?v=photos&amp;pull=' . rawurlencode($pull['pull']) . '">Photo review: ' . jdv_admin_escape($pull['pull']) . '</a> · '
                . jdv_admin_escape($pull['run'] ?? 'run time not recorded') . ' · '
                . ($pull['error'] !== null ? 'Invalid: ' . jdv_admin_escape($pull['error'])
                    : $pull['records'] . ' records · ' . $pull['weeks'] . ' weeks · ' . ($pull['approved'] ? 'approved' : 'not approved'))
                . '</li>';
        }
        $body .= '</ul></section>';
    }

    $body .= jdv_admin_police_reach($config['data_dir'], $_GET, $config['pending_dir']);
    if ($holdError !== null) {
        $body .= '<p role="alert">Withhold list unreadable: ' . jdv_admin_escape($holdError) . '</p>';
    } elseif ($list !== null) {
        $body .= '<section class="pending-card"><h2>Withhold list</h2>';
        if (!$holdEntries) $body .= '<p>No withholds recorded.</p>';
        foreach ($holdEntries as $entry) {
            $body .= '<p>' . jdv_admin_escape($entry->kind) . ' · ' . jdv_admin_escape($entry->label)
                . ' · <form method="post" action="/owner-admin/"><input type="hidden" name="action" value="resolve">'
                . '<input type="hidden" name="csrf" value="' . jdv_admin_escape(jdv_admin_csrf()) . '">'
                . '<input type="hidden" name="kind" value="' . jdv_admin_escape($entry->kind) . '">'
                . '<input type="hidden" name="key" value="' . jdv_admin_escape($entry->key) . '">'
                . '<button type="submit">Resolve</button></form></p>';
        }
        $body .= '</section>';
    }
    jdv_admin_layout('Pending Police pulls', $body);
}

function jdv_admin_photos_page(array $config, string $pull, int $page): void
{
    $body = jdv_admin_police_style() . '<h1>Photo review: Police pull ' . jdv_admin_escape($pull) . '</h1><p><a href="?v=pending">Pending pulls</a></p>';
    $flash = $_SESSION['police_result'] ?? null;
    unset($_SESSION['police_result']);
    if ($flash !== null && $flash['pull'] === $pull) {
        $body .= '<p role="' . ($flash['result'] === 'fail' ? 'alert' : 'status') . '">'
            . jdv_admin_escape($flash['message']) . '</p>';
        $body .= jdv_admin_police_retry_form($flash);
    }
    try {
        $pullData = police_pull_read($config['pending_dir'], $pull);
    } catch (Throwable $e) {
        jdv_admin_layout('Police pull', $body . '<p role="alert">' . jdv_admin_escape(jdv_safe_error($e->getMessage())) . '</p>');
        return;
    }
    $approved = jdv_police_approved_records($config['data_dir']);
    $items = [];
    $holds = [];
    try {
        $holds = jdv_admin_police_hold_kinds(police_withholds_entries(police_withholds_read($config['pending_dir'])
            ?? (object)['entries'=>[]]));
    } catch (Throwable) {
        $body .= '<p role="alert">Withhold list unreadable, so withheld photos are not marked.</p>';
    }
    foreach ($pullData['weeks'] as $week)
        foreach ($week->records as $record) {
            $kind = jdv_police_change_kind((array)$record, $approved);
            if ($kind === null) continue;
            if (police_photo_name($record) === null) continue;
            $items[] = ['record'=>$record, 'key'=>police_record_key($record), 'kind'=>$kind];
        }
    usort($items, static fn($a, $b) => jdv_admin_police_order($a['record'], $b['record']));
    $total = count($items);
    $pages = max(1, (int)ceil($total / 20));
    $number = min(max(1, $page), $pages);
    $slice = array_slice($items, ($number - 1) * 20, 20);
    $body .= jdv_admin_police_progress();
    $return = jdv_admin_police_return(['v'=>'photos', 'pull'=>$pull, 'page'=>(string)$number]);
    $body .= '<p>New and changed photos: ' . $total . ' · page ' . $number . ' of ' . $pages . '</p>'
        . '<p class="admin-note">Newest date first, then name. People with no cached photo are not on this page. '
        . implode(' ', jdv_admin_police_gaps()) . '</p>';
    $csrf = jdv_admin_escape(jdv_admin_csrf());
    foreach ($slice as $item) {
        $record = $item['record'];
        $key = $item['key'];
        $name = jdv_admin_police_word($record->name, 'Name not stated');
        $body .= '<section class="pending-card police-review"><h2>' . jdv_admin_escape($name) . '</h2>'
            . '<img class="police-photo" width="160" height="160" alt="' . jdv_admin_escape('Photo from the source link for ' . $name)
            . '" src="?v=photo&amp;pull=' . rawurlencode($pull) . '&amp;name=' . rawurlencode((string)police_photo_name($record)) . '">'
            . jdv_admin_summary([
                ['Age', jdv_admin_police_word($record->age)],
                ['Date', jdv_admin_police_word($record->date)],
                ['Place', jdv_admin_police_word($record->city, 'city not stated') . ', ' . jdv_admin_police_word($record->state, 'state not stated')],
                ['Change', $item['kind']],
                ['Withheld', isset($holds[$key]) ? implode(' and ', $holds[$key]) : 'no'],
            ])
            . '<p>' . jdv_admin_police_link($record->article_url ?? '', 'Story source') . '</p>'
            . '<p>' . jdv_admin_police_link($record->image_url ?? '', 'Photo source') . '</p>';
        foreach (['photo', 'record'] as $kind) {
            $body .= jdv_admin_police_act($key, $kind, in_array($kind, $holds[$key] ?? [], true), $return, $csrf, $pull);
            if ($kind === 'photo')
                $body .= '<p class="admin-note">A photo that looks wrong for the person is withheld by default, pending owner review. Nothing does this automatically: press Withhold photo.</p>';
        }
        $body .= '</section>';
    }
    if ($number > 1)
        $body .= '<p><a href="?v=photos&amp;pull=' . rawurlencode($pull) . '&amp;page=' . ($number - 1) . '">Previous page</a></p>';
    if ($number < $pages)
        $body .= '<p><a href="?v=photos&amp;pull=' . rawurlencode($pull) . '&amp;page=' . ($number + 1) . '">Next page</a></p>';
    jdv_admin_layout('Police pull photos', $body);
}

function jdv_admin_police_routes(): void
{
    if (PHP_SAPI === 'cli' || explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0] !== '/owner-admin/') return;
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $view = $_GET['v'] ?? '';
    $post = $method === 'POST' && in_array($_POST['action'] ?? '', ['approve', 'withhold', 'resolve'], true);
    if (!$post && !($method === 'GET' && in_array($view, ['pending', 'photos', 'photo'], true))) return;
    try {
        $config = jdv_admin_config();
        jdv_admin_session($config);
        $now = jdv_admin_now($config);
        if (!isset($_COOKIE['jdv_admin']) || $_COOKIE['jdv_admin'] !== session_id() || !jdv_admin_session_valid($now)) {
            jdv_admin_not_found('/owner-admin/');
            exit;
        }
        if ($post) {
            if (!jdv_admin_post_valid()) { jdv_admin_not_found('/owner-admin/'); exit; }
            $pull_guard = static function (string $value): ?string {
                return preg_match('/^pull-[a-f0-9]{16}$/D', $value) ? $value : null;
            };
            $key_guard = static function (string $value): ?string {
                return preg_match('/^[a-f0-9]{64}$/D', $value) ? $value : null;
            };
            if (($_POST['action'] ?? '') === 'approve') {
                $pull = isset($_POST['pull']) && is_string($_POST["pull"]) ? $pull_guard($_POST["pull"]) : null;
                if ($pull === null) { jdv_admin_not_found('/owner-admin/'); exit; }
                $out = jdv_admin_approve($pull, $config);
                $_SESSION['police_result'] = ['pull'=>$pull] + $out;
                header('Location: /owner-admin/?v=pending', true, 303);
                exit;
            }
            if (($_POST['action'] ?? '') === 'withhold') {
                $kind = $_POST['kind'] ?? '';
                $key = isset($_POST['key']) && is_string($_POST["key"]) ? $key_guard($_POST["key"]) : null;
                $pending = ($_POST['pending'] ?? '') === '1' && in_array($kind, ['record', 'photo'], true);
                $pull = isset($_POST['pull']) && is_string($_POST["pull"]) ? $pull_guard($_POST["pull"]) : null;
                if (!in_array($kind, ['record', 'photo'], true) || $key === null || (!$pending && $pull === null)) {
                    jdv_admin_not_found('/owner-admin/');
                    exit;
                }
                if ($pending) $pull = '';
                $query = [];
                if (isset($_POST['return']) && is_string($_POST['return'])) parse_str($_POST['return'], $query);
                $return = isset($_POST['return']) ? jdv_admin_police_return($query)
                    : ($pending ? 'v=pending' : http_build_query(['v'=>'photos', 'pull'=>$pull]));
                $out = jdv_admin_withhold($kind, $key, $pull, $config);
                $_SESSION['police_result'] = ['pull'=>$pull, 'retry_fields'=>[
                    'action'=>'withhold', 'kind'=>$kind, 'key'=>$key]
                    + ($pending ? ['pending'=>'1'] : ['pull'=>$pull]) + ['return'=>$return]] + $out;
                header('Location: /owner-admin/?' . $return, true, 303);
                exit;
            }
            $key = isset($_POST['key']) && is_string($_POST["key"]) ? $key_guard($_POST["key"]) : null;
            $kind = $_POST['kind'] ?? null;
            if ($key === null || ($kind !== null && !in_array($kind, ['record', 'photo'], true))) {
                jdv_admin_not_found('/owner-admin/'); exit;
            }
            $out = jdv_admin_resolve($key, $config, null, null, $kind);
            $query = [];
            if (isset($_POST['return']) && is_string($_POST['return'])) parse_str($_POST['return'], $query);
            $return = jdv_admin_police_return($query);
            $retry = ['action'=>'resolve', 'key'=>$key, 'return'=>$return];
            if ($kind !== null) $retry['kind'] = $kind;
            $_SESSION['police_result'] = ['pull'=>($query['pull'] ?? ''), 'retry_fields'=>$retry] + $out;
            header('Location: /owner-admin/?' . $return, true, 303);
            exit;
        }
        $pull = $_GET['pull'] ?? '';
        if (($view === 'photos' || $view === 'photo') && (!is_string($pull) || !preg_match('/^pull-[a-f0-9]{16}$/D', $pull))) {
            jdv_admin_not_found('/owner-admin/');
            exit;
        }
        $_SESSION['last'] = $now;
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        if ($view === 'photo') {
            $name = $_GET['name'] ?? '';
            $path = is_string($name) ? jdv_admin_photo_path($config, $pull, $name) : null;
            if ($path === null) { jdv_admin_not_found('/owner-admin/'); exit; }
            $ext = pathinfo($path, PATHINFO_EXTENSION);
            header('Content-Type: ' . ['jpg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'][$ext]);
            readfile($path);
        } else {
            header('Content-Type: text/html; charset=utf-8');
            if ($view === 'pending') jdv_admin_pending_page($config);
            else {
                $page = 1;
                if (count(array_diff(array_keys($_GET), ['v', 'pull', 'page'])) !== 0) {
                    jdv_admin_not_found('/owner-admin/');
                    exit;
                }
                if (isset($_GET['page'])) {
                    if (!is_string($_GET['page']) || !preg_match('/^[1-9][0-9]{0,8}$/D', $_GET['page'])) {
                        jdv_admin_not_found('/owner-admin/');
                        exit;
                    }
                    $page = (int)$_GET['page'];
                }
                jdv_admin_photos_page($config, $pull, $page);
            }
        }
    } catch (Throwable) {
        http_response_code(500);
        echo 'Unable to load admin right now.';
    }
    exit;
}
