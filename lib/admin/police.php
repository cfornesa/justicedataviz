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
            $row['photos'] = 0;
            $row['duplicates'] = $pull['duplicates'];
            foreach ($pull['weeks'] as $week)
                foreach ($week->records as $record) {
                    $key = police_record_key($record);
                    if (police_photo_name($record) !== null
                        && jdv_police_change_kind((array)$record, $approvedRecords) !== null) $row['photos']++;
                    if (!isset($holds[$key])) continue;
                    foreach ($holds[$key] as $kind)
                        if ($kind === 'record') $row['hold_records']++;
                        else $row['hold_photos']++;
                }
            if ($map === $approved && $map) $row['state'] = 'approved';
        } catch (Throwable $e) {
            $row['error'] = jdv_safe_error($e->getMessage());
        }
        $rows[] = $row;
    }
    usort($rows, static fn($a, $b) => strcmp($b['pull'], $a['pull']));
    return $rows;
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
    $body = '<section class="pending-card"><h2>Find a record to withhold</h2>'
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

function jdv_admin_police_field(string &$body, string $name, $value): void
{
    $body .= '<dt>' . jdv_admin_escape($name) . '</dt><dd>' . jdv_admin_escape($value === null ? '—' : (string)$value) . '</dd>';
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

function jdv_admin_pending_page(array $config): void
{
    $body = '<h1>Pending Police pulls</h1><p><a href="/owner-admin/">Admin home</a></p>';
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
    $body .= jdv_admin_police_reach($config['data_dir'], $_GET, $config['pending_dir']);
    $rows = jdv_admin_police_pending($config);
    foreach ($rows as $row) {
        $pull = jdv_admin_escape($row['pull']);
        $body .= '<section class="pending-card"><h2><a href="?v=photos&amp;pull=' . rawurlencode($row['pull']) . '">' . $pull . '</a></h2><dl>';
        jdv_admin_police_field($body, 'Records', $row['records']);
        jdv_admin_police_field($body, 'Weeks', $row['weeks']);
        jdv_admin_police_field($body, 'Date range', $row['coverage']);
        jdv_admin_police_field($body, 'Added', $row['added']);
        jdv_admin_police_field($body, 'Removed', $row['removed']);
        jdv_admin_police_field($body, 'Changed', $row['changed']);
        jdv_admin_police_field($body, 'Approved records', $row['approved_records']);
        jdv_admin_police_field($body, 'New photo count', $row['photos']);
        jdv_admin_police_field($body, 'Duplicate rows', $row['duplicates']);
        if ($row['short_pull'] === true) $body .= '<dt>Short pull</dt><dd>records dropped over 1% against the approved store</dd>';
        if ($row['hold_records'] > 0) jdv_admin_police_field($body, 'Withheld records', $row['hold_records']);
        if ($row['hold_photos'] > 0) jdv_admin_police_field($body, 'Withheld photos', $row['hold_photos']);
        jdv_admin_police_field($body, 'State', $row['state']);
        $body .= '</dl>';
        if ($row['error'] !== null) $body .= '<p role="alert">Invalid: ' . jdv_admin_escape($row['error']) . '</p>';
        if ($row['error'] === null && $row['state'] !== 'approved') {
            $body .= '<form method="post" action="/owner-admin/"><input type="hidden" name="action" value="approve">'
                . '<input type="hidden" name="csrf" value="' . jdv_admin_escape(jdv_admin_csrf()) . '">'
                . '<input type="hidden" name="pull" value="' . $pull . '">'
                . '<button type="submit">Approve pull</button></form>';
        }
        $body .= '</section>';
    }
    $list = police_withholds_read($config['pending_dir']);
    if ($list !== null) {
        try {
            $entries = police_withholds_entries($list);
        } catch (Throwable $e) {
            $entries = null;
            $body .= '<p role="alert">Withhold list unreadable: ' . jdv_admin_escape(jdv_safe_error($e->getMessage())) . '</p>';
        }
        if ($entries !== null) {
            $body .= '<section class="pending-card"><h2>Withhold list</h2>';
            if (!$entries) $body .= '<p>No withholds recorded.</p>';
            foreach ($entries as $entry) {
                $body .= '<p>' . jdv_admin_escape($entry->kind) . ' · ' . jdv_admin_escape($entry->label)
                    . ' · <form method="post" action="/owner-admin/"><input type="hidden" name="action" value="resolve">'
                    . '<input type="hidden" name="csrf" value="' . jdv_admin_escape(jdv_admin_csrf()) . '">'
                    . '<input type="hidden" name="kind" value="' . jdv_admin_escape($entry->kind) . '">'
                    . '<input type="hidden" name="key" value="' . jdv_admin_escape($entry->key) . '">'
                    . '<button type="submit">Resolve</button></form></p>';
            }
            $body .= '</section>';
        }
    }
    jdv_admin_layout('Pending Police pulls', $body);
}

function jdv_admin_photos_page(array $config, string $pull, int $page): void
{
    $body = '<h1>Police pull ' . jdv_admin_escape($pull) . '</h1><p><a href="?v=pending">Pending pulls</a></p>';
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
        foreach (police_withholds_entries(police_withholds_read($config['pending_dir'])
            ?? (object)['entries'=>[]]) as $entry) $holds[$entry->key][] = $entry->kind;
    } catch (Throwable) {
    }
    foreach ($pullData['weeks'] as $week)
        foreach ($week->records as $record) {
            $key = police_record_key($record);
            $kind = jdv_police_change_kind((array)$record, $approved);
            if ($kind === null) continue;
            if (police_photo_name($record) === null) continue;
            $items[] = ['record'=>$record, 'key'=>$key, 'kind'=>$kind, 'held'=>isset($holds[$key])];
        }
    $total = count($items);
    $pages = max(1, (int)ceil($total / 20));
    $number = min(max(1, $page), $pages);
    $slice = array_slice($items, ($number - 1) * 20, 20);
    $body .= jdv_admin_police_progress();
    $return = jdv_admin_police_return(['v'=>'photos', 'pull'=>$pull, 'page'=>(string)$number]);
    $body .= '<p>New and changed photos: ' . $total . ' · page ' . $number . ' of ' . $pages . '</p>';
    $csrf = jdv_admin_escape(jdv_admin_csrf());
    foreach ($slice as $item) {
        $record = $item['record'];
        $n = police_photo_name($record);
        $body .= '<section class="pending-card"><h2>' . jdv_admin_escape($record->name) . '</h2><p>'
            . jdv_admin_escape($record->date) . ' · ' . jdv_admin_escape($record->city) . ', '
            . jdv_admin_escape($record->state) . ' · ' . jdv_admin_escape($item['kind'])
            . ($item['held'] ? ' · Withheld' : '') . '</p>';
        $body .= '<img alt="" src="?v=photo&amp;pull=' . rawurlencode($pull) . '&amp;name=' . rawurlencode((string)$n) . '" style="max-width:160px">';
        foreach (['photo', 'record'] as $kind)
            $body .= jdv_admin_police_act($item['key'], $kind, in_array($kind, $holds[$item['key']] ?? [], true),
                $return, $csrf, $pull);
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
