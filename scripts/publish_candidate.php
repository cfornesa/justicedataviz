<?php
require_once __DIR__ . '/../lib/pipeline.php';
$args = getopt('', ['exhibit:', 'candidate:', 'output-dir:', 'output-file:']);
try {
    if (!isset($args['exhibit'], $args['candidate'])) throw new RuntimeException('Usage: --exhibit <slug> --candidate <path> [--output-dir <dir>] [--output-file <name>]');
    $slug = $args['exhibit'];
    $spec = jdv_shape($slug);
    $dir = $args['output-dir'] ?? __DIR__ . '/../public/data';
    exit(jdv_run($slug, $dir, $spec, function () use ($args) {
        $text = @file_get_contents($args['candidate']);
        if ($text === false) throw new RuntimeException('Candidate read failed');
        return jdv_json($text);
    }, ['candidate'=>true, 'run_place'=>'off-host', 'output_file'=>$args['output-file'] ?? null]));
} catch (Throwable $e) {
    jdv_log(jdv_safe_error($e->getMessage()));
    exit(1);
}
