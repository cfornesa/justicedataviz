<?php
require_once __DIR__ . '/../lib/pipeline.php';

const MEDIA_AGENT = 'JusticeDataViz/1.0 (justicedataviz.com; weekly media research)';

function media_fetch(string $url): string
{
    static $last = 0.0;
    if (str_starts_with($url, 'file://')) {
        $body = @file_get_contents($url);
        if ($body === false) throw new RuntimeException('Fixture unavailable');
        return $body;
    }
    if (!in_array(parse_url($url, PHP_URL_SCHEME), ['https','http'], true))
        throw new RuntimeException('Invalid source URL');
    $delay = 1.0 - (microtime(true) - $last);
    if ($delay > 0) usleep((int)($delay * 1000000));
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_FOLLOWLOCATION=>true,
        CURLOPT_MAXREDIRS=>3, CURLOPT_CONNECTTIMEOUT=>15, CURLOPT_TIMEOUT=>45,
        CURLOPT_USERAGENT=>MEDIA_AGENT]);
    $body = curl_exec($c);
    $status = curl_getinfo($c, CURLINFO_HTTP_CODE);
    $last = microtime(true);
    if ($body === false || $status < 200 || $status >= 300)
        throw new RuntimeException("HTTP $status", $status);
    return $body;
}

function media_url(string $platform, string $term, ?string $override): string
{
    if ($override !== null) return str_replace(['{platform}','{term}'], [$platform, rawurlencode($term)], $override);
    if ($platform === 'google_news')
        return 'https://news.google.com/rss/search?q=' . rawurlencode($term . ' when:30d') . '&hl=en-US&gl=US&ceid=US:en';
    return 'https://www.reddit.com/search.json?q=' . rawurlencode($term) . '&sort=new&t=month&limit=100';
}

function media_canonical(string $url): ?string
{
    $p = parse_url(trim($url));
    if (!$p || !isset($p['scheme'], $p['host']) || !in_array(strtolower($p['scheme']), ['http','https'], true)
        || isset($p['user']) || isset($p['pass'])) return null;
    $query = [];
    if (isset($p['query'])) {
        foreach (explode('&', $p['query']) as $pair) {
            $key = strtolower(rawurldecode(explode('=', $pair, 2)[0]));
            if (!str_starts_with($key, 'utm_') && !in_array($key, ['fbclid','gclid'], true)) $query[] = $pair;
        }
    }
    return strtolower($p['scheme']) . '://' . strtolower($p['host']) . (isset($p['port']) ? ':' . $p['port'] : '')
        . ($p['path'] ?? '/') . ($query ? '?' . implode('&', $query) : '');
}

function media_parse(string $platform, string $body): array
{
    $rows = [];
    if ($platform === 'google_news') {
        $xml = @simplexml_load_string($body, 'SimpleXMLElement', LIBXML_NONET);
        if (!$xml || !isset($xml->channel)) throw new RuntimeException('Invalid Google News RSS');
        foreach ($xml->channel->item as $item) {
            $rows[] = [(string)$item->title, (string)$item->source, (string)$item->pubDate, (string)$item->link];
        }
    } else {
        $json = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        if (!isset($json['data']['children']) || !is_array($json['data']['children']))
            throw new RuntimeException('Invalid Reddit search');
        foreach ($json['data']['children'] as $child) {
            $r = $child['data'] ?? [];
            $rows[] = [$r['title'] ?? '', $r['subreddit'] ?? '', $r['created_utc'] ?? null,
                isset($r['permalink']) && str_starts_with($r['permalink'], '/r/') ? 'https://www.reddit.com' . $r['permalink'] : ''];
        }
    }
    return $rows;
}

function media_pull(string $configPath, ?string $override, string $today): array
{
    $config = json_decode(file_get_contents($configPath), true, 512, JSON_THROW_ON_ERROR);
    if (($config['window_days'] ?? null) !== 30 || ($config['platforms'] ?? null) !== ['google_news','reddit']
        || empty($config['topics']) || !is_array($config['topics'])) throw new RuntimeException('Invalid media config');
    $start = gmdate('Y-m-d', strtotime("$today UTC") - 30 * 86400);
    $counts = []; $records = []; $states = []; $droppedDates = 0;
    foreach ($config['topics'] as $topic) {
        $id = $topic['id'] ?? '';
        if (!preg_match('/^[a-z][a-z0-9_]*$/D', $id) || isset($counts[$id]) || empty($topic['terms']) || !is_array($topic['terms']))
            throw new RuntimeException('Invalid media topic');
        $counts[$id] = 0;
    }
    foreach ($config['platforms'] as $platform) {
        $state = 'failed';
        foreach ($config['topics'] as $topic) {
            foreach ($topic['terms'] as $term) {
                if (!is_string($term) || trim($term) === '') throw new RuntimeException('Invalid query term');
                try {
                    $rows = media_parse($platform, media_fetch(media_url($platform, $term, $override)));
                } catch (Throwable $e) {
                    if ($platform === 'reddit' && in_array($e->getCode(), [401,403,429], true) && $state !== 'ok') $state = 'blocked';
                    continue;
                }
                foreach ($rows as [$headline,$outlet,$date,$link]) {
                    $stamp = $platform === 'reddit' ? (is_numeric($date) ? (int)$date : false)
                        : (is_string($date) && trim($date) !== '' ? strtotime($date) : false);
                    if ($stamp === false) { $droppedDates++; continue; }
                    $published = gmdate('Y-m-d', $stamp);
                    if ($published < $start || $published > $today) continue;
                    $url = media_canonical($link);
                    if (!$url || trim($headline) === '' || trim($outlet) === '') continue;
                    $key = json_encode([$platform,$url,$topic['id']]);
                    if (isset($records[$key])) {
                        if (!in_array($term, $records[$key]['matched_terms'], true)) $records[$key]['matched_terms'][] = $term;
                        continue;
                    }
                    $records[$key] = ['headline'=>trim($headline), 'outlet_or_subreddit'=>trim($outlet),
                        'published'=>$published, 'topic'=>$topic['id'], 'query_term'=>$term, 'platform'=>$platform,
                        'date_pulled'=>$today, 'url'=>$url, 'matched_terms'=>[$term]];
                    $counts[$topic['id']]++;
                    $state = 'ok';
                }
            }
        }
        $states[$platform] = $state;
    }
    jdv_log("media undated dropped: $droppedDates; google_news={$states['google_news']}; reddit={$states['reddit']}");
    if (!$records) throw new RuntimeException('No stories returned by either platform');
    return ['source'=>(object)['name'=>'Google News and Reddit search', 'url'=>'https://news.google.com/',
        'release'=>null, 'platforms'=>(object)$states,
        'status_text'=>"Google News: {$states['google_news']}; Reddit: {$states['reddit']}. Undated results dropped: $droppedDates."],
        'credit'=>'Google News and Reddit search results.',
        'coverage'=>(object)['start'=>$start,'end'=>$today],
        'totals'=>(object)['window'=>count($records),'by_topic'=>(object)$counts],
        'records'=>array_map(fn($r)=>(object)$r, array_values($records))];
}

function media_run(string $dir, string $config, ?string $source): int
{
    $slug = 'media-mentions'; $now = jdv_now(); $today = substr($now, 0, 10);
    $lock = @fopen("$dir/.lock-$slug", 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        if ($lock) fclose($lock);
        jdv_log("$slug locked"); return 1;
    }
    $stage = sys_get_temp_dir() . '/jdv-media-' . bin2hex(random_bytes(12));
    $previous = null; $published = false;
    try {
        $previous = jdv_status_read($dir, $slug);
        if (!mkdir($stage, 0700)) throw new RuntimeException('Staging unavailable');
        $spec = jdv_shape($slug);
        $code = jdv_run($slug, $stage, $spec, fn()=>media_pull($config, $source, $today), ['now'=>$now]);
        if ($code !== 0) {
            $s = jdv_status_read($stage, $slug);
            throw new RuntimeException($s->last_error ?? 'Media pull failed');
        }
        $json = file_get_contents("$stage/$slug.json");
        $validate = fn($o)=>jdv_validate($o, $slug, $spec, $today);
        // The dated copy is validated before replacing the live file.
        jdv_atomic("$dir/media-$today.json", $json, $validate);
        jdv_atomic("$dir/media-latest.json", $json, $validate);
        $published = true;
        $files = glob("$dir/media-????-??-??.json") ?: [];
        rsort($files, SORT_STRING);
        foreach (array_slice($files, 5) as $old)
            if (preg_match('/^media-\d{4}-\d{2}-\d{2}\.json$/D', basename($old))) unlink($old);
        jdv_status_write($dir, $slug, ['schema'=>'jdv-status/1','exhibit'=>$slug,'state'=>'ok',
            'stale_reason'=>null,'last_good_at'=>$now,'last_attempt_at'=>$now,'last_error'=>null,
            'source_newest'=>null,'files'=>['media-latest.json',"media-$today.json"],'run_place'=>'host']);
        jdv_log("$slug published"); return 0;
    } catch (Throwable $e) {
        $error = jdv_safe_error($e->getMessage());
        if ($published) { jdv_log("$slug data published, status not updated"); return 1; }
        jdv_status_write($dir, $slug, ['schema'=>'jdv-status/1','exhibit'=>$slug,'state'=>'stale',
            'stale_reason'=>'failed_pull','last_good_at'=>$previous->last_good_at ?? null,
            'last_attempt_at'=>$now,'last_error'=>$error,'source_newest'=>$previous->source_newest ?? null,
            'files'=>$previous->files ?? [],'run_place'=>'host']);
        jdv_log("$slug failed: $error"); return 1;
    } finally {
        if (is_dir($stage)) {
            foreach (array_merge(glob("$stage/*") ?: [], glob("$stage/.*") ?: []) as $f)
                if (is_file($f)) unlink($f);
            if (is_file("$stage/status/$slug.json")) unlink("$stage/status/$slug.json");
            if (is_dir("$stage/status")) rmdir("$stage/status");
            rmdir($stage);
        }
        flock($lock, LOCK_UN); fclose($lock);
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    $opts = getopt('', ['source:', 'output-dir:', 'config:']);
    $dir = $opts['output-dir'] ?? __DIR__ . '/../public/data';
    if (!is_dir($dir)) { fwrite(STDERR, "Invalid output directory\n"); exit(1); }
    exit(media_run($dir, $opts['config'] ?? __DIR__ . '/../config/media-queries.json', $opts['source'] ?? null));
}
