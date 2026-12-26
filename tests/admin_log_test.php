<?php
declare(strict_types=1);

/** Slice 8F (#103): one sentence per act, an append-only log, at most two disclosure levels. No server or MySQL needed. */
require_once __DIR__ . '/../lib/admin/bootstrap.php';
require_once __DIR__ . '/../lib/admin/runner.php';
require_once __DIR__ . '/../lib/admin/police.php';
require_once __DIR__ . '/../lib/admin/edit.php';

function log_check(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException($label);
}

/** Deepest <details> nesting in a page or a fragment. */
function log_depth(string $html): int
{
    $html = preg_replace('~<(script|style|textarea)\b[^>]*>.*?</\1>~is', '', $html);
    preg_match_all('~<(/?)details\b~i', $html, $tags);
    $depth = $max = 0;
    foreach ($tags[1] as $close) $max = max($max, $depth += $close === '' ? 1 : -1);
    log_check($depth === 0, 'Unbalanced disclosure');
    return $max;
}

$row = static fn(string $action, string $result, array $more = []) => $more + ['id'=>7, 'at'=>'2026-12-25 18:04:05',
    'actor'=>'owner', 'action'=>$action, 'slug'=>null, 'target'=>null, 'result'=>$result, 'detail'=>null];
$gaza = ['slug'=>'gaza'];
$pm = ['slug'=>'police-murders'];
$who = 'Jane Doe · 2024-03-01 · Waco, TX';
$held = $pm + ['target'=>'photo 0123456789ab', 'detail'=>$who];
$lifted = $pm + ['target'=>'0123456789ab', 'detail'=>$who];
$pull = $pm + ['target'=>'pull-0123456789abcdef'];
$words = ['ok'=>'succeeded', 'noop'=>'nothing changed', 'fail'=>'failed'];

// L1: every action in the issue's list, with ok, noop and fail: [extra columns, actor, action words, object].
$cases = [
    'login'=>['login', [], 'The owner', 'sign', 'admin area'],
    'logout'=>['logout', [], 'The owner', 'sign', 'admin area'],
    'lockout'=>['lockout', [], 'Someone signing in as the owner', 'sign-in lock', 'admin area'],
    'import'=>['import', $gaza, 'The owner', 'import', 'the Gaza exhibit'],
    'publish'=>['publish', $gaza, 'The owner', 'publish', 'the Gaza exhibit'],
    'revert'=>['revert', $gaza, 'The owner', 'revert', 'the Gaza exhibit'],
    'draft'=>['draft', $gaza + ['detail'=>'Draft saved'], 'The owner', 'save', 'the Gaza exhibit'],
    'discard'=>['draft', $gaza + ['detail'=>'Draft discarded'], 'The owner', 'discard', 'the Gaza exhibit'],
    'refresh'=>['refresh', $gaza + ['detail'=>'queued', 'target'=>'12'], 'The owner', 'queue', 'the Gaza exhibit'],
    'approve'=>['approve', $pull, 'The owner', 'approve', 'Police data pull'],
    'withhold'=>['withhold', $held, 'The owner', 'with', 'Jane Doe (2024-03-01, Waco, TX)'],
    'resolve'=>['resolve', $lifted, 'The owner', 'lift', 'Jane Doe (2024-03-01, Waco, TX)'],
];
foreach ($cases as $name => [$action, $extra, $actor, $verb, $object]) {
    foreach ($words as $result => $word) {
        $s = jdv_admin_log_sentence($row($action, $result, $extra));
        $label = "L1 $name $result: $s";
        log_check(str_starts_with($s, "$actor ") && stripos($s, $verb) !== false && str_contains($s, $object), $label);
        log_check(str_contains($s, 'on Dec 25, 2026 at 18:04 UTC'), $label);
        log_check(str_ends_with($s, '.') && preg_match('/[.!?]\s+[A-Z]/', $s) === 0, 'L1 one sentence ' . $label);
        // lockout is written as a failure; its sentence says the sign-in failed.
        log_check(str_contains($s, $word), $label);
        // L2: no key, ID or stored code in the sentence.
        foreach (['police-murders', '0123456789', 'pull-', 'noop', ' ok', 'Already done', 'Operation failed'] as $raw)
            log_check(!str_contains($s, $raw), "L2 $raw in $label");
    }
}
echo "L1 and L2 PASS\n";

// L3: each draft detail string reads as what happened; an old row does not guess.
foreach (['Draft saved'=>['ok', 'saved a draft'], 'Draft discarded'=>['ok', 'discarded the draft'],
    'No draft change'=>['noop', 'asked to save'], 'No draft to discard'=>['noop', 'asked to discard'],
    'Draft save failed'=>['fail', 'tried to save'], 'Draft discard failed'=>['fail', 'tried to discard']] as $detail => [$result, $phrase]) {
    $s = jdv_admin_log_sentence($row('draft', $result, $gaza + ['detail'=>$detail]));
    log_check(str_contains($s, $phrase) && !str_contains($s, 'does not say'), "L3 $detail: $s");
}
foreach (['ok'=>null, 'noop'=>'Already done', 'fail'=>'Operation failed'] as $result => $detail) {
    $s = jdv_admin_log_sentence($row('draft', $result, $gaza + ['detail'=>$detail]));
    log_check(str_contains($s, 'save') && str_contains($s, 'discard')
        && str_contains($s, 'does not say whether it was a save or a discard'), "L3 old $result: $s");
}
// L4: refresh details, drift and partial failures.
foreach ([['ok', 'finished', 'system', 'The system finished'], ['noop', 'finished', 'system', 'skipped'],
    ['fail', 'finished', 'system', 'it failed'], ['noop', 'already running', 'owner', 'already running'],
    ['fail', 'refused', 'owner', 'refused'], ['fail', 'start failed', 'system', 'tried to start']] as [$result, $detail, $actor, $phrase]) {
    $s = jdv_admin_log_sentence($row('refresh', $result, $gaza + ['detail'=>$detail, 'actor'=>$actor]));
    log_check(str_contains($s, $phrase), "L4 $detail $result: $s");
}
log_check(str_contains(jdv_admin_log_sentence($row('publish', 'fail', $gaza + ['target'=>'4'])), 'check of the live page failed'), 'L4 drift');
foreach (['Withhold recorded; publication incomplete; press Retry'=>'publishing did not finish',
    'Withhold recorded; public files updated; database stamp failed; press Retry'=>'database did not',
    'Withhold not recorded; press Retry'=>'it failed'] as $reason => $phrase) {
    $r = $row('withhold', 'fail', ['detail'=>"$who · $reason"] + $held);
    log_check(str_contains(jdv_admin_log_sentence($r), $phrase) && str_contains(jdv_admin_log_sentence($r), 'Jane Doe')
        && in_array(['Recorded reason', $reason], jdv_admin_log_details($r), true), "L4 $reason");
}
echo "L3 and L4 PASS\n";

// L5: old rows without a name use plain words; the key sits in the detail layer.
foreach ([null, 'key 0123456789ab', ' · 2024-03-01 · Waco, TX'] as $detail) {
    foreach (['withhold'=>'record 0123456789ab', 'resolve'=>'0123456789ab'] as $action => $target) {
        $r = $row($action, 'ok', $pm + ['target'=>$target, 'detail'=>$detail]);
        $s = jdv_admin_log_sentence($r);
        log_check(str_contains($s, 'a person the log does not name') && !str_contains($s, '0123456789ab'), "L5 $s");
        log_check(in_array(['Record key', '0123456789ab'], jdv_admin_log_details($r), true), 'L5 key in detail');
    }
}
$two = $row('resolve', 'ok', $pm + ['detail'=>"$who / John Roe · 2024-04-02 · Austin, TX"]);
log_check(str_contains(jdv_admin_log_sentence($two), 'Waco, TX) and John Roe ('), 'L5 two labels');
log_check(str_contains(jdv_admin_log_sentence($row('refresh', 'fail', ['detail'=>'refused'])), 'an exhibit the log does not name'), 'L5 no slug');
echo "L5 PASS\n";

// L6: the page escapes stored text, keeps IDs inside the disclosure, and never dumps columns.
$_SESSION = [];
$rows = [$row('withhold', 'ok', ['detail'=>'<b>x</b> · 2024-03-01 · Waco, TX'] + $held), $row('publish', 'ok', $gaza + ['target'=>'41'])];
ob_start();
jdv_admin_log_page($rows, 1);
$page = ob_get_clean();
$visible = preg_replace('~<details\b.*?</details>|<head\b.*?</head>~s', '', $page);
log_check(!str_contains($page, '<b>x</b>') && str_contains($page, '&lt;b&gt;x&lt;/b&gt;'), 'L6 escape');
log_check(!preg_match('/police-murders|0123456789ab|Revision ID|>41<| · gaza/', $visible), 'L6 ids outside detail');
log_check(str_contains($page, '<dt>Revision ID</dt><dd>41</dd>') && str_contains($page, '<h2>Newest entries first</h2>'), 'L6 detail');
log_check(log_depth($page) === 1, 'L6 depth');
echo "L6 PASS\n";

// A1: no statement changes or removes an audit row.
$writers = [];
foreach (['lib', 'scripts', 'public'] as $dir) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../' . $dir, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') continue;
        $text = file_get_contents($file->getPathname());
        log_check(!preg_match('/\b(?:UPDATE|DELETE\s+FROM|REPLACE\s+INTO|TRUNCATE(?:\s+TABLE)?|DROP\s+TABLE|ALTER\s+TABLE)\s+`?\w*admin_actions\b/i', $text),
            'A1 literal ' . $file->getFilename());
        foreach (preg_split('/^(?=function )/m', $text) as $function) {
            if (!preg_match('/(\$\w+)\s*=\s*jdv_admin_table\(\'admin_actions\'\)/', $function, $m)) continue;
            preg_match_all('/(\b[A-Z]+(?:\s+(?:INTO|FROM|TABLE))?)\s+' . preg_quote($m[1], '/') . '\b/', $function, $verbs);
            foreach ($verbs[1] as $verb) {
                log_check(in_array($verb, ['INSERT INTO', 'FROM'], true), "A1 $verb in " . $file->getFilename());
                if ($verb === 'FROM') log_check(!preg_match('/DELETE\s+FROM/', $function), 'A1 delete ' . $file->getFilename());
                if ($verb === 'INSERT INTO') $writers[] = $file->getFilename();
            }
        }
    }
}
sort($writers);
log_check($writers === ['police.php', 'runner.php', 'store.php'], 'A1 writers: ' . implode(', ', $writers));
echo "A1 PASS\n";

// A2: with the table itself refusing UPDATE and DELETE, every writer still works and Resolve adds a row.
$db = class_exists('Pdo\\Sqlite') ? new Pdo\Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$now = static fn() => gmdate('Y-m-d H:i:s');
if (method_exists($db, 'createFunction')) $db->createFunction('UTC_TIMESTAMP', $now);
else $db->sqliteCreateFunction('UTC_TIMESTAMP', $now);
$db->exec('CREATE TABLE admin_actions (id INTEGER PRIMARY KEY AUTOINCREMENT, `at` TEXT, actor TEXT, action TEXT,
    slug TEXT, target TEXT, result TEXT, detail TEXT)');
foreach (['UPDATE', 'DELETE'] as $verb)
    $db->exec("CREATE TRIGGER keep_$verb BEFORE $verb ON admin_actions BEGIN SELECT RAISE(ABORT, 'append only'); END");
foreach (['login', 'logout', 'lockout'] as $event) jdv_admin_audit($event, $db);
foreach (['Draft saved', 'Draft discarded', 'No draft change', 'No draft to discard', 'Draft save failed', 'Draft discard failed'] as $detail)
    jdv_admin_action($db, 'owner', 'draft', 'ok', 'gaza', null, $detail);
jdv_admin_police_log($db, 'withhold', 'photo 0123456789ab', 'ok', $who);
$before = $db->query('SELECT * FROM admin_actions ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
jdv_admin_police_log($db, 'resolve', '0123456789ab', 'ok', $who);
jdv_admin_action($db, 'owner', 'revert', 'ok', 'gaza', '3');
jdv_admin_refresh_log($db, 'gaza', 'ok', 'queued', 1);
$after = $db->query('SELECT * FROM admin_actions ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
log_check(count($before) === 10 && count($after) === 13 && array_slice($after, 0, 10) === $before, 'A2 append only');
echo "A2 PASS\n";

// D1: disclosure depth on the pages that render without MySQL. admin_edit_test covers the served pages.
foreach (['login'=>fn() => jdv_admin_login_page(''), 'shell'=>'jdv_admin_shell_page'] as $name => $render) {
    ob_start();
    $render();
    log_check(log_depth(ob_get_clean()) <= 2, "D1 $name");
}
$body = ['title'=>'T', 'description'=>'D', 'html'=>'<p>a</p>', 'css'=>'a{}', 'js'=>'1;', 'source_name'=>'S',
    'source_url'=>'https://example.org', 'credit_line'=>'C', 'embed_theme_default'=>'dark'];
$pub = $body + ['id'=>1, 'rev_no'=>1, 'body_sha256'=>jdv_admin_body_sha($body)];
$state = ['published'=>$pub, 'draft'=>null, 'publication'=>['id'=>1, 'action'=>'publish'], 'drift'=>false];
foreach ([false, true] as $drafted) {
    $draft = array_replace($pub, ['html'=>'<p>b</p>', 'rev_no'=>2, 'id'=>2]);
    $state['draft'] = $drafted ? $draft : null;
    ob_start();
    jdv_admin_edit_form('gaza', $state);
    $page = ob_get_clean();
    log_check(log_depth($page) <= 2, 'D1 edit');
    log_check(str_contains($page, 'class="admin-btn admin-btn-primary" name="action" value="publish"')
        && substr_count($page, 'admin-btn-primary"') === 1, 'D1 Publish is the one primary action');
    log_check(str_contains($page, '<details class="admin-disclosure" open><summary>Page code') === $drafted, 'D1 code opens when changed');
}
// The confirm page wraps the editor, and its code disclosure, in one more level: the limit.
$confirm = '<details class="admin-disclosure" open><summary>Saved editor text</summary>'
    . jdv_admin_editor_fields('gaza', $state, $state['draft']) . '</details>';
log_check(log_depth($confirm) === 2, 'D1 confirm');
echo "D1 PASS\n";

// D2: history, cards, pending and photos, rendered from a built Police pull and SQLite.
$root = dirname(__DIR__);
require_once $root . '/lib/admin/cards.php';
require_once $root . '/scripts/build_police_data.php';
$tmp = sys_get_temp_dir() . '/jdv-log-' . bin2hex(random_bytes(8));
$live = "$tmp/live";
$pending = "$tmp/pending";
mkdir($live, 0700, true);
mkdir($pending);
try {
    $week = jdv_json(file_get_contents("$root/public/data/police-latest-week.json"));
    $fields = ['name','age','race','gender','image_url','date','city','state','officers','article_url'];
    $fh = fopen("$tmp/police.csv", 'w');
    fputcsv($fh, $fields, ',', '"', '');
    foreach ($week->records as $record)
        fputcsv($fh, array_map(static fn($f) => (string)($record->$f ?? ''), $fields), ',', '"', '');
    fclose($fh);
    $build = jdv_build_police_data("$tmp/police.csv", "$live/police-latest-week.json", $pending);
    $config = ['data_dir'=>$live, 'pending_dir'=>$pending];

    $db->exec('CREATE TABLE exhibits (slug TEXT, title TEXT, description TEXT, html TEXT, css TEXT, js TEXT,
        source_name TEXT, source_url TEXT, credit_line TEXT, embed_theme_default TEXT, published INTEGER)');
    $db->exec('CREATE TABLE admin_revisions (id INTEGER, slug TEXT, rev_no INTEGER, origin TEXT, created_at TEXT,
        note TEXT, body_sha256 TEXT)');
    $db->exec('CREATE TABLE admin_publishes (id INTEGER, slug TEXT, rev_id INTEGER)');
    $db->exec("INSERT INTO admin_revisions VALUES (1, 'gaza', 1, 'seed', '2026-12-25 00:00:00', NULL, '{$pub['body_sha256']}'),
        (2, 'gaza', 2, 'admin', '2026-12-25 01:00:00', 'note', '{$pub['body_sha256']}')");
    $state['draft'] = null;

    $pages = [
        'history'=>static fn() => jdv_admin_edit_history($db, 'gaza', $state),
        'cards'=>static fn() => jdv_admin_cards_page($config, $db, strtotime('2026-12-25 18:00:00 UTC')),
        'pending'=>static fn() => jdv_admin_pending_page($config),
        'photos'=>static fn() => jdv_admin_photos_page($config, $build['pull_id'], 1),
    ];
    foreach ($pages as $name => $render) {
        ob_start();
        $render();
        $html = ob_get_clean();
        log_check(str_contains($html, '<h1>') && log_depth($html) <= 2, "D2 $name");
        if ($name === 'history') log_check(str_contains($html, '<h3>Revision 1, published now</h3>'), 'D2 history headings');
    }
} finally {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    rmdir($tmp);
}
// The edit index and refresh job pages are built inside routes.php and use no disclosure.
log_check(!str_contains(file_get_contents("$root/lib/admin/routes.php"), '<details'), 'D2 routes');
echo "D2 PASS\n";
