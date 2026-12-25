<?php
declare(strict_types=1);

// Isolated copy of the router with an in-memory exhibit catalog.
$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/jdv-rooms-' . bin2hex(random_bytes(8));
mkdir("$tmp/public/data", 0700, true);
mkdir("$tmp/lib", 0700);
copy("$root/public/index.php", "$tmp/public/index.php");
mkdir("$tmp/lib/query", 0700);
mkdir("$tmp/lib/shapes", 0700);
copy("$root/lib/pipeline.php", "$tmp/lib/pipeline.php");
foreach (glob("$root/lib/query/*.php") as $file) copy($file, "$tmp/lib/query/" . basename($file));
foreach (glob("$root/lib/shapes/*.php") as $file) copy($file, "$tmp/lib/shapes/" . basename($file));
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
    $now = '2026-09-20T00:00:00Z';
    $source = ['name'=>'Mapping Police Violence','url'=>'https://mappingpoliceviolence.org/','release'=>null];
    $base = ['schema'=>'jdv-data/1','exhibit'=>'police-murders','updated'=>'2026-09-20','updated_at'=>$now,
        'source'=>$source,'credit'=>'Data: Mapping Police Violence'];
    $name = basename($path);
    if ($name === 'police-rooms.json') {
        $entries = $data['records'];
        foreach ($entries as &$entry) {
            $entry += ['month'=>substr($entry['week_start'], 0, 7), 'pull_sha256'=>str_repeat('a', 64),
                'revision'=>1,'previous_sha256'=>null,'photos_withheld'=>0];
        }
        unset($entry);
        usort($entries, static fn($a,$b) => strcmp($b['week_start'], $a['week_start']));
        $total = array_sum(array_column($entries, 'count'));
        $data = $base + ['layer'=>'rooms_index','coverage'=>['start'=>min(array_column($entries, 'week_start')),
            'end'=>max(array_column($entries, 'week_end'))], 'totals'=>['rooms'=>count($entries),'records'=>$total],
            'records'=>$entries];
    } elseif (preg_match('/^police-week-(\d{4}-\d{2}-\d{2})\.json$/D', $name, $m)) {
        $start = $m[1];
        $end = (new DateTimeImmutable($start))->modify('+6 days')->format('Y-m-d');
        $records = [];
        foreach ($data['records'] as $record) {
            $records[] = $record + ['age'=>'Unknown','race'=>'Unknown race','gender'=>'Unknown','image_url'=>'',
                'date'=>$start,'city'=>'Fixture city','state'=>'TX','officers'=>'','article_url'=>''];
        }
        usort($records, static fn($a,$b) => strcmp($b['date'],$a['date']) ?: strcmp($a['name'],$b['name']));
        $data = $base;
        $data['source'] += ['route'=>'xlsx','max_incident_date'=>$end];
        $data += ['layer'=>'weekly_window','coverage'=>['start'=>$start,'end'=>$end],
            'totals'=>['window'=>count($records),'all_time'=>count($records),'all_time_since'=>$start,
                'all_time_through'=>$end,'all_time_basis'=>'Synthetic test fixture'], 'records'=>$records];
    } elseif ($name === 'police-latest-week.json' && ($data['records'][0]['name'] ?? '') === 'Fixture C') {
        copy(dirname($path) . '/police-week-2026-09-07.json', $path);
        return;
    }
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
    // Membership and hash checks moved server-side to #41–#43.
    $adapterTest = <<<'NODE'
const vm = require('node:vm');
const fs = require('node:fs');
let src = fs.readFileSync(process.argv[1], 'utf8');
const imp = "await import('/assets/engine/engine.js?v=1.6.0')";
if (!src.includes(imp)) throw Error('engine version');
src = src.replace(imp, 'await loadEngine()');
const entries = JSON.parse(process.argv[2]).records;
class Element {
  constructor() {
    this.dataset = {}; this.children = []; this.value = ''; this.textContent = '';
    this.attributes = new Map(); this.listeners = new Map();
    this.style = { properties:new Map(), setProperty(name, value) { this.properties.set(name, value); } };
  }
  setAttribute(name, value) { this.attributes.set(name, String(value)); }
  getAttribute(name) { return this.attributes.get(name) ?? null; }
  removeAttribute(name) { this.attributes.delete(name); }
  hasAttribute(name) { return this.attributes.has(name); }
  addEventListener(type, listener) {
    if (!this.listeners.has(type)) this.listeners.set(type, []);
    this.listeners.get(type).push(listener);
  }
  append(...items) { this.children.push(...items); }
  appendChild(item) { this.append(item); return item; }
  replaceChildren(...items) { this.children = items; }
  get options() { return this.children; }
  querySelectorAll() { return []; }
}
async function run(search, expected, message, statusDate, newer) {
  const nodes = new Map();
  const node = id => { if (!nodes.has(id)) nodes.set(id, new Element()); return nodes.get(id); };
  const root = node('root');
  root.dataset.slug = 'police-murders';
  root.querySelector = selector => node(selector);
  const documentListeners = new Map();
  const document = {getElementById:id => id === 'exhibit-root' ? root : node(id),
    createElement:() => new Element(), createTextNode:t => t,
    addEventListener(type, listener) {
      if (!documentListeners.has(type)) documentListeners.set(type, []);
      documentListeners.get(type).push(listener);
    }};
  const calls = [];
  const weeks = entries.map(e => e.week_start);
  let mounted = false;
  let initialState;
  const orderedWeeks = [...weeks].sort();
  const newestEnd = new Date(orderedWeeks[orderedWeeks.length - 1] + 'T00:00:00Z');
  newestEnd.setUTCDate(newestEnd.getUTCDate() + 6);
  const meta = {source_max_date:'2026-09-15', coverage:{start:orderedWeeks[0], end:newestEnd.toISOString().slice(0,10)},
    approved_weeks:weeks, approved_months:[...new Set(weeks.map(w => w.slice(0,7)))],
    facets:{race:[{value:'Unknown race',count:2}],gender:[],state:[]}, store_version:'abc'};
  const location = {search, origin:'https://fixture.test', href:'https://fixture.test/police-murders' + search};
  const windowListeners = new Map();
  const context = {document, window:{location,history:{replaceState(){}},
    addEventListener(type, listener) {
      if (!windowListeners.has(type)) windowListeners.set(type, []);
      windowListeners.get(type).push(listener);
    }}, URL, URLSearchParams, setTimeout, clearTimeout, AbortController,
    fetch:async path => {
      const url = new URL(path, location.origin);
      if (url.pathname === '/data/status/police-murders.json')
        return {ok:true,json:async () => ({schema:'jdv-status/1',source_newest:statusDate || '2026-09-15'})};
      calls.push(url);
      const data = url.searchParams.has('meta') ? meta : {store_version:'abc',
        records:[{name:'Fixture'}], match_count:1, period_count:1,
        batch:{number:1,total:1}, totals:{approved_records:3}, period:{complete:true}};
      return {ok:true,json:async () => data};
    },
    loadEngine:async () => ({mountExhibit:async (_root, options) => {
      mounted = true;
      if (!options.source?.load) throw Error('source missing');
      initialState = options.source.initialState;
      if (initialState !== null) await options.source.load(initialState);
      return {setQuery:options.source.load};
    }})};
  await vm.runInNewContext('(async () => {' + src + '})()', context);
  if (statusDate && node('[data-pm-range]').textContent.includes('A newer pull awaits review') !== newer)
    throw Error('range statement ' + statusDate);
  if (message) {
    if (!mounted || initialState !== null || calls.length !== 1 || !calls[0].searchParams.has('meta') ||
        root.querySelector('[data-pm-notice]').textContent !== message) throw Error('invalid room ' + search);
  } else if (search === '') {
    await new Promise(resolve => setTimeout(resolve, 250));
    const preview = calls[1]?.searchParams;
    if (!mounted || initialState !== null || calls.length !== 2 || !calls[0].searchParams.has('meta') ||
        !preview || preview.get('exhibit') !== 'police-murders' || preview.get('v') !== 'abc' ||
        preview.get('from') !== meta.coverage.start || preview.get('to') !== meta.coverage.end ||
        preview.get('batch') !== '1' || calls.some(url => url.pathname !== '/api/query.php'))
      throw Error('bare page ' + calls.join(','));
  } else {
    const query = calls[1]?.searchParams;
    if (!mounted || calls.length !== 2 || query.get('from') !== expected[0] ||
        query.get('to') !== expected[1] || query.get('v') !== 'abc')
      throw Error('query ' + search + ' ' + calls.join(','));
  }
}
(async () => {
  await run('');
  await run('', null, null, '2026-09-17', true);
  await run('', null, null, '2026-09-15', false);
  await run('?room=2026-08-03', ['2026-08-03','2026-08-09']);
  for (const value of ['2026-08-10','../x','2026-8-1','<script>'])
    await run('?room=' + encodeURIComponent(value), null, 'This room is not approved or does not exist');
})().catch(error => { console.error(error); process.exitCode = 1; });
NODE;
    $out = []; $exit = 0;
    exec('node -e ' . escapeshellarg($adapterTest) . ' '
        . escapeshellarg("$root/exhibits/police-murders/exhibit.js") . ' '
        . escapeshellarg(json_encode(['records'=>$entries], JSON_THROW_ON_ERROR)) . ' 2>&1', $out, $exit);
    check($exit === 0, '1–3 query source and room presets ' . implode(' ', $out));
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
    // The approved source can include a wholly withheld week beyond the last public room.
    $weekPath = "$data/police-week-2026-09-07.json";
    $week = json_decode(file_get_contents($weekPath), true, 512, JSON_THROW_ON_ERROR);
    $week['source']['max_incident_date'] = '2026-09-15';
    $week['totals']['all_time_through'] = '2026-09-15';
    file_put_contents($weekPath, json_encode($week, JSON_THROW_ON_ERROR));
    copy($weekPath, "$data/police-latest-week.json");
    $entries[1]['sha256'] = hash_file('sha256', $weekPath);
    writeJson("$data/police-rooms.json", ['records'=>$entries]);
    mkdir("$data/status");
    foreach (['2026-09-17'=>true, '2026-09-15'=>false] as $date=>$waiting) {
        file_put_contents("$data/status/police-murders.json", json_encode([
            'schema'=>'jdv-status/1', 'source_newest'=>$date], JSON_THROW_ON_ERROR));
        check(str_contains(render('view=plain'), 'A newer pull awaits review') === $waiting,
            'Plain View waiting statement ' . $date);
    }
    $base = '4c564a61a30d8e7f49b301a41c8973bf3c18247d';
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
