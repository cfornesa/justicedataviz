<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/admin/store.php';

if (PHP_SAPI !== 'cli') exit(1);
if (array_diff(array_slice($argv, 1), ['--dry-run'])) {
    fwrite(STDERR, "Usage: php scripts/admin_migrate.php [--dry-run]\n");
    exit(1);
}
try {
    $dry = in_array('--dry-run', $argv, true);
    if ($dry) {
        foreach (jdv_admin_schema() as $sql) {
            preg_match('/^CREATE TABLE IF NOT EXISTS `([a-zA-Z0-9_]+)`/', $sql, $match);
            echo $match[1] . ": would ensure\n";
        }
    } else {
        foreach (jdv_admin_migrate(jdv_get_pdo()) as $line) echo $line . "\n";
    }
} catch (Throwable) {
    fwrite(STDERR, "Admin migration failed.\n");
    exit(1);
}
