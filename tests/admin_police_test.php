<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/admin/police.php';

$root = dirname(__DIR__);
$fixture = "$root/tests/planted/police";
$tmp = sys_get_temp_dir() . '/jdv-admin-police-' . bin2hex(random_bytes(8));
mkdir($tmp, 0700);
function ap_check(bool $ok, string $why): void {
    if (!$ok) throw new RuntimeException($why);
}
function ap_remove(string $dir): void {
    foreach (new FilesystemIterator($dir) as $f) {
        if ($f->isDir() && !$f->isLink()) ap_remove($f->getPathname());
        else unlink($f->getPathname());
    }
    rmdir($dir);
}
function ap_tree(string $dir): array {
    $out = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f)
        if ($f->isFile()) $out[substr($f->getPathname(), strlen($dir)+1)] = hash_file('sha256', $f->getPathname());
    ksort($out);
    return $out;
}
function ap_save(string $dir, object $room): void {
    $room->content_sha256 = jdv_police_hash($room->coverage, $room->records);
    file_put_contents("$dir/police-week-{$room->coverage->start}.json", police_json($room));
}
function ap_seed(string $dir): array {
    global $tmp, $fixture, $root;
    $base = "$tmp/$dir";
    mkdir("$base/live", 0700, true);
    mkdir("$base/pending/img", 0700, true);
    $room = jdv_json(file_get_contents("$fixture/police-week-2026-08-10.json"));
    foreach ($room->records as $r) if (($name = police_photo_name($r)) !== null)
        ap_check(copy("$root/public/data/img/police/$name", "$base/pending/img/$name"), 'fixture photo');
    ap_save("$base/pending", $room);
    return ['data_dir'=>"$base/live", 'pending_dir'=>"$base/pending"];
}
$week = '2026-08-10';
$update = static function (): void {};
$logs = [];
$log = static function ($w, $r, $d) use (&$logs): void { $logs[] = [$w,$r,$d]; };
$normal = static function (string $path): string {
    $o = jdv_json(file_get_contents($path));
    if (isset($o->records[0]->approved_at)) {
        foreach ($o->records as $r) $r->approved_at = 'normalized';
    }
    return police_json($o);
};
$server = null;
try {
    $a = ap_seed('admin'); $b = ap_seed('cli');
    $out = jdv_admin_approve($week, [], $a, $update, $log);
    police_approve($week, $b['data_dir'], $b['pending_dir'], [], false, $update);
    ap_check($out['result'] === 'ok' && count($logs) === 1, 'admin success');
    foreach (["police-week-$week.json",'police-latest-week.json','police-rooms.json'] as $f)
        ap_check($normal($a['data_dir']."/$f") === $normal($b['data_dir']."/$f"), "parity $f");
    foreach (glob($a['data_dir'].'/img/police/*') ?: [] as $f)
        ap_check(hash_file('sha256',$f) === hash_file('sha256',$b['data_dir'].'/img/police/'.basename($f)), 'photo parity');
    echo "G1 PASS\n";

    foreach (['week-bad-photo-path','week-missing-date','police-rooms-bad-hash','police-rooms-missing-file'] as $case) {
        $x = ap_seed("a-$case"); $y = ap_seed("b-$case");
        foreach ([$x,$y] as $c) {
            if (str_starts_with($case, 'week-')) {
                $room = jdv_json(file_get_contents("$fixture/$case.json"));
                ap_save($c['pending_dir'], $room);
            } else {
                copy("$fixture/$case.json", $c['data_dir'].'/police-rooms.json');
            }
        }
        $beforeA = ap_tree($x['data_dir']); $beforeB = ap_tree($y['data_dir']);
        $r = jdv_admin_approve($week, [], $x, $update, $log);
        try {
            police_approve($week, $y['data_dir'], $y['pending_dir'], [], false, $update);
            throw new LogicException('gate unexpectedly succeeded');
        } catch (RuntimeException $e) { $message = jdv_safe_error($e->getMessage()); }
        ap_check($r['result'] === 'fail' && $r['message'] === $message, "refusal $case");
        ap_check(ap_tree($x['data_dir']) === $beforeA && ap_tree($y['data_dir']) === $beforeB
            && is_file($x['pending_dir']."/police-week-$week.json"), "rollback $case");
    }
    echo "G2 PASS\n";

    $c = ap_seed('withhold');
    $seed = police_read_week($c['pending_dir'], $week);
    $slot = 1;
    foreach ($seed->records as $i=>$record) {
        if ($i < 3 || !isset($record->image_cached) || $slot > 2) continue;
        $seed->records[$slot]->image_cached = $record->image_cached;
        $seed->records[$slot]->image_url = $record->image_url;
        unset($record->image_cached);
        $record->image_url = '';
        ++$slot;
    }
    ap_check($slot === 3, 'two photo frames seeded');
    ap_save($c['pending_dir'], $seed);
    $r = jdv_admin_approve($week, [2,3,2], $c, $update, $log);
    $room = jdv_json(file_get_contents($c['data_dir']."/police-week-$week.json"));
    $original = police_read_week($c['pending_dir'], $week);
    ap_check($r['result'] === 'ok', 'withhold success');
    foreach ([2,3] as $n) {
        $name = police_photo_name($original->records[$n-1]);
        ap_check(!isset($room->records[$n-1]->image_cached) && $room->records[$n-1]->image_url === '', 'withheld fields');
        ap_check($name !== null && !is_file($c['data_dir']."/img/police/$name"), 'withheld photo');
    }
    echo "G3 PASS\n";
    $before = ap_tree($a['data_dir']); $n = count($logs);
    $r = jdv_admin_approve($week, [], $a, $update, $log);
    ap_check($r['result'] === 'noop' && count($logs) === $n+1 && ap_tree($a['data_dir']) === $before, 'noop');
    echo "G4 PASS\n";
    $rev = jdv_json(file_get_contents("$fixture/week-revision.json"));
    ap_save($a['pending_dir'], $rev);
    $r = jdv_admin_approve($week, [], $a, $update, $log);
    ap_check($r['result'] === 'ok' && police_index($a['data_dir'])->records[0]->revision === 2, 'revision');
    echo "G5 PASS\n";
    $d = ap_seed('stamp');
    $r = jdv_admin_approve($week, [], $d, static function () { throw new RuntimeException('test'); }, $log);
    ap_check($r['result'] === 'fail' && $r['message'] === 'approved on disk; database stamp failed; press Retry', 'stamp failure');
    $before = ap_tree($d['data_dir']);
    $r = jdv_admin_approve($week, [], $d, $update, $log);
    ap_check($r['result'] === 'noop' && ap_tree($d['data_dir']) === $before, 'stamp retry');
    echo "G6 PASS\n";

    $photo = null;
    foreach ($original->records as $record) if (($photo = police_photo_name($record)) !== null) break;
    ap_check($photo !== null, 'photo fixture');
    ap_check(jdv_admin_photo_path($c, $week, $photo) !== null, 'valid photo');
    foreach (['../'.$photo, str_repeat('f',40).'.jpg', substr($photo,0,40).'.gif'] as $bad)
        ap_check(jdv_admin_photo_path($c, $week, $bad) === null, 'invalid photo');

    $password = bin2hex(random_bytes(20));
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $web = ap_seed('web-fixture');
    copy($web['pending_dir']."/police-week-$week.json", "$tmp/web-week.json");
    file_put_contents("$tmp/config.php", "<?php return ['admin'=>['password_hash'=>getenv('AP_HASH'),'code_root'=>getenv('AP_ROOT'),'data_dir'=>getenv('AP_ROOT').'/live','pending_dir'=>getenv('AP_ROOT').'/pending','php_binary'=>PHP_BINARY]];");
    mkdir("$tmp/web", 0700);
    mkdir("$tmp/web/live", 0700);
    mkdir("$tmp/web/pending", 0700);
    foreach (new FilesystemIterator($web['pending_dir']) as $f) {
        if ($f->isDir()) {
            mkdir("$tmp/web/pending/img", 0700);
            foreach (new FilesystemIterator($f->getPathname()) as $img)
                copy($img->getPathname(), "$tmp/web/pending/img/" . $img->getFilename());
        } else copy($f->getPathname(), "$tmp/web/pending/" . $f->getFilename());
    }
    $sock = stream_socket_server('tcp://127.0.0.1:0');
    ap_check($sock !== false, 'socket');
    $addr = stream_socket_get_name($sock, false); fclose($sock);
    $env = array_merge(getenv(), ['JDV_DB_CONFIG'=>"$tmp/config.php",'AP_HASH'=>$hash,'AP_ROOT'=>"$tmp/web"]);
    $server = proc_open([PHP_BINARY,'-S',$addr,'-t',"$root/public"],
        [0=>['pipe','r'],1=>['file',"$tmp/server.log",'a'],2=>['redirect',1]], $pipes, null, $env);
    ap_check(is_resource($server), 'server'); fclose($pipes[0]);
    for ($i=0; $i<100; $i++) {
        $s = @stream_socket_client("tcp://$addr", $e, $msg, 0.1);
        if ($s) { fclose($s); break; }
        usleep(20000);
    }
    $request = static function ($path, $method='GET', $data=[]) use ($addr) {
        $ctx = stream_context_create(['http'=>['method'=>$method, 'header'=>'Content-Type: application/x-www-form-urlencoded',
            'content'=>http_build_query($data),'ignore_errors'=>true,'follow_location'=>0]]);
        @file_get_contents("http://$addr$path", false, $ctx);
        preg_match('/\s(\d{3})\s/', $http_response_header[0] ?? '', $m);
        return (int)($m[1] ?? 0);
    };
    $path = '/owner-admin/';
    foreach (['../'.$photo, str_repeat('f',40).'.jpg', substr($photo,0,40).'.gif', $photo] as $name)
        ap_check($request($path.'?'.http_build_query(['v'=>'photo','week'=>$week,'name'=>$name])) === 404, 'signed-out photo');
    $http = static function ($url, $method='GET', $data=[], $cookie='', $origin='') use ($addr): array {
        $headers = ['Content-Type: application/x-www-form-urlencoded'];
        if ($cookie !== '') $headers[] = "Cookie: $cookie";
        if ($origin !== '') $headers[] = "Origin: $origin";
        $ctx = stream_context_create(['http'=>['method'=>$method,'header'=>implode("\r\n",$headers),
            'content'=>http_build_query($data),'ignore_errors'=>true,'follow_location'=>0]]);
        $body = @file_get_contents("http://$addr$url", false, $ctx);
        preg_match('/\s(\d{3})\s/', $http_response_header[0] ?? '', $m);
        return [(int)($m[1] ?? 0), $body ?: '', $http_response_header ?? []];
    };
    $cookie_from = static function ($headers): string {
        foreach ($headers as $h) if (preg_match('/^Set-Cookie: (jdv_admin=[^;]+)/i', $h, $m)) return $m[1];
        return '';
    };
    $token_from = static function ($body): string {
        ap_check(preg_match('/name="csrf" value="([a-f0-9]+)"/', $body, $m) === 1, 'csrf');
        return $m[1];
    };
    [$status,$body,$headers] = $http($path);
    ap_check($status === 200, 'login page');
    $cookie = $cookie_from($headers);
    [$status,$body,$headers] = $http($path, 'POST', ['action'=>'login','csrf'=>$token_from($body),'password'=>$password], $cookie, "http://$addr");
    ap_check($status === 200, 'login');
    $cookie = $cookie_from($headers);
    ap_check($cookie !== '', 'session cookie');
    $photo_url = static fn($n) => $path . '?' . http_build_query(['v'=>'photo','week'=>$week,'name'=>$n]);
    ap_check($http($photo_url($photo), 'GET', [], $cookie)[0] === 200, 'authenticated photo');
    foreach (['../'.$photo, str_repeat('f',40).'.jpg', substr($photo,0,40).'.gif'] as $bad)
        ap_check($http($photo_url($bad), 'GET', [], $cookie)[0] === 404, 'authenticated invalid photo');
    ap_check($http($path, 'POST', ['action'=>'approve','week'=>$week,'csrf'=>'wrong'], $cookie, "http://$addr")[0] === 404, 'invalid csrf');
    echo "G7 PASS\n";
    $before = ap_tree("$tmp/web/live");
    ap_check($request($path, 'POST', ['action'=>'approve','week'=>$week]) === 404
        && ap_tree("$tmp/web/live") === $before, 'signed-out approve');
    echo "G9 PASS\n";
    $cmd = ['git','-C',$root,'diff','--exit-code','4f7aedff3812e4960a710c9d434e1e2d8bc06bec','--','scripts/approve_police_week.php',
        'lib/pipeline.php','scripts/review_police_week.php'];
    $p = proc_open($cmd, [1=>['pipe','w'],2=>['redirect',1]], $pipes);
    $diff = stream_get_contents($pipes[1]); fclose($pipes[1]);
    ap_check(proc_close($p) === 0 && $diff === '', 'gate diff');
    $p = proc_open(['git','-C',$root,'diff','--exit-code','b38c4bd489ff0ad06a0892d2410492d46a72dc11','--','scripts/build_police_data.php'],
        [1=>['pipe','w'],2=>['redirect',1]], $pipes);
    $diff = stream_get_contents($pipes[1]); fclose($pipes[1]);
    ap_check(proc_close($p) === 0 && $diff === '', 'candidate builder diff');
    echo "G8 PASS\n";
    echo 'Temp directory: web and CLI use the same PHP system temp directory in this test. CLI gate function tested with a stub database update.' . PHP_EOL;
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    ap_remove($tmp);
}
