<?php
declare(strict_types=1);

/**
 * Hostinger Cron Job script: refreshes data/police-latest-week.json and updates
 * exhibits.updated_at for slug 'police-murders' ONLY when the data pull succeeds.
 *
 * On failure, exits 1 without modifying the last good JSON file or updated_at.
 */

require_once dirname(__DIR__) . '/scripts/build_police_data.php';
require_once dirname(__DIR__) . '/lib/db.php';

$opts = getopt('', ['source::', 'output::', 'slug::']);

$source = isset($opts['source']) && is_string($opts['source']) && $opts['source'] !== ''
    ? $opts['source']
    : (getenv('MPV_SOURCE') ?: JDV_DEFAULT_MPV_SOURCE);

$slug = isset($opts['slug']) && is_string($opts['slug']) && $opts['slug'] !== ''
    ? $opts['slug']
    : 'police-murders';

$output = '';
if (isset($opts['output']) && is_string($opts['output']) && $opts['output'] !== '') {
    $output = $opts['output'];
} elseif (is_string(getenv('JDV_DATA_OUTPUT')) && getenv('JDV_DATA_OUTPUT') !== '') {
    $output = (string) getenv('JDV_DATA_OUTPUT');
} else {
    $output = dirname(__DIR__) . '/public/data/police-latest-week.json';
}

try {
    $result = jdv_build_police_data($source, $output);

    $pdo = jdv_get_pdo();
    $stmt = $pdo->prepare('UPDATE exhibits SET updated_at = UTC_TIMESTAMP() WHERE slug = :slug');
    $stmt->execute([':slug' => $slug]);

    fwrite(
        STDOUT,
        sprintf(
            "[%s] OK refresh slug=%s records=%d week=%s..%s output=%s rows_updated=%d\n",
            gmdate('Y-m-d H:i:s \U\T\C'),
            $slug,
            $result['count'],
            $result['week_start'],
            $result['week_end'],
            $result['output'],
            $stmt->rowCount()
        )
    );
    exit(0);
} catch (Throwable $e) {
    fwrite(
        STDERR,
        sprintf(
            "[%s] FAILED refresh slug=%s: %s (last good data file left unchanged)\n",
            gmdate('Y-m-d H:i:s \U\T\C'),
            $slug,
            $e->getMessage()
        )
    );
    exit(1);
}
