<?php
declare(strict_types=1);

define('JDV_ADMIN_TABLE_PREFIX', 'jdvtest_');
require_once __DIR__ . '/../lib/admin/bootstrap.php';

function store_check(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException($label);
}

$dsn = getenv('JDV_TEST_DB');
if ($dsn === false || $dsn === '') {
    echo "SKIPPED: no test database\n";
    exit(0);
}
$db = new PDO($dsn, getenv('JDV_TEST_USER') ?: null, getenv('JDV_TEST_PASSWORD') ?: null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false,
]);
store_check($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql', 'MySQL required');
$names = ['admin_revisions', 'admin_publishes', 'admin_drafts', 'admin_actions', 'admin_jobs'];
// Never drop existing tables, even on a misconfigured test connection.
foreach ($names as $name) {
    $q = $db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $q->execute([JDV_ADMIN_TABLE_PREFIX . $name]);
    store_check((int)$q->fetchColumn() === 0, 'Test tables already exist');
}

try {
    $first = jdv_admin_migrate($db);
    $second = jdv_admin_migrate($db);
    store_check(count($first) === 5 && count(array_filter($first, static fn($s) => str_ends_with($s, ': created'))) === 5, 'S1 create');
    store_check(count(array_filter($second, static fn($s) => str_ends_with($s, ': exists'))) === 5, 'S1 repeat');
    echo "S1 PASS\n";
    $expected = [
        'admin_revisions' => ['id'=>'bigint unsigned','slug'=>'varchar(100)','rev_no'=>'int unsigned','parent_id'=>'bigint unsigned',
            'origin'=>"enum('seed','repo','admin')",'title'=>'varchar(255)','description'=>'text','html'=>'mediumtext',
            'css'=>'mediumtext','js'=>'mediumtext','source_name'=>'varchar(255)','source_url'=>'varchar(500)',
            'credit_line'=>'varchar(500)','embed_theme_default'=>'varchar(20)','body_sha256'=>'char(64)','note'=>'varchar(255)','created_at'=>'datetime'],
        'admin_publishes' => ['id'=>'bigint unsigned','slug'=>'varchar(100)','rev_id'=>'bigint unsigned','action'=>"enum('import','publish','revert')",'published_at'=>'datetime'],
        'admin_drafts' => ['slug'=>'varchar(100)','rev_id'=>'bigint unsigned','updated_at'=>'datetime'],
        'admin_actions' => ['id'=>'bigint unsigned','at'=>'datetime','actor'=>"enum('owner','system')",'action'=>'varchar(40)',
            'slug'=>'varchar(100)','target'=>'varchar(120)','result'=>"enum('ok','noop','fail')",'detail'=>'varchar(300)'],
        'admin_jobs' => ['id'=>'bigint unsigned','slug'=>'varchar(100)','kind'=>'varchar(20)',
            'state'=>"enum('queued','running','ok','failed','locked')",'route'=>"enum('r1','r3')",
            'requested_at'=>'datetime','started_at'=>'datetime','finished_at'=>'datetime','exit_code'=>'smallint','summary'=>'varchar(300)'],
    ];
    foreach ($expected as $name => $columns) {
        $q = $db->prepare('SELECT column_name, column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ?');
        $q->execute([JDV_ADMIN_TABLE_PREFIX . $name]);
        $actual = [];
        foreach ($q->fetchAll(PDO::FETCH_NUM) as [$key, $type]) {
            $actual[$key] = preg_replace('/\b(bigint|int|smallint)\(\d+\)/', '$1', $type);
        }
        ksort($actual);
        ksort($columns);
        store_check($actual === $columns, 'S2 ' . $name);
    }
    echo "S2 PASS\n";
    foreach (['lib', 'scripts'] as $dir) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../' . $dir, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file->isFile()) continue;
            $text = file_get_contents($file->getPathname());
            store_check(!preg_match('/\b(?:UPDATE\s+|DELETE\s+FROM\s+)`?(?:jdvtest_)?admin_(?:revisions|publishes|actions)\b/i', $text), 'S3 append only');
        }
    }
    echo "S3 PASS\n";
    for ($i = 0; $i < 51; $i++) {
        jdv_admin_action_result($db, $i === 50, 'owner', 'draft', 'test-slug', (string)$i);
    }
    $rows = jdv_admin_actions_page($db, 1);
    $next = jdv_admin_actions_page($db, 2);
    store_check(count($rows) === 50 && count($next) === 1 && $rows[0]['result'] === 'noop'
        && $rows[0]['target'] === '50' && $next[0]['target'] === '0', 'S4 paging and noop');
    echo "S4 PASS\n";
    $rejected = false;
    try {
        jdv_admin_action($db, 'owner', 'login', 'fail', null, null, 'password=secret');
    } catch (InvalidArgumentException) { $rejected = true; }
    store_check($rejected, 'S5 reject sensitive detail');
    echo "S5 PASS\n";
    $fields = array_fill_keys(['title','description','html','css','js','source_name','source_url','credit_line','embed_theme_default'], 'a');
    $sha = jdv_admin_body_sha($fields);
    store_check($sha === jdv_admin_body_sha($fields), 'S6 stable');
    foreach ($fields as $key => $value) {
        $changed = $fields;
        $changed[$key] = 'ab';
        store_check($sha !== jdv_admin_body_sha($changed), 'S6 field ' . $key);
    }
    echo "S6 PASS\n";
    $auth = file_get_contents(__DIR__ . '/../lib/admin/auth.php');
    foreach (['login', 'logout', 'lockout'] as $event) {
        store_check(substr_count($auth, "jdv_admin_audit('$event')") === 1, 'S7 hook ' . $event);
        jdv_admin_audit($event, $db);
    }
    $table = jdv_admin_table('admin_actions');
    $events = $db->query("SELECT action FROM $table ORDER BY id DESC LIMIT 3")->fetchAll(PDO::FETCH_COLUMN);
    store_check($events === ['lockout', 'logout', 'login'], 'S7 audit rows');
    echo "S7 PASS (hooks and audit inserts)\n";
} finally {
    foreach ($names as $name) $db->exec('DROP TABLE IF EXISTS ' . jdv_admin_table($name));
}
