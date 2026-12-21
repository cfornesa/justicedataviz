<?php
declare(strict_types=1);

define('JDV_ADMIN_TABLE_PREFIX', 'jdvtest_');
require_once __DIR__ . '/../lib/admin/revisions.php';

function rev_check(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException($label);
}

function rev_reject(array $body, string $base, string $reason): void
{
    try {
        jdv_admin_validate_body($body, $base);
    } catch (InvalidArgumentException $e) {
        rev_check(str_contains($e->getMessage(), $reason), 'Wrong reason: ' . $reason);
        return;
    }
    throw new RuntimeException('Accepted invalid body: ' . $reason);
}

function rev_command(array $args, array $env = []): string
{
    $proc = proc_open($args, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes,
        dirname(__DIR__), $env ? array_merge(getenv(), $env) : null);
    if (!is_resource($proc)) throw new RuntimeException('Cannot start PHP.');
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    rev_check(proc_close($proc) === 0, 'Child command failed: ' . $err);
    return $out;
}

function rev_failure(array $args, array $env, string $reason): void
{
    $proc = proc_open($args, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes,
        dirname(__DIR__), array_merge(getenv(), $env));
    if (!is_resource($proc)) throw new RuntimeException('Cannot start PHP.');
    fclose($pipes[0]);
    stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    rev_check(proc_close($proc) !== 0 && str_contains($err, $reason), 'Expected failure: ' . $reason);
}

$root = dirname(__DIR__);
$police = "$root/exhibits/police-murders";
$body = [
    'title' => 'Test title', 'description' => 'Test description',
    'html' => file_get_contents("$police/exhibit.html"),
    'css' => file_get_contents("$police/exhibit.css"),
    'js' => file_get_contents("$police/exhibit.js"),
    'source_name' => 'Test source', 'source_url' => 'https://example.org',
    'credit_line' => 'Test credit', 'embed_theme_default' => 'dark',
];

// V7 runs even without a database.
jdv_admin_validate_body($body, $body['html']);
foreach (['title', 'description', 'source_name', 'credit_line', 'html', 'css', 'js'] as $field) {
    rev_reject(array_replace($body, [$field => ' ']), $body['html'], $field);
}
foreach (['title' => 256, 'source_name' => 256, 'credit_line' => 501, 'source_url' => 501,
          'description' => 65536, 'html' => 524289, 'css' => 524289, 'js' => 524289] as $field => $size) {
    $value = str_repeat('x', $size);
    rev_reject(array_replace($body, [$field => $value]), '', $field);
}
foreach (['html', 'css', 'js'] as $field) {
    rev_reject(array_replace($body, [$field => "\xff"]), '', $field);
}
rev_reject(array_replace($body, ['source_url' => 'ftp://example.org']), '', 'source_url');
rev_reject(array_replace($body, ['embed_theme_default' => 'auto']), '', 'embed_theme_default');
$missing = str_replace('data-jdv-plain-link', '', $body['html']);
rev_reject(array_replace($body, ['html' => $missing]), $body['html'], 'data-jdv-plain-link');
rev_reject(array_replace($body, ['html' => str_replace('id="pm-filters"', '', $body['html'])]),
    $body['html'], 'id=pm-filters');
echo "V7 PASS\n";

// V8 dry run must retain the original byte format and make no connection.
$expected = "slug=police-murders\n";
foreach (['html', 'css', 'js'] as $ext) {
    $bytes = file_get_contents("$police/exhibit.$ext");
    $expected .= sprintf("exhibit.%s bytes=%d sha256=%s\n", $ext, strlen($bytes), hash('sha256', $bytes));
}
rev_check(rev_command([PHP_BINARY, 'scripts/refresh_exhibit_body.php', '--slug=police-murders', '--dry-run'])
    === $expected, 'V8 dry-run bytes');
echo "V8 dry-run PASS\n";

// V9 checks the SQL write sites and the seed duplicate guard.
foreach (['lib/admin', 'scripts'] as $dir) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$dir", FilesystemIterator::SKIP_DOTS)) as $file) {
        if (!$file->isFile() || $file->getPathname() === "$root/lib/admin/revisions.php") continue;
        $text = file_get_contents($file->getPathname());
        rev_check(!preg_match('/\bUPDATE\s+`?exhibits`?\s+SET\s+`?(?:title|description|html|css|js|source_name|source_url|credit_line|embed_theme_default)\b/i', $text),
            'V9 body update in ' . $file->getFilename());
    }
}
$seed = file_get_contents("$root/scripts/seed_all_exhibits.php");
rev_check(str_contains($seed, '$adminTables && in_array($field, jdv_admin_body_fields(), true)'),
    'V9 seed guard');
echo "V9 static PASS\n";

$dsn = getenv('JDV_TEST_DB');
if (!$dsn) {
    echo "INDETERMINATE: V1–V6, V8 database paths and V9 seed rerun await #67; V7 and V9 static passed.\n";
    exit(0);
}
// Only a local, explicitly named disposable database is accepted.
rev_check(preg_match('/^mysql:host=(127\.0\.0\.1|localhost);(?:port=([0-9]+);)?dbname=([a-zA-Z0-9_]*test[a-zA-Z0-9_]*)(?:;charset=utf8mb4)?$/D',
    $dsn, $parts) === 1, 'Local test database DSN required');
$db = new PDO($dsn, getenv('JDV_TEST_USER') ?: null, getenv('JDV_TEST_PASSWORD') ?: null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false,
]);
$tables = ['admin_revisions', 'admin_publishes', 'admin_drafts', 'admin_actions', 'admin_jobs'];
$check = $db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
foreach (array_merge(['exhibits'], array_map(static fn($n) => JDV_ADMIN_TABLE_PREFIX . $n, $tables)) as $name) {
    $check->execute([$name]);
    rev_check((int) $check->fetchColumn() === 0, 'Test tables already exist');
}
$tmp = sys_get_temp_dir() . '/jdv-revisions-' . bin2hex(random_bytes(8));
mkdir($tmp, 0700);
$config = "$tmp/config.php";
$prepend = "$tmp/prepend.php";
// These files contain environment lookups only.
file_put_contents($config, '<?php $p = []; preg_match(\'/^mysql:host=(127\\.0\\.0\\.1|localhost);(?:port=([0-9]+);)?dbname=([a-zA-Z0-9_]+)/\', getenv("JDV_TEST_DB"), $p); return ["host" => $p[1] . (!empty($p[2]) ? ";port=" . $p[2] : ""), "database" => $p[3], "username" => getenv("JDV_TEST_USER"), "password" => getenv("JDV_TEST_PASSWORD")];');
file_put_contents($prepend, "<?php define('JDV_ADMIN_TABLE_PREFIX', 'jdvtest_');");
$env = ['JDV_DB_CONFIG' => $config];
$run = static fn($script, ...$args) => rev_command([PHP_BINARY, '-d', "auto_prepend_file=$prepend", "scripts/$script", ...$args], $env);
$created = false;
try {
    $db->exec(file_get_contents("$root/sql/exhibits.sql"));
    $created = true;
    $run('seed_all_exhibits.php');
    // L1: the pre-migration refresh must leave the entire row unchanged.
    $db->exec("UPDATE exhibits SET html = 'legacy test' WHERE slug = 'police-murders'");
    $legacy = $db->query("SELECT * FROM exhibits WHERE slug='police-murders'")->fetch(PDO::FETCH_ASSOC);
    rev_failure([PHP_BINARY, '-d', "auto_prepend_file=$prepend", 'scripts/refresh_exhibit_body.php',
        '--slug=police-murders'], $env, 'sql/admin.sql');
    rev_check($db->query("SELECT * FROM exhibits WHERE slug='police-murders'")->fetch(PDO::FETCH_ASSOC) === $legacy,
        'L1 unchanged');
    // V9 legacy seed rerun remains unchanged.
    $db->exec("UPDATE exhibits SET title = 'legacy test' WHERE slug = 'police-murders'");
    $run('seed_all_exhibits.php');
    rev_check($db->query("SELECT title FROM exhibits WHERE slug='police-murders'")->fetchColumn() !== 'legacy test', 'V9 legacy seed');
    echo "L1 PASS\nV9 legacy seed PASS\n";
    jdv_admin_migrate($db);
    $snapshot = static fn() => $db->query("SELECT * FROM exhibits WHERE slug='police-murders'")->fetch(PDO::FETCH_ASSOC);
    $count = static fn($name) => (int) $db->query('SELECT COUNT(*) FROM ' . jdv_admin_table($name))->fetchColumn();
    rev_check(jdv_admin_import_current($db) === 6 && $count('admin_revisions') === 6
        && $count('admin_publishes') === 6, 'V1 import count');
    foreach ($db->query('SELECT * FROM exhibits')->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $pub = jdv_admin_published($db, $row['slug']);
        $rev = jdv_admin_revision($db, $row['slug'], (int) $pub['rev_id']);
        rev_check(jdv_admin_body_sha($row) === $rev['body_sha256'], 'V1 hash');
    }
    rev_check(jdv_admin_import_current($db) === 0 && $count('admin_revisions') === 6
        && $count('admin_publishes') === 6, 'V1 idempotence');
    echo "V1 PASS\n";
    $slug = 'police-murders';
    $original = $snapshot();
    $edit = array_replace($original, ['title' => 'Published test']);
    $first = jdv_admin_save_draft($db, $slug, $edit);
    $second = jdv_admin_save_draft($db, $slug, $edit, $first);
    $draft = $db->query('SELECT rev_id FROM ' . jdv_admin_table('admin_drafts') . " WHERE slug='$slug'")->fetchColumn();
    rev_check($first !== $second && $snapshot() === $original && (int)$draft === $second, 'V2 draft');
    echo "V2 PASS\n";
    $result = jdv_admin_apply_published($db, $slug);
    $after = $snapshot();
    rev_check($result['changed'] && !$result['drift'] && jdv_admin_body_sha($after) === jdv_admin_body_sha($edit), 'V3 publish');
    foreach (['updated_at', 'published', 'sort_order', 'data_path', 'slug'] as $field) {
        rev_check($after[$field] === $original[$field], 'V3 ' . $field);
    }
    echo "V3 PASS\n";
    $revisionHash = static fn() => hash('sha256', serialize($db->query('SELECT * FROM ' .
        jdv_admin_table('admin_revisions') . ' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)));
    $hash = $revisionHash();
    $result = jdv_admin_apply_published($db, $slug, null, 'revert');
    rev_check($result['changed'] && !$result['drift'] && jdv_admin_body_sha($snapshot()) === jdv_admin_body_sha($original)
        && jdv_admin_published($db, $slug)['action'] === 'revert' && $revisionHash() === $hash, 'V4 revert');
    echo "V4 PASS\n";
    rev_check(!jdv_admin_apply_published($db, $slug)['changed']
        && !jdv_admin_apply_published($db, $slug, null, 'revert')['changed'], 'V5 noop');
    echo "V5 PASS\n";
    $draftId = jdv_admin_save_draft($db, $slug, $edit);
    $before = $snapshot();
    $pubCount = $count('admin_publishes');
    try {
        jdv_admin_apply_published($db, $slug, null, 'publish', null, static function () {
            throw new RuntimeException('Injected failure');
        });
        throw new LogicException('Injection did not run');
    } catch (RuntimeException $e) {
        rev_check($e->getMessage() === 'Injected failure', 'V6 injection');
    }
    $draft = $db->query('SELECT rev_id FROM ' . jdv_admin_table('admin_drafts') . " WHERE slug='$slug'")->fetchColumn();
    rev_check($snapshot() === $before && $count('admin_publishes') === $pubCount && (int)$draft === $draftId, 'V6 rollback');
    echo "V6 PASS\n";
    $n = $count('admin_revisions');
    $run('refresh_exhibit_body.php', '--slug=police-murders');
    $pub = jdv_admin_published($db, $slug);
    $rev = jdv_admin_revision($db, $slug, (int)$pub['rev_id']);
    rev_check($count('admin_revisions') === $n + 1 && $rev['origin'] === 'repo'
        && jdv_admin_body_sha($snapshot()) === $rev['body_sha256'], 'V8 repo revision');
    echo "V8 admin PASS\n";
    echo "L2 PASS\n";
    $edit['html'] = $snapshot()['html'];
    jdv_admin_save_draft($db, $slug, $edit);
    jdv_admin_apply_published($db, $slug);
    $before = $snapshot();
    $run('seed_all_exhibits.php');
    rev_check(jdv_admin_body_sha($snapshot()) === jdv_admin_body_sha($before), 'V9 admin seed');
    echo "V9 admin seed PASS\n";

    // Simulate historical revisions that predate marker enforcement.
    $current = jdv_admin_published($db, $slug);
    $good = jdv_admin_revision($db, $slug, (int)$current['rev_id']);
    $bad = array_replace($good, ['html' => str_replace('data-jdv-plain-link', '', $good['html'])]);
    $db->beginTransaction();
    try {
        jdv_admin_lock_exhibit($db, $slug);
        $badId = jdv_admin_append_revision($db, $slug, $bad, 'admin', (int)$current['rev_id']);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    $draftTable = jdv_admin_table('admin_drafts');
    $q = $db->prepare("UPDATE $draftTable SET rev_id = ? WHERE slug = ?");
    $q->execute([$badId, $slug]);
    $refuse = static function (callable $transition, string $label) use ($snapshot, $count, $db, $draftTable, $slug) {
        $before = $snapshot();
        $pubs = $count('admin_publishes');
        $draft = $db->query("SELECT rev_id FROM $draftTable WHERE slug='$slug'")->fetchColumn();
        try {
            $transition();
        } catch (InvalidArgumentException $e) {
            rev_check(str_contains($e->getMessage(), 'data-jdv-plain-link'), "$label marker");
            rev_check($snapshot() === $before && $count('admin_publishes') === $pubs
                && $db->query("SELECT rev_id FROM $draftTable WHERE slug='$slug'")->fetchColumn() === $draft,
                "$label unchanged");
            echo "$label PASS\n";
            return;
        }
        throw new RuntimeException("$label accepted missing marker");
    };
    $refuse(static fn() => jdv_admin_apply_published($db, $slug), 'L3');
    $refuse(static fn() => jdv_admin_apply_published($db, $slug, $badId), 'L4');
    // Model a prior bad publication followed by the current good publication.
    jdv_admin_publish_record($db, $slug, $badId, 'publish');
    jdv_admin_publish_record($db, $slug, (int)$current['rev_id'], 'publish');
    $refuse(static fn() => jdv_admin_apply_published($db, $slug, null, 'revert'), 'L5');
    $goodBody = array_replace($good, ['title' => 'Marker-preserving revision']);
    $goodId = jdv_admin_save_draft($db, $slug, $goodBody);
    rev_check(jdv_admin_apply_published($db, $slug)['changed'], 'L6 draft publish');
    rev_check(jdv_admin_apply_published($db, $slug, null, 'revert')['changed'], 'L6 revert');
    rev_check(jdv_admin_apply_published($db, $slug, $goodId)['changed'], 'L6 named publish');
    echo "L6 PASS\n";

} finally {
    if ($created) {
        foreach ($tables as $name) $db->exec('DROP TABLE IF EXISTS ' . jdv_admin_table($name));
        $db->exec('DROP TABLE IF EXISTS exhibits');
    }
    unlink($config);
    unlink($prepend);
    rmdir($tmp);
}
