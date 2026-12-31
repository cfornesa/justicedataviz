<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/admin/bootstrap.php';

function check_admin(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException($label);
    }
}

$dir = sys_get_temp_dir() . '/jdv-admin-test-' . bin2hex(random_bytes(12));
mkdir($dir, 0700);
$password = bin2hex(random_bytes(20));
$wrong = bin2hex(random_bytes(20));
$hash = password_hash($password, PASSWORD_DEFAULT);
$clock = $dir . '/clock';
$start = time();
file_put_contents($clock, (string) $start);
$config = $dir . '/config.php';
file_put_contents($config, <<<'CONFIG'
<?php
return ['admin' => [
    'password_hash' => getenv('JDV_TEST_HASH'),
    'code_root' => getenv('JDV_TEST_DIR'),
    'data_dir' => getenv('JDV_TEST_DIR'),
    'pending_dir' => getenv('JDV_TEST_DIR'),
    'php_binary' => PHP_BINARY,
    'clock' => static fn(): int => (int) file_get_contents(getenv('JDV_TEST_DIR') . '/clock'),
]];
CONFIG);
$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
check_admin($socket !== false, 'free port');
$address = stream_socket_get_name($socket, false);
fclose($socket);
$env = array_merge(getenv(), ['JDV_DB_CONFIG' => $config, 'JDV_TEST_HASH' => $hash, 'JDV_TEST_DIR' => $dir]);
$log = $dir . '/server.log';
$proc = proc_open([PHP_BINARY, '-d', 'display_errors=0', '-S', $address, '-t', dirname(__DIR__) . '/public'],
    [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, null, $env);
check_admin(is_resource($proc), 'server startup');
fclose($pipes[0]);

function admin_request(string $path, string $method = 'GET', array $data = [], string $cookie = '', ?string $origin = null): array
{
    global $address;
    $headers = ['X-Forwarded-Proto: https'];
    if ($cookie !== '') $headers[] = 'Cookie: ' . $cookie;
    if ($origin !== null) $headers[] = 'Origin: ' . $origin;
    if ($method === 'POST') {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        $data += ['action' => 'login'];
    }
    $context = stream_context_create(['http' => [
        'method' => $method, 'header' => implode("\r\n", $headers),
        'content' => http_build_query($data), 'ignore_errors' => true,
        'follow_location' => 0, 'timeout' => 10,
    ]]);
    $body = @file_get_contents('http://' . $address . $path, false, $context);
    $responseHeaders = $http_response_header ?? [];
    preg_match('/\s(\d{3})\s/', $responseHeaders[0] ?? '', $status);
    return [(int) ($status[1] ?? 0), $body === false ? '' : $body, $responseHeaders];
}

function admin_cookie(array $headers): string
{
    foreach ($headers as $header) {
        if (preg_match('/^Set-Cookie: (jdv_admin=[^;]+)/i', $header, $m)) return $m[1];
    }
    return '';
}

function admin_token(string $body): string
{
    check_admin(preg_match('/name="csrf" value="([a-f0-9]+)"/', $body, $m) === 1, 'csrf form');
    return $m[1];
}

try {
    for ($i = 0; $i < 100; $i++) {
        $probe = @stream_socket_client('tcp://' . $address, $e, $s, 0.1);
        if ($probe !== false) { fclose($probe); break; }
        usleep(20000);
    }
    [$status, $form, $headers] = admin_request('/owner-admin/');
    check_admin($status === 200 && str_contains($form, 'type="password"'), 'A1 login');
    $cookie = admin_cookie($headers);
    $token = admin_token($form);
    foreach (jdv_admin_routes() as $route) {
        foreach (['GET', 'POST'] as $method) {
            $data = ['action' => $route['name']];
            if ($method === 'GET' && $route['path'] === '/owner-admin/') {
                check_admin(admin_request($route['path'])[0] === 200, 'A1 root');
                continue;
            }
            if ($method === 'POST' && $route['name'] === 'login') {
                check_admin(admin_request($route['path'], $method, $data)[0] === 404, 'A1 login without session');
                continue;
            }
            [$status, $body] = admin_request($route['path'], $method, $data);
            check_admin($status === 404 && str_contains($body, '404 — Not Found'), 'A1 route matrix');
        }
    }
    check_admin(admin_request('/owner-admin/', 'POST', ['action'=>'logout', 'csrf'=>$token], $cookie, 'https://' . $address)[0] === 404, 'A1 signed out logout');
    foreach (['/owner-admin/?x=1', '/owner-admin/index.php', '/owner-admin', '/owner-admin/other'] as $path) {
        check_admin(admin_request($path)[0] === 404, 'A1 path');
    }
    check_admin(admin_request('/owner-admin/', 'POST')[0] === 404, 'A1 invalid post');
    echo "A1 PASS\n";
    $origin = 'https://' . $address;
    $failure = '';
    for ($i = 0; $i < 5; $i++) {
        $begin = microtime(true);
        [$status, $body] = admin_request('/owner-admin/', 'POST', ['csrf'=>$token, 'password'=>$wrong], $cookie, $origin);
        check_admin(microtime(true) - $begin >= 1 && str_contains($body, 'Sign-in failed.'), 'A2 delay and failure');
        if ($i === 0) $failure = $body;
        if ($i < 4) check_admin($body === $failure, 'A2 uniform failure');
    }
    check_admin(str_contains($body, 'Try later.'), 'A2 locked');
    [, $body] = admin_request('/owner-admin/', 'POST', ['csrf'=>$token, 'password'=>$password], $cookie, $origin);
    check_admin(str_contains($body, 'Try later.') && !str_contains($body, '<h1>Admin home'), 'A2 correct locked');
    file_put_contents($clock, (string) ($start + 900));
    [$status, $body, $headers] = admin_request('/owner-admin/', 'POST', ['csrf'=>$token, 'password'=>$password], $cookie, $origin);
    check_admin($status === 200 && str_contains($body, '<h1>Admin home'), 'A2 unlock');
    echo "A2 PASS\n";
    $newCookie = admin_cookie($headers);
    $joined = strtolower(implode("\n", $headers));
    foreach (['httponly', 'samesite=strict', 'secure', 'path=/owner-admin/'] as $flag) {
        check_admin(str_contains($joined, $flag), 'A3 cookie flags');
    }
    check_admin($newCookie !== '' && $newCookie !== $cookie, 'A3 regeneration');
    check_admin(str_contains($joined, 'x-robots-tag: noindex, nofollow') && str_contains($joined, 'cache-control: no-store'), 'A3 headers');
    $token = admin_token($body);
    $cookie = $newCookie;
    echo "A3 PASS\n";
    foreach ([[[], $origin], [['csrf'=>'wrong'], $origin], [['csrf'=>$token], 'https://foreign.invalid']] as [$data, $source]) {
        check_admin(admin_request('/owner-admin/', 'POST', $data + ['action'=>'logout'], $cookie, $source)[0] === 404, 'A4 reject');
        check_admin(str_contains(admin_request('/owner-admin/', 'GET', [], $cookie)[1], '<h1>Admin home'), 'A4 unchanged');
    }
    echo "A4 PASS\n";
    file_put_contents($clock, (string) ($start + 900 + 1860));
    check_admin(admin_request('/owner-admin/', 'GET', [], $cookie)[0] === 404, 'A5 idle');
    [$s, $form, $h] = admin_request('/owner-admin/');
    $cookie = admin_cookie($h);
    [$s, $body, $h] = admin_request('/owner-admin/', 'POST', ['csrf'=>admin_token($form), 'password'=>$password], $cookie, $origin);
    $cookie = admin_cookie($h);
    $token = admin_token($body);
    $born = $start + 900 + 1860;
    for ($step = 1; $step <= 16; $step++) {
        file_put_contents($clock, (string) ($born + $step * 1799));
        check_admin(str_contains(admin_request('/owner-admin/', 'GET', [], $cookie)[1], '<h1>Admin home'), 'A5 active');
    }
    file_put_contents($clock, (string) ($born + 28800));
    check_admin(admin_request('/owner-admin/', 'GET', [], $cookie)[0] === 404, 'A5 absolute');
    echo "A5 PASS\n";
    [$s, $form, $h] = admin_request('/owner-admin/');
    $cookie = admin_cookie($h);
    [$s, $body, $h] = admin_request('/owner-admin/', 'POST', ['csrf'=>admin_token($form), 'password'=>$password], $cookie, $origin);
    $cookie = admin_cookie($h);
    check_admin(admin_request('/owner-admin/', 'POST', ['action'=>'logout', 'csrf'=>admin_token($body)], $cookie, $origin)[0] === 303, 'A6 logout');
    check_admin(admin_request('/owner-admin/', 'GET', [], $cookie)[0] === 404, 'A6 old cookie');
    echo "A6 PASS\n";
    $hashProc = proc_open([PHP_BINARY, dirname(__DIR__) . '/scripts/admin_hash.php', 'invalid'],
        [0=>['pipe','r'], 1=>['pipe','w'], 2=>['pipe','w']], $hp);
    fclose($hp[0]);
    $out = stream_get_contents($hp[1]) . stream_get_contents($hp[2]);
    fclose($hp[1]); fclose($hp[2]);
    check_admin(proc_close($hashProc) !== 0 && !str_contains($out, $password), 'A7 argument refused');
    $hashProc = proc_open([PHP_BINARY, dirname(__DIR__) . '/scripts/admin_hash.php'],
        [0=>['pipe','r'], 1=>['pipe','w'], 2=>['pipe','w']], $hp);
    fwrite($hp[0], $password);
    fclose($hp[0]);
    $generated = trim(stream_get_contents($hp[1]));
    $errors = stream_get_contents($hp[2]);
    fclose($hp[1]); fclose($hp[2]);
    check_admin(proc_close($hashProc) === 0 && password_verify($password, $generated)
        && $errors === '', 'A7 stdin hash');
    $stored = file_get_contents($log) . file_get_contents($dir . '/var/admin/throttle.json');
    foreach ([$password, $wrong, $hash] as $secret) {
        check_admin(!str_contains($stored . $body . $form . $out . $failure, $secret), 'A7 no secrets');
    }
    echo "A7 PASS\n";
    $root = dirname(__DIR__);
    $seed = file_get_contents($root . '/scripts/seed_all_exhibits.php');
    preg_match_all("/(?:'slug'\\s*=>\\s*|jdv_pending_row\\(\\s*)'([^']+)'/", $seed, $slugs);
    check_admin(count($slugs[1]) === 6 && !in_array('owner-admin', $slugs[1], true), 'A8 seed slugs');
    foreach (['sql/exhibits.sql', 'public/index.php', 'public/assets/shell.css', 'public/.htaccess'] as $file) {
        check_admin(!str_contains(file_get_contents($root . '/' . $file), '/owner-admin/'), 'A8 public source');
    }
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/exhibits', FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->isFile()) check_admin(!str_contains(file_get_contents($file->getPathname()), '/owner-admin/'), 'A8 exhibit');
    }
    echo "A8 PASS (repository sources)\n";
} finally {
    proc_terminate($proc);
    proc_close($proc);
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname());
    }
    rmdir($dir);
}
