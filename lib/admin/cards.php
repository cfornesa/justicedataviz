<?php
declare(strict_types=1);

require_once __DIR__ . '/store.php';
require_once __DIR__ . '/view.php';
require_once __DIR__ . '/exhibits.php';
require_once __DIR__ . '/runner.php';
require_once __DIR__ . '/cron_next.php';
require_once __DIR__ . '/../../scripts/approve_police_week.php';

function jdv_admin_card_status(string $dir, string $slug): array|string
{
    try {
        $path = "$dir/status/$slug.json";
        if ((file_exists($path) || is_link($path)) && (!is_file($path) || !is_readable($path)))
            return 'status unreadable';
        $status = @jdv_status_read($dir, $slug);
        if ($status === null) return 'not recorded';
        if (($status->schema ?? null) !== 'jdv-status/1' || ($status->exhibit ?? null) !== $slug)
            return 'status unreadable';
        $entries = $slug === 'gaza' ? (array)($status->layers ?? []) : ['status'=>$status];
        if (!$entries) return 'status unreadable';
        $result = [];
        foreach ($entries as $layer => $entry) {
            if (!is_object($entry)) return 'status unreadable';
            foreach (['last_attempt_at','last_good_at','state','stale_reason','last_error'] as $key) {
                $value = $entry->$key ?? null;
                if ($value !== null && !is_string($value)) return 'status unreadable';
                $result[$layer][$key] = $value;
            }
        }
        return $result;
    } catch (Throwable) {
        return 'status unreadable';
    }
}

/** Read the same index and pending files used by the approval command. */
function jdv_admin_police_counts(string $live, string $pending): array
{
    $index = @police_index($live);
    $entries = [];
    foreach ($index->records ?? [] as $entry) $entries[$entry->week_start] = $entry->pull_sha256;
    $count = 0;
    $invalid = 0;
    foreach (glob($pending . '/police-week-*.json') ?: [] as $path) {
        $week = substr(basename($path), strlen('police-week-'), -5);
        try {
            $data = @police_read_week($pending, $week);
            if (!isset($entries[$week]) || $entries[$week] !== $data->content_sha256) $count++;
        } catch (Throwable) {
            $count++;
            $invalid++;
        }
    }
    return ['pending'=>$count, 'invalid'=>$invalid, 'approved'=>count($entries),
        'newest'=>$entries ? max(array_keys($entries)) : null];
}

/** Only SELECTs are issued. Latest publish points at the canonical revision. */
function jdv_admin_card_rows(PDO $db): array
{
    $rows = [];
    foreach ($db->query('SELECT * FROM exhibits')->fetchAll(PDO::FETCH_ASSOC) as $row)
        $rows[$row['slug']] = ['row'=>$row, 'revision'=>null];
    $p = jdv_admin_table('admin_publishes');
    $r = jdv_admin_table('admin_revisions');
    try {
        $sql = "SELECT p.slug, r.rev_no, r.body_sha256 FROM $p p
            JOIN (SELECT slug, MAX(id) AS id FROM $p GROUP BY slug) latest ON latest.id = p.id
            JOIN $r r ON r.id = p.rev_id AND r.slug = p.slug";
        foreach ($db->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $revision) {
            if (isset($rows[$revision['slug']])) $rows[$revision['slug']]['revision'] = $revision;
        }
    } catch (PDOException $e) {
        // The admin tables may precede the revision import or migration.
        if (!in_array($e->getCode(), ['42S02','HY000'], true) ||
            !preg_match('/no such table|doesn.t exist|does not exist/i', $e->getMessage())) throw $e;
    }
    return $rows;
}

function jdv_admin_cards_page(array $config, PDO $db, int $now): void
{
    $rows = jdv_admin_card_rows($db);
    $police = jdv_admin_police_counts($config['data_dir'], $config['pending_dir']);
    $body = '<h1>Exhibit cards</h1><p><a href="/owner-admin/">Admin home</a></p>';
    $escape = static fn($v): string => jdv_admin_escape($v === null ? '—' : (string)$v);
    $notice = $_SESSION['refresh_notice'] ?? null;
    unset($_SESSION['refresh_notice']);
    if ($notice === 'noop') $body .= '<p role="status">a run is already in progress</p>';
    if ($notice === 'refused') $body .= '<p role="alert">Refresh refused</p>';
    foreach (jdv_admin_exhibits() as $slug => $spec) {
        $row = $rows[$slug]['row'] ?? null;
        $rev = $rows[$slug]['revision'] ?? null;
        $body .= '<section class="pending-card"><h2>' . $escape($row['title'] ?? $slug) . '</h2><dl>';
        $field = static function (string $name, $value) use (&$body, $escape): void {
            $body .= '<dt>' . $escape($name) . '</dt><dd>' . $escape($value) . '</dd>';
        };
        $field('Slug', $slug);
        $field('Run place', $spec['place']);
        $field('Refresh script', $spec['script']);
        $field('Arguments', implode(' ', $spec['args']));
        foreach ($spec['additional_scripts'] ?? [] as $script => $args) {
            $field('Refresh script', $script);
            $field('Arguments', implode(' ', $args));
        }
        $status = jdv_admin_card_status($config['data_dir'], $spec['status']);
        if (is_string($status)) {
            $field('Last run', $status);
        } else {
            foreach ($status as $layer => $values) {
                $prefix = $slug === 'gaza' ? $layer . ' ' : '';
                foreach ($values as $key => $value) $field($prefix . $key, $value);
            }
        }
        if ($spec['cron'] === null) {
            $field('Next run', 'off-host, manual upload');
        } else {
            $next = jdv_admin_cron_next($spec['cron'], $now);
            $field('Schedule (declared UTC)', $spec['cron']);
            $field('Next run (declared UTC)', is_int($next) ? gmdate('Y-m-d\TH:i:s\Z', $next) : $next);
        }
        if ($spec['gate']) {
            $field('Pending', $police['pending']);
            $field('Invalid pending', $police['invalid']);
            $field('Approved rooms', $police['approved']);
            $field('Newest approved week', $police['newest']);
        } else {
            $field('Approval', 'no approval gate');
        }
        $field('Published', $row === null ? 'row missing' : ((int)$row['published'] === 1 ? 'listed' : 'not listed'));
        if ($rev === null) {
            $field('Revision', 'revisions not yet tracked');
        } else {
            $field('Live revision', $rev['rev_no']);
            $field('Drift', jdv_admin_body_sha($row) !== $rev['body_sha256'] ? 'yes' : 'no');
        }
        $body .= '</dl>';
        if ($spec['place'] === 'host') {
            try {
                $job = jdv_admin_latest_job($db, $slug);
            } catch (PDOException $e) {
                if (!in_array($e->getCode(), ['42S02','HY000'], true) ||
                    !preg_match('/no such table|doesn.t exist|does not exist/i', $e->getMessage())) throw $e;
                $job = null;
            }
            if ($job !== null) {
                $text = in_array($job['state'], ['queued','running'], true)
                    ? $job['state'] : ($job['summary'] ?? 'Refresh failed');
                $body .= '<p role="status">' . $escape($text) . ' · <a href="?v=job&amp;id='
                    . (int)$job['id'] . '">Job</a></p>';
            }
            $body .= '<form method="post" action="/owner-admin/"><input type="hidden" name="action" value="refresh">'
                . '<input type="hidden" name="csrf" value="' . $escape(jdv_admin_csrf()) . '">'
                . '<input type="hidden" name="slug" value="' . $escape($slug) . '">'
                . '<button type="submit">Refresh now</button></form>';
        } else {
            $body .= '<p>Refresh runs off-host, manual upload</p>';
        }
        $body .= '</section>';
    }
    jdv_admin_layout('Exhibit cards', $body);
}
