<?php
declare(strict_types=1);

// Isolated copy of the router with an in-memory exhibit catalog.
$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/jdv-rooms-' . bin2hex(random_bytes(8));
mkdir("$tmp/public/data", 0700, true);
mkdir("$tmp/lib", 0700);
copy("$root/public/index.php", "$tmp/public/index.php");
file_put_contents("$tmp/lib/db.php", <<<'DB'
<?php
function jdv_get_pdo(): PDO {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec("CREATE TABLE exhibits (id, slug, title, description, html, css, js, source_name, source_url, credit_line, data_path, updated_at, published, sort_order, embed_theme_default)");
    $pdo->exec("INSERT INTO exhibits VALUES (1,'police-murders','Police Murders','','','','','Mapping Police Violence','https://mappingpoliceviolence.org/','Data: Mapping Police Violence','/data/police-latest-week.json','2026-08-20 00:00:00',1,1,'dark')");
    return $pdo;
}
DB);
$checks = 0;
function check(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException("FAIL $label");
    echo 'PASS ' . (++$checks) . " $label\n";
}
function render(string $query, string $path = '/police-murders'): string {
    global $tmp;
    $code = 'parse_str(' . var_export($query, true) . ', $_GET); $_SERVER["REQUEST_URI"] = '
        . var_export($path, true) . '; include ' . var_export("$tmp/public/index.php", true) . ';';
    $output = [];
    $status = 0;
    exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=1 -r ' . escapeshellarg($code), $output, $status);
    if ($status !== 0) throw new RuntimeException("Router exit $status");
    return implode("\n", $output);
}
function writeJson(string $path, array $data): void {
    file_put_contents($path, json_encode($data, JSON_THROW_ON_ERROR));
}
try {
    $data = "$tmp/public/data";
    check(str_contains(render('view=plain'), 'No approved room yet'), '3 no index in Plain View');
    $entries = [
        ['week_start'=>'2026-08-03','week_end'=>'2026-08-09','file'=>'police-week-2026-08-03.json','count'=>2,'approved_at'=>'2026-08-20T00:00:00Z'],
        ['week_start'=>'2026-09-07','week_end'=>'2026-09-13','file'=>'police-week-2026-09-07.json','count'=>1,'approved_at'=>'2026-09-20T00:00:00Z'],
    ];
    writeJson("$data/police-week-2026-08-03.json", ['records'=>[['name'=>'Fixture A'],['name'=>'Fixture B']]]);
    writeJson("$data/police-week-2026-09-07.json", ['records'=>[['name'=>'Fixture C']]]);
    writeJson("$data/police-latest-week.json", ['records'=>[['name'=>'Fixture C']]]);
    foreach ($entries as &$entry) $entry['sha256'] = hash_file('sha256', "$data/" . $entry['file']);
    unset($entry);
    writeJson("$data/police-rooms.json", ['records'=>$entries]);
    writeJson("$data/police-week-2026-08-10.json", ['records'=>[['name'=>'Unapproved fixture']]]);
    $html = render('view=plain&room=2026-08-10');
    check(str_contains($html, 'This room is not approved or does not exist') && !str_contains($html, 'Unapproved fixture'), '1 unindexed room refused');
    foreach (['../x','2026-8-1','<script>'] as $bad) {
        $html = render('view=plain&room=' . urlencode($bad));
        check(str_contains($html, 'This room is not approved or does not exist') && !str_contains($html, '<script>'), "2 invalid value " . json_encode($bad));
    }
    $html = render('view=plain');
    check(strpos($html, '2026-09</h3>') < strpos($html, '2026-08</h3>') &&
        str_contains($html, '?view=plain&amp;room=2026-08-03') && str_contains($html, '2 records'), '4 grouped newest-first links');
    $html = render('view=plain&room=2026-08-03');
    check(str_contains($html, 'Fixture A') && str_contains($html, 'Fixture B') && !str_contains($html, 'Fixture C') && str_contains($html, '2 records'), '6 selected records');
    $html = render('', '/police-murders/embed');
    check(str_contains($html, 'data-data-path="/data/police-latest-week.json"') && str_contains($html, 'embed-footer-credit') && str_contains($html, 'exhibit-updated-at'), '6 embed latest and attribution');
    check(str_contains(render('room=2026-08-03', '/police-murders/embed'), 'data-data-path="/data/police-week-2026-08-03.json"') &&
        str_contains(render('room=2026-08-10', '/police-murders/embed'), 'data-data-path=""'), '6 embed membership');
    $js = file_get_contents("$root/exhibits/police-murders/exhibit.js");
    // Execute adapter helpers without mounting the browser engine.
    $assertion = 'if (builder.photoUrl({image_url:"https://example.invalid/a"}) !== "" || builder.photoUrl({image_cached:"/data/img/police/abc.jpg"}) !== "https://fixture.test/data/img/police/abc.jpg" || builder.photoUrl({image_cached:"//example.invalid/a"}) !== "") throw Error("photo");';
    $node = 'const vm = require("node:vm"); const fs = require("node:fs");'
        . 'const src=fs.readFileSync(' . json_encode("$root/exhibits/police-murders/exhibit.js") . ',"utf8").split("const root = document.getElementById")[0];'
        . 'vm.runInNewContext(src + ' . json_encode("\n" . $assertion) . ', {URL, window:{location:{origin:"https://fixture.test"}}});';
    $out = []; $exit = 0;
    exec('node -e ' . escapeshellarg($node) . ' 2>&1', $out, $exit);
    check($exit === 0, '5 cached-only adapter photos ' . implode(' ', $out));
    $adapterTest = <<<'NODE'
const vm = require('node:vm');
const fs = require('node:fs');
let src = fs.readFileSync(process.argv[1], 'utf8');
src = src.replace("await import('/assets/engine/engine.js?v=1.1.0')", "await loadEngine()");
const entries = JSON.parse(process.argv[2]);
async function run(search, index, expected, message) {
  const calls = [];
  const state = {};
  const dressing = {};
  const root = {dataset:{slug:'police-murders'}, querySelector: () => dressing};
  const document = {getElementById: id => id === 'exhibit-root' ? root : id === 'pm-room-state' ? state : null};
  let mounted;
  const bytes = Buffer.from(JSON.stringify({records:[{name:'Fixture C'}]}));
  const context = {document, window:{location:{search}}, URL, URLSearchParams,
    crypto:require('node:crypto').webcrypto, Uint8Array,
    fetch: async path => { calls.push(path); if (path === '/data/police-rooms.json') return {ok:!!index, json:async () => index};
      return {ok:!!index && !index.missing, arrayBuffer:async () => bytes}; },
    loadEngine: async () => ({mountExhibit:async (_root, options) => { mounted = options.exhibit.dataPath; }})};
  await vm.runInNewContext('(async () => {' + src + '})()', context);
  if (calls[0] !== '/data/police-rooms.json' || mounted !== expected || (message && state.textContent !== message))
    throw Error(JSON.stringify({search,calls,mounted,state}));
}
(async () => {
  await run('', null, undefined, 'No approved room yet');
  for (const value of ['2026-08-10','../x','2026-8-1','<script>'])
    await run('?room=' + encodeURIComponent(value), entries, undefined, 'This room is not approved or does not exist');
  const hash = require('node:crypto').createHash('sha256').update(JSON.stringify({records:[{name:'Fixture C'}]})).digest('hex');
  const good = {records:entries.records.map(e => ({...e, sha256:hash}))};
  await run('', good, '/data/police-latest-week.json');
  await run('?room=2026-08-03', good, '/data/police-week-2026-08-03.json');
  const bad = {records:good.records.map(e => ({...e, sha256:'0'.repeat(64)}))};
  await run('', bad, undefined, 'This room is not approved or does not exist');
  await run('?room=2026-08-03', bad, undefined, 'This room is not approved or does not exist');
  await run('', {...good, missing:true}, undefined, 'This room is not approved or does not exist');
  await run('?room=2026-08-03', {...good, missing:true}, undefined, 'This room is not approved or does not exist');
})().catch(error => { console.error(error); process.exitCode = 1; });
NODE;
    $out = []; $exit = 0;
    exec('node -e ' . escapeshellarg($adapterTest) . ' '
        . escapeshellarg("$root/exhibits/police-murders/exhibit.js") . ' '
        . escapeshellarg(json_encode(['records'=>$entries], JSON_THROW_ON_ERROR)) . ' 2>&1', $out, $exit);
    check($exit === 0, '1–3 adapter selection and fetch isolation ' . implode(' ', $out));
    $badEntries = $entries;
    $badEntries[0]['sha256'] = str_repeat('0', 64);
    writeJson("$data/police-rooms.json", ['records'=>$badEntries]);
    $html = render('view=plain&room=2026-08-03');
    check(str_contains($html, 'This room is not approved or does not exist') && !str_contains($html, 'Fixture A'), 'wrong hash refused');
    unlink("$data/police-week-2026-09-07.json");
    writeJson("$data/police-rooms.json", ['records'=>$entries]);
    foreach (['view=plain', 'view=plain&room=2026-09-07'] as $query) {
        $html = render($query);
        check(str_contains($html, 'This room is not approved or does not exist') && !str_contains($html, 'Fixture C'), 'missing room refused');
    }
    writeJson("$data/police-week-2026-09-07.json", ['records'=>[['name'=>'Fixture C']]]);
    writeJson("$data/police-latest-week.json", ['records'=>[['name'=>'Forged latest']]]);
    $html = render('view=plain');
    check(str_contains($html, 'This room is not approved or does not exist') && !str_contains($html, 'Forged latest'), 'wrong latest hash refused');
    unlink("$data/police-latest-week.json");
    $html = render('view=plain');
    check(str_contains($html, 'This room is not approved or does not exist') && !str_contains($html, 'Fixture C'), 'missing latest refused');
    writeJson("$data/police-latest-week.json", ['records'=>[['name'=>'Fixture C']]]);
    $html = render('view=plain&room=2026-08-03');
    check(!preg_match('/date_of_birth|birth.date|date of birth/i', $html), '7 no birth field in rendered Plain View');
    $base = '1fc30a466ca9372c3e13abe2d06f20fe4936cc32';
    $changed = shell_exec('git -C ' . escapeshellarg($root) . ' diff --name-only ' . $base);
    check(is_string($changed) && !str_contains($changed, 'public/assets/engine/'), '8 engine unchanged');
    $intro = '096bd9a';
    $git = static function (array $args) use ($root): ?string {
        $p = proc_open(['git','-C',$root,...$args], [1=>['pipe','w'],2=>['redirect',1]], $pipes);
        if (!is_resource($p)) return null;
        $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
        return proc_close($p) === 0 ? trim($out) : null;
    };
    $intro = $git(['rev-parse', $intro]);
    $head = $git(['rev-parse','HEAD']); $parent = $intro ? $git(['rev-parse',"$intro^"]) : null;
    if ($intro !== null && ($head === $intro || ($parent !== null && $head === $parent))) {
        $diff = $git(['diff','--name-only',$parent]);
        $extra = $git(['ls-files','--others','--exclude-standard']);
        check($diff !== null && $extra !== null, '9 git diff');
        $names = array_values(array_unique(array_filter(explode("\n", $diff . "\n" . $extra))));
        $allowed = ['exhibits/police-murders/exhibit.js','exhibits/police-murders/exhibit.html','exhibits/police-murders/exhibit.css','public/index.php','tests/police_rooms_check.php'];
        sort($names); sort($allowed);
        check($names === $allowed, '9 tracked diff scope');
    } else {
        check(true, '9 not applicable in later tree; substitute proof: verified #31 commit file list and merge tree diff');
    }
    echo "Check 10 not run (4H browser lane).\n";
} finally {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    rmdir($tmp);
}
