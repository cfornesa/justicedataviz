<?php
declare(strict_types=1);

/**
 * Refresh one exhibit row's body (html, css, js) from the repo files.
 *
 * Usage:
 *   php scripts/refresh_exhibit_body.php --slug=police-murders [--dry-run]
 *
 * Updates only html, css, js for the one row whose slug matches. Never
 * inserts a row and never touches updated_at or any other field.
 * --dry-run validates the files, prints byte counts and SHA-256 values,
 * and makes no database connection.
 */

function refresh_fail(string $message): void
{
    fwrite(STDERR, 'ERROR: ' . $message . "\n");
    exit(1);
}

$slug = null;
$dryRun = false;

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--dry-run') {
        $dryRun = true;
        continue;
    }
    if (strpos($arg, '--slug=') === 0) {
        if ($slug !== null) {
            refresh_fail('--slug given more than once.');
        }
        $slug = substr($arg, strlen('--slug='));
        continue;
    }
    refresh_fail('Unknown argument. Usage: php scripts/refresh_exhibit_body.php --slug=<slug> [--dry-run]');
}

if ($slug === null || $slug === '') {
    refresh_fail('Missing --slug. Usage: php scripts/refresh_exhibit_body.php --slug=<slug> [--dry-run]');
}

if (preg_match('/^[a-z0-9-]+\z/', $slug) !== 1) {
    refresh_fail('Malformed slug: must match [a-z0-9-]+.');
}

$repoRoot = realpath(dirname(__DIR__));
if ($repoRoot === false) {
    refresh_fail('Cannot resolve repo root.');
}

$exhibitDir = realpath($repoRoot . DIRECTORY_SEPARATOR . 'exhibits' . DIRECTORY_SEPARATOR . $slug);
$allowedPrefix = $repoRoot . DIRECTORY_SEPARATOR . 'exhibits' . DIRECTORY_SEPARATOR;

if ($exhibitDir === false || !is_dir($exhibitDir)) {
    refresh_fail('Exhibit directory not found: exhibits/' . $slug);
}

if ($exhibitDir . DIRECTORY_SEPARATOR === $allowedPrefix
    || strpos($exhibitDir . DIRECTORY_SEPARATOR, $allowedPrefix) !== 0
) {
    refresh_fail('Exhibit directory is outside the repo: exhibits/' . $slug);
}

$files = ['exhibit.html', 'exhibit.css', 'exhibit.js'];
$contents = [];

foreach ($files as $name) {
    $path = $exhibitDir . DIRECTORY_SEPARATOR . $name;
    if (!is_file($path)) {
        refresh_fail('Missing file: exhibits/' . $slug . '/' . $name);
    }
    $resolvedPath = realpath($path);
    if ($resolvedPath === false
        || strpos($resolvedPath, $exhibitDir . DIRECTORY_SEPARATOR) !== 0
    ) {
        refresh_fail('Exhibit file is outside the exhibit directory: exhibits/' . $slug . '/' . $name);
    }
    $data = file_get_contents($path);
    if ($data === false) {
        refresh_fail('Cannot read file: exhibits/' . $slug . '/' . $name);
    }
    if ($data === '') {
        refresh_fail('Empty file: exhibits/' . $slug . '/' . $name);
    }
    $contents[$name] = $data;
}

if (!$dryRun) {
    require_once $repoRoot . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'db.php';

    try {
        $pdo = jdv_get_pdo();

        $exists = $pdo->prepare('SELECT 1 FROM exhibits WHERE slug = :slug LIMIT 1');
        $exists->execute([':slug' => $slug]);
        if ($exists->fetchColumn() === false) {
            refresh_fail('No exhibit row matches slug: ' . $slug);
        }

        require_once $repoRoot . '/lib/admin/revisions.php';
        if (!jdv_admin_tables_exist($pdo)) {
            refresh_fail('Missing admin migration: sql/admin.sql.');
        }
        $result = jdv_admin_apply_published($pdo, $slug, null, 'repo', [
            'html' => $contents['exhibit.html'],
            'css' => $contents['exhibit.css'],
            'js' => $contents['exhibit.js'],
        ]);
        if ($result['drift']) throw new RuntimeException('Publish verification failed.');
        $rowsAffected = $result['rows_affected'];
    } catch (Throwable $e) {
        fwrite(STDERR, "ERROR: database operation failed.\n");
        exit(1);
    }
}

fwrite(STDOUT, 'slug=' . $slug . "\n");

$lines = [];
foreach ($files as $name) {
    $lines[] = sprintf(
        "%s bytes=%d sha256=%s\n",
        $name,
        strlen($contents[$name]),
        hash('sha256', $contents[$name])
    );
}

foreach ($lines as $line) {
    fwrite(STDOUT, $line);
}

if (!$dryRun) {
    fwrite(STDOUT, sprintf("rows_affected=%d\n", $rowsAffected));
    if ($rowsAffected === 0) {
        fwrite(STDOUT, "note=body already matches the repo files; no row changed\n");
    }
}

exit(0);
