<?php
declare(strict_types=1);

/**
 * Create the exhibits table (if missing) and upsert the Slice 0 seed row: police-murders.
 * Safe to re-run when updating exhibit HTML/CSS/JS from repo files.
 */

require_once dirname(__DIR__) . '/lib/db.php';

$rootDir = dirname(__DIR__);
$schemaSql = file_get_contents($rootDir . '/sql/exhibits.sql');
$exhibitHtml = file_get_contents($rootDir . '/exhibits/police-murders/exhibit.html');
$exhibitCss = file_get_contents($rootDir . '/exhibits/police-murders/exhibit.css');
$exhibitJs = file_get_contents($rootDir . '/exhibits/police-murders/exhibit.js');

if ($schemaSql === false || $exhibitHtml === false || $exhibitCss === false || $exhibitJs === false) {
    fwrite(STDERR, "ERROR: Failed reading schema or exhibit source files.\n");
    exit(1);
}

try {
    $pdo = jdv_get_pdo();
    $pdo->exec($schemaSql);

    $sql = 'INSERT INTO exhibits (
                slug, title, description, html, css, js,
                source_name, source_url, credit_line, data_path,
                updated_at, published, sort_order, embed_theme_default
            ) VALUES (
                :slug, :title, :description, :html, :css, :js,
                :source_name, :source_url, :credit_line, :data_path,
                UTC_TIMESTAMP(), :published, :sort_order, :embed_theme_default
            )
            ON DUPLICATE KEY UPDATE
                title = VALUES(title),
                description = VALUES(description),
                html = VALUES(html),
                css = VALUES(css),
                js = VALUES(js),
                source_name = VALUES(source_name),
                source_url = VALUES(source_url),
                credit_line = VALUES(credit_line),
                data_path = VALUES(data_path),
                updated_at = UTC_TIMESTAMP(),
                published = VALUES(published),
                sort_order = VALUES(sort_order),
                embed_theme_default = VALUES(embed_theme_default)';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':slug' => 'police-murders',
        ':title' => 'Police Murders — The Memorial Gallery',
        ':description' => 'One week of records from Mapping Police Violence, rendered as an interactive Three.js memorial space (Slice 0 fit test).',
        ':html' => $exhibitHtml,
        ':css' => $exhibitCss,
        ':js' => $exhibitJs,
        ':source_name' => 'Mapping Police Violence',
        ':source_url' => 'https://mappingpoliceviolence.org',
        ':credit_line' => 'Data: Mapping Police Violence',
        ':data_path' => '/data/police-latest-week.json',
        ':published' => 1,
        ':sort_order' => 1,
        ':embed_theme_default' => 'dark',
    ]);

    fwrite(STDOUT, sprintf("[%s] OK seeded exhibits row slug=police-murders\n", gmdate('Y-m-d H:i:s \U\T\C')));
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, sprintf("[%s] ERROR seeding exhibits: %s\n", gmdate('Y-m-d H:i:s \U\T\C'), $e->getMessage()));
    exit(1);
}
