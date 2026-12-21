<?php
declare(strict_types=1);

require_once __DIR__ . '/store.php';
require_once __DIR__ . '/view.php';
require_once __DIR__ . '/../../scripts/approve_police_week.php';

function jdv_admin_police_pending(array $config): array
{
    $index = police_index($config['data_dir']);
    $approved = [];
    foreach ($index->records ?? [] as $entry) $approved[$entry->week_start] = $entry->pull_sha256;
    $rows = [];
    foreach (glob($config['pending_dir'] . '/police-week-*.json') ?: [] as $path) {
        $week = substr(basename($path), 12, -5);
        $row = ['week'=>$week, 'count'=>null, 'state'=>isset($approved[$week]) ? 'revision' : 'new', 'error'=>null];
        try {
            if (jdv_date($week)) {
                $raw = jdv_json(file_get_contents($path));
                if (is_array($raw->records ?? null)) $row['count'] = count($raw->records);
            }
            $data = police_read_week($config['pending_dir'], $week);
            $row['count'] = count($data->records);
            if (($approved[$week] ?? null) === $data->content_sha256) continue;
        } catch (Throwable $e) {
            $row['error'] = jdv_safe_error($e->getMessage());
        }
        $rows[] = $row;
    }
    usort($rows, static fn($a, $b) => strcmp($b['week'], $a['week']));
    return $rows;
}

function jdv_admin_police_log(PDO $db, string $week, string $result, ?string $detail): void
{
    $table = jdv_admin_table('admin_actions');
    $stmt = $db->prepare("INSERT INTO $table (`at`, actor, action, slug, target, result, detail) VALUES (UTC_TIMESTAMP(), 'owner', 'approve', 'police-murders', ?, ?, ?)");
    $stmt->execute([$week, $result, $detail === null ? null : jdv_safe_error($detail)]);
}

/** The optional dependencies allow the same gate to run against isolated test trees. */
function jdv_admin_approve(string $week, array $withhold, ?array $config = null,
    ?callable $update = null, ?callable $log = null): array
{
    $config ??= jdv_admin_config();
    $withhold = array_values(array_unique($withhold, SORT_REGULAR));
    $update ??= static function (): void {
        $stmt = jdv_get_pdo()->prepare("UPDATE exhibits SET updated_at = UTC_TIMESTAMP() WHERE slug = 'police-murders'");
        $stmt->execute();
    };
    $log ??= static fn($w, $r, $d) => jdv_admin_police_log(jdv_get_pdo(), $w, $r, $d);
    try {
        $message = police_approve($week, $config['data_dir'], $config['pending_dir'], $withhold, false, $update);
        $result = $message === 'Already approved; database updated' ? 'noop' : 'ok';
        $detail = $message;
    } catch (Throwable $e) {
        $result = 'fail';
        $detail = jdv_safe_error($e->getMessage());
        $message = $detail;
        if ($detail === 'room approved; database update failed')
            $message = 'approved on disk; database stamp failed; press Retry';
        elseif ($detail === 'Approval locked')
            $message = 'Approval locked; press Retry';
    }
    $log($week, $result, $detail);
    return ['result'=>$result, 'message'=>$message];
}

function jdv_admin_photo_path(array $config, string $week, string $name): ?string
{
    if (!preg_match('/^[a-f0-9]{40}\.(jpg|png|webp)$/D', $name)) return null;
    try {
        $data = police_read_week($config['pending_dir'], $week);
        $found = false;
        foreach ($data->records as $record) if (police_photo_name($record) === $name) $found = true;
        $dir = realpath($config['pending_dir'] . '/img');
        $path = realpath($config['pending_dir'] . '/img/' . $name);
        if (!$found || $dir === false || $path === false || dirname($path) !== $dir || basename($path) !== $name || !is_file($path)) return null;
        return $path;
    } catch (Throwable) {
        return null;
    }
}

function jdv_admin_pending_page(array $config): void
{
    $body = '<h1>Pending Police weeks</h1><p><a href="/owner-admin/">Admin home</a></p>';
    $flash = $_SESSION['police_result'] ?? null;
    unset($_SESSION['police_result']);
    $rows = jdv_admin_police_pending($config);
    if ($flash && $flash['result'] === 'fail' &&
        !in_array($flash['week'], array_column($rows, 'week'), true)) {
        $rows[] = ['week'=>$flash['week'], 'count'=>null, 'state'=>'revision', 'error'=>null];
        usort($rows, static fn($a, $b) => strcmp($b['week'], $a['week']));
    }
    foreach ($rows as $row) {
        $week = jdv_admin_escape($row['week']);
        $body .= '<section class="pending-card"><h2><a href="?v=week&amp;week=' . rawurlencode($row['week']) . '">' . $week . '</a></h2>';
        $body .= '<p>' . ($row['count'] ?? 'Unknown count') . ' · ' . $row['state'] . '</p>';
        if ($row['error'] !== null) $body .= '<p role="alert">Invalid: ' . jdv_admin_escape($row['error']) . '</p>';
        if ($flash && $flash['week'] === $row['week']) {
            $body .= '<p role="status">' . jdv_admin_escape($flash['message']) . '</p>';
            if ($flash['result'] === 'fail' && $flash['retry']) {
                $body .= '<form method="post" action="/owner-admin/"><input type="hidden" name="action" value="approve">'
                    . '<input type="hidden" name="csrf" value="' . jdv_admin_escape(jdv_admin_csrf()) . '">'
                    . '<input type="hidden" name="week" value="' . $week . '">';
                foreach ($flash['withhold'] as $n)
                    $body .= '<input type="hidden" name="withhold[]" value="' . (int)$n . '">';
                $body .= '<button type="submit">Retry</button></form>';
            }
        }
        $body .= '</section>';
    }
    jdv_admin_layout('Pending Police weeks', $body);
}

function jdv_admin_week_page(array $config, string $week): void
{
    $body = '<h1>Police week ' . jdv_admin_escape($week) . '</h1><p><a href="?v=pending">Pending weeks</a></p>';
    try {
        $data = police_read_week($config['pending_dir'], $week);
    } catch (Throwable $e) {
        jdv_admin_layout('Police week', $body . '<p role="alert">' . jdv_admin_escape(jdv_safe_error($e->getMessage())) . '</p>');
        return;
    }
    $csrf = jdv_admin_escape(jdv_admin_csrf());
    $body .= '<form method="post" action="/owner-admin/"><input type="hidden" name="action" value="approve">'
        . '<input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="week" value="' . jdv_admin_escape($week) . '">';
    foreach ($data->records as $i => $record) {
        $n = $i + 1;
        $name = police_photo_name($record);
        $body .= '<section class="pending-card"><h2>Frame ' . $n . ' · ' . jdv_admin_escape((string)$record->name) . '</h2>';
        $body .= '<p>' . jdv_admin_escape((string)$record->date) . ' · '
            . jdv_admin_escape((string)$record->city) . ', ' . jdv_admin_escape((string)$record->state)
            . ' · Age ' . jdv_admin_escape((string)$record->age) . '</p>';
        if ($name !== null) {
            $url = '?v=photo&amp;week=' . rawurlencode($week) . '&amp;name=' . rawurlencode($name);
            $body .= '<img alt="" src="' . $url . '" style="max-width:160px">';
        }
        $body .= '<label><input type="checkbox" name="withhold[]" value="' . $n . '"> Withhold photo</label></section>';
    }
    jdv_admin_layout('Police week', $body . '<button type="submit">Approve week</button></form>');
}

function jdv_admin_police_routes(): void
{
    if (PHP_SAPI === 'cli' || explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0] !== '/owner-admin/') return;
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $view = $_GET['v'] ?? '';
    $post = $method === 'POST' && ($_POST['action'] ?? '') === 'approve';
    if (!$post && !($method === 'GET' && in_array($view, ['pending','week','photo'], true))) return;
    try {
        $config = jdv_admin_config();
        jdv_admin_session($config);
        $now = jdv_admin_now($config);
        if (!isset($_COOKIE['jdv_admin']) || $_COOKIE['jdv_admin'] !== session_id() || !jdv_admin_session_valid($now)) {
            jdv_admin_not_found('/owner-admin/');
            exit;
        }
        if ($post) {
            if (!jdv_admin_post_valid()) { jdv_admin_not_found('/owner-admin/'); exit; }
            $week = $_POST['week'] ?? '';
            $raw = $_POST['withhold'] ?? [];
            if (!is_string($week) || !jdv_date($week) || !is_array($raw)) { jdv_admin_not_found('/owner-admin/'); exit; }
            $hold = [];
            foreach ($raw as $n) {
                if (!is_string($n) || !preg_match('/^[1-9][0-9]{0,8}$/D', $n)) { jdv_admin_not_found('/owner-admin/'); exit; }
                $hold[] = (int)$n;
            }
            $out = jdv_admin_approve($week, $hold, $config);
            $_SESSION['police_result'] = ['week'=>$week, 'withhold'=>$hold,
                'retry'=>in_array($out['message'], ['Approval locked; press Retry',
                    'approved on disk; database stamp failed; press Retry'], true)] + $out;
            header('Location: /owner-admin/?v=pending', true, 303);
            exit;
        }
        $week = $_GET['week'] ?? '';
        if (($view === 'week' || $view === 'photo') && (!is_string($week) || !jdv_date($week))) {
            jdv_admin_not_found('/owner-admin/'); exit;
        }
        $_SESSION['last'] = $now;
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        if ($view === 'photo') {
            $name = $_GET['name'] ?? '';
            $path = is_string($name) ? jdv_admin_photo_path($config, $week, $name) : null;
            if ($path === null) { jdv_admin_not_found('/owner-admin/'); exit; }
            $ext = pathinfo($path, PATHINFO_EXTENSION);
            header('Content-Type: ' . ['jpg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'][$ext]);
            readfile($path);
        } else {
            header('Content-Type: text/html; charset=utf-8');
            if ($view === 'pending') jdv_admin_pending_page($config);
            else jdv_admin_week_page($config, $week);
        }
    } catch (Throwable) {
        http_response_code(500);
        echo 'Unable to load admin right now.';
    }
    exit;
}
