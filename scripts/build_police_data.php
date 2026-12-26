<?php
declare(strict_types=1);

/**
 * Build a candidate pull of every dated row in the Mapping Police Violence
 * download (XLSX or CSV). The single-week path is replaced: no week is
 * selected, every dated row of the source file is placed.
 *
 * Output: one directory per pull, outside the web root, under the pending
 * store: pulls/<pull-id>/ with week files (same shape as today's pending
 * week files, including content_sha256), index.json (one entry per week
 * file, rooms-entry fields minus the approval fields), and manifest.json
 * (pull facts, diff against the approved store, per-file SHA-256).
 *
 * Photos: cached as files under <pending>/img/, named by SHA-1 of the
 * source URL, under the existing rules (HTTPS-only, address-pinned, 2 MB
 * cap). A file already cached is never fetched again, so a stopped photo
 * step resumes on a later run without refetching.
 *
 * Failure rule: if the source cannot be downloaded/read, is corrupt, or
 * produces no dated records, throws (CLI exits 1), writes a stale status,
 * and never modifies the live store, an existing pull, or the photo cache
 * entries already fetched. A short pull is written as a candidate and
 * flagged in the manifest; it replaces nothing.
 */

const JDV_DEFAULT_MPV_SOURCE = 'https://mappingpoliceviolence.us/s/MPVDatasetDownload.xlsx';

function jdv_normalize_header(string $header): string
{
    return strtolower(trim(preg_replace('/\s+/', ' ', $header) ?? $header));
}

function jdv_match_column_map(array $headers): array
{
    $wanted = [
        'name' => ["victim's name", 'name', 'victim name'],
        'age' => ["victim's age", 'age', 'victim age'],
        'race' => ["victim's race", 'race', 'victim race'],
        'gender' => ["victim's gender", 'gender', 'victim gender', 'sex'],
        'image_url' => ['url of image of victim', 'image url', 'image_url', 'url of image'],
        'date' => ['date of incident (month/day/year)', 'date of incident', 'date'],
        'city' => ['city'],
        'state' => ['state'],
        'officers' => ['names of officers involved', 'officers involved', 'officers'],
        'article_url' => ['link to news article or photo of official document', 'article url', 'article_url', 'news article link'],
    ];

    $normHeaders = [];
    foreach ($headers as $key => $label) {
        $normHeaders[$key] = jdv_normalize_header((string) $label);
    }

    $map = [];
    foreach ($wanted as $field => $aliases) {
        $found = null;
        foreach ($aliases as $alias) {
            foreach ($normHeaders as $colKey => $norm) {
                if ($norm === $alias) {
                    $found = $colKey;
                    break 2;
                }
            }
        }
        if ($found === null) {
            foreach ($aliases as $alias) {
                foreach ($normHeaders as $colKey => $norm) {
                    if ($norm !== '' && str_starts_with($norm, $alias)) {
                        $found = $colKey;
                        break 2;
                    }
                }
            }
        }
        $map[$field] = $found;
    }

    if ($map['name'] === null || $map['date'] === null) {
        throw new RuntimeException('Source file is missing required name or date columns.');
    }

    return $map;
}

function jdv_parse_mpv_date(string $raw): ?DateTimeImmutable
{
    $raw = trim($raw);
    if ($raw === '') {
        return null;
    }

    // Excel serial date (e.g. 46252)
    if (is_numeric($raw)) {
        $serial = (int) floor((float) $raw);
        if ($serial > 20000 && $serial < 80000) {
            $epoch = new DateTimeImmutable('1899-12-30', new DateTimeZone('UTC'));
            return $epoch->modify('+' . $serial . ' days');
        }
    }

    $formats = ['Y-m-d', 'm/d/Y', 'n/j/Y', 'm/d/y', 'n/j/y'];
    foreach ($formats as $fmt) {
        $dt = DateTimeImmutable::createFromFormat('!' . $fmt, $raw, new DateTimeZone('UTC'));
        if ($dt !== false) {
            $errors = DateTimeImmutable::getLastErrors();
            if ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) {
                return $dt;
            }
        }
    }

    return null;
}

function jdv_download_to_temp(string $url): string
{
    $tmp = tempnam(sys_get_temp_dir(), 'jdv_mpv_');
    if ($tmp === false) {
        throw new RuntimeException('Unable to create temporary file for download.');
    }

    $fp = fopen($tmp, 'wb');
    if ($fp === false) {
        @unlink($tmp);
        throw new RuntimeException('Unable to open temporary file for writing.');
    }

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FILE => $fp,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 8,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 90,
            CURLOPT_FAILONERROR => true,
            CURLOPT_USERAGENT => 'JusticeDataViz-FitTest/1.0 (+https://test.justicedataviz.com)',
        ]);
        $ok = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        fclose($fp);

        if (!$ok || $httpCode < 200 || $httpCode >= 300) {
            @unlink($tmp);
            throw new RuntimeException(sprintf('Download failed (HTTP %d): %s', $httpCode, $curlErr ?: 'unknown error'));
        }
    } else {
        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 90,
                'follow_location' => 1,
                'header' => "User-Agent: JusticeDataViz-FitTest/1.0\r\n",
            ],
        ]);
        $in = @fopen($url, 'rb', false, $ctx);
        if ($in === false) {
            fclose($fp);
            @unlink($tmp);
            throw new RuntimeException('Download failed: unable to open source URL.');
        }
        stream_copy_to_stream($in, $fp);
        fclose($in);
        fclose($fp);
    }

    clearstatcache(true, $tmp);
    if (!is_file($tmp) || filesize($tmp) === 0) {
        @unlink($tmp);
        throw new RuntimeException('Downloaded source file is empty.');
    }

    return $tmp;
}

function jdv_read_xlsx_records(string $filePath): array
{
    if (!class_exists('ZipArchive') || !class_exists('XMLReader')) {
        throw new RuntimeException('PHP ZipArchive and XMLReader extensions are required for XLSX parsing.');
    }

    $zip = new ZipArchive();
    if ($zip->open($filePath) !== true) {
        throw new RuntimeException('Unable to open XLSX archive (corrupt or unsupported file).');
    }

    // Load shared strings if present
    $sharedStrings = [];
    $ssIndex = $zip->locateName('xl/sharedStrings.xml');
    if ($ssIndex !== false) {
        $ssStream = $zip->getStream('xl/sharedStrings.xml');
        if ($ssStream === false) {
            $zip->close();
            throw new RuntimeException('Unable to read sharedStrings.xml from XLSX.');
        }
        $ssXml = stream_get_contents($ssStream);
        fclose($ssStream);
        if ($ssXml === false) {
            $zip->close();
            throw new RuntimeException('Failed reading sharedStrings.xml stream.');
        }

        $reader = new XMLReader();
        if (!$reader->XML($ssXml)) {
            $zip->close();
            throw new RuntimeException('Invalid sharedStrings.xml in XLSX.');
        }
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'si') {
                $nodeXml = $reader->readOuterXML();
                $text = '';
                $siReader = new XMLReader();
                if ($siReader->XML($nodeXml)) {
                    while ($siReader->read()) {
                        if ($siReader->nodeType === XMLReader::ELEMENT && $siReader->localName === 't') {
                            $text .= $siReader->readString();
                        }
                    }
                    $siReader->close();
                }
                $sharedStrings[] = $text;
            }
        }
        $reader->close();
        unset($ssXml);
    }

    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    if ($sheetXml === false || $sheetXml === '') {
        throw new RuntimeException('Unable to read xl/worksheets/sheet1.xml from XLSX.');
    }

    // Write sheet1.xml to a temp file so XMLReader streams without keeping huge string duplicated
    $tmpSheet = tempnam(sys_get_temp_dir(), 'jdv_sheet_');
    if ($tmpSheet === false || file_put_contents($tmpSheet, $sheetXml) === false) {
        throw new RuntimeException('Unable to stage worksheet XML.');
    }
    unset($sheetXml);

    $reader = new XMLReader();
    if (!$reader->open($tmpSheet)) {
        @unlink($tmpSheet);
        throw new RuntimeException('Unable to open staged worksheet XML.');
    }

    $headers = null;
    $colMap = null;
    $records = [];
    $undated = 0;
    $undatedRows = [];

    $wantedCols = null;

    while ($reader->read()) {
        if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'row') {
            continue;
        }
        $rowXml = $reader->readOuterXML();
        $rowReader = new XMLReader();
        if (!$rowReader->XML($rowXml)) {
            continue;
        }

        $rowValues = [];
        while ($rowReader->read()) {
            if ($rowReader->nodeType !== XMLReader::ELEMENT || $rowReader->localName !== 'c') {
                continue;
            }
            $cellRef = $rowReader->getAttribute('r') ?? '';
            $col = preg_replace('/\d+/', '', $cellRef) ?? '';
            if ($wantedCols !== null && !isset($wantedCols[$col])) {
                continue;
            }
            $cellType = $rowReader->getAttribute('t') ?? '';
            $cellXml = $rowReader->readOuterXML();

            $val = '';
            if ($cellType === 'inlineStr') {
                $cReader = new XMLReader();
                if ($cReader->XML($cellXml)) {
                    while ($cReader->read()) {
                        if ($cReader->nodeType === XMLReader::ELEMENT && $cReader->localName === 't') {
                            $val .= $cReader->readString();
                        }
                    }
                    $cReader->close();
                }
            } else {
                if (preg_match('#<v[^>]*>(.*?)</v>#s', $cellXml, $m) === 1) {
                    $rawV = html_entity_decode($m[1], ENT_QUOTES | ENT_XML1, 'UTF-8');
                    if ($cellType === 's') {
                        $idx = (int) $rawV;
                        $val = $sharedStrings[$idx] ?? '';
                    } else {
                        $val = $rawV;
                    }
                }
            }

            $rowValues[$col] = trim($val);
        }
        $rowReader->close();

        if ($headers === null) {
            $headers = $rowValues;
            $colMap = jdv_match_column_map($headers);
            $wantedCols = [];
            foreach ($colMap as $colKey) {
                if ($colKey !== null) {
                    $wantedCols[$colKey] = true;
                }
            }
            continue;
        }

        $nameCol = $colMap['name'];
        $dateCol = $colMap['date'];
        $name = $nameCol !== null ? ($rowValues[$nameCol] ?? '') : '';
        $rawDate = $dateCol !== null ? ($rowValues[$dateCol] ?? '') : '';
        $blank = true;
        foreach ($rowValues as $value) {
            if ($value !== '') {
                $blank = false;
                break;
            }
        }
        if ($blank) {
            continue;
        }
        $dt = jdv_parse_mpv_date($rawDate);
        if ($dt === null) {
            // A row with content but no parseable date cannot be placed.
            $undated++;
            $undatedRows[] = jdv_police_undated_row($name, $rowValues[$colMap['age'] ?? ''] ?? '',
                $rowValues[$colMap['city'] ?? ''] ?? '', $rowValues[$colMap['state'] ?? ''] ?? '',
                $rowValues[$colMap['article_url'] ?? ''] ?? '');
            continue;
        }

        $records[] = [
            'name' => $name,
            'age' => $colMap['age'] !== null ? ($rowValues[$colMap['age']] ?? '') : '',
            'race' => $colMap['race'] !== null ? ($rowValues[$colMap['race']] ?? '') : '',
            'gender' => $colMap['gender'] !== null ? ($rowValues[$colMap['gender']] ?? '') : '',
            'image_url' => $colMap['image_url'] !== null ? ($rowValues[$colMap['image_url']] ?? '') : '',
            'date' => $dt->format('Y-m-d'),
            'city' => $colMap['city'] !== null ? ($rowValues[$colMap['city']] ?? '') : '',
            'state' => $colMap['state'] !== null ? ($rowValues[$colMap['state']] ?? '') : '',
            'officers' => $colMap['officers'] !== null ? ($rowValues[$colMap['officers']] ?? '') : '',
            'article_url' => $colMap['article_url'] !== null ? ($rowValues[$colMap['article_url']] ?? '') : '',
        ];
    }

    $reader->close();
    @unlink($tmpSheet);
    unset($sharedStrings);

    return ['records' => $records, 'undated' => $undated, 'undated_rows' => $undatedRows];
}

function jdv_read_csv_records(string $filePath): array
{
    $fh = fopen($filePath, 'rb');
    if ($fh === false) {
        throw new RuntimeException('Unable to open CSV source file.');
    }

    $headers = fgetcsv($fh, 0, ',', '"', '\\');
    if (!is_array($headers) || count($headers) === 0) {
        fclose($fh);
        throw new RuntimeException('CSV source file is empty or missing header row.');
    }

    // Strip UTF-8 BOM from first header cell if present
    $headers[0] = ltrim((string) $headers[0], "\xEF\xBB\xBF");
    $colMap = jdv_match_column_map($headers);

    $records = [];
    $undated = 0;
    $undatedRows = [];
    while (($row = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
        $name = $colMap['name'] !== null ? trim((string) ($row[$colMap['name']] ?? '')) : '';
        $rawDate = $colMap['date'] !== null ? trim((string) ($row[$colMap['date']] ?? '')) : '';
        $blank = true;
        foreach ($colMap as $field => $colKey) {
            if ($colKey !== null && trim((string) ($row[$colKey] ?? '')) !== '') {
                $blank = false;
                break;
            }
        }
        if ($blank) {
            continue;
        }
        $dt = jdv_parse_mpv_date($rawDate);
        if ($dt === null) {
            // A row with content but no parseable date cannot be placed.
            $undated++;
            $undatedRows[] = jdv_police_undated_row($name, trim((string) ($row[$colMap['age'] ?? -1] ?? '')),
                trim((string) ($row[$colMap['city'] ?? -1] ?? '')), trim((string) ($row[$colMap['state'] ?? -1] ?? '')),
                trim((string) ($row[$colMap['article_url'] ?? -1] ?? '')));
            continue;
        }

        $records[] = [
            'name' => $name,
            'age' => $colMap['age'] !== null ? trim((string) ($row[$colMap['age']] ?? '')) : '',
            'race' => $colMap['race'] !== null ? trim((string) ($row[$colMap['race']] ?? '')) : '',
            'gender' => $colMap['gender'] !== null ? trim((string) ($row[$colMap['gender']] ?? '')) : '',
            'image_url' => $colMap['image_url'] !== null ? trim((string) ($row[$colMap['image_url']] ?? '')) : '',
            'date' => $dt->format('Y-m-d'),
            'city' => $colMap['city'] !== null ? trim((string) ($row[$colMap['city']] ?? '')) : '',
            'state' => $colMap['state'] !== null ? trim((string) ($row[$colMap['state']] ?? '')) : '',
            'officers' => $colMap['officers'] !== null ? trim((string) ($row[$colMap['officers']] ?? '')) : '',
            'article_url' => $colMap['article_url'] !== null ? trim((string) ($row[$colMap['article_url']] ?? '')) : '',
        ];
    }

    fclose($fh);
    return ['records' => $records, 'undated' => $undated, 'undated_rows' => $undatedRows];
}

// The identity of a row that has no date, so it can be listed although it is not
// published. The key is the record key with an empty date.
function jdv_police_undated_row(string $name, string $age, string $city, string $state, string $articleUrl): array
{
    $row = ['name'=>$name, 'date'=>'', 'city'=>$city, 'state'=>$state, 'article_url'=>$articleUrl];
    $key = jdv_police_record_key($row);
    // Invalid bytes in a row that is not published must not fail the whole pull.
    return ['key'=>$key] + array_map('mb_scrub', ['name'=>$name, 'age'=>$age, 'city'=>$city,
        'state'=>$state, 'article_url'=>$articleUrl]);
}

// Cache only public HTTPS images. Pin the resolved address for the connection and
// disallow redirects so a second host cannot bypass address validation.
function jdv_cache_police_image(string $url, string $directory): ?string
{
    $parts = parse_url($url);
    if (!$parts || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
        || isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && $parts['port'] !== 443)
        || !function_exists('curl_init')) return null;
    $host = trim($parts['host'], '[]');
    $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : [];
    if (!$ips) {
        $dns = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (is_array($dns)) foreach ($dns as $record) {
            if (isset($record['ip'])) $ips[] = $record['ip'];
            if (isset($record['ipv6'])) $ips[] = $record['ipv6'];
        }
    }
    if (!$ips) return null;
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) return null;
    }
    $body = '';
    $ch = curl_init($url);
    $address = str_contains($ips[0], ':') ? '[' . $ips[0] . ']' : $ips[0];
    curl_setopt_array($ch, [
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 8,
        CURLOPT_PROXY => '', CURLOPT_RESOLVE => ["$host:443:$address"],
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$body): int {
            if (strlen($body) + strlen($chunk) > 2 * 1024 * 1024) return 0;
            $body .= $chunk;
            return strlen($chunk);
        },
    ]);
    $ok = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $type = strtolower(trim(explode(';', (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE))[0]));
    $extensions = ['image/jpeg'=>'jpg', 'image/png'=>'png', 'image/webp'=>'webp'];
    if ($ok === false || $code !== 200 || !isset($extensions[$type]) || $body === '') return null;
    // Check the bytes as well as the declared content type.
    $info = @getimagesizefromstring($body);
    if (!$info || ($info['mime'] ?? '') !== $type) return null;
    $name = sha1($url) . '.' . $extensions[$type];
    if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) return null;
    if (@file_put_contents("$directory/$name", $body, LOCK_EX) !== strlen($body)) return null;
    return '/data/img/police/' . $name;
}

// The Monday of the ISO week (Mon-Sun) holding the given date.
function jdv_police_week_start(string $date): string
{
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));
    if ($dt === false) {
        throw new RuntimeException('Invalid record date.');
    }
    $day = (int) $dt->format('N');
    return $dt->modify('-' . ($day - 1) . ' days')->format('Y-m-d');
}

// Record key for diff and withholding: SHA-256 of name, date, city, state, article URL.
function jdv_police_record_key(array $record): string
{
    return hash('sha256', implode("\n", [
        $record['name'], $record['date'], $record['city'], $record['state'], $record['article_url'],
    ]));
}

// The ten source fields, in a fixed order, as the diff content signature.
function jdv_police_record_row(array $record): array
{
    return [
        $record['name'], $record['age'], $record['race'], $record['gender'], $record['image_url'],
        $record['date'], $record['city'], $record['state'], $record['officers'], $record['article_url'],
    ];
}

function jdv_police_change_kind(array $record, array $approved): ?string
{
    $key = jdv_police_record_key($record);
    if (!array_key_exists($key, $approved)) return 'new';
    return $approved[$key] !== implode("\x1f", jdv_police_record_row($record)) ? 'changed' : null;
}

// Approved records of the live store, keyed by record key. A week file that
// is missing or unreadable contributes nothing; its records surface as added
// in the next candidate, which is the honest direction.
function jdv_police_approved_records(string $live): array
{
    $indexPath = "$live/police-rooms.json";
    if (!is_file($indexPath)) {
        return [];
    }
    $out = [];
    $index = jdv_json(file_get_contents($indexPath));
    foreach ($index->records ?? [] as $entry) {
        $file = $entry->file ?? null;
        if (!is_string($file) || !preg_match('/^police-week-\d{4}-\d{2}-\d{2}\.json$/D', $file)) {
            continue;
        }
        $path = "$live/$file";
        if (!is_file($path)) {
            continue;
        }
        try {
            $week = jdv_json(file_get_contents($path));
        } catch (Throwable $ignored) {
            continue;
        }
        foreach ($week->records ?? [] as $record) {
            if (!is_object($record) || !is_string($record->name ?? null)) {
                continue;
            }
            $row = [
                'name' => (string) $record->name,
                'age' => (string) ($record->age ?? ''),
                'race' => (string) ($record->race ?? ''),
                'gender' => (string) ($record->gender ?? ''),
                'image_url' => (string) ($record->image_url ?? ''),
                'date' => (string) ($record->date ?? ''),
                'city' => (string) ($record->city ?? ''),
                'state' => (string) ($record->state ?? ''),
                'officers' => (string) ($record->officers ?? ''),
                'article_url' => (string) ($record->article_url ?? ''),
            ];
            $out[jdv_police_record_key($row)] = implode("\x1f", jdv_police_record_row($row));
        }
    }
    return $out;
}

/**
 * Cache photos for every distinct image URL, skipping any URL whose cache
 * file already exists (an already-cached photo is never fetched again, which
 * is what makes a stopped step resumable). Returns the public path per URL
 * plus this run's fetched/failed counts. A failed photo never blocks a
 * record: a null return or a RuntimeException from the fetcher counts as a
 * failed photo and the record simply carries no cached path. Any other
 * Throwable aborts the pull with nothing written (an interrupted step).
 * Fetches land in a staging directory inside the cache and move into place
 * by a same-directory rename, so a stopped run can never leave a partial
 * file in the cache.
 */
function jdv_police_photo_step(array $records, string $cacheDir, ?callable $cache): array
{
    $fetch = $cache ?? 'jdv_cache_police_image';
    $urls = [];
    foreach ($records as $record) {
        $url = $record['image_url'];
        if ($url === '' || isset($urls[$url])) {
            continue;
        }
        $urls[$url] = true;
    }

    // Sweep staging directories left by a stopped earlier run.
    foreach (glob("$cacheDir/.fetch-*") ?: [] as $stale) {
        jdv_police_remove_tree($stale);
    }
    $fetchDir = "$cacheDir/.fetch-" . bin2hex(random_bytes(8));
    if (!is_dir($cacheDir) && !@mkdir($cacheDir, 0755, true) && !is_dir($cacheDir)) {
        throw new RuntimeException('Photo cache directory unavailable.');
    }
    if (!mkdir($fetchDir, 0755, true) && !is_dir($fetchDir)) {
        throw new RuntimeException('Unable to stage photo fetches.');
    }

    $references = [];
    $fetched = 0;
    $failed = 0;
    try {
        foreach (array_keys($urls) as $url) {
            $hash = sha1($url);
            foreach (['jpg', 'png', 'webp'] as $ext) {
                if (is_file("$cacheDir/$hash.$ext")) {
                    $references[$url] = "/data/img/police/$hash.$ext";
                    continue 2;
                }
            }
            try {
                $path = $fetch($url, $fetchDir);
            } catch (RuntimeException $ignored) {
                // A failed photo never prevents the record.
                $path = null;
            }
            if (!is_string($path)
                || !preg_match('~^/data/img/police/([a-f0-9]{40}\.(jpg|png|webp))$~D', $path, $m)
                || !str_starts_with($m[1], $hash . '.')
                || !is_file("$fetchDir/$m[1]")) {
                $failed++;
                continue;
            }
            $target = "$cacheDir/$m[1]";
            if (!is_file($target) && !@rename("$fetchDir/$m[1]", $target)) {
                $failed++;
                continue;
            }
            $references[$url] = "/data/img/police/$m[1]";
            $fetched++;
        }
    } finally {
        jdv_police_remove_tree($fetchDir);
    }

    return ['references' => $references, 'fetched' => $fetched, 'failed' => $failed];
}

function jdv_police_remove_tree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (new FilesystemIterator($dir) as $entry) {
        if ($entry->isDir() && !$entry->isLink()) {
            jdv_police_remove_tree($entry->getPathname());
        } else {
            @unlink($entry->getPathname());
        }
    }
    @rmdir($dir);
}

/**
 * Download (or open) the source, parse every row, cache photos for every
 * distinct image URL, and return the full pull parts: every dated record
 * (sorted date descending then name ascending), the undated count, the
 * source hash and route, and the photo counts.
 */
function jdv_police_pull_parts(string $source, string $cacheDir, ?callable $cache): array
{
    ini_set('memory_limit', '256M');
    $tempSource = null;
    $localPath = $source;
    if (preg_match('#^https?://#i', $source)) {
        $tempSource = jdv_download_to_temp($source);
        $localPath = $tempSource;
    } elseif (!is_file($localPath) || !is_readable($localPath)) {
        throw new RuntimeException('Source file does not exist or is not readable.');
    }
    try {
        if (filesize($localPath) === 0) {
            throw new RuntimeException('Source file is empty.');
        }
        $sourceHash = hash_file('sha256', $localPath);
        $magic = (string) file_get_contents($localPath, false, null, 0, 4);
        $xlsx = str_starts_with($magic, "PK\x03\x04") || str_ends_with(strtolower($source), '.xlsx');
        $parsed = $xlsx ? jdv_read_xlsx_records($localPath) : jdv_read_csv_records($localPath);
        $records = $parsed['records'];
        if (!$records) {
            throw new RuntimeException('No dated records found in source file.');
        }
        usort($records, static fn($a, $b) => strcmp($b['date'], $a['date']) ?: strcmp($a['name'], $b['name']));

        $photos = jdv_police_photo_step($records, $cacheDir, $cache);
        foreach ($records as &$record) {
            $reference = $photos['references'][$record['image_url']] ?? null;
            if ($reference !== null) {
                $record['image_cached'] = $reference;
            }
        }
        unset($record);

        $dates = array_column($records, 'date');
        return [
            'records' => $records,
            'undated' => $parsed['undated'],
            'undated_rows' => $parsed['undated_rows'],
            'route' => $xlsx ? 'xlsx' : 'csv',
            'source_sha256' => $sourceHash,
            'min' => min($dates),
            'max' => max($dates),
            'photos_fetched' => $photos['fetched'],
            'photos_failed' => $photos['failed'],
            'photo_count' => count($photos['references']),
        ];
    } finally {
        if ($tempSource !== null && is_file($tempSource)) {
            @unlink($tempSource);
        }
    }
}

// Sort object keys recursively; preserve list order and duplicate records.
function jdv_police_canonical($value)
{
    if (is_object($value)) {
        $value = (array) $value;
        ksort($value, SORT_STRING);
        return (object) array_map('jdv_police_canonical', $value);
    }
    if (is_array($value)) {
        if (array_is_list($value)) return array_map('jdv_police_canonical', $value);
        ksort($value, SORT_STRING);
        return (object) array_map('jdv_police_canonical', $value);
    }
    return $value;
}

function jdv_police_hash($coverage, array $records): string
{
    return hash('sha256', json_encode(jdv_police_canonical([
        'coverage'=>$coverage, 'records'=>$records
    ]), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

/**
 * Build a candidate pull of every dated row of the source file into the
 * pending store. One directory per pull under <pending>/pulls/, never
 * served; the live store only ever receives the status file. The output
 * path names the live directory (status and the approved store used for
 * the diff).
 */
function jdv_build_police_data(string $source, string $outputPath, ?string $pending = null, ?callable $cache = null): array
{
    require_once dirname(__DIR__) . '/lib/pipeline.php';
    $pending = $pending ?? dirname(__DIR__) . '/var/pending/police';
    $live = dirname($outputPath);
    $lock = fopen(sys_get_temp_dir() . '/jdv-police-lock-' . hash('sha256', $live . "\0" . $pending), 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        if ($lock) fclose($lock);
        throw new RuntimeException('Police output is locked.');
    }
    $previous = null;
    $staging = null;
    try {
        $previous = jdv_status_read($live, 'police-murders');

        $pull = jdv_police_pull_parts($source, "$pending/img", $cache);
        $pullId = 'pull-' . substr($pull['source_sha256'], 0, 16);
        $now = jdv_now();
        $today = substr($now, 0, 10);

        // Group every dated record into its Monday-to-Sunday week.
        $weeks = [];
        foreach ($pull['records'] as $record) {
            $weeks[jdv_police_week_start($record['date'])][] = $record;
        }
        ksort($weeks);

        // Diff against the approved store.
        $approved = jdv_police_approved_records($live);
        $candidate = [];
        foreach ($pull['records'] as $record) {
            $candidate[jdv_police_record_key($record)] = implode("\x1f", jdv_police_record_row($record));
        }
        $newPhotos = 0;
        foreach ($pull['records'] as $record)
            if (isset($record['image_cached']) && jdv_police_change_kind($record, $approved) !== null) $newPhotos++;
        $added = count(array_diff_key($candidate, $approved));
        $removed = count(array_diff_key($approved, $candidate));
        $changed = 0;
        foreach ($candidate as $key => $signature) {
            if (isset($approved[$key]) && $approved[$key] !== $signature) {
                $changed++;
            }
        }
        $approvedCount = count($approved);
        $short = $approvedCount > 0 && count($candidate) < $approvedCount * 0.99;

        // Stage the pull directory inside the pending store, under a name
        // that is not a pull, so a failure or a stop never touches a pull.
        if (!is_dir("$pending/pulls") && !@mkdir("$pending/pulls", 0755, true) && !is_dir("$pending/pulls")) {
            throw new RuntimeException('Pending pull directory unavailable.');
        }
        foreach (glob("$pending/pulls/.incoming-*") ?: [] as $stale) {
            jdv_police_remove_tree($stale);
        }
        foreach (glob("$pending/pulls/.retired-*") ?: [] as $stale) {
            jdv_police_remove_tree($stale);
        }
        $staging = "$pending/pulls/.incoming-$pullId-" . bin2hex(random_bytes(6));
        if (!mkdir($staging, 0700, true)) {
            throw new RuntimeException('Unable to stage candidate pull.');
        }

        $spec = jdv_shape('police-murders');
        $full = $pull['min'] <= '2014-01-01';
        $fileNames = [];
        $entries = [];
        foreach ($weeks as $monday => $weekRecords) {
            $end = gmdate('Y-m-d', strtotime($monday . ' +6 days UTC'));
            $parts = [
                'source' => (object) ['name'=>'Mapping Police Violence', 'url'=>'https://mappingpoliceviolence.org/',
                    'release'=>null, 'route'=>$pull['route'], 'max_incident_date'=>$pull['max']],
                'credit' => 'Data: Mapping Police Violence',
                'coverage' => (object) ['start'=>$monday, 'end'=>$end],
                'totals' => (object) ['window'=>count($weekRecords), 'all_time'=>$full ? count($pull['records']) : null,
                    'all_time_since'=>$pull['min'], 'all_time_through'=>$pull['max'],
                    'all_time_basis'=>$full ? 'count of dated rows in the source file pulled in this run'
                        : 'not stated: source does not establish full historical coverage'],
                'records' => array_map(static fn($r) => (object) $r, $weekRecords),
            ];
            $data = jdv_envelope('police-murders', $spec, $parts, $now);
            jdv_validate($data, 'police-murders', $spec, $today);
            $data->content_sha256 = jdv_police_hash($data->coverage, $data->records);
            $file = 'police-week-' . $monday . '.json';
            $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            jdv_atomic("$staging/$file", $json, static function ($o) use ($spec, $today) {
                jdv_validate($o, 'police-murders', $spec, $today);
            });
            $fileNames[] = $file;
            $entries[] = (object) [
                'week_start'=>$monday, 'week_end'=>$end, 'month'=>substr($monday, 0, 7),
                'file'=>$file, 'count'=>count($weekRecords),
                'sha256'=>hash_file('sha256', "$staging/$file"),
                'pull_sha256'=>$data->content_sha256,
            ];
        }

        usort($entries, static fn($a, $b) => strcmp($b->week_start, $a->week_start));
        $index = (object) [
            'schema'=>'jdv-pull-index/1', 'exhibit'=>'police-murders',
            'pull_id'=>$pullId, 'pulled_at'=>$now,
            'source'=>(object) ['name'=>'Mapping Police Violence', 'url'=>'https://mappingpoliceviolence.org/',
                'release'=>null, 'route'=>$pull['route'], 'max_incident_date'=>$pull['max']],
            'credit'=>'Data: Mapping Police Violence',
            'coverage'=>(object) ['start'=>$entries[count($entries) - 1]->week_start, 'end'=>$entries[0]->week_end],
            'totals'=>(object) ['weeks'=>count($entries), 'records'=>count($pull['records'])],
            'records'=>$entries,
        ];
        $indexCheck = static function ($o) use ($staging) {
            if ($o->schema !== 'jdv-pull-index/1' || $o->exhibit !== 'police-murders'
                || !preg_match('/^pull-[a-f0-9]{16}$/D', $o->pull_id)) {
                throw new RuntimeException('Invalid pull index identity');
            }
            if (!jdv_date($o->source->max_incident_date ?? null) || !jdv_date($o->coverage->start)
                || !jdv_date($o->coverage->end) || $o->coverage->start > $o->coverage->end
                || !is_array($o->records) || !$o->records) {
                throw new RuntimeException('Invalid pull index fields');
            }
            $last = null;
            $count = 0;
            foreach ($o->records as $entry) {
                if (!jdv_date($entry->week_start) || !jdv_date($entry->week_end)
                    || gmdate('N', strtotime($entry->week_start . ' UTC')) !== '1'
                    || gmdate('Y-m-d', strtotime($entry->week_start . ' +6 days UTC')) !== $entry->week_end
                    || $entry->month !== substr($entry->week_start, 0, 7)
                    || $entry->file !== 'police-week-' . $entry->week_start . '.json'
                    || ($last !== null && $entry->week_start >= $last)
                    || !is_int($entry->count) || $entry->count < 1
                    || !is_string($entry->sha256) || !preg_match('/^[a-f0-9]{64}$/D', $entry->sha256)
                    || !is_string($entry->pull_sha256) || !preg_match('/^[a-f0-9]{64}$/D', $entry->pull_sha256)) {
                    throw new RuntimeException('Invalid pull index entry');
                }
                $path = "$staging/{$entry->file}";
                if (!is_file($path) || hash_file('sha256', $path) !== $entry->sha256) {
                    throw new RuntimeException('Pull index hash mismatch');
                }
                $week = jdv_json(file_get_contents($path));
                if (count($week->records) !== $entry->count
                    || ($week->content_sha256 ?? null) !== $entry->pull_sha256) {
                    throw new RuntimeException('Pull index week mismatch');
                }
                $last = $entry->week_start;
                $count += $entry->count;
            }
            if ($o->totals->weeks !== count($o->records) || $o->totals->records !== $count
                || $o->coverage->start !== $o->records[count($o->records) - 1]->week_start
                || $o->coverage->end !== $o->records[0]->week_end) {
                throw new RuntimeException('Invalid pull index totals');
            }
        };
        $indexJson = json_encode($index, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        jdv_atomic("$staging/index.json", $indexJson, $indexCheck);
        $fileNames[] = 'index.json';

        $files = [];
        $totalBytes = 0;
        foreach ($fileNames as $fileName) {
            $files[$fileName] = hash_file('sha256', "$staging/$fileName");
            $totalBytes += filesize("$staging/$fileName");
        }
        $manifest = (object) [
            'schema'=>'jdv-pull-manifest/1', 'exhibit'=>'police-murders',
            'pull_id'=>$pullId, 'pulled_at'=>$now,
            'source'=>(object) ['name'=>'Mapping Police Violence', 'url'=>'https://mappingpoliceviolence.org/',
                'route'=>$pull['route'], 'max_incident_date'=>$pull['max'], 'sha256'=>$pull['source_sha256']],
            'coverage'=>(object) ['start'=>$pull['min'], 'end'=>$pull['max']],
            'counts'=>(object) ['records'=>count($pull['records']), 'undated'=>$pull['undated'], 'weeks'=>count($entries)],
            'undated_rows'=>$pull['undated_rows'],
            'diff'=>(object) ['approved_records'=>$approvedCount, 'added'=>$added, 'removed'=>$removed,
                'changed'=>$changed, 'short_pull'=>$short, 'new_photos'=>$newPhotos],
            'photos'=>(object) ['count'=>$pull['photo_count'], 'fetched'=>$pull['photos_fetched'],
                'failed'=>$pull['photos_failed']],
            'total_bytes'=>$totalBytes,
            'files'=>(object) $files,
        ];
        $manifestCheck = static function ($o) use ($staging, $pullId) {
            if ($o->schema !== 'jdv-pull-manifest/1' || $o->exhibit !== 'police-murders'
                || $o->pull_id !== $pullId || !preg_match('/^pull-[a-f0-9]{16}$/D', $o->pull_id)) {
                throw new RuntimeException('Invalid manifest identity');
            }
            if (!jdv_date($o->source->max_incident_date ?? null) || !jdv_date($o->coverage->start)
                || !jdv_date($o->coverage->end) || $o->coverage->start > $o->coverage->end
                || !is_string($o->source->sha256) || !preg_match('/^[a-f0-9]{64}$/D', $o->source->sha256)) {
                throw new RuntimeException('Invalid manifest fields');
            }
            $sum = 0;
            $seen = [];
            foreach ((array) $o->files as $fileName => $hash) {
                if (!is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash)
                    || !preg_match('/^(?:police-week-\d{4}-\d{2}-\d{2}|index)\.json$/D', (string) $fileName)) {
                    throw new RuntimeException('Invalid manifest file entry');
                }
                $path = "$staging/$fileName";
                if (!is_file($path) || hash_file('sha256', $path) !== $hash) {
                    throw new RuntimeException('Manifest hash mismatch');
                }
                $sum += filesize($path);
                $seen[] = $fileName;
            }
            $index = jdv_json(file_get_contents("$staging/index.json"));
            if (!in_array('index.json', $seen, true) || count($seen) !== count($index->records) + 1
                || !is_int($o->total_bytes) || $o->total_bytes !== $sum) {
                throw new RuntimeException('Invalid manifest files or bytes');
            }
            if (!is_int($o->counts->records) || !is_int($o->counts->undated) || $o->counts->undated < 0
                || !is_int($o->counts->weeks) || $o->counts->weeks < 1
                || $o->counts->records !== $index->totals->records
                || $o->counts->weeks !== $index->totals->weeks
                || $o->counts->records !== array_sum(array_column($index->records, 'count'))) {
                throw new RuntimeException('Invalid manifest counts');
            }
            if (!is_int($o->diff->approved_records) || $o->diff->approved_records < 0
                || !is_int($o->diff->added) || $o->diff->added < 0
                || !is_int($o->diff->removed) || $o->diff->removed < 0
                || !is_int($o->diff->changed) || $o->diff->changed < 0
                || $o->diff->added + $o->diff->changed > $o->counts->records
                || !is_bool($o->diff->short_pull)
                || $o->diff->short_pull !== ($o->diff->approved_records > 0
                    && $o->counts->records < $o->diff->approved_records * 0.99)) {
                throw new RuntimeException('Invalid manifest diff');
            }
            if (!is_int($o->photos->count) || $o->photos->count < 0
                || !is_int($o->photos->fetched) || $o->photos->fetched < 0
                || !is_int($o->photos->failed) || $o->photos->failed < 0
                || $o->photos->count > $o->counts->records) {
                throw new RuntimeException('Invalid manifest photos');
            }
        };
        jdv_atomic("$staging/manifest.json",
            json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            $manifestCheck);

        // Place the candidate: retire any earlier pull of the same content,
        // move the staging directory in, and roll back on failure.
        $target = "$pending/pulls/$pullId";
        $retired = null;
        if (is_dir($target)) {
            $retired = "$pending/pulls/.retired-$pullId-" . bin2hex(random_bytes(6));
            if (!rename($target, $retired)) {
                throw new RuntimeException('Unable to retire previous candidate.');
            }
        }
        try {
            if (!rename($staging, $target)) {
                throw new RuntimeException('Unable to place candidate pull.');
            }
            $staging = null;
        } catch (Throwable $e) {
            if ($retired !== null && !is_dir($target)) {
                @rename($retired, $target);
            }
            throw $e;
        }
        if ($retired !== null) {
            jdv_police_remove_tree($retired);
        }

        $status = [
            'schema'=>'jdv-status/1', 'exhibit'=>'police-murders', 'state'=>'ok', 'stale_reason'=>null,
            'last_good_at'=>$now, 'last_attempt_at'=>$now, 'last_error'=>null,
            'source_newest'=>$pull['max'], 'files'=>["pulls/$pullId"],
            'run_place'=>defined('JDV_POLICE_RUN_PLACE') ? JDV_POLICE_RUN_PLACE : 'local',
        ];
        if (strtotime($pull['max']) < strtotime($today . ' UTC') - 21 * 86400) {
            $status['state'] = 'stale';
            $status['stale_reason'] = 'source_behind';
        }
        jdv_status_write($live, 'police-murders', $status);

        return [
            'pull_id'=>$pullId, 'pull_dir'=>$target, 'pending'=>"pulls/$pullId",
            'records'=>count($pull['records']), 'weeks'=>count($entries), 'undated'=>$pull['undated'],
            'coverage_start'=>$pull['min'], 'coverage_end'=>$pull['max'],
            'max_source_date'=>$pull['max'], 'source_sha256'=>$pull['source_sha256'], 'route'=>$pull['route'],
            'photos'=>$pull['photo_count'], 'new_photos'=>$newPhotos, 'photos_fetched'=>$pull['photos_fetched'], 'photos_failed'=>$pull['photos_failed'],
            'approved_records'=>$approvedCount, 'added'=>$added, 'removed'=>$removed, 'changed'=>$changed,
            'short_pull'=>$short, 'total_bytes'=>$totalBytes,
        ];
    } catch (Throwable $e) {
        jdv_status_write($live, 'police-murders', [
            'schema'=>'jdv-status/1', 'exhibit'=>'police-murders', 'state'=>'stale',
            'stale_reason'=>'failed_pull', 'last_good_at'=>$previous->last_good_at ?? null,
            'last_attempt_at'=>jdv_now(), 'last_error'=>jdv_safe_error($e->getMessage()),
            'source_newest'=>$previous->source_newest ?? null, 'files'=>$previous->files ?? [],
            'run_place'=>defined('JDV_POLICE_RUN_PLACE') ? JDV_POLICE_RUN_PLACE : 'local'
        ]);
        throw $e;
    } finally {
        if ($staging !== null) {
            jdv_police_remove_tree($staging);
        }
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

// CLI entrypoint when executed directly
if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $opts = getopt('', ['source::', 'output::', 'pending:']);
    $source = isset($opts['source']) && is_string($opts['source']) && $opts['source'] !== ''
        ? $opts['source']
        : (getenv('MPV_SOURCE') ?: JDV_DEFAULT_MPV_SOURCE);
    $output = isset($opts['output']) && is_string($opts['output']) && $opts['output'] !== ''
        ? $opts['output']
        : dirname(__DIR__) . '/public/data/police-latest-week.json';

    try {
        $result = jdv_build_police_data($source, $output, $opts['pending'] ?? null);
        fwrite(
            STDOUT,
            sprintf(
                "[%s] Wrote pull %s: %d records in %d weeks (%s to %s), %d undated, photos %d (fetched %d, failed %d), diff +%d/-%d/~%d against %d approved, short_pull=%s\n",
                gmdate('Y-m-d H:i:s \U\T\C'),
                $result['pull_id'],
                $result['records'],
                $result['weeks'],
                $result['coverage_start'],
                $result['coverage_end'],
                $result['undated'],
                $result['photos'],
                $result['photos_fetched'],
                $result['photos_failed'],
                $result['added'],
                $result['removed'],
                $result['changed'],
                $result['approved_records'],
                $result['short_pull'] ? 'yes' : 'no'
            )
        );
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, sprintf("[%s] ERROR: %s\n", gmdate('Y-m-d H:i:s \U\T\C'), $e->getMessage()));
        exit(1);
    }
}
