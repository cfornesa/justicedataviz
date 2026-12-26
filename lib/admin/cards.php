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

/** Read the same index and candidate pulls the approval gate reads. */
function jdv_admin_police_counts(string $live, string $pending): array
{
    $index = @police_index($live);
    $approved = [];
    foreach ($index->records ?? [] as $entry) $approved[$entry->week_start] = $entry->pull_sha256;
    $count = 0;
    $invalid = 0;
    foreach (glob($pending . '/pulls/pull-*', GLOB_ONLYDIR) ?: [] as $dir) {
        try {
            $pull = police_pull_summary($pending, basename($dir));
            if ($pull['map'] && $pull['map'] === $approved) continue;
            $count++;
        } catch (Throwable) {
            $count++;
            $invalid++;
        }
    }
    return ['pending'=>$count, 'invalid'=>$invalid, 'approved'=>count($approved),
        'newest'=>$approved ? max(array_keys($approved)) : null];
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

/**
 * One word and its actions for a host-run exhibit.
 *
 * $status is jdv_admin_card_status() output; $job is the latest admin_jobs refresh row.
 * Actions: 'view-failure', 'refresh-primary', 'refresh'.
 *
 * @return array{word: string, actions: list<string>, reason: string}
 */
function jdv_admin_card_state(array|string $status, ?array $job, int $now): array
{
    $state = static fn(string $word, string $reason): array => ['word'=>$word, 'reason'=>$reason,
        'actions'=>['Fresh'=>['refresh'], 'Stale'=>['refresh-primary'],
            'Failed'=>['view-failure', 'refresh'], 'Running'=>[]][$word]];
    $time = static function (?string $value): ?int {
        $parsed = $value === null || $value === '' ? false : strtotime($value);
        return $parsed === false ? null : $parsed;
    };
    if ($job !== null && $job['state'] === 'queued') return $state('Running', 'A refresh is waiting to start.');
    if ($job !== null && $job['state'] === 'running') return $state('Running', 'A refresh is running.');

    $entries = is_array($status) ? $status : [];
    $good = [];
    $attempt = null;
    foreach ($entries as $entry) {
        if (($entry['stale_reason'] ?? null) === 'failed_pull') return $state('Failed', 'The last run failed.');
        $good[] = $time($entry['last_good_at'] ?? null);
        foreach (['last_attempt_at', 'last_good_at'] as $key)
            $attempt = max($attempt, $time($entry[$key] ?? null));
    }
    // A run can fail before it writes a status file. Job times are stored in UTC.
    if ($job !== null && $job['state'] === 'failed') {
        $ran = $job['finished_at'] ?? $job['requested_at'] ?? null;
        $ran = $ran === null ? null : $time($ran . ' UTC');
        if ($attempt === null || ($ran !== null && $ran > $attempt))
            return $state('Failed', 'The last refresh started from admin failed.');
    }
    if (is_string($status)) {
        return $state('Stale', $status === 'not recorded'
            ? 'No run is recorded: there is no status file.'
            : 'The status file could not be read, so no successful run can be confirmed.');
    }
    if (!$good || in_array(null, $good, true)) return $state('Stale', 'No successful run is recorded.');
    foreach ($entries as $entry) {
        if (($entry['state'] ?? null) !== 'ok' && ($entry['stale_reason'] ?? null) !== 'source_behind')
            return $state('Stale', 'The status file marks this exhibit as out of date.');
    }
    return $now - min($good) > 8 * 86400
        ? $state('Stale', 'The last successful run is more than 8 days old.')
        : $state('Fresh', 'The last successful run is within 8 days.');
}

/** A recorded ISO time in words; missing or unreadable values are words too. */
function jdv_admin_card_time(?string $value): string
{
    if ($value === null || $value === '') return 'not recorded';
    $time = strtotime($value);
    return $time === false ? 'recorded in an unreadable form' : gmdate('Y-m-d H:i \U\T\C', $time);
}

/** The declared weekly or daily schedule, with Central time for both halves of the year. */
function jdv_admin_card_schedule(string $cron): string
{
    [$minute, $hour, , , $weekday] = explode(' ', $cron);
    $at = static fn(int $offset): string => sprintf('%02d:%02d', ((int)$hour + 24 - $offset) % 24, (int)$minute);
    return ($weekday === '1' ? 'Weekly, Mondays' : 'Daily') . ' at ' . $at(0) . ' UTC ('
        . $at(6) . ' CST, ' . $at(5) . ' CDT)';
}

function jdv_admin_cards_page(array $config, PDO $db, int $now): void
{
    $rows = jdv_admin_card_rows($db);
    $police = jdv_admin_police_counts($config['data_dir'], $config['pending_dir']);
    $escape = static fn($v): string => jdv_admin_escape((string)$v);
    $notice = $_SESSION['refresh_notice'] ?? null;
    unset($_SESSION['refresh_notice']);
    $cards = '';
    $glance = [];
    foreach (jdv_admin_exhibits() as $slug => $spec) {
        $row = $rows[$slug]['row'] ?? null;
        $rev = $rows[$slug]['revision'] ?? null;
        $title = (string)($row['title'] ?? $slug);
        $status = jdv_admin_card_status($config['data_dir'], $spec['status']);
        $host = $spec['place'] === 'host';
        $entries = is_string($status) ? [] : $status;
        $body = '<h2>' . $escape($title) . '</h2>';

        $details = [['Slug', $slug], ['Run place', $spec['place']], ['Refresh script', $spec['script']],
            ['Arguments', implode(' ', $spec['args']) ?: 'none']];
        foreach ($spec['additional_scripts'] ?? [] as $script => $args) {
            $details[] = ['Refresh script', $script];
            $details[] = ['Arguments', implode(' ', $args) ?: 'none'];
        }
        if (is_string($status)) $details[] = ['Last run', $status];
        // Off-host cards carry no status word, so their state fields are not listed.
        $keys = $host ? ['last_attempt_at','last_good_at','state','stale_reason','last_error']
            : ['last_attempt_at','last_good_at','last_error'];
        foreach ($entries as $layer => $values) {
            $prefix = $slug === 'gaza' ? $layer . ' ' : '';
            foreach ($keys as $key) {
                $missing = in_array($key, ['stale_reason','last_error'], true) ? 'none recorded' : 'not recorded';
                $details[] = [$prefix . $key, $values[$key] ?? $missing];
            }
        }
        if ($spec['cron'] !== null) $details[] = ['Schedule (declared UTC)', $spec['cron']];
        if (!$spec['gate']) $details[] = ['Approval', 'no approval gate'];
        $details[] = ['Published', $row === null ? 'row missing' : ((int)$row['published'] === 1 ? 'listed' : 'not listed')];
        if ($rev === null) {
            $details[] = ['Revision', 'revisions not yet tracked'];
        } else {
            $details[] = ['Live revision', $rev['rev_no']];
            $details[] = ['Drift', jdv_admin_body_sha($row) !== $rev['body_sha256'] ? 'yes' : 'no'];
        }

        $gate = !$spec['gate'] ? [] : [['Pending', $police['pending']], ['Invalid pending', $police['invalid']],
            ['Approved rooms', $police['approved']], ['Newest approved week', $police['newest'] ?? 'none approved']];

        if (!$host) {
            $dates = array_filter(array_map(static fn($e) => strtotime((string)($e['last_good_at'] ?? '')), $entries));
            $body .= '<p><strong>Updated by manual upload</strong>: ' . ($dates
                ? 'last good update ' . gmdate('Y-m-d', min($dates)) . ' (UTC).'
                : (is_string($status) && $status !== 'not recorded'
                    ? 'the date is unknown because the status file could not be read.'
                    : 'no date of a good update is recorded.')) . '</p>';
            foreach ($entries as $values) {
                if (($values['last_error'] ?? null) !== null) {
                    $body .= '<p class="admin-note">The last upload attempt recorded an error. See Run details.</p>';
                    break;
                }
            }
            $cards .= jdv_admin_card($body . jdv_admin_disclosure('Run details', jdv_admin_summary($details)));
            continue;
        }

        try {
            $job = jdv_admin_latest_job($db, $slug);
        } catch (PDOException $e) {
            if (!in_array($e->getCode(), ['42S02','HY000'], true) ||
                !preg_match('/no such table|doesn.t exist|does not exist/i', $e->getMessage())) throw $e;
            $job = null;
        }
        $card = jdv_admin_card_state($status, $job, $now);
        $glance[] = $title . ': ' . $card['word'];
        $body .= '<p>' . jdv_admin_status_word($card['word']) . '</p><p>' . $escape($card['reason']) . '</p>';

        $good = array_map(static fn($e) => $e['last_good_at'] ?? null, $entries);
        $facts = [['Last successful run', jdv_admin_card_time(!$good || in_array(null, $good, true) ? null : min($good))]];
        if ($card['word'] === 'Running') {
            $facts[] = $job['state'] === 'running'
                ? ['Started', jdv_admin_card_time(($job['started_at'] ?? null) === null ? null : $job['started_at'] . ' UTC')]
                : ['Requested, not yet started', jdv_admin_card_time(($job['requested_at'] ?? null) === null ? null : $job['requested_at'] . ' UTC')];
        }
        $next = jdv_admin_cron_next($spec['cron'], $now);
        $facts[] = ['Declared schedule', jdv_admin_card_schedule($spec['cron'])];
        $facts[] = ['Next scheduled run', is_int($next) ? gmdate('Y-m-d H:i \U\T\C', $next) : 'unknown'];
        $body .= jdv_admin_summary(array_merge($facts, $gate));

        foreach ($entries as $values) {
            if (($values['stale_reason'] ?? null) === 'source_behind') {
                $body .= '<p class="admin-note">Limit: the last run succeeded, but the newest data at the source '
                    . 'is older than expected.</p>';
                break;
            }
        }
        $body .= '<p class="admin-note">Fresh means a successful run within 8 days. Stale means more than 8 days, '
            . 'or a failed last run. A failed last run shows as Failed.</p>'
            . '<p class="admin-note">Running shows only for runs started from admin. A scheduled run leaves no job '
            . 'record.</p>';
        if ($job !== null && !in_array($job['state'], ['queued','running'], true)) {
            $body .= '<p>Last run started from admin: ' . $escape($job['summary'] ?? 'Refresh failed')
                . ' · <a href="?v=job&amp;id=' . (int)$job['id'] . '">Job record</a></p>';
        } elseif ($job !== null) {
            $body .= '<p><a href="?v=job&amp;id=' . (int)$job['id'] . '">Job record</a></p>';
        }

        if ($card['actions']) {
            $body .= '<div class="admin-actions">';
            foreach ($card['actions'] as $action) {
                if ($action === 'view-failure') {
                    $errors = [];
                    foreach ($entries as $layer => $values) {
                        if (($values['stale_reason'] ?? null) !== 'failed_pull') continue;
                        $prefix = $slug === 'gaza' ? $layer . ' ' : '';
                        $errors[] = [$prefix . 'Attempted', jdv_admin_card_time($values['last_attempt_at'] ?? null)];
                        $errors[] = [$prefix . 'Error', $values['last_error'] ?? 'none recorded'];
                    }
                    if (!$errors) $errors[] = ['Error', $job['summary'] ?? 'none recorded'];
                    $body .= jdv_admin_disclosure('View failure', jdv_admin_summary($errors), 'primary',
                        'View failure: ' . $title);
                    continue;
                }
                $body .= '<form method="post" action="/owner-admin/"><input type="hidden" name="action" value="refresh">'
                    . '<input type="hidden" name="csrf" value="' . $escape(jdv_admin_csrf()) . '">'
                    . '<input type="hidden" name="slug" value="' . $escape($slug) . '">'
                    . jdv_admin_button('Refresh', $action === 'refresh-primary' ? 'primary' : 'secondary',
                        ['aria-label'=>'Refresh ' . $title]) . '</form>';
            }
            $body .= '</div>';
        }
        $cards .= jdv_admin_card($body . jdv_admin_disclosure('Run details', jdv_admin_summary($details)));
    }
    $head = '<h1>Exhibit cards</h1><p><a href="/owner-admin/">Admin home</a></p>';
    if ($notice === 'noop') $head .= '<p role="status">a run is already in progress</p>';
    if ($notice === 'refused') $head .= '<p role="alert">Refresh refused</p>';
    $head .= '<p role="status">' . $escape('Runs on this host: ' . implode('; ', $glance) . '.') . '</p>';
    jdv_admin_layout('Exhibit cards', $head . $cards, false);
}
