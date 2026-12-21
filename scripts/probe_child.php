<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

if ($argc < 2) {
    fwrite(STDERR, "Usage: php probe_child.php <marker-dir> [sleep-seconds]\n");
    exit(2);
}

$markerDir = $argv[1];
$sleep = 8.0;
if (isset($argv[2]) && is_numeric($argv[2]) && (float) $argv[2] >= 0) {
    $sleep = (float) $argv[2];
}

if (!is_dir($markerDir) && !@mkdir($markerDir, 0700, true) && !is_dir($markerDir)) {
    exit(1);
}

$started = sprintf('%.6f', microtime(true));
if (@file_put_contents($markerDir . '/started', $started) === false) {
    exit(1);
}

if ($sleep > 0) {
    usleep((int) round($sleep * 1000000));
}

$finished = sprintf('%.6f', microtime(true));
if (@file_put_contents($markerDir . '/finished', $finished) === false) {
    exit(1);
}

exit(0);
