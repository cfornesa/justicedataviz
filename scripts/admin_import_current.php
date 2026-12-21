<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/admin/revisions.php';

try {
    $count = jdv_admin_import_current(jdv_get_pdo());
    echo "imported=$count\n";
} catch (Throwable $e) {
    fwrite(STDERR, "ERROR: import failed.\n");
    exit(1);
}
