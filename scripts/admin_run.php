<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/admin/bootstrap.php';
require_once __DIR__ . '/../lib/admin/runner.php';

if (PHP_SAPI !== 'cli' || !isset($argv[1]) || count($argv) !== 2 ||
    !preg_match('/^--job=([1-9][0-9]*)$/D', $argv[1], $match) ||
    filter_var($match[1], FILTER_VALIDATE_INT) === false) {
    exit(1);
}
try {
    $db = jdv_get_pdo();
    $id = (int)$match[1];
    jdv_admin_run_job($db, jdv_admin_config(), $id);
    $job = jdv_admin_job($db, $id);
    if ($job !== null) echo jdv_safe_error($job['state'] . ': ' . ($job['summary'] ?? '')) . "\n";
} catch (Throwable) {
    fwrite(STDERR, "Refresh worker unavailable.\n");
    exit(1);
}
