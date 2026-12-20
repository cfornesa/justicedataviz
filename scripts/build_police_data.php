<?php
declare(strict_types=1);

/**
 * Build a pending weekly room from the Mapping Police Violence download (XLSX or CSV).
 *
 * Output shape: JSON array of records with exactly these 10 fields:
 *   name, age, race, gender, image_url, date, city, state, officers, article_url
 *
 * Week selection: most recent complete Monday-to-Sunday week present in the source file.
 *
 * Failure rule: if the source cannot be downloaded/read, is corrupt, or produces 0 records
 * for the selected week, throws RuntimeException (CLI exits 1) and never modifies the
 * existing output file.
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
        if ($rawDate === '') {
            continue;
        }
        $dt = jdv_parse_mpv_date($rawDate);
        if ($dt === null) {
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

    return $records;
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
    while (($row = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
        $name = $colMap['name'] !== null ? trim((string) ($row[$colMap['name']] ?? '')) : '';
        $rawDate = $colMap['date'] !== null ? trim((string) ($row[$colMap['date']] ?? '')) : '';
        if ($rawDate === '') {
            continue;
        }
        $dt = jdv_parse_mpv_date($rawDate);
        if ($dt === null) {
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
    return $records;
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

function jdv_police_parts(string $source, string $imageDirectory, ?string $week = null, ?callable $cache = null): array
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
        if (filesize($localPath) === 0) throw new RuntimeException('Source file is empty.');
        $magic = (string) file_get_contents($localPath, false, null, 0, 4);
        $xlsx = str_starts_with($magic, "PK\x03\x04") || str_ends_with(strtolower($source), '.xlsx');
        $all = $xlsx ? jdv_read_xlsx_records($localPath) : jdv_read_csv_records($localPath);
        if (!$all) throw new RuntimeException('No valid dated records found in source file.');
        $dates = array_column($all, 'date');
        $min = min($dates);
        $max = max($dates);
        if ($week !== null) {
            $day = DateTimeImmutable::createFromFormat('!Y-m-d', $week, new DateTimeZone('UTC'));
            if (!$day || $day->format('Y-m-d') !== $week || $day->format('N') !== '1')
                throw new RuntimeException('Week must be a valid Monday (YYYY-MM-DD).');
            $start = $week;
            $end = $day->modify('+6 days')->format('Y-m-d');
        } else {
            $last = new DateTimeImmutable($max, new DateTimeZone('UTC'));
            $day = (int) $last->format('N');
            $end = $day === 7 ? $last : $last->modify("-$day days");
            $start = $end->modify('-6 days')->format('Y-m-d');
            $end = $end->format('Y-m-d');
        }
        $records = array_values(array_filter($all, static fn($r) => $r['date'] >= $start && $r['date'] <= $end));
        if (!$records) throw new RuntimeException('Zero records found for selected week.');
        usort($records, static fn($a, $b) => strcmp($b['date'], $a['date']) ?: strcmp($a['name'], $b['name']));
        foreach ($records as &$record) {
            try {
                $cached = ($cache ?? 'jdv_cache_police_image')($record['image_url'], $imageDirectory);
                if ($cached !== null) $record['image_cached'] = $cached;
            } catch (Throwable $ignored) {
                // A failed photo never prevents publication of the source record.
            }
        }
        unset($record);
        $full = $min <= '2014-01-01' && $min < $start;
        return [
            'source'=>['name'=>'Mapping Police Violence', 'url'=>'https://mappingpoliceviolence.org/',
                'release'=>null, 'route'=>$xlsx ? 'xlsx' : 'csv', 'max_incident_date'=>$max],
            'credit'=>'Data: Mapping Police Violence',
            'coverage'=>['start'=>$start, 'end'=>$end],
            'totals'=>['window'=>count($records), 'all_time'=>$full ? count($all) : null,
                'all_time_since'=>$min, 'all_time_through'=>$max,
                'all_time_basis'=>$full ? 'count of dated rows in the source file pulled in this run' : 'not stated: source does not establish full historical coverage'],
            'records'=>$records,
        ];
    } finally {
        if ($tempSource !== null && is_file($tempSource)) @unlink($tempSource);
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

function jdv_build_police_data(string $source, string $outputPath, ?string $pending = null, ?string $week = null, ?callable $cache = null): array
{
    require_once dirname(__DIR__) . '/lib/pipeline.php';
    $pending = $pending ?? dirname(__DIR__) . '/var/pending/police';
    $live = dirname($outputPath);
    // Stage outside both destinations so a failed pull cannot change either.
    $stage = sys_get_temp_dir() . '/jdv-police-' . bin2hex(random_bytes(12));
    if (!mkdir($stage, 0700)) throw new RuntimeException('Unable to stage Police output.');
    $lock = fopen(sys_get_temp_dir() . '/jdv-police-lock-' . hash('sha256', $live . "\0" . $pending), 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        if ($lock) fclose($lock);
        @rmdir($stage);
        throw new RuntimeException('Police output is locked.');
    }
    $previous = null;
    try {
        $previous = jdv_status_read($live, 'police-murders');
        $parts = jdv_police_parts($source, "$stage/img", $week, $cache);
        $spec = jdv_shape('police-murders');
        $code = jdv_run('police-murders', $stage, $spec, static function () use ($parts) {
            $parts['source'] = (object) $parts['source'];
            $parts['coverage'] = (object) $parts['coverage'];
            $parts['totals'] = (object) $parts['totals'];
            $parts['records'] = array_map(static fn($r) => (object) $r, $parts['records']);
            return $parts;
        }, ['source_newest'=>$parts['source']['max_incident_date'], 'max_age_days'=>21,
            'run_place'=>defined('JDV_POLICE_RUN_PLACE') ? JDV_POLICE_RUN_PLACE : 'local']);
        if ($code !== 0) throw new RuntimeException('Police staging failed.');
        $data = jdv_json(file_get_contents("$stage/police-murders.json"));
        $hash = jdv_police_hash($data->coverage, $data->records);
        $data->content_sha256 = $hash;
        $file = 'police-week-' . $data->coverage->start . '.json';
        $state = 'new';
        $indexPath = "$live/police-rooms.json";
        if (is_file($indexPath)) {
            $index = jdv_json(file_get_contents($indexPath));
            if (!isset($index->records) || !is_array($index->records)) throw new RuntimeException('Invalid rooms index.');
            foreach ($index->records as $room) {
                if (($room->week_start ?? null) !== $data->coverage->start) continue;
                if (!isset($room->pull_sha256)) throw new RuntimeException('Invalid rooms index entry.');
                $state = $room->pull_sha256 === $hash ? 'unchanged' : 'revision';
                break;
            }
        }
        if ($state !== 'unchanged') {
            if (!is_dir($pending) && !mkdir($pending, 0755, true) && !is_dir($pending))
                throw new RuntimeException('Pending directory unavailable.');
            $images = glob("$stage/img/*") ?: [];
            if ($images && !is_dir("$pending/img") && !mkdir("$pending/img", 0755, true) && !is_dir("$pending/img"))
                throw new RuntimeException('Pending image directory unavailable.');
            foreach ($images as $image) {
                $bytes = file_get_contents($image);
                if ($bytes === false) throw new RuntimeException('Unable to read staged image.');
                $target = "$pending/img/" . basename($image);
                $tmp = "$target.tmp-" . bin2hex(random_bytes(8));
                try {
                    if (file_put_contents($tmp, $bytes) !== strlen($bytes) || !rename($tmp, $target))
                        throw new RuntimeException('Unable to write pending image.');
                } finally { if (is_file($tmp)) @unlink($tmp); }
            }
            $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            jdv_atomic("$pending/$file", $json, static function ($o) use ($spec, $data) {
                jdv_validate($o, 'police-murders', $spec, $data->updated);
            });
        }
        $status = (array) jdv_json(file_get_contents("$stage/status/police-murders.json"));
        $status['files'] = [$file];
        jdv_status_write($live, 'police-murders', $status);
        return ['output'=>"$pending/$file", 'pending'=>$file, 'state'=>$state,
            'count'=>$data->totals->window, 'week_start'=>$data->coverage->start,
            'week_end'=>$data->coverage->end, 'max_source_date'=>$data->source->max_incident_date,
            'total_source_rows'=>$data->totals->all_time, 'envelope'=>$data];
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
        foreach (glob("$stage/img/*") ?: [] as $image) @unlink($image);
        foreach (["$stage/police-murders.json", "$stage/.lock-police-murders", "$stage/status/police-murders.json"] as $filePath)
            if (is_file($filePath)) @unlink($filePath);
        @rmdir("$stage/img");
        @rmdir("$stage/status");
        @rmdir($stage);
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

// CLI entrypoint when executed directly
if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $opts = getopt('', ['source::', 'output::', 'pending:', 'week:']);
    $source = isset($opts['source']) && is_string($opts['source']) && $opts['source'] !== ''
        ? $opts['source']
        : (getenv('MPV_SOURCE') ?: JDV_DEFAULT_MPV_SOURCE);
    $output = isset($opts['output']) && is_string($opts['output']) && $opts['output'] !== ''
        ? $opts['output']
        : dirname(__DIR__) . '/public/data/police-latest-week.json';

    try {
        $result = jdv_build_police_data($source, $output, $opts['pending'] ?? null, $opts['week'] ?? null);
        fwrite(
            STDOUT,
            sprintf(
                "[%s] Wrote %d records (%s to %s) to %s (source max date: %s, total parsed: %d)\n",
                gmdate('Y-m-d H:i:s \U\T\C'),
                $result['count'],
                $result['week_start'],
                $result['week_end'],
                $result['output'],
                $result['max_source_date'],
                $result['total_source_rows']
            )
        );
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, sprintf("[%s] ERROR: %s\n", gmdate('Y-m-d H:i:s \U\T\C'), $e->getMessage()));
        exit(1);
    }
}
