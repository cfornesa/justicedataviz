<?php
declare(strict_types=1);
require_once __DIR__ . '/approve_police_week.php';

function police_review(string $week, string $pending, ?string $live): string
{
    $data = police_read_week($pending, $week);
    $esc = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $html = '<!doctype html><html lang="en"><meta charset="utf-8"><title>Police room review</title><body>'
        . '<h1>Week ' . $esc($week) . ' to ' . $esc($data->coverage->end) . '</h1><p>'
        . count($data->records) . ' records</p>';
    foreach ($data->records as $i=>$r) {
        $html .= '<section><h2>Frame ' . ($i+1) . ': ' . $esc($r->name) . '</h2><dl>';
        foreach (['age','date','city','state','race','gender','officers','article_url','image_url'] as $key)
            $html .= '<dt>' . $esc($key) . '</dt><dd>' . $esc($r->$key) . '</dd>';
        $html .= '</dl>';
        if (($name = police_photo_name($r)) !== null) {
            $bytes = @file_get_contents("$pending/img/$name");
            if ($bytes === false) throw new RuntimeException('Pending photo missing');
            $mime = ['jpg'=>'jpeg','png'=>'png','webp'=>'webp'][pathinfo($name, PATHINFO_EXTENSION)];
            $html .= '<img alt="Cached photo" src="data:image/' . $mime . ';base64,' . base64_encode($bytes) . '">';
        }
        $html .= '</section>';
    }
    $index = $live !== null ? police_index($live) : null;
    foreach ($index->records ?? [] as $entry) {
        if ($entry->week_start !== $week) continue;
        $path = "$live/{$entry->file}";
        if (!is_file($path) || hash_file('sha256', $path) !== $entry->sha256)
            throw new RuntimeException('Approved room integrity failed');
        $old = jdv_json(file_get_contents($path))->records;
        $new = $data->records;
        // Match identical records first, then pair remaining records by source identity.
        foreach ($new as $i=>$r) foreach ($old as $j=>$prior) {
            if (police_json($r) === police_json($prior)) { unset($new[$i], $old[$j]); break; }
        }
        $changed = [];
        foreach ($new as $i=>$r) foreach ($old as $j=>$prior) {
            if ($r->name === $prior->name && $r->date === $prior->date
                && $r->city === $prior->city && $r->state === $prior->state) {
                $changed[] = ['before'=>$prior,'after'=>$r]; unset($new[$i], $old[$j]); break;
            }
        }
        $html .= '<h2>Revision changes</h2>';
        foreach (['Changed'=>$changed,'Added'=>array_values($new),'Removed'=>array_values($old)] as $label=>$rows) {
            $html .= '<h3>' . $label . ' (' . count($rows) . ')</h3><pre>'
                . $esc(police_json($rows)) . '</pre>';
        }
        break;
    }
    $html .= '</body></html>';
    $path = "$pending/review-$week.html";
    $tmp = tempnam($pending, '.review-');
    if ($tmp === false) throw new RuntimeException('Cannot stage review');
    try {
        if (file_put_contents($tmp, $html) !== strlen($html) || !rename($tmp, $path))
            throw new RuntimeException('Cannot write review');
    } finally { if (is_file($tmp)) unlink($tmp); }
    return $path;
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $opts = getopt('', ['week:', 'pending:', 'live-dir:']);
    try {
        if (empty($opts['week'])) throw new RuntimeException('Specify --week');
        echo police_review($opts['week'], $opts['pending'] ?? dirname(__DIR__) . '/var/pending/police',
            $opts['live-dir'] ?? dirname(__DIR__) . '/public/data') . PHP_EOL;
    } catch (Throwable $e) {
        fwrite(STDERR, jdv_safe_error($e->getMessage()) . PHP_EOL);
        exit(1);
    }
}
