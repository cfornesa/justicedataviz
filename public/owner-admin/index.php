<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$candidates = [
    dirname($root) . '/lib/admin/bootstrap.php',
    dirname($root, 2) . '/jdv-test/lib/admin/bootstrap.php',
    dirname($root, 3) . '/jdv-test/lib/admin/bootstrap.php',
    dirname($root, 4) . '/jdv-test/lib/admin/bootstrap.php',
];
$home = $_SERVER['HOME'] ?? getenv('HOME') ?: '';
if (is_string($home) && $home !== '') {
    $candidates[] = rtrim($home, '/') . '/jdv-test/lib/admin/bootstrap.php';
}
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
foreach ($candidates as $file) {
    if (is_file($file) && is_readable($file)) {
        require_once $file;
        jdv_admin_run();
        return;
    }
}
http_response_code(500);
echo 'Unable to load admin right now.';
