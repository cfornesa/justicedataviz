<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/admin/revisions.php';

function edit_check(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException($label);
}

function edit_command(array $args, ?array $env = null): string
{
    $proc = proc_open($args, [0=>['pipe','r'], 1=>['pipe','w'], 2=>['pipe','w']], $pipes, dirname(__DIR__), $env);
    edit_check(is_resource($proc), 'Cannot start command');
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    edit_check(proc_close($proc) === 0, 'Child command failed: ' . $err);
    return $out;
}

$root = dirname(__DIR__);
$outside = array_filter(explode("\n", trim(edit_command(['git', 'diff', '--name-only', 'main', '--', 'lib/', ':!lib/query/police-murders.php']))),
    static fn($p) => $p !== '' && !str_starts_with($p, 'lib/admin/'));
if (trim(edit_command(['git', 'diff', '--name-only', '4c564a61a30d8e7f49b301a41c8973bf3c18247d', '--', 'public/index.php'])) !== '') $outside[] = 'public/index.php';
$queryBase = edit_command(['git', 'show', '7e209970a12b7f26577578bbec1ddee5d6f9894a:lib/query/police-murders.php']);
$oldQueryRule = <<<'RULE'
    $literal = $field === 'name' ? 'Name withheld by police' : ($field === 'race' ? 'Unknown race' : null);
    return $literal !== null && ($value === '' || $value === $literal) ? 'Withheld/Unknown' : $value;
RULE;
$newQueryRule = <<<'RULE'
    $literals = $field === 'name' ? ['Name withheld by police', 'Name withheld by polce'] : ($field === 'race' ? ['Unknown race'] : null);
    return $literals !== null && ($value === '' || in_array($value, $literals, true)) ? 'Withheld/Unknown' : $value;
RULE;
$queryBase = str_replace($oldQueryRule, $newQueryRule, $queryBase, $ruleCount);
edit_check($ruleCount === 1, 'E9 query rule base');
if ($queryBase !== file_get_contents($root . '/lib/query/police-murders.php')) $outside[] = 'lib/query/police-murders.php';
edit_check(!$outside, 'E9 public changes: ' . implode(', ', $outside));
echo "E9 PASS\n";

$sample = ['title'=>'Title', 'description'=>'Description', 'html'=>'<div id="mount">x</div>',
    'css'=>'body{}', 'js'=>'void 0;', 'source_name'=>'Source', 'source_url'=>'https://example.org',
    'credit_line'=>'Credit', 'embed_theme_default'=>'dark'];
foreach (['title'=>'title: required', 'source_url'=>'source_url:', 'embed_theme_default'=>'embed_theme_default:',
          'html'=>'Missing marker: id=mount'] as $field => $reason) {
    $bad = $sample;
    $bad[$field] = $field === 'html' ? '<p>missing</p>' : '';
    try {
        jdv_admin_validate_body($bad, $sample['html']);
        throw new LogicException('E7 accepted ' . $field);
    } catch (InvalidArgumentException $e) {
        edit_check(str_contains($e->getMessage(), $reason), 'E7 reason ' . $field);
    }
}
echo "E7 validation PASS\n";

// E10: run the editor script against forms whose `action` property is shadowed by a control named
// "action", as a browser shadows it. It must still post to the form's action attribute.
function edit_guard_run(string $script): string
{
    $harness = <<<'JS'
const sent = [];
let written = 0;
const forms = ['editor', 'edit-confirm'].map(id => {
    const error = {textContent: ''};
    return {id, error, inert: false,
        action: {toString: () => '[object RadioNodeList]'},
        getAttribute: name => name === 'action' ? '/owner-admin/' : null,
        querySelector: () => error,
        addEventListener(type, fn) { this.submit_ = fn; }};
});
global.document = {querySelectorAll: () => forms, getElementById: () => null, addEventListener() {},
    open() {}, write() { written++; }, close() {}};
global.FormData = class { constructor() { this.pairs = []; } set() {} [Symbol.iterator]() { return this.pairs[Symbol.iterator](); } };
global.URLSearchParams = class { constructor() {} };
let status = 200;
global.fetch = async url => { sent.push(String(url)); return {status, ok: status === 200, text: async () => ''}; };
eval(require('fs').readFileSync(0, 'utf8'));
(async () => {
    const press = form => form.submit_({preventDefault() {}, submitter: {name: 'action', value: 'publish'}});
    for (const form of forms) await press(form);
    status = 404;
    await press(forms[0]);
    console.log(JSON.stringify({sent, written, message: forms[0].error.textContent}));
})();
JS;
    $proc = @proc_open(['node', '-e', $harness], [0=>['pipe','r'], 1=>['pipe','w'], 2=>['pipe','w']], $pipes);
    if (!is_resource($proc)) return '';
    fwrite($pipes[0], preg_replace('~^\s*<script>|</script>\s*$~', '', $script));
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return proc_close($proc) === 0 ? trim((string)$out) : '';
}
require_once $root . '/lib/admin/edit.php';
if (trim((string)@shell_exec('command -v node')) === '') {
    echo "E10 not run: node is not installed\n";
} else {
    $guard = json_decode(edit_guard_run(jdv_admin_edit_guard()), true);
    $message = (string)($guard['message'] ?? '');
    unset($guard['message']);
    edit_check($guard === ['sent'=>array_fill(0, 3, '/owner-admin/'), 'written'=>2],
        'E10 editor script posts to the form action: ' . json_encode($guard));
    echo "E10 PASS\n";
    // E11: an open page cannot retry after sign-in (its form token is stale), so the message must not say to.
    edit_check(str_starts_with($message, 'Your session may have expired. Your text is still here.')
        && !preg_match('/retry|try again/i', $message), 'E11 no retry promise: ' . $message);
    foreach (['/copy/i', '~/owner-admin/~', '/reload/i', '/paste/i'] as $part)
        edit_check(preg_match($part, $message) === 1, "E11 missing $part: $message");
    echo "E11 PASS\n";
}

$dsn = getenv('JDV_TEST_DB');
if (!$dsn) {
    echo "INDETERMINATE: E1–E6, E7 form and E8 require a disposable database; E9 and E7 validation passed.\n";
    exit(0);
}
edit_check(preg_match('/^mysql:host=(127\.0\.0\.1|localhost);(?:port=([0-9]+);)?dbname=([a-zA-Z0-9_]*test[a-zA-Z0-9_]*)(?:;charset=utf8mb4)?$/D',
    $dsn, $parts) === 1, 'Local test database DSN required');
$db = new PDO($dsn, getenv('JDV_TEST_USER') ?: null, getenv('JDV_TEST_PASSWORD') ?: null, [
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES=>false,
]);
edit_check((int)$db->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn() === 0,
    'Disposable database must be empty');
$tmp = sys_get_temp_dir() . '/jdv-edit-' . bin2hex(random_bytes(8));
mkdir($tmp, 0700);
$config = "$tmp/config.php";
file_put_contents("$tmp/clock", (string)time());
file_put_contents($config, <<<'CONFIG'
<?php
return [
    'host'=>getenv('JDV_EDIT_HOST'), 'database'=>getenv('JDV_EDIT_DATABASE'),
    'username'=>getenv('JDV_TEST_USER'), 'password'=>getenv('JDV_TEST_PASSWORD'),
    'admin'=>['password_hash'=>getenv('JDV_EDIT_HASH'), 'code_root'=>getenv('JDV_EDIT_ROOT'),
        'clock'=>static fn(): int => (int)file_get_contents(getenv('JDV_EDIT_ROOT') . '/clock'),
        'data_dir'=>getenv('JDV_EDIT_ROOT'), 'pending_dir'=>getenv('JDV_EDIT_ROOT'), 'php_binary'=>PHP_BINARY],
];
CONFIG);
$password = bin2hex(random_bytes(20));
$env = array_merge(getenv(), ['JDV_DB_CONFIG'=>$config, 'JDV_EDIT_ROOT'=>$tmp,
    'JDV_EDIT_HOST'=>$parts[1] . (!empty($parts[2]) ? ';port=' . $parts[2] : ''),
    'JDV_EDIT_DATABASE'=>$parts[3], 'JDV_EDIT_HASH'=>password_hash($password, PASSWORD_DEFAULT)]);
$proc = null;
$created = false;
try {
    $db->exec(file_get_contents("$root/sql/exhibits.sql"));
    $created = true;
    edit_command([PHP_BINARY, 'scripts/seed_all_exhibits.php'], $env);
    jdv_admin_migrate($db);
    edit_check(jdv_admin_import_current($db) === 6, 'Import');
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    edit_check($socket !== false, 'Free port');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $proc = proc_open([PHP_BINARY, '-d', 'display_errors=0', '-S', $address, '-t', 'public'],
        [0=>['pipe','r'], 1=>['file',"$tmp/server.log",'a'], 2=>['file',"$tmp/server.log",'a']], $pipes, $root, $env);
    edit_check(is_resource($proc), 'Server start');
    fclose($pipes[0]);
    for ($i = 0; $i < 150; $i++) {
        $probe = @stream_socket_client("tcp://$address", $errno, $errstr, 0.1);
        if ($probe !== false) { fclose($probe); break; }
        usleep(20000);
    }
    $request = static function(string $path, ?array $post = null, string $cookie = '') use ($address): array {
        $headers = [];
        if ($cookie !== '') $headers[] = 'Cookie: ' . $cookie;
        if ($post !== null) {
            $headers[] = 'Origin: http://' . $address;
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }
        $context = stream_context_create(['http'=>['method'=>$post === null ? 'GET' : 'POST',
            'header'=>implode("\r\n", $headers), 'content'=>$post === null ? '' : http_build_query($post),
            'ignore_errors'=>true, 'follow_location'=>0, 'timeout'=>10]]);
        $body = file_get_contents('http://' . $address . $path, false, $context);
        preg_match('/\s(\d{3})\s/', $http_response_header[0] ?? '', $m);
        return [(int)($m[1] ?? 0), $body === false ? '' : $body, $http_response_header ?? []];
    };
    $token = static function(string $html, string $name = 'csrf'): string {
        edit_check(preg_match('/name="' . $name . '" value="([a-f0-9]+)"/', $html, $m) === 1, 'Missing token ' . $name);
        return $m[1];
    };
    $slug = 'police-murders';
    $url = '/' . $slug;
    $before = $request($url);
    $again = $request($url);
    edit_check($before[0] === 200 && $again[0] === 200, 'E4 public status');
    if ($before[1] !== $again[1]) {
        $a = $before[1]; $b = $again[1]; $offset = 0;
        while ($offset < min(strlen($a), strlen($b)) && $a[$offset] === $b[$offset]) $offset++;
        throw new RuntimeException('E4 FAIL: first differing byte ' . $offset . '; lengths ' . strlen($a) . '/' . strlen($b)
            . '; normalization requires ruling');
    }
    echo "E4 PASS\n";
    $home = $request('/')[1];
    $sources = $request('/sources')[1];
    foreach (['edit', 'history'] as $view) {
        $res = $request('/owner-admin/?v=' . $view . '&slug=' . $slug);
        edit_check($res[0] === 404 && str_contains($res[1], '404 — Not Found'), 'E8 GET ' . $view);
    }
    foreach (['save_draft','publish','revert','discard_draft','publish_revision'] as $action) {
        edit_check($request('/owner-admin/', ['action'=>$action,'slug'=>$slug])[0] === 404, 'E8 POST ' . $action);
    }
    echo "E8 PASS\n";
    [$status, $login, $headers] = $request('/owner-admin/');
    edit_check($status === 200, 'Login form');
    $cookieFrom = static function(array $headers): string {
        foreach ($headers as $h) if (preg_match('/^Set-Cookie: (jdv_admin=[^;]+)/i', $h, $m)) return $m[1];
        throw new RuntimeException('Session cookie missing');
    };
    $cookie = $cookieFrom($headers);
    [$status, $signed, $headers] = $request('/owner-admin/', ['action'=>'login','csrf'=>$token($login),'password'=>$password], $cookie);
    edit_check($status === 200, 'Login');
    $cookie = $cookieFrom($headers);
    $csrf = $token($signed);
    $post = static fn(array $data) => $request('/owner-admin/', $data + ['csrf'=>$csrf,'slug'=>$slug], $cookie);
    $original = $db->query("SELECT * FROM exhibits WHERE slug = 'police-murders'")->fetch();
    $body = array_intersect_key($original, array_flip(jdv_admin_body_fields()));
    $body['title'] = 'Edited title for test';
    $body['description'] = 'Edited description for test';
    $body['html'] .= "\n</textarea><script>window.jdvTest = 1;</script>";
    $body['css'] .= "\n/* test CSS */";
    $body['js'] .= "\n// test JS";
    [$status, $form] = $post(['action'=>'save_draft'] + $body);
    edit_check($status === 200 && str_contains($form, 'Draft saved; the public page has not changed')
        && str_contains($form, 'Changed fields:') && str_contains($form, 'SHA-256'), 'E1 save');
    edit_check($request($url)[1] === $before[1] && $request('/')[1] === $home
        && $request('/sources')[1] === $sources, 'E1 public bytes');
    echo "E1 PASS\n";
    $actions = jdv_admin_table('admin_actions');
    $audit = static fn() => $db->query("SELECT action, result FROM $actions ORDER BY id DESC LIMIT 1")->fetch();
    $auditCount = static fn() => (int)$db->query("SELECT COUNT(*) FROM $actions")->fetchColumn();
    $n = $auditCount();
    edit_check($post(['action'=>'save_draft'] + $body)[0] === 200 && $auditCount() === $n + 1
        && $audit() === ['action'=>'draft','result'=>'noop'], 'Repeated save audit');
    $editView = $request('/owner-admin/?v=edit&slug=' . $slug, null, $cookie);
    edit_check($editView[0] === 200 && str_contains($editView[1], 'History')
        && str_contains($editView[1], htmlspecialchars($body['html'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')),
        'Draft edit view');

    edit_check(str_contains($form, htmlspecialchars($body['html'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))
        && !str_contains($form, '</textarea><script>window.jdvTest'), 'E6 escaped form');
    echo "E6 form PASS\n";
    $draft = $db->query('SELECT rev_id FROM ' . jdv_admin_table('admin_drafts') . " WHERE slug = 'police-murders'")->fetchColumn();
    $revision = jdv_admin_revision($db, $slug, (int)$draft);
    $n = $auditCount();
    [$status, $confirm] = $post(['action'=>'publish'] + $body);
    edit_check($status === 200 && str_contains($confirm, 'Confirm Publish') && str_contains($confirm, 'Draft revision')
        && $request($url)[1] === $before[1] && $auditCount() === $n, 'E5 first step');
    $confirmToken = $token($confirm, 'confirm_csrf');
    edit_check($post(['action'=>'publish','confirm_csrf'=>$confirmToken])[0] === 200, 'E2 confirm publish');
    edit_check($auditCount() === $n + 1 && $audit() === ['action'=>'publish','result'=>'ok'], 'Publish audit');
    $after = $request($url)[1];
    $live = $db->query("SELECT * FROM exhibits WHERE slug = 'police-murders'")->fetch();
    foreach (['html','css','js'] as $f) {
        if ($live[$f] !== $body[$f]) throw new RuntimeException('E2 stored mismatch ' . $f . ' ' . strlen($live[$f]) . '/' . strlen($body[$f]));
    }
    if ($after === $before[1]) throw new RuntimeException('E2 unchanged page');
    foreach (['html'=>"\n" . $body['html'] . "\n  </main>",
        'css'=>"  <style>\n" . $body['css'] . "\n  </style>",
        'js'=>"  <script type=\"module\">\n" . $body['js'] . "\n  </script>"] as $field=>$needle) {
        edit_check(str_contains($after, $needle), 'E2 exact ' . $field);
    }
    edit_check($after !== $before[1] && str_contains($after, "\n" . $body['html'] . "\n  </main>")
        && str_contains($after, "  <style>\n" . $body['css'] . "\n  </style>")
        && str_contains($after, "  <script type=\"module\">\n" . $body['js'] . "\n  </script>"),
        'E2 exact body bytes');
    echo "E6 page PASS\n";
    foreach ([['/', $home], ['/sources', $sources]] as [$path, $old]) {
        $expected = str_replace([htmlspecialchars($original['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars($original['description'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')],
            [$body['title'], $body['description']], $old);
        edit_check($request($path)[1] === $expected, 'E2 ' . $path . ' bytes');
    }
    echo "E2 PASS\n";
    edit_check($post(['action'=>'publish','confirm_csrf'=>$confirmToken])[0] === 404 && $request($url)[1] === $after,
        'E5 replay');
    echo "E5 PASS\n";
    [$status, $confirm] = $post(['action'=>'revert']);
    edit_check($status === 200 && $request($url)[1] === $after, 'E3 first step');
    edit_check($post(['action'=>'revert','confirm_csrf'=>$token($confirm, 'confirm_csrf')])[0] === 200
        && $request($url)[1] === $before[1] && $request('/')[1] === $home
        && $request('/sources')[1] === $sources, 'E3 exact revert');
    echo "E3 PASS\n";
    [$status, $form] = $post(['action'=>'save_draft'] + array_replace($body, ['source_url'=>'ftp://example.org']));
    edit_check($status === 200 && str_contains($form, 'source_url: http or https required')
        && str_contains($form, 'ftp://example.org') && str_contains($form, 'Edited title for test'), 'E7 form');
    echo "E7 form PASS\n";
    [$status] = $post(['action'=>'save_draft'] + $body);
    edit_check($status === 200, 'Discard setup');
    $id = (int)$db->query('SELECT rev_id FROM ' . jdv_admin_table('admin_drafts') . " WHERE slug = 'police-murders'")->fetchColumn();
    edit_check($post(['action'=>'discard_draft'])[0] === 200, 'Discard');
    $n = $auditCount();
    edit_check($post(['action'=>'discard_draft'])[0] === 200 && $auditCount() === $n + 1
        && $audit() === ['action'=>'draft','result'=>'noop'], 'Repeated discard audit');
    $pointer = $db->query('SELECT rev_id FROM ' . jdv_admin_table('admin_drafts') . " WHERE slug = 'police-murders'")->fetchColumn();
    edit_check($pointer === null && (int)jdv_admin_revision($db, $slug, $id)['id'] === $id
        && $request($url)[1] === $before[1] && !jdv_admin_discard_draft($db, $slug), 'Discard pointer/history/bytes/noop');
    $history = $request('/owner-admin/?v=history&slug=' . $slug, null, $cookie);
    edit_check($history[0] === 200 && str_contains($history[1], 'Publish this revision')
        && str_contains($history[1], substr($revision['body_sha256'], 0, 12)), 'History');
    [$status, $confirm] = $post(['action'=>'publish_revision','revision_id'=>(string)$id]);
    edit_check($status === 200 && $request($url)[1] === $before[1], 'History first step');
    [$status, $response] = $post(['action'=>'publish_revision','revision_id'=>(string)$id,
        'confirm_csrf'=>$token($confirm, 'confirm_csrf')]);
    edit_check($status === 200, 'History publish status ' . $status);
    $historyBytes = $request($url)[1];
    if ($historyBytes !== $after) {
        $offset = 0;
        while ($offset < min(strlen($historyBytes), strlen($after)) && $historyBytes[$offset] === $after[$offset]) $offset++;
        throw new RuntimeException('History publish bytes offset ' . $offset . ' lengths ' . strlen($historyBytes)
            . '/' . strlen($after) . ' result ' . (str_contains($response, 'Publication updated.') ? 'updated' : 'other'));
    }
    echo "Discard and history PASS\n";
    // Simulate a historical draft made before marker enforcement.
    $published = jdv_admin_published($db, $slug);
    $good = jdv_admin_revision($db, $slug, (int)$published['rev_id']);
    $bad = array_replace($good, ['html'=>str_replace('data-jdv-plain-link', '', $good['html'])]);
    $db->beginTransaction();
    try {
        jdv_admin_lock_exhibit($db, $slug);
        $badId = jdv_admin_append_revision($db, $slug, $bad, 'admin', (int)$published['rev_id']);
        $draftTable = jdv_admin_table('admin_drafts');
        $q = $db->prepare("INSERT INTO $draftTable (slug, rev_id, updated_at) VALUES (?, ?, UTC_TIMESTAMP())
            ON DUPLICATE KEY UPDATE rev_id = VALUES(rev_id), updated_at = UTC_TIMESTAMP()");
        $q->execute([$slug, $badId]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    $liveBefore = $db->query("SELECT * FROM exhibits WHERE slug = 'police-murders'")->fetch();
    [$status, $confirm] = $post(['action'=>'publish_revision','revision_id'=>(string)$badId]);
    edit_check($status === 200, 'L3 screen confirmation');
    [$status, $response] = $post(['action'=>'publish_revision','revision_id'=>(string)$badId, 'confirm_csrf'=>$token($confirm, 'confirm_csrf')]);
    edit_check($status === 200 && str_contains($response, '<p role="alert">Missing marker: data-jdv-plain-link</p>')
        && !str_contains($response, 'Publication could not be updated.'), 'L3 screen named refusal');
    edit_check($db->query("SELECT * FROM exhibits WHERE slug = 'police-murders'")->fetch() === $liveBefore
        && jdv_admin_published($db, $slug) === $published, 'L3 screen unchanged');
    echo "L3 screen PASS\n";
    jdv_admin_discard_draft($db, $slug);
    // Publish directly from the editor, including browser textarea line endings.
    $typed = array_intersect_key($liveBefore, array_flip(jdv_admin_body_fields()));
    $typed['title'] = 'Direct publish test';
    $typed['description'] .= "\nSecond line";
    $wire = array_map(static fn($v) => str_replace("\n", "\r\n", str_replace("\r\n", "\n", $v)), $typed);
    $n = (int)$db->query('SELECT COUNT(*) FROM ' . jdv_admin_table('admin_revisions'))->fetchColumn();
    [$status, $confirm] = $post(['action'=>'publish'] + $wire);
    edit_check($status === 200 && str_contains($confirm, 'Confirm Publish'), 'Direct publish confirmation');
    edit_check($post(['action'=>'publish','confirm_csrf'=>$token($confirm, 'confirm_csrf')])[0] === 200, 'Direct confirm');
    edit_check(str_contains($request($url)[1], 'Direct publish test'), 'Typed text serves');
    $count = static fn() => (int)$db->query('SELECT COUNT(*) FROM ' . jdv_admin_table('admin_revisions'))->fetchColumn();
    edit_check($count() === $n + 1, 'One revision');
    [$status, $form] = $post(['action'=>'publish'] + $wire);
    edit_check($status === 200 && str_contains($form, 'Already published.') && $count() === $n + 1, 'Unchanged publish');
    $bad = array_replace($typed, ['source_url'=>'ftp://example.org']);
    [$status, $form] = $post(['action'=>'publish'] + $bad);
    edit_check($status === 200 && str_contains($form, 'source_url: http or https required')
        && str_contains($form, 'ftp://example.org') && $count() === $n + 1, 'Invalid publish retained');
    foreach (['revert','discard_draft'] as $action) {
        [$status, $form] = $post(['action'=>$action] + array_replace($typed, ['title'=>'Unsaved test']));
        edit_check($status === 200 && str_contains($form, 'Unsaved changes kept') && str_contains($form, 'Unsaved test'), 'Retain ' . $action);
    }
    [$status, $confirm] = $post(['action'=>'publish'] + array_replace($typed, ['title'=>'Pending timeout test']));
    edit_check($status === 200 && str_contains($confirm, 'Pending timeout test'), 'Timeout confirmation retains text');
    $ct = $token($confirm, 'confirm_csrf');
    $beforeTimeout = $request($url)[1];
    $auditBefore = $auditCount();
    file_put_contents("$tmp/clock", (string)((int)file_get_contents("$tmp/clock") + 1800));
    edit_check($post(['action'=>'publish','confirm_csrf'=>$ct])[0] === 404, 'Expired confirmation');
    edit_check($post(['action'=>'publish'] + $typed)[0] === 404
        && $request($url)[1] === $beforeTimeout && $auditCount() === $auditBefore, 'Expired publish side effects');
    // Start a fresh session, then expire it before the initial Publish.
    [, $login, $headers] = $request('/owner-admin/');
    $freshCookie = $cookieFrom($headers);
    [, $signed, $headers] = $request('/owner-admin/', ['action'=>'login','csrf'=>$token($login),'password'=>$password], $freshCookie);
    $freshCookie = $cookieFrom($headers);
    $freshCsrf = $token($signed);
    $auditBefore = $auditCount();
    file_put_contents("$tmp/clock", (string)((int)file_get_contents("$tmp/clock") + 1800));
    edit_check($request('/owner-admin/', ['action'=>'publish','slug'=>$slug,'csrf'=>$freshCsrf] + $typed, $freshCookie)[0] === 404
        && $request($url)[1] === $beforeTimeout && $auditCount() === $auditBefore, 'Expired initial publish');
    echo "Direct publish, validation, retention and expiry PASS\n";
    foreach (['/government-killings','/gaza','/media-mentions','/ice','/incarceration',
              '/police-murders?view=plain','/police-murders/embed'] as $path) {
        edit_check($request($path)[0] === 200, 'Public route ' . $path);
    }
    $query = $request('/api/query.php?exhibit=police-murders');
    edit_check($query[0] === 200 && is_array(json_decode($query[1], true)), 'Public query endpoint');
    echo "Public route smoke PASS\n";
} finally {
    if (is_resource($proc)) { proc_terminate($proc); proc_close($proc); }
    if ($created) {
        foreach (['admin_revisions','admin_publishes','admin_drafts','admin_actions','admin_jobs'] as $name) {
            $db->exec('DROP TABLE IF EXISTS ' . jdv_admin_table($name));
        }
        $db->exec('DROP TABLE IF EXISTS exhibits');
    }
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        if ($file->isDir()) rmdir($file->getPathname());
        else unlink($file->getPathname());
    }
    rmdir($tmp);
}
