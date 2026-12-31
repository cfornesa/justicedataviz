<?php
declare(strict_types=1);

function jdv_admin_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function jdv_admin_layout(string $title, string $body, bool $wrap = true, bool $nav = true): void
{
    $bar = $nav ? jdv_admin_nav($title) : '';
    $title = jdv_admin_escape($title);
    if ($wrap) $body = jdv_admin_card($body);
    echo <<<HTML
<!doctype html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{$title} — Justice Data Viz</title>
  <link rel="stylesheet" href="/assets/shell.css?v=1.6.0">
  <link rel="stylesheet" href="/assets/design/tokens.css?v=1.3.0">
  <link rel="stylesheet" href="/assets/design/admin.css?v=1.9.0">
</head>
<body>
  {$bar}<main class="admin-shell">{$body}</main>
  <script>
    // A live region present at load is not announced. Re-insert its text once the page has settled.
    document.querySelectorAll('[role="status"]').forEach(function (el) {
      var html = el.innerHTML;
      el.textContent = '';
      setTimeout(function () { el.innerHTML = html; }, 200);
    });
  </script>
</body>
</html>
HTML;
}

/**
 * The one navigation bar. The current section follows from the page title, so a page rendered
 * after a POST is marked too.
 */
function jdv_admin_nav(string $title): string
{
    $current = ['Admin home'=>'Admin home', 'Exhibit cards'=>'Exhibit cards', 'Refresh job'=>'Exhibit cards',
        'Pending Police pulls'=>'Pending', 'Police pull photos'=>'Photo review', 'Police pull'=>'Photo review',
        'Edit exhibits'=>'Edit exhibits', 'Edit exhibit'=>'Edit exhibits', 'Revision history'=>'Edit exhibits',
        'Confirm Publish'=>'Edit exhibits', 'Confirm Revert'=>'Edit exhibits', 'Actions log'=>'Actions log'][$title] ?? null;
    $links = ['Admin home'=>'/owner-admin/', 'Exhibit cards'=>'/owner-admin/?v=cards', 'Pending'=>'/owner-admin/?v=pending',
        'Photo review'=>jdv_admin_photo_review_url(), 'Edit exhibits'=>'/owner-admin/?v=edit',
        'Actions log'=>'/owner-admin/?v=log', 'Data and Sources'=>'/sources'];
    $html = '<nav class="admin-nav" aria-label="Admin"><ul>';
    foreach ($links as $label => $href)
        $html .= '<li><a href="' . jdv_admin_escape($href) . '"' . ($label === $current ? ' aria-current="page"' : '')
            . '>' . $label . '</a></li>';
    return $html . '</ul></nav>';
}

/** The waiting pull's photo page, or the Pending page, which says in words that none is waiting. */
function jdv_admin_photo_review_url(): string
{
    try {
        if (function_exists('jdv_admin_config') && function_exists('jdv_admin_police_pull_list')) {
            $pull = jdv_admin_police_waiting(jdv_admin_police_pull_list(jdv_admin_config()));
            if ($pull !== null && $pull['error'] === null) return '/owner-admin/?v=photos&pull=' . rawurlencode($pull['pull']);
        }
    } catch (Throwable) {
        // A store that cannot be read must not take the navigation with it.
    }
    return '/owner-admin/?v=pending#photo-review';
}

/** Card shell. $body is trusted markup built by the caller. */
function jdv_admin_card(string $body): string
{
    return '<section class="admin-card">' . $body . '</section>';
}

/** The one button system: 'primary' or 'secondary'. $label and attribute values are escaped here. */
function jdv_admin_button(string $label, string $variant = 'secondary', array $attributes = []): string
{
    $html = '<button type="submit" class="admin-btn admin-btn-' . ($variant === 'primary' ? 'primary' : 'secondary') . '"';
    foreach ($attributes as $name => $value) $html .= ' ' . $name . '="' . jdv_admin_escape((string)$value) . '"';
    return $html . '>' . jdv_admin_escape($label) . '</button>';
}

/** A word with a shaped mark. Never a control. */
function jdv_admin_status_word(string $word): string
{
    return '<span class="admin-status admin-status-' . jdv_admin_escape(strtolower($word)) . '">'
        . '<span class="admin-status-mark" aria-hidden="true"></span>' . jdv_admin_escape($word) . '</span>';
}

/** @param array<int, array{0: string, 1: string|int}> $pairs Term and value, in order. */
function jdv_admin_summary(array $pairs): string
{
    $html = '<dl class="admin-summary">';
    foreach ($pairs as [$term, $value])
        $html .= '<dt>' . jdv_admin_escape($term) . '</dt><dd>' . jdv_admin_escape((string)$value) . '</dd>';
    return $html . '</dl>';
}

/** Native disclosure. $body is trusted markup; a variant makes the summary look like a button. */
function jdv_admin_disclosure(string $label, string $body, ?string $variant = null, ?string $name = null): string
{
    $class = $variant === null ? '' : ' class="admin-btn admin-btn-' . ($variant === 'primary' ? 'primary' : 'secondary') . '"';
    $aria = $name === null ? '' : ' aria-label="' . jdv_admin_escape($name) . '"';
    return '<details class="admin-disclosure"><summary' . $class . $aria . '>' . jdv_admin_escape($label)
        . '</summary>' . $body . '</details>';
}

function jdv_admin_login_page(string $error): void
{
    $csrf = jdv_admin_escape(jdv_admin_csrf());
    $error = $error === '' ? '' : '<p role="alert">' . jdv_admin_escape($error) . '</p>';
    jdv_admin_layout('Owner sign in', <<<HTML
<h1>Owner sign in</h1>
{$error}
<form method="post" action="/owner-admin/">
  <input type="hidden" name="action" value="login">
  <input type="hidden" name="csrf" value="{$csrf}">
  <label>Password <input type="password" name="password" autocomplete="current-password" required></label>
  <button type="submit" class="admin-btn admin-btn-primary">Sign in</button>
</form>
HTML, true, false);
}

function jdv_admin_shell_page(): void
{
    $csrf = jdv_admin_escape(jdv_admin_csrf());
    $body = '<h1>Admin home</h1><p>Signed in.</p>' . jdv_admin_card(jdv_admin_home_pending())
        . jdv_admin_card('<h2>Exhibits</h2>' . jdv_admin_home_exhibits())
        . '<form method="post" action="/owner-admin/"><input type="hidden" name="action" value="logout">'
        . '<input type="hidden" name="csrf" value="' . $csrf . '"><button type="submit">Sign out</button></form>';
    jdv_admin_layout('Admin home', $body, false);
}

/** The same pending count the cards page shows, and the door to withholding. */
function jdv_admin_home_pending(): string
{
    try {
        require_once __DIR__ . '/cards.php';
        $config = jdv_admin_config();
        $counts = jdv_admin_police_counts($config['data_dir'], $config['pending_dir']);
        $count = $counts['pending'] . ($counts['invalid'] ? ' (' . $counts['invalid'] . ' cannot be read)' : '');
    } catch (Throwable) {
        $count = 'count not available';
    }
    return '<h2>Police</h2><p><a href="/owner-admin/?v=pending">Pending Police pulls: ' . jdv_admin_escape($count) . '</a></p>'
        . '<p><a href="/owner-admin/?v=pending#withhold">Withhold a record or photo</a></p>';
}

/** One short status line for each exhibit. Read only; the cards page holds the detail. */
function jdv_admin_home_exhibits(): string
{
    try {
        require_once __DIR__ . '/cards.php';
        $config = jdv_admin_config();
        $now = jdv_admin_now($config);
        $db = jdv_get_pdo();
        $rows = jdv_admin_card_rows($db);
        $html = '<ul class="admin-exhibits">';
        foreach (jdv_admin_exhibits() as $slug => $spec) {
            $status = jdv_admin_card_status($config['data_dir'], $spec['status']);
            // The same date rules as the cards page, so the two never disagree.
            $entries = is_string($status) ? [] : $status;
            $good = array_map(static fn($e) => $e['last_good_at'] ?? null, $entries);
            if ($spec['place'] === 'host') {
                $good = !$good || in_array(null, $good, true) ? null : min($good);
            } else {
                $good = array_filter($good);
                $good = $good ? min($good) : null;
            }
            $when = jdv_admin_escape(is_string($status) && $status !== 'not recorded'
                ? 'unknown, the status file could not be read' : jdv_admin_card_time($good));
            if ($spec['place'] === 'host') {
                $line = jdv_admin_status_word(jdv_admin_card_state($status, jdv_admin_latest_job($db, $slug), $now)['word'])
                    . ' Last successful run: ' . $when . '.';
            } else {
                $line = 'Updated by manual upload. Last good update: ' . $when . '.';
                if (array_filter(array_column($entries, 'last_error'), static fn($e) => $e !== null))
                    $line .= ' The last upload attempt recorded an error.';
            }
            $html .= '<li class="admin-exhibit"><strong>' . jdv_admin_escape((string)($rows[$slug]['row']['title'] ?? $slug))
                . '</strong><br>' . $line . '</li>';
        }
        return $html . '</ul>';
    } catch (Throwable) {
        return '<p>Exhibit status is not available right now.</p>';
    }
}

function jdv_admin_not_found(string $path): void
{
    http_response_code(404);
    $message = jdv_admin_escape('No published exhibit matches "' . trim($path, '/') . '".');
    echo <<<HTML
<!doctype html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>404 — Justice Data Viz</title>
  <link rel="stylesheet" href="/assets/shell.css?v=1.6.0">
</head>
<body>
  <header class="site-header">
    <a class="site-brand" href="/">Justice Data Viz</a>
    <nav class="site-nav" aria-label="Primary">
      <a href="/">Home</a>
      <a href="/sources">Data and Sources</a>
    </nav>
  </header>
  <main class="simple-page">
    <div class="simple-card">
      <h1>404 — Not Found</h1>
      <p>{$message}</p>
      <div class="simple-links">
        <a href="/">Home</a>
        <a href="/sources">Data and Sources</a>
      </div>
    </div>
  </main>
  <footer class="site-footer">
    <div class="site-footer-inner">
      <span>Justice Data Viz — a Fornesus project</span>
      <a href="https://justicedataviz.com" rel="noopener noreferrer">justicedataviz.com</a>
    </div>
  </footer>
</body>
</html>
HTML;
}

/** Prose keeps a two-thirds measure (66ch, as on the pending page). Only tables run full width. */
function jdv_admin_reading_style(): string
{
    return '<style>.admin-reading{max-inline-size:66ch}.admin-log{padding-inline-start:0;list-style:none}'
        . '.admin-log>li{margin-block-end:1rem}.admin-log p{margin-block:0}'
        . '.admin-reading label{display:block}.admin-reading input:not([type]){display:block;inline-size:100%}</style>';
}

/** Plain exhibit names for log sentences. The key itself stays in the detail layer. */
function jdv_admin_log_exhibit(?string $slug): string
{
    $names = ['police-murders'=>'Police Murders', 'government-killings'=>'Government Killings', 'gaza'=>'Gaza',
        'media-mentions'=>'Media Mentions', 'ice'=>'ICE Detentions and Deportations', 'incarceration'=>'Incarceration'];
    return isset($names[$slug ?? '']) ? 'the ' . $names[$slug] . ' exhibit' : 'an exhibit the log does not name';
}

/**
 * Split a Police row's detail into the person label and the failure reason.
 * @return array{0: ?string, 1: ?string}
 */
function jdv_admin_log_police_detail(array $row): array
{
    $detail = (string)($row['detail'] ?? '');
    if ($detail === '') return [null, null];
    if ($row['action'] === 'approve') return [null, $detail];
    $reason = null;
    if ($row['result'] === 'fail') {
        $parts = explode(' · ', $detail);
        if (preg_match('/(?:press Retry|audit log unavailable)$/D', (string)end($parts))) $reason = array_pop($parts);
        $detail = implode(' · ', $parts);
    }
    return [$detail === '' ? null : $detail, $reason];
}

/** Turn "Name · date · city, ST" labels into words. A bare key or an empty name is not a name. */
function jdv_admin_log_person(?string $label, bool $joined = false): ?string
{
    if ($label === null) return null;
    $people = [];
    // Only a resolve joins several labels, with ' / '.
    foreach ($joined ? explode(' / ', $label) : [$label] as $one) {
        $parts = explode(' · ', $one);
        $name = trim(array_shift($parts));
        if ($name === '' || str_starts_with($name, '·') || preg_match('/^key [a-f0-9]+$/D', $name)) return null;
        $people[] = $name . ($parts ? ' (' . implode(', ', $parts) . ')' : '');
    }
    return implode(' and ', $people);
}

/** One short active sentence naming actor, action, object and result, from the stored columns only. */
function jdv_admin_log_sentence(array $row): string
{
    $result = (string)$row['result'];
    $at = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', (string)$row['at'], new DateTimeZone('UTC'));
    $when = $at === false ? 'at a time the log does not give' : 'on ' . $at->format('M j, Y \a\t H:i') . ' UTC';
    $actor = $row['actor'] === 'system' ? 'The system' : 'The owner';
    $thing = jdv_admin_log_exhibit($row['slug']);
    $detail = (string)($row['detail'] ?? '');
    $outcome = ['ok'=>'it succeeded', 'noop'=>'nothing changed', 'fail'=>'it failed'][$result] ?? 'the result is not known';
    // Each entry is [ok, noop, fail].
    $pick = static fn(array $words): string => $words[['ok'=>0, 'noop'=>1, 'fail'=>2][$result] ?? 2];
    $tried = static fn(string $done, string $verb) => $pick([$done, "asked to $verb", "tried to $verb"]);

    switch ($row['action']) {
        case 'login':
            $did = $tried('signed in to the admin area', 'sign in to the admin area');
            break;
        case 'logout':
            $did = $tried('signed out of the admin area', 'sign out of the admin area');
            break;
        case 'lockout':
            // The column says "owner", but a locked-out person has not proved who they are.
            $actor = 'Someone signing in as the owner';
            $did = 'hit the sign-in lock on the admin area after too many wrong passwords';
            if ($result === 'fail') $outcome = 'the sign-in failed';
            break;
        case 'import':
            $did = $tried("imported $thing into revision history", "import $thing into revision history");
            break;
        case 'publish':
            $did = $tried("published $thing", "publish $thing");
            // Only a publish that was written and then failed the live-page check keeps a target.
            if ($result === 'fail' && $row['target'] !== null) {
                $did = "published $thing";
                $outcome = 'the check of the live page failed';
            }
            break;
        case 'revert':
            $did = $tried("reverted $thing to its earlier version", "revert $thing to its earlier version");
            if ($result === 'fail' && $row['target'] !== null) {
                $did = "reverted $thing to its earlier version";
                $outcome = 'the check of the live page failed';
            }
            break;
        case 'draft':
            $did = match ($detail) {
                'Draft saved' => "saved a draft of $thing",
                'Draft discarded' => "discarded the draft of $thing",
                'No draft change' => "asked to save a draft of $thing",
                'No draft to discard' => "asked to discard a draft of $thing that did not exist",
                'Draft save failed' => "tried to save a draft of $thing",
                'Draft discard failed' => "tried to discard the draft of $thing",
                default => $tried("saved or discarded a draft of $thing", "save or discard a draft of $thing"),
            };
            if (!in_array($detail, ['Draft saved', 'Draft discarded', 'No draft change', 'No draft to discard',
                'Draft save failed', 'Draft discard failed'], true))
                $outcome .= ' (the log does not say whether it was a save or a discard)';
            break;
        case 'refresh':
            $did = match ($detail) {
                'queued' => $tried("queued a data refresh for $thing", "queue a data refresh for $thing"),
                'finished' => $pick(["finished a data refresh for $thing",
                    "skipped a data refresh for $thing because another run was in progress",
                    "tried to finish a data refresh for $thing"]),
                'already running' => "asked to refresh $thing while a refresh was already running",
                'refused' => "asked to refresh $thing and was refused",
                'start failed' => "tried to start a data refresh for $thing",
                default => $tried("refreshed $thing", "refresh $thing"),
            };
            break;
        case 'approve':
            $did = $pick(['approved and published a Police data pull for ' . $thing,
                'asked to approve a Police data pull for ' . $thing . ' that was already approved',
                'tried to approve a Police data pull for ' . $thing]);
            break;
        case 'withhold':
        case 'resolve':
            [$label, $reason] = jdv_admin_log_police_detail($row);
            $person = jdv_admin_log_person($label, $row['action'] === 'resolve');
            $kind = preg_match('/^(record|photo) /', (string)$row['target'], $m) ? $m[1] : 'entry';
            if ($row['action'] === 'withhold') {
                $object = $person === null ? "the $kind of a person the log does not name" : "the $kind of $person";
                $did = $tried("withheld $object from $thing", "withhold $object from $thing");
            } else {
                $object = $person === null ? 'a person the log does not name' : $person;
                $did = $tried("lifted the withhold on $object in $thing", "lift the withhold on $object in $thing");
            }
            if ($result === 'fail' && str_contains((string)$reason, 'public files updated'))
                $outcome = 'the public files changed but the database did not';
            elseif ($result === 'fail' && str_contains((string)$reason, 'recorded; publication incomplete'))
                $outcome = 'it was recorded but publishing did not finish';
            break;
        default:
            $did = "did something this log cannot describe to $thing";
    }
    return "$actor $did $when; $outcome.";
}

/** Technical IDs only, labelled, for the disclosed layer under a sentence. @return array<int, array{0: string, 1: string}> */
function jdv_admin_log_details(array $row): array
{
    $action = (string)$row['action'];
    $pairs = [['Log entry', (string)$row['id']]];
    if ($row['slug'] !== null) $pairs[] = ['Exhibit key', (string)$row['slug']];
    if ($row['target'] !== null) {
        $target = (string)$row['target'];
        $term = ['publish'=>'Revision ID', 'revert'=>'Revision ID', 'approve'=>'Pull ID', 'refresh'=>'Job number',
            'withhold'=>'Record key', 'resolve'=>'Record key'][$action] ?? 'Target ID';
        if ($action === 'withhold') $target = preg_replace('/^(?:record|photo) /', '', $target);
        $pairs[] = [$term, $target];
    }
    if (in_array($action, ['approve', 'withhold', 'resolve'], true)) {
        $reason = jdv_admin_log_police_detail($row)[1];
        if ($reason !== null) $pairs[] = ['Recorded reason', $reason];
    }
    return $pairs;
}

function jdv_admin_log_page(array $rows, int $page): void
{
    $heading = !$rows ? 'No entries on this page'
        : ($page === 1 ? 'Newest entries first' : 'Older entries, page ' . $page);
    $body = jdv_admin_reading_style() . '<div class="admin-reading"><h1>Actions log</h1>'
        . '<p><a href="/owner-admin/">Admin home</a></p><h2>' . $heading . '</h2><ol class="admin-log">';
    foreach ($rows as $row) {
        $body .= '<li><p>' . jdv_admin_escape(jdv_admin_log_sentence($row)) . '</p>'
            . jdv_admin_disclosure('Details', jdv_admin_summary(jdv_admin_log_details($row)), null,
                'Details for log entry ' . $row['id']) . '</li>';
    }
    $body .= '</ol><nav aria-label="Log pages">';
    if ($page > 1) $body .= '<a href="?v=log&amp;page=' . ($page - 1) . '">Previous</a> ';
    if (count($rows) === 50) $body .= '<a href="?v=log&amp;page=' . ($page + 1) . '">Next</a>';
    jdv_admin_layout('Actions log', $body . '</nav></div>');
}
