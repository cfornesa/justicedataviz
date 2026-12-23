<?php
declare(strict_types=1);

/**
 * Shared page shell for Justice Data Viz (Slice 1B).
 * Serves:
 *   - Home page (/) with exhibit cards read from `exhibits`
 *   - Data and Sources page (/sources) with table metadata + verbatim honesty notes
 *   - Exhibit pages (/<slug>) preserving Slice 0 behavior
 *   - Plain View (/<slug>?view=plain), server-rendered with no JavaScript
 *   - Embed route (/<slug>/embed) stripping site chrome and keeping the credit footer
 */

function jdv_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function jdv_safe_url(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $url) === 1 || str_starts_with($url, '/')) {
        return $url;
    }
    return '';
}

function jdv_find_lib_file(string $filename): ?string
{
    $candidates = [
        dirname(__DIR__) . '/lib/' . $filename,
        dirname(__DIR__, 2) . '/jdv-test/lib/' . $filename,
        dirname(__DIR__, 3) . '/jdv-test/lib/' . $filename,
        dirname(__DIR__, 4) . '/jdv-test/lib/' . $filename,
    ];
    $home = $_SERVER['HOME'] ?? getenv('HOME') ?: '';
    if (is_string($home) && $home !== '') {
        $candidates[] = rtrim($home, '/') . '/jdv-test/lib/' . $filename;
    }

    foreach ($candidates as $path) {
        if (is_file($path) && is_readable($path)) {
            return $path;
        }
    }

    return null;
}

function jdv_load_db_helper(): void
{
    $path = jdv_find_lib_file('db.php');
    if ($path === null) {
        throw new RuntimeException('Database helper not found.');
    }
    require_once $path;
}

/**
 * @return array<string, string>
 */
function jdv_load_honesty_notes(): array
{
    $path = jdv_find_lib_file('honesty_notes.php');
    if ($path === null) {
        return [];
    }
    $notes = require $path;
    return is_array($notes) ? $notes : [];
}

function jdv_resolve_theme(string $default = 'dark'): string
{
    $themeDefault = strtolower(trim($default));
    if (!in_array($themeDefault, ['dark', 'light'], true)) {
        $themeDefault = 'dark';
    }
    $theme = $themeDefault;
    if (isset($_GET['theme']) && is_string($_GET['theme'])) {
        $requestedTheme = strtolower(trim($_GET['theme']));
        if (in_array($requestedTheme, ['dark', 'light'], true)) {
            $theme = $requestedTheme;
        }
    }
    return $theme;
}

function jdv_has_updated_at(string $raw): bool
{
    $raw = trim($raw);
    return $raw !== '' && !str_starts_with($raw, '0000-00-00');
}

function jdv_format_updated_at(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') {
        return 'Unknown';
    }
    try {
        $dt = new DateTimeImmutable($raw, new DateTimeZone('UTC'));
        return $dt->format('Y-m-d H:i') . ' UTC';
    } catch (Throwable) {
        return $raw;
    }
}

function jdv_render_site_header(string $active = '', string $target = 'content-start'): string
{
    $homeCurrent = $active === 'home' ? ' aria-current="page"' : '';
    $sourcesCurrent = $active === 'sources' ? ' aria-current="page"' : '';

    return <<<HTML
  <a class="skip-link" href="#{$target}">Skip to content</a>
  <header class="site-header">
    <a class="site-brand" href="/">Justice Data Viz</a>
    <nav class="site-nav" aria-label="Primary">
      <a href="/"{$homeCurrent}>Home</a>
      <a href="/sources"{$sourcesCurrent}>Data and Sources</a>
    </nav>
  </header>
HTML;
}

function jdv_render_site_footer(): string
{
    return <<<HTML
  <footer class="site-footer">
    <div class="site-footer-inner">
      <span>Justice Data Viz — a Fornesus project</span>
      <a href="https://justicedataviz.com" rel="noopener noreferrer">justicedataviz.com</a>
    </div>
  </footer>
HTML;
}

/**
 * @return array<int, array<string, mixed>>
 */
function jdv_fetch_published_exhibits(PDO $pdo): array
{
    $stmt = $pdo->prepare(
        'SELECT id, slug, title, description, source_name, source_url, credit_line, data_path, updated_at, sort_order
         FROM exhibits
         WHERE published = 1
         ORDER BY sort_order ASC, id ASC'
    );
    $stmt->execute();
    $rows = $stmt->fetchAll();
    return is_array($rows) ? $rows : [];
}

/**
 * Read a local exhibit JSON file from public/data/ with realpath boundary validation.
 *
 * @return array<int|string, mixed>|null
 */
function jdv_read_exhibit_json(string $dataPath): ?array
{
    $dataPath = trim($dataPath);
    if ($dataPath === '' || !str_starts_with($dataPath, '/data/')) {
        return null;
    }

    $dataRoot = realpath(__DIR__ . '/data');
    if ($dataRoot === false) {
        return null;
    }

    $relative = substr($dataPath, strlen('/data/'));
    if ($relative === '' || str_contains($relative, "\0")) {
        return null;
    }

    $filePath = realpath($dataRoot . DIRECTORY_SEPARATOR . $relative);
    if ($filePath === false || !str_starts_with($filePath, $dataRoot . DIRECTORY_SEPARATOR)) {
        return null;
    }

    if (!is_file($filePath) || !is_readable($filePath)) {
        return null;
    }

    $raw = file_get_contents($filePath);
    if ($raw === false) {
        return null;
    }

    $decoded = json_decode($raw, true);
    if (isset($decoded['records']) && is_array($decoded['records'])) {
        return $decoded['records'];
    }
    return is_array($decoded) ? $decoded : null;
}

function jdv_render_404(string $message = 'Exhibit not found.'): void
{
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    $theme = jdv_escape(jdv_resolve_theme('dark'));
    $header = jdv_render_site_header();
    $footer = jdv_render_site_footer();
    $msg = jdv_escape($message);
    echo <<<HTML
<!doctype html>
<html lang="en" data-theme="{$theme}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>404 — Justice Data Viz</title>
  <link rel="stylesheet" href="/assets/shell.css?v=1.5.0">
</head>
<body>
{$header}
  <main id="content-start" tabindex="-1" class="simple-page">
    <div class="simple-card">
      <h1>404 — Not Found</h1>
      <p>{$msg}</p>
      <div class="simple-links">
        <a href="/">Home</a>
        <a href="/sources">Data and Sources</a>
      </div>
    </div>
  </main>
{$footer}
</body>
</html>
HTML;
    exit;
}

function jdv_render_server_error(string $message = 'Unable to load page right now.'): void
{
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    $msg = jdv_escape($message);
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>500 — Justice Data Viz</title><link rel="stylesheet" href="/assets/shell.css?v=1.5.0"></head><body><main id="content-start" tabindex="-1" class="simple-page"><div class="simple-card"><h1>500 — Server Error</h1><p>' . $msg . '</p></div></main></body></html>';
    exit;
}

function jdv_render_home(PDO $pdo, string $theme): void
{
    $rows = jdv_fetch_published_exhibits($pdo);
    $themeEsc = jdv_escape($theme);
    $header = jdv_render_site_header('home');
    $footer = jdv_render_site_footer();

    $cardsHtml = '';
    foreach ($rows as $row) {
        $slug = (string) ($row['slug'] ?? '');
        $slugUrl = '/' . rawurlencode($slug);
        $plainUrl = $slugUrl . '?view=plain';
        $titleEsc = jdv_escape((string) ($row['title'] ?? ''));
        $descEsc = jdv_escape((string) ($row['description'] ?? ''));
        $sourceNameEsc = jdv_escape((string) ($row['source_name'] ?? ''));
        $updatedRaw = (string) ($row['updated_at'] ?? '');

        $updatedMeta = '';
        if (jdv_has_updated_at($updatedRaw)) {
            $updatedIsoEsc = jdv_escape($updatedRaw);
            $updatedLabelEsc = jdv_escape(jdv_format_updated_at($updatedRaw));
            $updatedMeta = '<span>Updated: <time datetime="' . $updatedIsoEsc . '">' . $updatedLabelEsc . '</time></span>';
        }

        $slugUrlEsc = jdv_escape($slugUrl);
        $plainUrlEsc = jdv_escape($plainUrl);

        $cardsHtml .= <<<HTML
      <article class="exhibit-card">
        <h2 class="exhibit-card-title"><a href="{$slugUrlEsc}">{$titleEsc}</a></h2>
        <p class="exhibit-card-description">{$descEsc}</p>
        <div class="exhibit-card-meta">
          <span>Source: {$sourceNameEsc}</span>
          {$updatedMeta}
        </div>
        <div class="exhibit-card-actions">
          <a class="card-link-primary" href="{$slugUrlEsc}">Open exhibit</a>
          <a class="card-link-secondary" href="{$plainUrlEsc}">Plain view</a>
        </div>
      </article>

HTML;
    }

    if ($cardsHtml === '') {
        $cardsHtml = '<p class="empty-state">No published exhibits found.</p>';
    }

    http_response_code(200);
    header('Content-Type: text/html; charset=utf-8');
    echo <<<HTML
<!doctype html>
<html lang="en" data-theme="{$themeEsc}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Justice Data Viz</title>
  <link rel="stylesheet" href="/assets/shell.css?v=1.5.0">
</head>
<body>
{$header}
  <main id="content-start" tabindex="-1" class="page-main">
    <section class="page-intro">
      <h1>Justice Data Viz</h1>
      <p>Interactive public-data exhibits. Choose an exhibit to open its page or browse the no-JavaScript Plain View.</p>
    </section>
    <section class="exhibit-grid" aria-label="Exhibits">
{$cardsHtml}    </section>
  </main>
{$footer}
</body>
</html>
HTML;
    exit;
}

function jdv_exhibit_link(array $exhibit): string
{
    $url = jdv_escape('/' . rawurlencode((string)$exhibit['slug']));
    $title = jdv_escape((string)$exhibit['title']);
    return '<a class="exhibit-return-link" href="' . $url . '" aria-label="Open exhibit: ' . $title . '">Open exhibit</a>';
}

function jdv_source_status(string $slug): string
{
    $unrecorded = 'Data status: not recorded';
    if (preg_match('/\A[a-z0-9-]+\z/', $slug) !== 1) {
        return $unrecorded;
    }
    $path = __DIR__ . '/data/status/' . $slug . '.json';
    if (!is_file($path) || realpath(dirname($path)) !== dirname((string) realpath($path))) {
        return $unrecorded;
    }
    $json = @file_get_contents($path);
    $status = $json === false ? null : json_decode($json, true);
    if (!is_array($status) || ($status['schema'] ?? null) !== 'jdv-status/1') {
        return $unrecorded;
    }
    $good = $status['last_good_at'] ?? null;
    $newest = $status['source_newest'] ?? null;
    $date = static fn ($value): ?string => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}(?:T|$)/', $value) === 1
        ? substr($value, 0, 10) : null;
    $goodDate = $date($good);
    $newestDate = $date($newest);
    if (($status['state'] ?? null) === 'ok' && $goodDate !== null) {
        $line = 'Data status: current, last good update ' . $goodDate;
    } elseif (($status['state'] ?? null) === 'stale' && ($status['stale_reason'] ?? null) === 'failed_pull') {
        $line = 'Data status: STALE. The last pull failed. ' . ($goodDate !== null
            ? 'Showing the last good file from ' . $goodDate . '.' : 'Last good update not recorded.');
    } elseif (($status['state'] ?? null) === 'stale' && ($status['stale_reason'] ?? null) === 'source_behind' && $newestDate !== null) {
        $line = "Data status: STALE. The source file's newest record is dated " . $newestDate
            . ($goodDate !== null ? '; last checked ' . $goodDate : '') . '.';
    } else {
        return $unrecorded;
    }
    return jdv_escape($line);
}

/**
 * @param array<string, string> $honestyNotes
 */
function jdv_render_sources(PDO $pdo, string $theme, array $honestyNotes): void
{
    $rows = jdv_fetch_published_exhibits($pdo);
    $themeEsc = jdv_escape($theme);
    $header = jdv_render_site_header('sources');
    $footer = jdv_render_site_footer();

    $entriesHtml = '';
    foreach ($rows as $row) {
        $slug = (string) ($row['slug'] ?? '');
        $slugEsc = jdv_escape($slug);
        $slugUrl = '/' . rawurlencode($slug);
        $plainUrl = $slugUrl . '?view=plain';
        $slugUrlEsc = jdv_escape($slugUrl);
        $plainUrlEsc = jdv_escape($plainUrl);
        $titleEsc = jdv_escape((string) ($row['title'] ?? ''));
        $descEsc = jdv_escape((string) ($row['description'] ?? ''));
        $sourceNameEsc = jdv_escape((string) ($row['source_name'] ?? ''));
        $sourceUrlSafe = jdv_safe_url((string) ($row['source_url'] ?? ''));
        $sourceUrlEsc = jdv_escape($sourceUrlSafe);
        $creditLineEsc = jdv_escape((string) ($row['credit_line'] ?? ''));
        $statusLine = jdv_source_status($slug);
        $exhibitLink = jdv_exhibit_link($row);
        $updatedRaw = (string) ($row['updated_at'] ?? '');

        $sourceValue = $sourceUrlEsc !== ''
            ? '<a href="' . $sourceUrlEsc . '" target="_blank" rel="noopener noreferrer">' . $sourceNameEsc . '</a>'
            : $sourceNameEsc;

        $updatedBlock = '';
        if (jdv_has_updated_at($updatedRaw)) {
            $updatedIsoEsc = jdv_escape($updatedRaw);
            $updatedLabelEsc = jdv_escape(jdv_format_updated_at($updatedRaw));
            $updatedBlock = '<dt>Updated</dt><dd><time datetime="' . $updatedIsoEsc . '">' . $updatedLabelEsc . '</time></dd>';
        }

        $honestyBlock = '';
        if (isset($honestyNotes[$slug]) && trim($honestyNotes[$slug]) !== '') {
            $honestyEsc = jdv_escape($honestyNotes[$slug]);
            $honestyBlock = '<p class="source-entry-honesty"><strong>Honesty notes:</strong> ' . $honestyEsc . '</p>';
        }

        $entriesHtml .= <<<HTML
      <article class="source-entry" id="source-{$slugEsc}">
        <div class="source-entry-header">
          <h2 class="source-entry-title"><a href="{$slugUrlEsc}">{$titleEsc}</a></h2>
          <div class="source-entry-links">
            {$exhibitLink}
            <a href="{$plainUrlEsc}">Plain view</a>
          </div>
        </div>
        <p class="source-entry-description">{$descEsc}</p>
        <dl class="source-entry-meta">
          <dt>Source</dt>
          <dd>{$sourceValue}</dd>
          <dt>Credit</dt>
          <dd>{$creditLineEsc}</dd>
          {$updatedBlock}
        </dl>
        <p>{$statusLine}</p>
        {$honestyBlock}
      </article>

HTML;
    }

    if ($entriesHtml === '') {
        $entriesHtml = '<p class="empty-state">No published exhibits found.</p>';
    }

    http_response_code(200);
    header('Content-Type: text/html; charset=utf-8');
    echo <<<HTML
<!doctype html>
<html lang="en" data-theme="{$themeEsc}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Data and Sources — Justice Data Viz</title>
  <link rel="stylesheet" href="/assets/shell.css?v=1.5.0">
</head>
<body>
{$header}
  <main id="content-start" tabindex="-1" class="page-main">
    <section class="page-intro">
      <h1>Data and Sources</h1>
      <p>Source metadata, credit lines, and honesty notes for every published exhibit. Gaps in the source are shown as gaps.</p>
    </section>
    <div class="sources-list">
{$entriesHtml}    </div>
  </main>
{$footer}
</body>
</html>
HTML;
    exit;
}

function jdv_police_room_verified(string $file, array $entry): bool
{
    $hash = $entry['sha256'] ?? null;
    $path = realpath(__DIR__ . '/data/' . $file);
    $root = realpath(__DIR__ . '/data');
    return is_string($hash) && preg_match('/\A[a-f0-9]{64}\z/', $hash) === 1
        && $root !== false && $path !== false && str_starts_with($path, $root . DIRECTORY_SEPARATOR)
        && is_file($path) && is_readable($path) && hash_file('sha256', $path) === $hash;
}

/** @return array{entries: array, selected: ?array, path: ?string, message: string} */
function jdv_police_rooms(): array
{
    $entries = jdv_read_exhibit_json('/data/police-rooms.json') ?? [];
    $entries = array_values(array_filter($entries, static function ($entry): bool {
        return is_array($entry)
            && is_string($entry['week_start'] ?? null)
            && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $entry['week_start']) === 1
            && is_string($entry['week_end'] ?? null)
            && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $entry['week_end']) === 1
            && ($entry['file'] ?? null) === 'police-week-' . $entry['week_start'] . '.json';
    }));
    usort($entries, static fn ($a, $b) => strcmp($b['week_start'], $a['week_start']));
    $selected = null;
    $requested = array_key_exists('room', $_GET);
    $room = $_GET['room'] ?? null;
    if (!$requested) {
        $selected = $entries[0] ?? null;
    } elseif (is_string($room) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $room) === 1) {
        foreach ($entries as $entry) {
            if ($entry['week_start'] === $room) {
                $selected = $entry;
                break;
            }
        }
    }
    $path = $selected === null ? null : ($requested ? '/data/' . $selected['file'] : '/data/police-latest-week.json');
    $message = $entries === [] ? 'No approved room yet' : 'This room is not approved or does not exist';
    $entries = array_values(array_filter($entries, static fn ($entry) => jdv_police_room_verified($entry['file'], $entry)));
    if ($selected !== null && (!in_array($selected, $entries, true)
        || (!$requested && !jdv_police_room_verified('police-latest-week.json', $selected)))) {
        $selected = null;
        $path = null;
    }
    return compact('entries', 'selected', 'path', 'message');
}

function jdv_police_room_list(array $entries): string
{
    if ($entries === []) return '';
    $html = '<nav aria-label="Approved rooms"><h2>Approved rooms</h2>';
    $month = '';
    foreach ($entries as $entry) {
        $next = substr($entry['week_start'], 0, 7);
        if ($next !== $month) {
            if ($month !== '') $html .= '</ul>';
            $month = $next;
            $html .= '<h3>' . jdv_escape($month) . '</h3><ul>';
        }
        $start = jdv_escape($entry['week_start']);
        $end = jdv_escape($entry['week_end']);
        $count = jdv_escape((string) ($entry['count'] ?? ''));
        $html .= '<li><a href="?view=plain&amp;room=' . $start . '">' . $start . ' to ' . $end . ' · ' . $count . ' records</a></li>';
    }
    return $html . '</ul></nav>';
}

function jdv_police_plain(array $exhibit): string
{
    $lib = jdv_find_lib_file('query/police-murders.php');
    if ($lib === null) return '<p>Data file unavailable</p>';
    require_once $lib;
    $dir = __DIR__ . '/data';
    $meta = jdv_police_meta($dir);
    $rooms = jdv_police_rooms();
    $list = jdv_police_room_list($rooms['entries']);
    if ($rooms['selected'] === null && (array_key_exists('room', $_GET) ||
        (!isset($_GET['from']) && !isset($_GET['to']) && !$rooms['selected']))) {
        return $list . '<p role="alert">' . jdv_escape($rooms['message']) . '</p>';
    }
    $params = [];
    foreach (['from','to','race','gender','state','age_min','age_max','sort','batch'] as $key) {
        if (array_key_exists($key, $_GET)) $params[$key] = $_GET[$key];
    }
    if (array_key_exists('room', $_GET)) {
        $room = $_GET['room'];
        if (!is_string($room) || !in_array($room, $meta['approved_weeks'], true)) {
            return $list . '<p role="alert">' . ($meta['approved_weeks'] ? 'This room is not approved or does not exist' : 'No approved room yet') . '</p>';
        }
        $params = [
            'from' => $room,
            'to' => (new DateTimeImmutable($room))->modify('+6 days')->format('Y-m-d'),
        ];
    }
    // Empty optional form controls represent an unset filter.
    foreach (['from','to','age_min','age_max'] as $key) {
        if (($params[$key] ?? null) === '') unset($params[$key]);
    }
    // The room fills missing bounds from coverage and keeps dates inside it.
    if (isset($params['from']) || isset($params['to'])) {
        $from = $params['from'] ?? $meta['coverage']['start'];
        $to = $params['to'] ?? $meta['coverage']['end'];
        if (jdv_date($from) && jdv_date($to) && $meta['coverage']['start'] && $meta['coverage']['end']) {
            $from = max($from, $meta['coverage']['start']);
            $to = min($to, $meta['coverage']['end']);
            if ($from > $to) [$from, $to] = [$to, $from];
            $params['from'] = $from;
            $params['to'] = $to;
        }
    }
    $result = jdv_query_police($params, $dir);
    $error = '';
    if (isset($result['error'])) {
        $error = '<p role="alert">Invalid filter values. Showing the default view.</p>';
        $params = [];
        $result = jdv_query_police([], $dir);
    }
    $q = $result['query'];
    $form = '<form method="get" class="plain-filters"><input type="hidden" name="view" value="plain"><fieldset><legend>Timeline</legend>';
    foreach (['from'=>'Start date','to'=>'End date'] as $key=>$label) {
        $form .= '<label>' . $label . ' <input type="date" name="' . $key . '" value="' . jdv_escape($q[$key] ?? ($key === 'from' ? ($meta['coverage']['start'] ?? '') : ($meta['coverage']['end'] ?? ''))) . '"></label>';
    }
    $form .= '</fieldset><p>A record is shown only if it matches every group you fill in. Inside a group, it can match any switch you turn on.</p>';
    foreach (['state'=>'State','race'=>'Race','gender'=>'Gender'] as $key=>$label) {
        $scope = jdv_escape($meta['facets_basis']);
        $form .= '<fieldset><legend>' . $label . ' <span class="plain-scope">(' . $scope . ')</span></legend>';
        if ($key === 'state') $form .= '<details><summary>State</summary>';
        foreach ($meta['facets'][$key] as $facet) {
            $value = $facet['value'];
            $checked = in_array($value, $q[$key], true) ? ' checked' : '';
            $form .= '<label class="plain-switch"><input type="checkbox" name="' . $key . '[]" value="' . jdv_escape($value) . '"' . $checked . '> <span>' . jdv_escape($facet['label']) . ' (' . $facet['count'] . ')</span></label>';
        }
        if ($key === 'state') $form .= '</details>';
        $form .= '</fieldset>';
    }
    $form .= '<fieldset><legend>Age</legend>';
    foreach (['age_min'=>'Age from','age_max'=>'Age to'] as $key=>$label) {
        $form .= '<label>' . $label . ' <input type="number" min="0" max="120" name="' . $key . '" value="' . jdv_escape((string)($q[$key] ?? '')) . '"></label>';
    }
    $form .= '<p>Records with no recorded age are hidden while an age is set.</p></fieldset>';
    $form .= '<fieldset><legend>Sort</legend><label>Sort <select name="sort">';
    foreach (['date_desc'=>'Newest','date_asc'=>'Oldest','name_asc'=>'Name A to Z','name_desc'=>'Name Z to A','age_asc'=>'Youngest','age_desc'=>'Oldest age'] as $value=>$label) {
        $selected = $q['sort'] === $value ? ' selected' : '';
        $form .= '<option value="' . $value . '"' . $selected . '>' . $label . '</option>';
    }
    $form .= '</select></label></fieldset><button type="submit">Apply filters</button> <a href="?view=plain">Reset</a></form>';
    if (isset($result['message'])) return $error . $form . $list . '<p>No approved room yet</p>';
    $batch = $result['batch'];
    $paging = '<nav class="plain-batches" aria-label="Record batches before table">';
    $link = ['view'=>'plain'];
    foreach (['from','to','race','gender','state','age_min','age_max','sort'] as $key) {
        if ($q[$key] !== null && $q[$key] !== []) $link[$key] = $q[$key];
    }
    foreach (['Previous 20 records'=>$batch['number'] - 1, 'Next 20 records'=>$batch['number'] + 1] as $label=>$number) {
        if ($number < 1 || $number > $batch['total']) continue;
        $link['batch'] = $number;
        $paging .= '<a href="?' . jdv_escape(http_build_query($link, '', '&', PHP_QUERY_RFC3986)) . '">' . $label . '</a> ';
    }
    if ($batch['total'] > 0) $paging .= '<span>Batch ' . $batch['number'] . ' of ' . $batch['total'] . '</span>';
    $paging .= '</nav>';
    $coverage = $result['coverage'];
    $range = ($coverage['start'] !== null && $coverage['end'] !== null)
        ? jdv_escape($coverage['start'] . ' to ' . $coverage['end']) : '';
    if ($meta['source_max_date']) $range .= " · Source file's newest date: " . jdv_escape($meta['source_max_date']);
    if ($meta['pulled_at']) $range .= ' · Pull date: ' . jdv_escape(substr($meta['pulled_at'], 0, 10));
    $status = null;
    try {
        $status = jdv_status_read($dir, 'police-murders');
    } catch (Throwable) {
    }
    if (($status->schema ?? null) === 'jdv-status/1' && jdv_date($status->source_newest ?? null)
        && $meta['source_max_date'] && $status->source_newest > $meta['source_max_date'])
        $range .= ' · A newer pull awaits review';
    $html = $error . '<p>' . $result['match_count'] . ' matches of ' . $result['totals']['approved_records']
        . ' approved records</p><p>' . $range . '</p>' . $form . $paging;
    $html .= '<p>Showing records ' . $batch['first'] . ' to ' . $batch['last'] . ' of ' . $result['match_count'] . ' matches</p>';
    $period = $result['period'];
    if (!$period['complete']) {
        $html .= '<p>Includes ' . $period['approved_weeks'] . ' of ' . $period['weeks_in_period'] . ' weeks in this period; weeks not yet approved are not shown.</p>';
    }
    foreach ($period['excluded_weeks'] as $week) {
        $html .= '<p>Excluded week: ' . jdv_escape((string)$week['week']) . ' · ' . jdv_escape($week['reason']) . '</p>';
    }
    $html .= '<div tabindex="0" role="region" aria-labelledby="plain-table-caption" class="plain-table-wrap"><table class="plain-table"><caption id="plain-table-caption">' . jdv_escape((string)$exhibit['title']) . ' records</caption><thead><tr><th scope="col">Name</th><th scope="col">Date</th><th scope="col">City</th><th scope="col">State</th><th scope="col">Age</th><th scope="col">Race</th><th scope="col">Gender as recorded</th><th scope="col">Officers involved</th><th scope="col">Story</th></tr></thead><tbody>';
    foreach ($result['records'] as $r) {
        $date = jdv_escape($r['date']);
        $url = trim($r['article_url']);
        $story = preg_match('#^https?://#i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false
            ? '<a href="' . jdv_escape($url) . '" target="_blank" rel="noopener noreferrer">News story</a>' : 'No link in source';
        $html .= '<tr data-ref="' . jdv_escape($r['ref']) . '"><th scope="row">' . jdv_escape($r['name_label'])
            . '</th><td data-label="Date"><time datetime="' . $date . '">' . $date . '</time></td><td data-label="City">' . jdv_escape($r['city'])
            . '</td><td data-label="State">' . jdv_escape($r['state']) . '</td><td data-label="Age">' . jdv_escape($r['age'])
            . '</td><td data-label="Race">' . jdv_escape($r['race_label']) . '</td><td data-label="Gender as recorded">' . jdv_escape($r['gender'])
            . '</td><td data-label="Officers involved">' . jdv_escape($r['officers']) . '</td><td data-label="Story">' . $story . '</td></tr>';
    }
    $html .= '</tbody></table></div>';
    if (!$result['match_count']) $html .= '<p>No records match these filters.</p>';
    $html .= str_replace('Record batches before table', 'Record batches after table', $paging);
    if ($result['stale']) {
        $stale = $result['stale'];
        if (($stale['reason'] ?? '') === 'source_behind' && !empty($stale['source_newest'])) {
            $html .= "<p>The source file's newest record is dated " . jdv_escape(substr($stale['source_newest'], 0, 10))
                . (!empty($stale['last_good_at']) ? '; last checked ' . jdv_escape(substr($stale['last_good_at'], 0, 10)) : '') . '.</p>';
        } else {
            $html .= '<p>Source data is stale. Last good: ' . jdv_escape((string)($stale['last_good_at'] ?? 'not stated'))
                . ' · ' . jdv_escape((string)($stale['reason'] ?? '')) . '</p>';
        }
    }
    $html .= '<p>Source: ' . jdv_escape((string)($result['source']->name ?? '')) . ' · ' . jdv_escape((string)$result['credit']) . '</p>';
    return $html . $list;
}

/**
 * @param array<string, mixed> $exhibit
 * @param array<string, string> $honestyNotes
 */
function jdv_render_exhibit_plain(array $exhibit, string $theme, array $honestyNotes): void
{
    $slug = (string) $exhibit['slug'];
    $titleEsc = jdv_escape((string) $exhibit['title']);
    $descEsc = jdv_escape((string) $exhibit['description']);
    $sourceNameEsc = jdv_escape((string) $exhibit['source_name']);
    $sourceUrlSafe = jdv_safe_url((string) $exhibit['source_url']);
    $sourceUrlEsc = jdv_escape($sourceUrlSafe);
    $creditLineEsc = jdv_escape((string) $exhibit['credit_line']);
    $dataPath = trim((string) $exhibit['data_path']);
    $updatedRaw = (string) $exhibit['updated_at'];

    $exhibitUrlEsc = jdv_escape('/' . rawurlencode($slug));
    $embedRouteUrlEsc = jdv_escape('/' . rawurlencode($slug) . '/embed');
    $themeEsc = jdv_escape($theme);
    $header = jdv_render_site_header('', 'exhibit-root');
    $footer = jdv_render_site_footer();

    $updatedSpan = '';
    if (jdv_has_updated_at($updatedRaw)) {
        $updatedIsoEsc = jdv_escape($updatedRaw);
        $updatedLabelEsc = jdv_escape(jdv_format_updated_at($updatedRaw));
        $updatedSpan = '<span>Updated: <time id="exhibit-updated-at" datetime="' . $updatedIsoEsc . '">' . $updatedLabelEsc . '</time></span>';
    }

    $sourceAction = $sourceUrlEsc !== ''
        ? '<a href="' . $sourceUrlEsc . '" target="_blank" rel="noopener noreferrer">Source: ' . $sourceNameEsc . '</a>'
        : '';

    $honestyBlock = '';
    if (isset($honestyNotes[$slug]) && trim($honestyNotes[$slug]) !== '') {
        $honestyEsc = jdv_escape($honestyNotes[$slug]);
        $honestyBlock = '<p class="plain-view-note"><strong>Honesty notes:</strong> ' . $honestyEsc . '</p>';
    }

    if ($slug === 'police-murders') {
        $mainBody = '<div class="plain-view">' . jdv_police_plain($exhibit) . $honestyBlock . '</div>';
    } elseif ($dataPath === '' && $slug !== 'police-murders') {
        $mainBody = <<<HTML
    <div class="plain-pending-shell">
      <section class="plain-pending-card" aria-label="Data build pending">
        <h2 class="plain-pending-heading">Data build pending</h2>
        <p class="plain-pending-line">The <strong>{$titleEsc}</strong> exhibit is part of the site skeleton. Its records will come from <strong>{$sourceNameEsc}</strong>.</p>
        <p class="plain-pending-note">The full data build for this exhibit lands in a later slice. No records, totals, or charts are shown in plain view, and none are invented here.</p>
        {$honestyBlock}
      </section>
    </div>
HTML;
    } else {
        $mainBody = '<section class="plain-pending-card"><h2>Data file unavailable</h2><p>The data file for <strong>'
            . $titleEsc . '</strong> could not be read right now. No placeholder records are shown.</p>'
            . $honestyBlock . '</section>';
    }
    $exhibitLink = jdv_exhibit_link($exhibit);

    http_response_code(200);
    header('Content-Type: text/html; charset=utf-8');
    echo <<<HTML
<!doctype html>
<html lang="en" data-theme="{$themeEsc}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{$titleEsc} — Plain View — Justice Data Viz</title>
  <link rel="stylesheet" href="/assets/shell.css?v=1.5.0">
</head>
<body class="is-plain">
{$header}
  <section class="exhibit-intro" aria-label="Exhibit overview">
    <h1 class="exhibit-title">{$titleEsc}</h1>
    <p class="exhibit-description">{$descEsc}</p>
    <div class="exhibit-meta">
      <span>{$creditLineEsc}</span>
      {$updatedSpan}
    </div>
    <nav class="exhibit-actions" aria-label="Exhibit views">
      <a href="{$exhibitUrlEsc}">Interactive view</a>
      <a href="{$embedRouteUrlEsc}">Embed view</a>
      {$sourceAction}
    </nav>
  </section>
  <main id="exhibit-root" tabindex="-1" class="exhibit-root plain-root">
{$mainBody}
    {$exhibitLink}
  </main>
{$footer}
</body>
</html>
HTML;
    exit;
}

// Resolve route from query string or REQUEST_URI
$slug = '';
$isEmbed = false;
$isPlain = isset($_GET['view']) && is_string($_GET['view']) && strtolower(trim($_GET['view'])) === 'plain';
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$requestPath = is_string($requestPath) ? trim($requestPath, '/') : '';
if ($requestPath === 'data-sources') {
    header('Location: /sources', true, 301);
    exit;
}

if (isset($_GET['slug']) && is_string($_GET['slug']) && $_GET['slug'] !== '') {
    $slug = trim($_GET['slug']);
    $isEmbed = isset($_GET['embed']) && ($_GET['embed'] === '1' || strtolower((string) $_GET['embed']) === 'true');
} elseif ($requestPath === '' || $requestPath === 'index.php') {
    try {
        jdv_load_db_helper();
        $pdo = jdv_get_pdo();
        jdv_render_home($pdo, jdv_resolve_theme('dark'));
    } catch (Throwable) {
        jdv_render_server_error('Unable to load exhibits right now.');
    }
} else {
    $parts = explode('/', $requestPath);
    if (count($parts) === 1) {
        $slug = $parts[0];
    } elseif (count($parts) === 2 && $parts[1] === 'embed') {
        $slug = $parts[0];
        $isEmbed = true;
    } else {
        jdv_render_404('Page not found.');
    }
}

if ($slug === 'sources') {
    if ($isEmbed) {
        jdv_render_404('Page not found.');
    }
    try {
        jdv_load_db_helper();
        $pdo = jdv_get_pdo();
        $honestyNotes = jdv_load_honesty_notes();
        jdv_render_sources($pdo, jdv_resolve_theme('dark'), $honestyNotes);
    } catch (Throwable) {
        jdv_render_server_error('Unable to load data and sources right now.');
    }
}

if (preg_match('/^[a-z0-9-]+$/', $slug) !== 1) {
    jdv_render_404('Exhibit not found.');
}

try {
    jdv_load_db_helper();
    $pdo = jdv_get_pdo();
    $stmt = $pdo->prepare(
        'SELECT id, slug, title, description, html, css, js, source_name, source_url, credit_line, data_path, updated_at, published, sort_order, embed_theme_default
         FROM exhibits
         WHERE slug = :slug AND published = 1
         LIMIT 1'
    );
    $stmt->execute([':slug' => $slug]);
    $exhibit = $stmt->fetch();
} catch (Throwable) {
    jdv_render_server_error('Unable to load exhibit right now.');
}

if (!is_array($exhibit)) {
    jdv_render_404('No published exhibit matches "' . $slug . '".');
}

// Theme selection (dark default or row default; allow explicit light/dark override on query string)
$theme = jdv_resolve_theme((string) ($exhibit['embed_theme_default'] ?? 'dark'));

if (!$isEmbed && $isPlain) {
    $honestyNotes = jdv_load_honesty_notes();
    jdv_render_exhibit_plain($exhibit, $theme, $honestyNotes);
}

$titleEsc = jdv_escape((string) $exhibit['title']);
$descEsc = jdv_escape((string) $exhibit['description']);
$slugEsc = jdv_escape((string) $exhibit['slug']);
$sourceNameEsc = jdv_escape((string) $exhibit['source_name']);
$sourceUrlSafe = jdv_safe_url((string) $exhibit['source_url']);
$sourceUrlEsc = jdv_escape($sourceUrlSafe);
$creditLineEsc = jdv_escape((string) $exhibit['credit_line']);
$policeRoom = $slug === 'police-murders' ? jdv_police_rooms() : null;
$dataPathSafe = $policeRoom !== null ? ($policeRoom['path'] ?? '') : jdv_safe_url((string) $exhibit['data_path']);
$dataPathEsc = jdv_escape($dataPathSafe);
$updatedRaw = (string) $exhibit['updated_at'];
$updatedIsoEsc = jdv_escape($updatedRaw);
$updatedLabelEsc = jdv_escape(jdv_format_updated_at($updatedRaw));
$hasUpdated = jdv_has_updated_at($updatedRaw);

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = isset($_SERVER['HTTP_HOST']) && is_string($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'test.justicedataviz.com';
$hostClean = preg_replace('/[^a-zA-Z0-9.:-]/', '', $host) ?: 'test.justicedataviz.com';
$fullExhibitUrl = $scheme . '://' . $hostClean . '/' . rawurlencode((string) $exhibit['slug']);
$fullExhibitUrlEsc = jdv_escape($fullExhibitUrl);
$plainRouteUrlEsc = jdv_escape('/' . rawurlencode((string) $exhibit['slug']) . '?view=plain');
$embedRouteUrlEsc = jdv_escape('/' . rawurlencode((string) $exhibit['slug']) . '/embed');

$exhibitCss = (string) $exhibit['css'];
$exhibitHtml = (string) $exhibit['html'];
$exhibitJs = (string) $exhibit['js'];
$hasExhibitJs = trim($exhibitJs) !== '';

header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="en" data-theme="<?= jdv_escape($theme) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $titleEsc ?> — Justice Data Viz</title>
  <link rel="stylesheet" href="/assets/shell.css?v=1.5.0">
<?php if (trim($exhibitCss) !== ''): ?>
  <style>
<?= $exhibitCss ?>

  </style>
<?php endif; ?>
</head>
<body class="<?= $isEmbed ? 'is-embed' : 'is-full' ?>">
<?php if ($isEmbed): ?>
  <a class="skip-link" href="#exhibit-root">Skip to content</a>
<?php endif; ?>
<?php if (!$isEmbed): ?>
<?= jdv_render_site_header('', 'exhibit-root') ?>

  <section class="exhibit-intro" aria-label="Exhibit overview">
    <h1 class="exhibit-title"><?= $titleEsc ?></h1>
    <p class="exhibit-description"><?= $descEsc ?></p>
    <div class="exhibit-meta">
      <span><?= $creditLineEsc ?></span>
<?php if ($hasUpdated): ?>
      <span>Updated: <time id="exhibit-updated-at" datetime="<?= $updatedIsoEsc ?>"><?= $updatedLabelEsc ?></time></span>
<?php endif; ?>
    </div>
    <nav class="exhibit-actions" aria-label="Exhibit views">
      <a href="<?= $plainRouteUrlEsc ?>">Plain view</a>
      <a href="<?= $embedRouteUrlEsc ?>">Embed view</a>
      <?php if ($sourceUrlEsc !== ''): ?>
        <a href="<?= $sourceUrlEsc ?>" target="_blank" rel="noopener noreferrer">Source: <?= $sourceNameEsc ?></a>
      <?php endif; ?>
    </nav>
  </section>
<?php endif; ?>

  <main
    id="exhibit-root"
    tabindex="-1"
    class="exhibit-root"
    data-slug="<?= $slugEsc ?>"
    data-data-path="<?= $dataPathEsc ?>"
    data-embed="<?= $isEmbed ? '1' : '0' ?>"
  >
<?php if ($isEmbed): ?>
    <h1 class="embed-heading"><?= $titleEsc ?></h1>
<?php endif; ?>
<?= $exhibitHtml ?>

  </main>

<?php if ($isEmbed): ?>
  <footer class="embed-footer" aria-label="Exhibit attribution">
    <div class="embed-footer-main">
      <span class="embed-footer-title"><?= $titleEsc ?></span>
      <span class="embed-footer-credit">
        <?php if ($sourceUrlEsc !== ''): ?>
          <a href="<?= $sourceUrlEsc ?>" target="_blank" rel="noopener noreferrer"><?= $creditLineEsc ?></a>
        <?php else: ?>
          <?= $creditLineEsc ?>
        <?php endif; ?>
      </span>
      <span class="embed-footer-updated">Updated: <time id="exhibit-updated-at" datetime="<?= $updatedIsoEsc ?>"><?= $updatedLabelEsc ?></time></span>
    </div>
    <a class="embed-footer-link" href="<?= $fullExhibitUrlEsc ?>" target="_blank" rel="noopener noreferrer">Interactive view</a>
  </footer>
<?php else: ?>
<?= jdv_render_site_footer() ?>
<?php endif; ?>
<?php if ($hasExhibitJs): ?>

  <script type="module">
<?= $exhibitJs ?>

  </script>
<?php endif; ?>
</body>
</html>
