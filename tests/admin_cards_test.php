<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/admin/bootstrap.php';
require_once __DIR__ . '/../lib/admin/cards.php';

function cards_check(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
function cards_snapshot(string $dir): array
{
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
        if ($f->isFile()) $files[substr($f->getPathname(), strlen($dir))] = hash_file('sha256', $f->getPathname());
    }
    ksort($files);
    return $files;
}
function cards_remove(string $dir): void
{
    foreach (new FilesystemIterator($dir) as $f) {
        if ($f->isDir() && !$f->isLink()) cards_remove($f->getPathname());
        else unlink($f->getPathname());
    }
    rmdir($dir);
}
function cards_render(array $config, PDO $db): string
{
    ob_start();
    try {
        jdv_admin_cards_page($config, $db, strtotime('2026-12-21 08:00:00 UTC'));
        return ob_get_contents();
    } finally {
        ob_end_clean();
    }
}
function cards_field(string $html, string $key, ?string $value): void
{
    $expected = '<dt>' . jdv_admin_escape($key) . '</dt><dd>' .
        jdv_admin_escape($value ?? 'not recorded') . '</dd>';
    cards_check(str_contains($html, $expected), "Missing field $key");
}

// C8: status mapping.
$now = strtotime('2026-12-21 08:00:00 UTC');
$entry = static fn(int $age, array $more = []) => ['status'=>$more + ['state'=>'ok', 'stale_reason'=>null,
    'last_good_at'=>gmdate('Y-m-d\TH:i:s\Z', $now - $age), 'last_attempt_at'=>gmdate('Y-m-d\TH:i:s\Z', $now - $age),
    'last_error'=>null]];
$job = static fn(string $state, int $age = 60) => ['id'=>1, 'state'=>$state,
    'requested_at'=>gmdate('Y-m-d H:i:s', $now - $age), 'finished_at'=>gmdate('Y-m-d H:i:s', $now - $age)];
$failedPull = ['state'=>'stale', 'stale_reason'=>'failed_pull'];
foreach ([
    '7 days 23 h' => [$entry(8 * 86400 - 3600), null, 'Fresh'],
    '8 days' => [$entry(8 * 86400), null, 'Fresh'],
    '8 days 1 s' => [$entry(8 * 86400 + 1), null, 'Stale'],
    'failed last run' => [$entry(3600, $failedPull), null, 'Failed'],
    'failed and old' => [$entry(30 * 86400, $failedPull), null, 'Failed'],
    'queued' => [$entry(3600), $job('queued'), 'Running'],
    'running' => [$entry(3600, $failedPull), $job('running'), 'Running'],
    'no status file' => ['not recorded', null, 'Stale'],
    'unreadable status file' => ['status unreadable', null, 'Stale'],
    'failed job, no status' => ['not recorded', $job('failed'), 'Failed'],
    'failed job after good run' => [$entry(3600), $job('failed', 60), 'Failed'],
    'good run after failed job' => [$entry(60), $job('failed', 3600), 'Fresh'],
    'locked job' => [$entry(3600), $job('locked'), 'Fresh'],
    'source behind' => [$entry(3600, ['state'=>'stale', 'stale_reason'=>'source_behind']), null, 'Fresh'],
    'one old layer' => [$entry(3600) + ['old'=>$entry(9 * 86400)['status']], null, 'Stale'],
] as $name => [$status, $latest, $word]) {
    $got = jdv_admin_card_state($status, $latest, $now);
    cards_check($got['word'] === $word, "C8 $name: {$got['word']}");
    cards_check($got['actions'] === ['Fresh'=>['refresh'], 'Stale'=>['refresh-primary'],
        'Failed'=>['view-failure','refresh'], 'Running'=>[]][$word], "C8 $name actions");
}
cards_check(jdv_admin_card_schedule('0 8 * * 1') === 'Weekly, Mondays at 08:00 UTC (02:00 CST, 03:00 CDT)', 'C8 schedule');
echo "C8 PASS\n";

$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/jdv-cards-test-' . bin2hex(random_bytes(10));
mkdir($tmp, 0700);
$live = "$tmp/live";
$pending = "$tmp/pending";
mkdir("$live/status", 0700, true);
mkdir($pending);
$config = ['data_dir'=>$live, 'pending_dir'=>$pending];
$proc = null;
try {
    $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $db->exec('CREATE TABLE exhibits (slug TEXT, title TEXT, description TEXT, html TEXT, css TEXT, js TEXT,
        source_name TEXT, source_url TEXT, credit_line TEXT, embed_theme_default TEXT, published INTEGER)');
    $db->exec('CREATE TABLE admin_revisions (id INTEGER, slug TEXT, rev_no INTEGER, body_sha256 TEXT)');
    $db->exec('CREATE TABLE admin_publishes (id INTEGER, slug TEXT, rev_id INTEGER)');
    $insert = $db->prepare('INSERT INTO exhibits VALUES (?,?,?,?,?,?,?,?,?,?,?)');
    $registry = jdv_admin_exhibits();
    foreach ($registry as $slug => $spec) {
        $insert->execute([$slug, "Title $slug", 'description', 'html', 'css', 'js', 'source', 'url', 'credit', 'dark', 1]);
        $fixture = match ($slug) {
            'police-murders' => 'ok',
            'media-mentions' => 'stale-behind',
            'ice' => 'stale-failed',
            'gaza' => 'stale-failed',
            default => 'ok'
        };
        $status = json_decode(file_get_contents("$root/tests/fixtures/status/$fixture.json"), true, 512, JSON_THROW_ON_ERROR);
        $status['exhibit'] = $spec['status'];
        if ($slug === 'gaza') {
            $status['layers'] = array_fill_keys(['counts','named','infrastructure'], array_intersect_key($status,
                array_flip(['last_attempt_at','last_good_at','state','stale_reason','last_error'])));
        }
        file_put_contents("$live/status/{$spec['status']}.json", json_encode($status, JSON_THROW_ON_ERROR));
    }
    $row = $db->query("SELECT * FROM exhibits WHERE slug='police-murders'")->fetch(PDO::FETCH_ASSOC);
    $sha = jdv_admin_body_sha($row);
    $q = $db->prepare('INSERT INTO admin_revisions VALUES (1, ?, 7, ?)');
    $q->execute(['police-murders', $sha]);
    $db->exec("INSERT INTO admin_publishes VALUES (1, 'police-murders', 1)");

    // Plant candidate pulls built by the real 7B builder from the committed week.
    $fields = ['name','age','race','gender','image_url','date','city','state','officers','article_url'];
    $weekData = jdv_json(file_get_contents("$root/public/data/police-latest-week.json"));
    $week = $weekData->coverage->start;
    $writeCsv = static function (string $path, object $data) use ($fields): void {
        $fh = fopen($path, 'w');
        fputcsv($fh, $fields, ',', '"', '');
        foreach ($data->records as $record)
            fputcsv($fh, array_map(static fn($f) => (string)($record->$f ?? ''), $fields), ',', '"', '');
        fclose($fh);
    };
    $writeCsv("$tmp/police-cards.csv", $weekData);
    $build = jdv_build_police_data("$tmp/police-cards.csv", "$live/police-latest-week.json", $pending);
    cards_check(jdv_admin_police_counts($live, $pending)['pending'] === 1, 'C5 no entry');
    police_approve_pull($build['pull_id'], $live, $pending, false, static function () {});
    $counts = jdv_admin_police_counts($live, $pending);
    cards_check($counts === ['pending'=>0,'invalid'=>0,'approved'=>1,'newest'=>$week], 'C5 approved pull');
    $weekData->records[0]->city .= ' fixture';
    $writeCsv("$tmp/police-cards2.csv", $weekData);
    jdv_build_police_data("$tmp/police-cards2.csv", "$live/police-latest-week.json", $pending);
    mkdir("$pending/pulls/pull-" . str_repeat('a', 16), 0700, true);
    file_put_contents("$pending/pulls/pull-aaaaaaaaaaaaaaaa/index.json", '{');
    $counts = jdv_admin_police_counts($live, $pending);
    cards_check($counts === ['pending'=>2,'invalid'=>1,'approved'=>1,'newest'=>$week], 'C5 changed and invalid');
    echo "C5 PASS\n";

    // Query-only mode also catches writes attempted through the connection.
    $db->exec('PRAGMA query_only=ON');
    $before = cards_snapshot($tmp);
    $changes = $db->query('SELECT total_changes()')->fetchColumn();
    $html = cards_render($config, $db);
    cards_check(substr_count($html, '<section class="admin-card">') === 6, 'C1 six cards');
    preg_match_all('~<section class="admin-card">.*?</section>~s', $html, $sections);
    $i = 0;
    foreach ($registry as $slug => $spec) {
        $section = $sections[0][$i++];
        cards_field($section, 'Slug', $slug);
        cards_field($section, 'Run place', $spec['place']);
        cards_field($section, 'Refresh script', $spec['script']);
        cards_field($section, 'Arguments', implode(' ', $spec['args']) ?: 'none');
        cards_check(str_contains($section, '<h2>Title ' . $slug . '</h2>'), 'C1 title');
        $s = json_decode(file_get_contents("$live/status/{$spec['status']}.json"));
        foreach ($slug === 'gaza' ? $s->layers : ['status'=>$s] as $layer => $entry) {
            $keys = $spec['place'] === 'host' ? ['last_attempt_at','last_good_at','state','stale_reason','last_error']
                : ['last_attempt_at','last_good_at','last_error'];
            foreach ($keys as $key) {
                $missing = in_array($key, ['stale_reason','last_error'], true) ? 'none recorded' : null;
                cards_field($section, ($slug === 'gaza' ? "$layer " : '') . $key, $entry->$key ?? $missing);
            }
        }
        if ($spec['place'] === 'off-host') {
            cards_check(str_contains($section, '<strong>Updated by manual upload</strong>: last good update 2026-12-18 (UTC).'),
                'C1 off-host line');
            cards_check(!str_contains($section, 'admin-status') && !preg_match('/\b(Fresh|Stale|Failed|Running)\b/', $section)
                && !str_contains($section, '<button'), 'C1 off-host no word or action');
        } else {
            cards_field($section, 'Schedule (declared UTC)', $spec['cron']);
            cards_check(substr_count($section, 'class="admin-status ') === 1, 'C1 one status word');
            cards_check(str_contains($section, 'Fresh means a successful run within 8 days.'), 'C1 printed rule');
            $failed = $slug === 'gaza';
            cards_check(str_contains($section, 'admin-status-' . ($failed ? 'failed' : 'fresh') . '"'), 'C1 word');
            cards_check(substr_count($section, 'View failure</summary>') === ($failed ? 1 : 0), 'C1 view failure');
            cards_check(substr_count($section, '>Refresh</button>') === 1
                && str_contains($section, 'admin-btn-secondary" aria-label="Refresh '), 'C1 refresh');
        }
    }
    cards_field($html, 'Live revision', '7');
    cards_field($html, 'Drift', 'no');
    cards_field($html, 'Pending', '2');
    cards_field($html, 'Invalid pending', '1');
    cards_field($html, 'Approved rooms', '1');
    cards_field($html, 'Newest approved week', $week);
    cards_field($html, 'Published', 'listed');
    cards_field($html, 'Approval', 'no approval gate');
    echo "C1 PASS\n";
    cards_check($before === cards_snapshot($tmp) && $changes === $db->query('SELECT total_changes()')->fetchColumn(), 'C6 no writes');
    echo "C6 PASS\n";

    foreach ([
        ['0 8 * * 1','2026-12-21 07:59:59','2026-12-21 08:00:00'],
        ['0 8 * * 1','2026-12-21 08:00:00','2026-12-28 08:00:00'],
        ['0 8 * * 1','2026-12-20 23:59:59','2026-12-21 08:00:00'],
        ['0 12 * * *','2026-12-21 12:00:00','2026-12-22 12:00:00'],
        ['30 14 * * 1','2026-12-20 12:00:00','2026-12-21 14:30:00']
    ] as [$expr,$at,$expected]) {
        cards_check(jdv_admin_cron_next($expr, strtotime("$at UTC")) === strtotime("$expected UTC"), 'C2 boundary');
    }
    foreach (['*/5 * * * *','0 8 1-5 * *','60 * * * *','0 0 * *'] as $bad)
        cards_check(jdv_admin_cron_next($bad, 0) === 'unknown', 'C2 unsupported');
    cards_check(jdv_admin_cron_next('0,30 8 * * 1', strtotime('2026-12-21 08:00 UTC')) ===
        strtotime('2026-12-21 08:30 UTC'), 'C2 list');
    echo "C2 PASS\n";

    copy("$root/tests/fixtures/status/bad.json", "$live/status/gaza.json");
    unlink("$live/status/police-murders.json");
    $html = cards_render($config, $db);
    cards_field($html, 'Last run', 'status unreadable');
    cards_field($html, 'Last run', 'not recorded');
    cards_check(str_contains($html, 'there is no status file.'), 'C3 reason in words');
    echo "C3 PASS\n";
    cards_field($html, 'stale_reason', 'source_behind');
    cards_field($html, 'last_good_at', '2026-12-19T08:00:00Z');
    cards_field($html, 'last_good_at', '2026-12-18T08:00:00Z');
    cards_field($html, 'last_error', '<script>x</script>');
    cards_check(!str_contains($html, '<script>x</script>'), 'C4 escape');
    echo "C4 PASS\n";

    // Changed live body must flag drift. No revision for other rows remains explicit.
    $db->exec('PRAGMA query_only=OFF');
    $db->exec("UPDATE exhibits SET html='changed' WHERE slug='police-murders'");
    $html = cards_render($config, $db);
    cards_field($html, 'Drift', 'yes');
    cards_field($html, 'Revision', 'revisions not yet tracked');

    // Exercise the actual signed-out HTTP route without a database connection.
    file_put_contents("$tmp/config.php", "<?php return ['admin'=>['password_hash'=>getenv('CARDS_TEST_HASH'),".
        "'code_root'=>getenv('CARDS_TEST_DIR'),'data_dir'=>getenv('CARDS_TEST_DIR'),".
        "'pending_dir'=>getenv('CARDS_TEST_DIR'),'php_binary'=>PHP_BINARY]];");
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    cards_check($socket !== false, 'C7 port');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $env = array_merge(getenv(), ['JDV_DB_CONFIG'=>"$tmp/config.php", 'CARDS_TEST_DIR'=>$tmp,
        'CARDS_TEST_HASH'=>password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)]);
    $proc = proc_open([PHP_BINARY,'-S',$address,'-t',"$root/public"],
        [0=>['pipe','r'],1=>['file',"$tmp/server.log",'a'],2=>['file',"$tmp/server.log",'a']], $pipes, null, $env);
    cards_check(is_resource($proc), 'C7 server');
    fclose($pipes[0]);
    for ($i=0; $i<100; $i++) {
        $probe = @stream_socket_client("tcp://$address", $errno, $error, 0.1);
        if ($probe !== false) { fclose($probe); break; }
        usleep(20000);
    }
    $context = stream_context_create(['http'=>['ignore_errors'=>true,'follow_location'=>0,'timeout'=>5]]);
    $body = file_get_contents("http://$address/owner-admin/?v=cards", false, $context);
    cards_check(str_contains($http_response_header[0] ?? '', '404') && str_contains($body, 'Not Found')
        && !str_contains($body, 'Title police-murders'), 'C7 signed out');
    echo "C7 PASS\n";
} finally {
    if (is_resource($proc)) { proc_terminate($proc); proc_close($proc); }
    cards_remove($tmp);
}
