<?php
require_once __DIR__ . '/../lib/pipeline.php';
$args = getopt('', ['exhibit:', 'output-dir:', 'dry-run']);
try {
    $slug = $args['exhibit'] ?? '';
    if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) throw new RuntimeException('Usage: --exhibit <slug> [--output-dir <dir>] [--dry-run]');
    $dir = $args['output-dir'] ?? __DIR__ . '/../public/data';
    $data = jdv_json(file_get_contents("$dir/$slug.json"));
    $at = $data->updated_at ?? '';
    if (!is_string($at) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $at)
        || !jdv_date(substr($at, 0, 10)) || strtotime($at) === false) throw new RuntimeException('Invalid updated_at');
    $value = str_replace(['T','Z'], [' ',''], $at);
    if (array_key_exists('dry-run', $args)) {
        echo "$slug updated_at=$value (dry-run)\n";
        exit(0);
    }
    require_once __DIR__ . '/../lib/db.php';
    $pdo = jdv_get_pdo();
    $stmt = $pdo->prepare('UPDATE exhibits SET updated_at = :updated_at WHERE slug = :slug');
    $stmt->execute(['updated_at'=>$value, 'slug'=>$slug]);
    echo "$slug updated_at=$value\n";
} catch (Throwable $e) {
    fwrite(STDERR, jdv_safe_error($e->getMessage()) . "\n");
    exit(1);
}
