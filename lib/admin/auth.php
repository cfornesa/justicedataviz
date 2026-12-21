<?php
declare(strict_types=1);

require_once __DIR__ . '/store.php';

function jdv_admin_audit(string $event, ?PDO $db = null): void
{
    try {
        jdv_admin_action($db ?? jdv_get_pdo(), 'owner', $event, $event === 'lockout' ? 'fail' : 'ok');
    } catch (Throwable) {
        // Keep authentication available if the audit database is unavailable.
        error_log('Admin audit insert unavailable.');
    }
}

function jdv_admin_session(array $config): void
{
    $root = rtrim($config['code_root'], '/');
    $realRoot = realpath($root);
    $webRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    if ($realRoot === false || $webRoot === false || $realRoot === $webRoot ||
        str_starts_with($realRoot, $webRoot . DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('Private storage unavailable.');
    }
    $path = $realRoot . '/var/admin/sessions';
    jdv_admin_private_dir($path);
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || strtolower(trim(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')[0])) === 'https';
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.gc_maxlifetime', '28800');
    session_name('jdv_admin');
    session_save_path($path);
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/owner-admin/', 'secure' => $https,
        'httponly' => true, 'samesite' => 'Strict',
    ]);
    if (!session_start()) {
        throw new RuntimeException('Session unavailable.');
    }
}

function jdv_admin_session_valid(int $now): bool
{
    if (!isset($_SESSION['uid'], $_SESSION['last'], $_SESSION['born'])) {
        return false;
    }
    if ($now - $_SESSION['last'] >= 1800 || $now - $_SESSION['born'] >= 28800) {
        $_SESSION = [];
        session_destroy();
        return false;
    }
    return $_SESSION['uid'] === 'owner';
}

function jdv_admin_csrf(): string
{
    if (!isset($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function jdv_admin_post_valid(): bool
{
    $token = $_POST['csrf'] ?? null;
    if (!is_string($token) || !isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $token)) {
        return false;
    }
    $origin = $_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '';
    $parts = parse_url($origin);
    if (!is_array($parts) || !isset($parts['host'], $parts['scheme']) ||
        !in_array(strtolower($parts['scheme']), ['http', 'https'], true) ||
        isset($parts['user']) || isset($parts['pass'])) {
        return false;
    }
    $authority = strtolower($parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : ''));
    return $authority === strtolower($_SERVER['HTTP_HOST'] ?? '');
}

/** Serialize the read, decision and atomic replacement using a stable lock inode. */
function jdv_admin_attempt(array $config, int $now, string $password): string
{
    $dir = rtrim($config['code_root'], '/') . '/var/admin';
    jdv_admin_private_dir($dir);
    $lock = fopen($dir . '/throttle.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        throw new RuntimeException('Throttle unavailable.');
    }
    try {
        $file = $dir . '/throttle.json';
        $state = ['fails' => [], 'locked_until' => 0];
        if (is_file($file)) {
            $raw = file_get_contents($file);
            $decoded = $raw === false ? null : json_decode($raw, true);
            if (!is_array($decoded) || !isset($decoded['fails'], $decoded['locked_until']) ||
                !is_array($decoded['fails']) || !is_int($decoded['locked_until'])) {
                throw new RuntimeException('Throttle unavailable.');
            }
            $state = $decoded;
        }
        if ($state['locked_until'] > $now) {
            return 'locked';
        }
        if ($state['locked_until'] !== 0) {
            $state = ['fails' => [], 'locked_until' => 0];
        }
        $state['fails'] = array_values(array_filter($state['fails'],
            static fn($t): bool => is_int($t) && $t > $now - 900 && $t <= $now));
        $ok = password_verify($password, $config['password_hash']);
        if ($ok) {
            $state = ['fails' => [], 'locked_until' => 0];
            $result = 'ok';
        } else {
            $state['fails'][] = $now;
            $result = 'failed';
            if (count($state['fails']) >= 5) {
                $state['locked_until'] = $now + 900;
                $result = 'locked';
            }
        }
        $tmp = tempnam($dir, 'throttle-');
        if ($tmp === false) {
            throw new RuntimeException('Throttle unavailable.');
        }
        try {
            $json = json_encode($state, JSON_THROW_ON_ERROR);
            if (file_put_contents($tmp, $json) !== strlen($json) || !rename($tmp, $file)) {
                throw new RuntimeException('Throttle unavailable.');
            }
        } finally {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
        return $result;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function jdv_admin_login_form(array $config, int $now): void
{
    jdv_admin_login_page('');
}

function jdv_admin_login(array $config, int $now): void
{
    $password = $_POST['password'] ?? '';
    $result = jdv_admin_attempt($config, $now, is_string($password) ? $password : '');
    if ($result !== 'ok') {
        if ($result === 'locked') {
            jdv_admin_audit('lockout');
        }
        sleep(1);
        jdv_admin_login_page('Sign-in failed.' . ($result === 'locked' ? ' Try later.' : ''));
        return;
    }
    session_regenerate_id(true);
    $_SESSION = ['uid' => 'owner', 'last' => $now, 'born' => $now, 'csrf' => bin2hex(random_bytes(32))];
    jdv_admin_audit('login');
    jdv_admin_shell($config, $now);
}

function jdv_admin_shell(array $config, int $now): void
{
    $_SESSION['last'] = $now;
    jdv_admin_shell_page();
}

function jdv_admin_logout(array $config, int $now): void
{
    jdv_admin_audit('logout');
    $_SESSION = [];
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 3600, 'path' => $params['path'], 'secure' => $params['secure'],
        'httponly' => true, 'samesite' => 'Strict',
    ]);
    session_destroy();
    header('Location: /owner-admin/', true, 303);
}
