<?php
declare(strict_types=1);

/**
 * Build data/police-latest-week.json from the Mapping Police Violence download (XLSX or CSV).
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
        if ($name === '' || $rawDate === '') {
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
        if ($name === '' || $rawDate === '') {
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

function jdv_build_police_data(string $source, string $outputPath): array
{
    ini_set('memory_limit', '256M');

    $isUrl = preg_match('#^https?://#i', $source) === 1;
    $tempSource = null;
    $localPath = $source;

    if ($isUrl) {
        $tempSource = jdv_download_to_temp($source);
        $localPath = $tempSource;
    } elseif (!is_file($localPath) || !is_readable($localPath)) {
        throw new RuntimeException('Source file does not exist or is not readable: ' . $localPath);
    }

    try {
        clearstatcache(true, $localPath);
        if (filesize($localPath) === 0) {
            throw new RuntimeException('Source file is empty.');
        }

        // Detect XLSX (ZIP magic bytes PK\x03\x04) vs CSV
        $magic = (string) file_get_contents($localPath, false, null, 0, 4);
        $isXlsx = str_starts_with($magic, "PK\x03\x04") || str_ends_with(strtolower($source), '.xlsx');

        $allRecords = $isXlsx ? jdv_read_xlsx_records($localPath) : jdv_read_csv_records($localPath);
        if (count($allRecords) === 0) {
            throw new RuntimeException('No valid dated records found in source file.');
        }

        // Find maximum incident date in the source file
        $maxDateStr = '';
        foreach ($allRecords as $rec) {
            if ($rec['date'] > $maxDateStr) {
                $maxDateStr = $rec['date'];
            }
        }

        $maxDate = new DateTimeImmutable($maxDateStr, new DateTimeZone('UTC'));
        $isoDay = (int) $maxDate->format('N'); // 1=Mon .. 7=Sun
        $weekEnd = ($isoDay === 7) ? $maxDate : $maxDate->modify('-' . $isoDay . ' days');
        $weekStart = $weekEnd->modify('-6 days');

        $weekStartStr = $weekStart->format('Y-m-d');
        $weekEndStr = $weekEnd->format('Y-m-d');

        $weekRecords = array_values(array_filter(
            $allRecords,
            static fn (array $r): bool => $r['date'] >= $weekStartStr && $r['date'] <= $weekEndStr
        ));

        if (count($weekRecords) === 0) {
            throw new RuntimeException(sprintf('Zero records found for week %s to %s.', $weekStartStr, $weekEndStr));
        }

        // Deterministic sort: newest date first, then name
        usort($weekRecords, static function (array $a, array $b): int {
            $cmp = strcmp($b['date'], $a['date']);
            return $cmp !== 0 ? $cmp : strcmp($a['name'], $b['name']);
        });

        $json = json_encode($weekRecords, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new RuntimeException('Failed to encode records as JSON.');
        }

        $outDir = dirname($outputPath);
        if (!is_dir($outDir) && !mkdir($outDir, 0755, true) && !is_dir($outDir)) {
            throw new RuntimeException('Unable to create output directory: ' . $outDir);
        }

        $tmpOut = tempnam($outDir, '.police_tmp_');
        if ($tmpOut === false) {
            throw new RuntimeException('Unable to create temporary output file.');
        }

        $written = file_put_contents($tmpOut, $json . "\n");
        if ($written === false || $written === 0) {
            @unlink($tmpOut);
            throw new RuntimeException('Failed to write JSON output.');
        }

        @chmod($tmpOut, 0644);
        if (!rename($tmpOut, $outputPath)) {
            @unlink($tmpOut);
            throw new RuntimeException('Failed to atomically move JSON output into place.');
        }

        return [
            'output' => $outputPath,
            'count' => count($weekRecords),
            'week_start' => $weekStartStr,
            'week_end' => $weekEndStr,
            'max_source_date' => $maxDateStr,
            'total_source_rows' => count($allRecords),
        ];
    } finally {
        if ($tempSource !== null && is_file($tempSource)) {
            @unlink($tempSource);
        }
    }
}

// CLI entrypoint when executed directly
if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $opts = getopt('', ['source::', 'output::']);
    $source = isset($opts['source']) && is_string($opts['source']) && $opts['source'] !== ''
        ? $opts['source']
        : (getenv('MPV_SOURCE') ?: JDV_DEFAULT_MPV_SOURCE);
    $output = isset($opts['output']) && is_string($opts['output']) && $opts['output'] !== ''
        ? $opts['output']
        : dirname(__DIR__) . '/public/data/police-latest-week.json';

    try {
        $result = jdv_build_police_data($source, $output);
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
