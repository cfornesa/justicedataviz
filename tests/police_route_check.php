<?php
declare(strict_types=1);

/**
 * Police Route Check Script (Issue #15, Slice 3B)
 * 
 * A re-runnable, read-only check script for Police data routes.
 * Takes a source URL or local file path and prints route diagnostics.
 * 
 * Output: HTTP status (for URLs), bytes, internal/header modified date,
 * header row, field mapping status for 10 Police fields, count of rows
 * with parseable incident date, minimum incident date, maximum incident date.
 */

// ---- Configuration --------------------------------------------------------

const JDV_POLICE_FIELDS = [
    'name',
    'age', 
    'race',
    'gender',
    'image_url',
    'date',
    'city',
    'state',
    'officers',
    'article_url',
];

// ---- Helper functions from build_police_data.php -------------------------

function jdv_normalize_header(string $header): string
{
    return strtolower(trim(preg_replace('/\\s+/', ' ', $header) ?? $header));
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

// ---- Download helper --------------------------------------------------------

function jdv_download_to_temp(string $url): array
{
    $tmp = tempnam(sys_get_temp_dir(), 'jdv_police_check_');
    if ($tmp === false) {
        return ['error' => 'Unable to create temporary file.', 'http_status' => null, 'tmp_path' => null];
    }

    $fp = fopen($tmp, 'wb');
    if ($fp === false) {
        @unlink($tmp);
        return ['error' => 'Unable to open temporary file for writing.', 'http_status' => null, 'tmp_path' => null];
    }

    $headersOut = [];
    $httpStatus = null;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FILE => $fp,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 8,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 90,
            CURLOPT_FAILONERROR => false,
            CURLOPT_USERAGENT => 'JusticeDataViz-PoliceRouteCheck/1.0 (+https://test.justicedataviz.com)',
            CURLOPT_HEADERFUNCTION => function($ch, $header) use (&$headersOut) {
                $len = strlen($header);
                if ($header[$len - 1] === "\n") {
                    $header = substr($header, 0, $len - 1);
                }
                if ($header[$len - 2] === "\r") {
                    $header = substr($header, 0, $len - 2);
                }
                if ($header !== '') {
                    $headersOut[] = $header;
                }
                return $len;
            },
        ]);
        $ok = curl_exec($ch);
        $httpStatus = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        fclose($fp);

        if ($ok === false) {
            @unlink($tmp);
            return ['error' => 'Download failed: ' . $curlErr, 'http_status' => $httpStatus, 'tmp_path' => null];
        }
    } else {
        // Fallback to file_get_contents with stream context
        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 90,
                'follow_location' => 1,
                'header' => "User-Agent: JusticeDataViz-PoliceRouteCheck/1.0\r\n",
            ],
        ]);
        $in = @fopen($url, 'rb', false, $ctx);
        if ($in === false) {
            fclose($fp);
            @unlink($tmp);
            return ['error' => 'Unable to open source URL.', 'http_status' => null, 'tmp_path' => null];
        }
        stream_copy_to_stream($in, $fp);
        fclose($in);
        fclose($fp);
        $httpStatus = 200; // Can't get HTTP status with this method
    }

    clearstatcache(true, $tmp);
    if (!is_file($tmp) || filesize($tmp) === 0) {
        @unlink($tmp);
        return ['error' => 'Downloaded source file is empty.', 'http_status' => $httpStatus, 'tmp_path' => null];
    }

    return ['error' => null, 'http_status' => $httpStatus, 'tmp_path' => $tmp, 'headers' => $headersOut];
}

// ---- XLSX Reader -----------------------------------------------------------

function jdv_read_xlsx_info(string $filePath): array
{
    if (!class_exists('ZipArchive') || !class_exists('XMLReader')) {
        return ['error' => 'PHP ZipArchive and XMLReader extensions are required for XLSX parsing.'];
    }

    $zip = new ZipArchive();
    if ($zip->open($filePath) !== true) {
        return ['error' => 'Unable to open XLSX archive (corrupt or unsupported file).'];
    }

    // Get internal file modified date from the XLSX package
    $internalModDate = null;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        if ($stat && $stat['name'] === 'xl/worksheets/sheet1.xml') {
            $internalModDate = date('Y-m-d H:i:s', $stat['mtime']);
            break;
        }
    }

    // Load shared strings if present
    $sharedStrings = [];
    $ssIndex = $zip->locateName('xl/sharedStrings.xml');
    if ($ssIndex !== false) {
        $ssStream = $zip->getStream('xl/sharedStrings.xml');
        if ($ssStream !== false) {
            $ssXml = stream_get_contents($ssStream);
            fclose($ssStream);
            if ($ssXml !== false) {
                $reader = new XMLReader();
                if ($reader->XML($ssXml)) {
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
                }
            }
        }
    }

    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    if ($sheetXml === false || $sheetXml === '') {
        return ['error' => 'Unable to read xl/worksheets/sheet1.xml from XLSX.'];
    }

    // Write sheet1.xml to a temp file for streaming
    $tmpSheet = tempnam(sys_get_temp_dir(), 'jdv_sheet_check_');
    if ($tmpSheet === false || file_put_contents($tmpSheet, $sheetXml) === false) {
        return ['error' => 'Unable to stage worksheet XML.'];
    }
    unset($sheetXml);

    $reader = new XMLReader();
    if (!$reader->open($tmpSheet)) {
        @unlink($tmpSheet);
        return ['error' => 'Unable to open staged worksheet XML.'];
    }

    $headers = null;
    $colMap = null;
    $records = [];
    $headerRowValues = null;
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
            $col = preg_replace('/\\d+/', '', $cellRef) ?? '';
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
            $headerRowValues = $rowValues; // Capture the raw header row
            $colMap = jdv_match_column_map($headers);
            $wantedCols = [];
            foreach ($colMap as $colKey) {
                if ($colKey !== null) {
                    $wantedCols[$colKey] = true;
                }
            }
            continue;
        }

        $dateCol = $colMap['date'];
        $rawDate = $dateCol !== null ? ($rowValues[$dateCol] ?? '') : '';
        if ($rawDate === '') {
            continue;
        }
        $dt = jdv_parse_mpv_date($rawDate);
        if ($dt === null) {
            continue;
        }

        $records[] = [
            'date' => $dt,
            'date_str' => $dt->format('Y-m-d'),
        ];
    }

    $reader->close();
    @unlink($tmpSheet);
    unset($sharedStrings);

    return [
        'error' => null,
        'headers' => $headerRowValues ?? [],
        'header_row_text' => $headerRowValues ? implode(' | ', $headerRowValues) : null,
        'col_map' => $colMap,
        'records' => $records,
        'internal_mod_date' => $internalModDate,
    ];
}

// ---- CSV Reader -------------------------------------------------------------

function jdv_read_csv_info(string $filePath): array
{
    $fh = fopen($filePath, 'rb');
    if ($fh === false) {
        return ['error' => 'Unable to open CSV source file.'];
    }

    $firstLine = fgets($fh);
    if ($firstLine === false) {
        fclose($fh);
        return ['error' => 'CSV file is empty.'];
    }
    rewind($fh);

    // Try to detect and strip BOM
    $bom = "\xEF\xBB\xBF";
    if (str_starts_with($firstLine, $bom)) {
        $firstLine = substr($firstLine, strlen($bom));
    }

    $headers = fgetcsv($fh, 0, ',', '"', '\\');
    if (!is_array($headers) || count($headers) === 0) {
        fclose($fh);
        return ['error' => 'CSV source file is empty or missing header row.'];
    }

    // Strip BOM from first header
    $headers[0] = ltrim((string) $headers[0], "\xEF\xBB\xBF");
    
    $colMap = jdv_match_column_map($headers);

    $records = [];
    while (($row = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
        $dateCol = $colMap['date'];
        $rawDate = $dateCol !== null ? trim((string) ($row[$dateCol] ?? '')) : '';
        if ($rawDate === '') {
            continue;
        }
        $dt = jdv_parse_mpv_date($rawDate);
        if ($dt === null) {
            continue;
        }

        $records[] = [
            'date' => $dt,
            'date_str' => $dt->format('Y-m-d'),
        ];
    }

    fclose($fh);

    return [
        'error' => null,
        'headers' => $headers,
        'header_row_text' => implode(' | ', $headers),
        'col_map' => $colMap,
        'records' => $records,
        'internal_mod_date' => null, // CSV doesn't have internal mod date like XLSX
    ];
}

// ---- Extract header modified date from HTTP headers ------------------------

function extract_last_modified_from_headers(array $headers): ?string
{
    foreach ($headers as $header) {
        $lower = strtolower($header);
        if (str_starts_with($lower, 'last-modified:')) {
            $dateStr = trim(substr($header, strlen('last-modified:')));
            return $dateStr;
        }
    }
    return null;
}

// ---- Main check function -----------------------------------------------------

function check_route(string $source): array
{
    $isUrl = preg_match('#^https?://#i', $source) === 1;
    $localPath = $source;
    $tempPath = null;
    $httpStatus = null;
    $headers = [];
    $error = null;
    $fileSize = 0;

    if ($isUrl) {
        $result = jdv_download_to_temp($source);
        if ($result['error'] !== null) {
            return [
                'source' => $source,
                'error' => $result['error'],
                'http_status' => $result['http_status'],
            ];
        }
        $httpStatus = $result['http_status'];
        $tempPath = $result['tmp_path'];
        $headers = $result['headers'];
        $localPath = $tempPath;
    } elseif (!is_file($localPath) || !is_readable($localPath)) {
        return [
            'source' => $source,
            'error' => 'Source file does not exist or is not readable: ' . $localPath,
            'http_status' => null,
        ];
    }

    clearstatcache(true, $localPath);
    $fileSize = filesize($localPath);

    // Detect file type
    $magic = (string) file_get_contents($localPath, false, null, 0, 4);
    $isXlsx = str_starts_with($magic, "PK\x03\x04") || str_ends_with(strtolower($source), '.xlsx');
    $isCsv = str_ends_with(strtolower($source), '.csv') || str_starts_with($magic, "\xEF\xBB\xBF") || strpos($magic, ',') !== false;

    // If we can't detect, try XLSX first, then CSV
    if (!$isXlsx && !$isCsv) {
        $isXlsx = str_ends_with(strtolower($source), '.xlsx');
        $isCsv = str_ends_with(strtolower($source), '.csv');
    }

    $fileInfo = [];
    if ($isXlsx) {
        $fileInfo = jdv_read_xlsx_info($localPath);
    } elseif ($isCsv) {
        $fileInfo = jdv_read_csv_info($localPath);
    } else {
        // Try CSV anyway
        $fileInfo = jdv_read_csv_info($localPath);
        if ($fileInfo['error'] !== null) {
            $fileInfo = jdv_read_xlsx_info($localPath);
        }
    }

    if ($fileInfo['error'] !== null) {
        $error = $fileInfo['error'];
    }

    $headerModDate = extract_last_modified_from_headers($headers);
    $internalModDate = $fileInfo['internal_mod_date'] ?? null;

    // Build result
    $result = [
        'source' => $source,
        'http_status' => $httpStatus,
        'bytes' => $fileSize,
        'error' => $error,
        'header_mod_date' => $headerModDate,
        'internal_mod_date' => $internalModDate,
        'header_row' => $fileInfo['header_row_text'] ?? null,
        'headers' => $fileInfo['headers'] ?? [],
        'col_map' => $fileInfo['col_map'] ?? [],
        'total_rows_with_date' => count($fileInfo['records'] ?? []),
        'dated_records' => $fileInfo['records'] ?? [],
    ];

    // Check field mapping
    $allFieldsMapped = true;
    $mappedFields = [];
    foreach (JDV_POLICE_FIELDS as $field) {
        $mapped = ($result['col_map'][$field] !== null);
        $mappedFields[$field] = $mapped;
        if (!$mapped) {
            $allFieldsMapped = false;
        }
    }
    $result['all_fields_mapped'] = $allFieldsMapped;
    $result['field_map'] = $mappedFields;

    // Calculate min/max dates
    $dates = [];
    foreach ($fileInfo['records'] ?? [] as $rec) {
        $dates[] = $rec['date'];
    }

    if (!empty($dates)) {
        usort($dates, function($a, $b) { return $a <=> $b; });
        $result['min_date'] = $dates[0]->format('Y-m-d');
        $result['max_date'] = $dates[count($dates) - 1]->format('Y-m-d');
    } else {
        $result['min_date'] = null;
        $result['max_date'] = null;
    }

    // Clean up temp file
    if ($tempPath !== null && is_file($tempPath)) {
        @unlink($tempPath);
    }

    return $result;
}

// ---- Output formatting ------------------------------------------------------

function format_check_result(array $result): string
{
    $lines = [];
    
    $source = $result['source'];
    if (isset($result['http_status'])) {
        $lines[] = "Source: $source";
        $lines[] = "HTTP Status: " . ($result['http_status'] ?? 'N/A');
    } else {
        $lines[] = "Source: $source";
    }
    
    $lines[] = "Bytes: " . number_format($result['bytes'] ?? 0);
    
    $modDate = $result['header_mod_date'] ?? $result['internal_mod_date'] ?? null;
    if ($modDate !== null) {
        $lines[] = "Modified Date: $modDate";
    } else {
        $lines[] = "Modified Date: N/A";
    }
    
    if (isset($result['error']) && $result['error'] !== null) {
        $lines[] = "ERROR: " . $result['error'];
        return implode("\n", $lines);
    }
    
    $lines[] = "";
    $lines[] = "Header Row:";
    if ($result['header_row'] !== null) {
        $lines[] = "  " . $result['header_row'];
    } else {
        $lines[] = "  (none)";
    }
    
    $lines[] = "";
    $lines[] = "Field Mapping (10 Police fields):";
    $mappedCount = 0;
    foreach (JDV_POLICE_FIELDS as $field) {
        $mapped = $result['field_map'][$field] ?? false;
        if ($mapped) $mappedCount++;
        $lines[] = "  " . $field . ": " . ($mapped ? "MAPPED" : "NOT MAPPED");
    }
    $lines[] = "  All 10 fields mapped: " . ($result['all_fields_mapped'] ? "YES" : "NO") . " ($mappedCount/10)";
    
    $lines[] = "";
    $lines[] = "Dated Rows:";
    $lines[] = "  Count: " . $result['total_rows_with_date'];
    $lines[] = "  Min Date: " . ($result['min_date'] ?? 'N/A');
    $lines[] = "  Max Date: " . ($result['max_date'] ?? 'N/A');
    
    return implode("\n", $lines);
}

// ---- CLI entrypoint ---------------------------------------------------------

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $source = $argv[1] ?? null;
    
    if ($source === null) {
        fwrite(STDERR, "Usage: php police_route_check.php <url_or_file>\n");
        fwrite(STDERR, "\n");
        fwrite(STDERR, "Check a Police data route and print diagnostics.\n");
        fwrite(STDERR, "Output: HTTP status, bytes, modified date, header row,\n");
        fwrite(STDERR, "        field mapping for 10 Police fields, dated row count,\n");
        fwrite(STDERR, "        minimum incident date, maximum incident date.\n");
        exit(1);
    }

    $result = check_route($source);
    echo format_check_result($result) . "\n";
    
    exit(0);
}

// ---- Return result for programmatic use -------------------------------------
return ['check_route' => 'check_route'];
