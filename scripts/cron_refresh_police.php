<?php
declare(strict_types=1);

/** Refresh the pending Police room. The live target names the index and status folder. */
define('JDV_POLICE_RUN_PLACE', 'host');
require_once dirname(__DIR__) . '/scripts/build_police_data.php';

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
    fwrite(STDOUT, sprintf(
        "[%s] OK refresh slug=%s records=%d week=%s..%s pending=%s state=%s\n",
        gmdate('Y-m-d H:i:s \U\T\C'), $slug, $result['count'],
        $result['week_start'], $result['week_end'], $result['pending'], $result['state']
    ));
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, sprintf(
        "[%s] FAILED refresh slug=%s: %s (last good data file left unchanged)\n",
        gmdate('Y-m-d H:i:s \U\T\C'), $slug, jdv_safe_error($e->getMessage())
    ));
    exit(1);
}
