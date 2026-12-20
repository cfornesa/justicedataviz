<?php
/**
 * Independent counter for Police query checks (Issue #43, Slice 5C)
 *
 * Reads fixture JSON directly with its own loop. Makes NO calls into lib/query.
 * Used by police_query_test.php to verify counts and batch contents.
 */
declare(strict_types=1);

/**
 * Count and retrieve matching records from fixtures based on query parameters.
 * 
 * @param string[] $fixtureFiles Array of absolute paths to fixture JSON files
 * @param array $filters Associative array of filter parameters:
 *   - race: array of race values to match
 *   - gender: array of gender values to match  
 *   - state: array of state values to match
 *   - age_min: minimum age (inclusive) or null
 *   - age_max: maximum age (inclusive) or null
 *   - from: start date (inclusive) or null
 *   - to: end date (inclusive) or null
 * @return array ['match_count' => int, 'period_count' => int, 'records' => array]
 */
function police_query_count(array $fixtureFiles, array $filters): array
{
    $matches = [];
    $periodCount = 0;
    
    // Parse filter parameters
    $raceFilter = $filters['race'] ?? [];
    $genderFilter = $filters['gender'] ?? [];
    $stateFilter = $filters['state'] ?? [];
    $ageMin = $filters['age_min'] ?? null;
    $ageMax = $filters['age_max'] ?? null;
    $from = $filters['from'] ?? null;
    $to = $filters['to'] ?? null;
    
    // Sort fixtures by week_start descending (newest first) for consistency
    $sortedFixtures = $fixtureFiles;
    usort($sortedFixtures, function($a, $b) {
        $aData = json_decode(file_get_contents($a), false, 512, JSON_THROW_ON_ERROR);
        $bData = json_decode(file_get_contents($b), false, 512, JSON_THROW_ON_ERROR);
        return strcmp($bData->coverage->start ?? '', $aData->coverage->start ?? '');
    });
    
    foreach ($sortedFixtures as $file) {
        $data = json_decode(file_get_contents($file), false, 512, JSON_THROW_ON_ERROR);
        
        foreach ($data->records as $index => $record) {
            $date = $record->date ?? '';
            
            // Apply date range filter (period count includes all in date range)
            if ($from !== null && $date < $from) continue;
            if ($to !== null && $date > $to) continue;
            $periodCount++;
            
            // Apply race filter
            if ($raceFilter && !in_array($record->race ?? '', $raceFilter, true)) continue;
            
            // Apply gender filter
            if ($genderFilter && !in_array($record->gender ?? '', $genderFilter, true)) continue;
            
            // Apply state filter
            if ($stateFilter && !in_array($record->state ?? '', $stateFilter, true)) continue;
            
            // Apply age filters
            $age = $record->age ?? '';
            $ageNumeric = null;
            if (is_string($age) && preg_match('/^\d{1,3}$/', $age)) {
                $ageNumeric = (int)$age;
            }
            // Unknown and 40s never match when bounds are set
            if (($ageMin !== null || $ageMax !== null) && ($ageNumeric === null)) continue;
            if ($ageMin !== null && $ageNumeric !== null && $ageNumeric < $ageMin) continue;
            if ($ageMax !== null && $ageNumeric !== null && $ageNumeric > $ageMax) continue;
            
            // Record matches all filters
            $ref = ($data->coverage->start ?? '') . ':' . ($index + 1);
            $row = [
                'name' => $record->name ?? '',
                'age' => $record->age ?? '',
                'race' => $record->race ?? '',
                'gender' => $record->gender ?? '',
                'image_url' => $record->image_url ?? '',
                'date' => $record->date ?? '',
                'city' => $record->city ?? '',
                'state' => $record->state ?? '',
                'officers' => $record->officers ?? '',
                'article_url' => $record->article_url ?? '',
                'ref' => $ref,
            ];
            if (isset($record->image_cached)) {
                $row['image_cached'] = $record->image_cached;
            }
            $matches[] = [
                'row' => $row,
                'position' => $index,
            ];
        }
    }
    
    // Sort matches by R2 order: date DESC, name ASC, position ASC
    usort($matches, function($a, $b) {
        $cmp = strcmp($b['row']['date'], $a['row']['date']);
        if ($cmp !== 0) return $cmp;
        $cmp = strcmp($a['row']['name'], $b['row']['name']);
        if ($cmp !== 0) return $cmp;
        return $a['position'] <=> $b['position'];
    });
    
    return [
        'match_count' => count($matches),
        'period_count' => $periodCount,
        'records' => $matches,
    ];
}

/**
 * Count total approved records across all fixtures.
 * 
 * @param string[] $fixtureFiles Array of absolute paths to fixture JSON files
 * @return int Total count of all records in all fixtures
 */
function police_query_total_approved(array $fixtureFiles): int
{
    $total = 0;
    foreach ($fixtureFiles as $file) {
        $data = json_decode(file_get_contents($file), false, 512, JSON_THROW_ON_ERROR);
        $total += count($data->records ?? []);
    }
    return $total;
}

/**
 * Get the first N records from the matches for batch comparison.
 * 
 * @param array $countResult Result from police_query_count
 * @param int $batchNumber 1-indexed batch number
 * @param int $batchSize Size of each batch (typically 20)
 * @return array The records for this batch
 */
function police_query_get_batch(array $countResult, int $batchNumber, int $batchSize = 20): array
{
    $offset = ($batchNumber - 1) * $batchSize;
    $records = array_slice($countResult['records'], $offset, $batchSize);
    return array_column($records, 'row');
}

/**
 * Get total number of batches needed for the match count.
 * 
 * @param int $matchCount Total number of matches
 * @param int $batchSize Size of each batch (typically 20)
 * @return int Total number of batches (ceiling of match_count / batch_size)
 */
function police_query_total_batches(int $matchCount, int $batchSize = 20): int
{
    return (int)ceil($matchCount / $batchSize);
}

// CLI entry point for debugging/verification
if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $usage = "Usage: php police_query_count.php <fixture1.json> [fixture2.json ...] [--race=Black] [--race=White] [--gender=Male] [--state=TX] [--age-min=20] [--age-max=40] [--from=2026-08-10] [--to=2026-08-16]\n";
    
    if ($argc < 2) {
        fwrite(STDERR, $usage);
        exit(1);
    }
    
    $fixtureFiles = [];
    $filters = [
        'race' => [],
        'gender' => [],
        'state' => [],
        'age_min' => null,
        'age_max' => null,
        'from' => null,
        'to' => null,
    ];
    
    $i = 1;
    while ($i < $argc) {
        $arg = $argv[$i];
        if (str_starts_with($arg, '--')) {
            if (str_starts_with($arg, '--race=')) {
                $filters['race'][] = substr($arg, 7);
            } elseif (str_starts_with($arg, '--gender=')) {
                $filters['gender'][] = substr($arg, 9);
            } elseif (str_starts_with($arg, '--state=')) {
                $filters['state'][] = substr($arg, 8);
            } elseif (str_starts_with($arg, '--age-min=')) {
                $filters['age_min'] = (int)substr($arg, 10);
            } elseif (str_starts_with($arg, '--age-max=')) {
                $filters['age_max'] = (int)substr($arg, 10);
            } elseif (str_starts_with($arg, '--from=')) {
                $filters['from'] = substr($arg, 7);
            } elseif (str_starts_with($arg, '--to=')) {
                $filters['to'] = substr($arg, 5);
            } else {
                fwrite(STDERR, "Unknown option: $arg\n" . $usage);
                exit(1);
            }
            $i++;
        } else {
            $fixtureFiles[] = $arg;
            $i++;
        }
    }
    
    try {
        $result = police_query_count($fixtureFiles, $filters);
        echo "Match count: " . $result['match_count'] . "\n";
        echo "Period count: " . $result['period_count'] . "\n";
        echo "Total approved: " . police_query_total_approved($fixtureFiles) . "\n";
        echo "\n";
    } catch (Throwable $e) {
        fwrite(STDERR, "Error: " . $e->getMessage() . "\n");
        exit(1);
    }
}
