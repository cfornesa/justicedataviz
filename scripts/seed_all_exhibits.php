<?php
declare(strict_types=1);

/**
 * General seed script for the `exhibits` table (Slice 1, issue #2).
 *
 * Single seed entry point for this repo. It fully subsumes the Slice 0
 * script scripts/seed_police_murders.php, which was removed when this
 * script landed. Safe to re-run: upsert keyed on slug, and updated_at is
 * never bumped on duplicate, so a second run changes nothing.
 *
 * Slice 0 rule kept here: the police-murders row stands as built. On
 * duplicate, only its metadata is refreshed; its html/css/js body, its
 * data_path, and its updated_at are never overwritten. The five new rows
 * carry a plain data-pending page body until their build slices land, and
 * their data_path stays empty.
 *
 * CLI usage (config file path passed by env, never a password on the
 * command line):
 *   JDV_DB_CONFIG=/path/to/jdv-test-config.php php scripts/seed_all_exhibits.php
 */

require_once dirname(__DIR__) . '/lib/db.php';
require_once dirname(__DIR__) . '/lib/admin/revisions.php';

/**
 * Data-pending page body for an exhibit whose data build lands in a later
 * slice. Plain text only: it names the exhibit, its source, and the pending
 * state. No placeholder charts, no sample figures.
 *
 * @return array{0: string, 1: string, 2: string} [html, css, js]
 */
function jdv_pending_body(string $title, string $sourceName): array
{
    $titleHtml = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $sourceHtml = htmlspecialchars($sourceName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $html = <<<HTML
<div class="pending-shell">
  <section class="pending-card" aria-label="Data build pending">
    <h2 class="pending-heading">Data build pending</h2>
    <p class="pending-line">The <strong>{$titleHtml}</strong> exhibit is part of the site skeleton. Its records will come from <strong>{$sourceHtml}</strong>.</p>
    <p class="pending-note">The full data build for this exhibit lands in a later slice. No records, totals, or charts are shown on this page, and none are invented here.</p>
  </section>
</div>
HTML;

    $css = <<<'CSS'
.pending-shell {
  flex: 1 1 auto;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 2rem 1.25rem;
}

.pending-card {
  max-width: 44rem;
  padding: 1.5rem;
  background: var(--bg-elevated);
  border: 1px solid var(--border);
  border-radius: 8px;
}

.pending-heading {
  margin: 0 0 0.75rem;
  font-size: 1.15rem;
  line-height: 1.25;
}

.pending-line {
  margin: 0 0 0.5rem;
}

.pending-note {
  margin: 0;
  color: var(--text-muted);
}
CSS;

    return [$html, $css, ''];
}

/**
 * Build one skeleton row config carrying the data-pending body.
 * Content copies docs/DATA-SOURCES.md; data_path stays empty until the
 * exhibit's build slice lands.
 *
 * @return array<string, mixed>
 */
function jdv_pending_row(
    string $slug,
    int $sortOrder,
    string $title,
    string $description,
    string $sourceName,
    string $sourceUrl,
    string $creditLine
): array {
    [$html, $css, $js] = jdv_pending_body($title, $sourceName);

    return [
        'slug' => $slug,
        'title' => $title,
        'description' => $description,
        'html' => $html,
        'css' => $css,
        'js' => $js,
        'source_name' => $sourceName,
        'source_url' => $sourceUrl,
        'credit_line' => $creditLine,
        'data_path' => '',
        'published' => 1,
        'sort_order' => $sortOrder,
        'embed_theme_default' => 'dark',
        // Skeleton rows: content refreshes from this script on re-run; updated_at never bumps.
        'refresh_on_duplicate' => [
            'title', 'description', 'html', 'css', 'js',
            'source_name', 'source_url', 'credit_line', 'data_path',
            'published', 'sort_order', 'embed_theme_default',
        ],
    ];
}

$rootDir = dirname(__DIR__);

$policeHtml = file_get_contents($rootDir . '/exhibits/police-murders/exhibit.html');
$policeCss = file_get_contents($rootDir . '/exhibits/police-murders/exhibit.css');
$policeJs = file_get_contents($rootDir . '/exhibits/police-murders/exhibit.js');
$schemaSql = file_get_contents($rootDir . '/sql/exhibits.sql');

if ($policeHtml === false || $policeCss === false || $policeJs === false || $schemaSql === false) {
    fwrite(STDERR, "ERROR: Failed reading schema or Police Murders exhibit source files.\n");
    exit(1);
}

$exhibits = [
    [
        'slug' => 'police-murders',
        'title' => 'Police Murders — The Memorial Gallery',
        'description' => 'One week of records from Mapping Police Violence, rendered as an interactive Three.js memorial space (Slice 0 fit test).',
        'html' => $policeHtml,
        'css' => $policeCss,
        'js' => $policeJs,
        'source_name' => 'Mapping Police Violence',
        'source_url' => 'https://mappingpoliceviolence.org',
        'credit_line' => 'Data: Mapping Police Violence',
        'data_path' => '/data/police-latest-week.json',
        'published' => 1,
        'sort_order' => 1,
        'embed_theme_default' => 'dark',
        // Slice 0 row stands: on duplicate only metadata refreshes; body, data_path,
        // and updated_at are preserved exactly as the live row holds them.
        'refresh_on_duplicate' => [
            'title', 'description',
            'source_name', 'source_url', 'credit_line',
            'published', 'sort_order', 'embed_theme_default',
        ],
    ],

    jdv_pending_row(
        'government-killings',
        2,
        'Government Killings — The Timeline Hall',
        'Targeted mass killing episodes from 1946 to 2022, drawn from the Targeted Mass Killing (TMK) dataset, Harvard Dataverse, version 1.2. The figures are TMK\'s as published; they replace the old dashboard\'s compiled figures, and the totals differ by design, not by error.',
        'Targeted Mass Killing (TMK) dataset, Harvard Dataverse',
        'https://dataverse.harvard.edu',
        'Butcher, Goldsmith, Nanlohy, Sowmya, and Muchlinski (2020), "Introducing the Targeted Mass Killing Dataset for the Study and Forecasting of Mass Atrocities," Journal of Conflict Resolution 64(7-8).'
    ),

    jdv_pending_row(
        'gaza',
        3,
        'Gaza — The Timeline Field',
        'Daily casualty counts and the killed-in-Gaza named list from Tech for Palestine, held as two separate labelled layers: counts by day on the timeline, names on their own wall. Infrastructure damage counts stand in a second panel, and the named list is an undercount by its own source note.',
        'Tech for Palestine',
        'https://data.techforpalestine.org',
        'Data: Tech for Palestine'
    ),

    jdv_pending_row(
        'media-mentions',
        4,
        'Media Mentions — The Attention Rooms',
        'A weekly sample of current attention: plain topic-term searches run against Google News and Reddit over the trailing 30 days, one room per topic. Every story logs its query term, platform, date pulled, outlet or subreddit, and URL. The aggregator reflects its query list only — a sample of attention, not all coverage.',
        'Justice Data Viz media aggregator (Google News and Reddit searches)',
        '',
        'Data: Justice Data Viz media aggregator'
    ),

    jdv_pending_row(
        'ice',
        5,
        'ICE Detentions and Deportations — The Departure Hall',
        'ICE arrests, detainers, detention, and removals, with the Deportation Data Project as the canonical source and Vera\'s archive of ICE detention statistics for freshness. Records are anonymised: no names, no photos — people appear as counts and groups only, and totals carry the release date.',
        'Deportation Data Project',
        'https://deportationdata.org',
        'Data: Deportation Data Project (CC0); detention freshness: Vera Institute (vera-institute/ice-fytd-stats)'
    ),

    jdv_pending_row(
        'incarceration',
        6,
        'BJS and Vera — The Incarceration Landscape',
        'The United States incarceration landscape in two modes: Vera Institute county-level jail and prison trends as a terrain, and Bureau of Justice Statistics series for the system flow. The unit is one county in one year — aggregate counts only, no persons, no photos, no stories.',
        'Vera Institute and Bureau of Justice Statistics',
        'https://github.com/vera-institute',
        'Data: Vera Institute Incarceration Trends dataset; Bureau of Justice Statistics series. Vera licence terms govern reuse of the Vera dataset.'
    ),
];

try {
    $pdo = jdv_get_pdo();

    // Ensure the table exists exactly as built in Slice 0 (no-op when present; no schema change).
    $pdo->exec($schemaSql);

    $countBefore = (int) $pdo->query('SELECT COUNT(*) FROM exhibits')->fetchColumn();

    $adminTables = jdv_admin_tables_exist($pdo);
    foreach ($exhibits as $row) {
        $updateClause = [];
        foreach ($row['refresh_on_duplicate'] as $field) {
            if ($adminTables && in_array($field, jdv_admin_body_fields(), true)) continue;
            $updateClause[] = $field . ' = VALUES(' . $field . ')';
        }

        $sql = 'INSERT INTO exhibits (
                    slug, title, description, html, css, js,
                    source_name, source_url, credit_line, data_path,
                    updated_at, published, sort_order, embed_theme_default
                ) VALUES (
                    :slug, :title, :description, :html, :css, :js,
                    :source_name, :source_url, :credit_line, :data_path,
                    UTC_TIMESTAMP(), :published, :sort_order, :embed_theme_default
                )
                ON DUPLICATE KEY UPDATE ' . implode(', ', $updateClause);

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':slug' => $row['slug'],
            ':title' => $row['title'],
            ':description' => $row['description'],
            ':html' => $row['html'],
            ':css' => $row['css'],
            ':js' => $row['js'],
            ':source_name' => $row['source_name'],
            ':source_url' => $row['source_url'],
            ':credit_line' => $row['credit_line'],
            ':data_path' => $row['data_path'],
            ':published' => $row['published'],
            ':sort_order' => $row['sort_order'],
            ':embed_theme_default' => $row['embed_theme_default'],
        ]);

        fwrite(STDOUT, sprintf(
            "[%s] OK seeded exhibits row slug=%s sort_order=%d affected=%d\n",
            gmdate('Y-m-d H:i:s \U\T\C'),
            $row['slug'],
            $row['sort_order'],
            $stmt->rowCount()
        ));
    }

    $countAfter = (int) $pdo->query('SELECT COUNT(*) FROM exhibits')->fetchColumn();

    fwrite(STDOUT, sprintf(
        "[%s] OK seed complete rows_before=%d rows_after=%d\n",
        gmdate('Y-m-d H:i:s \U\T\C'),
        $countBefore,
        $countAfter
    ));
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, sprintf("[%s] ERROR seeding exhibits: %s\n", gmdate('Y-m-d H:i:s \U\T\C'), $e->getMessage()));
    exit(1);
}
