<?php
require_once __DIR__ . '/../lib/pipeline.php';
$args = getopt('', ['exhibit:', 'output-dir:', 'dry-run', 'file:', 'shape-slug:']);
try {
    $slug = $args['exhibit'] ?? '';
    if (!is_string($slug) || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) throw new RuntimeException('Usage: --exhibit <slug> [--output-dir <dir>] [--dry-run]');
    $named = array_key_exists('file', $args);
    $file = $named ? $args['file'] : "$slug.json";
    $shape = $args['shape-slug'] ?? $slug;
    if (!is_string($file) || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*\.json$/D', $file)) throw new RuntimeException('Invalid output file name');
    if (!is_string($shape) || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $shape)) throw new RuntimeException('Invalid shape slug');
    $dir = $args['output-dir'] ?? __DIR__ . '/../public/data';
    $data = jdv_json(file_get_contents("$dir/$file"));
    if ($named && (($data->schema ?? null) !== 'jdv-data/1' || ($data->exhibit ?? null) !== $shape)) {
        throw new RuntimeException('Invalid envelope identity');
    }
    $at = $data->updated_at ?? '';
    if (!is_string($at) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $at)
        || !jdv_date(substr($at, 0, 10)) || strtotime($at) === false) throw new RuntimeException('Invalid updated_at');
    $value = str_replace(['T','Z'], [' ',''], $at);
    $previous = null;
    try {
        $previous = jdv_status_read($dir, $slug);
    } catch (Throwable $e) {
        // An unreadable or invalid sidecar contributes no file names.
    }
    $files = is_array($previous->files ?? null) ? $previous->files : [];
    if (!in_array($file, $files, true)) $files[] = $file;
    $status = [
        'schema'=>'jdv-status/1', 'exhibit'=>$slug, 'state'=>'ok', 'stale_reason'=>null,
        'last_good_at'=>$at, 'last_attempt_at'=>$at, 'last_error'=>null,
        'source_newest'=>null, 'files'=>$files, 'run_place'=>'off-host'
    ];
    if (array_key_exists('dry-run', $args)) {
        echo "$slug updated_at=$value (dry-run)\n";
        echo json_encode($status, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
        exit(0);
    }
    require_once __DIR__ . '/../lib/db.php';
    $pdo = jdv_get_pdo();
    $stmt = $pdo->prepare('UPDATE exhibits SET updated_at = :updated_at WHERE slug = :slug');
    $stmt->execute(['updated_at'=>$value, 'slug'=>$slug]);
    jdv_status_write($dir, $slug, $status);
    echo "$slug updated_at=$value\n";
} catch (Throwable $e) {
    fwrite(STDERR, jdv_safe_error($e->getMessage()) . "\n");
    exit(1);
}
