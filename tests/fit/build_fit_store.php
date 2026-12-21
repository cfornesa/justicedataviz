<?php
/**
 * Build synthetic fit store for fit proof (Issue #49)
 *
 * Creates approximately 15,550 records over about 690 weeks.
 * Deterministic seed ensures reproducible output.
 * No photos in any record.
 * All files marked as "FIT FIXTURE — NOT APPROVED DATA".
 * Refuses to write to any path under public/ or public_html/.
 *
 * Usage: php tests/fit/build_fit_store.php /path/to/output/directory
 */
declare(strict_types=1);

const FIT_MARKER = "FIT FIXTURE — NOT APPROVED DATA";

// Field data for generating realistic-looking records
const RACES = ['White', 'Black', 'Hispanic', 'Asian', 'Native American', 'Unknown race'];
const GENDERS = ['Male', 'Female', 'Unknown'];
const STATES = [
    'AL', 'AK', 'AZ', 'AR', 'CA', 'CO', 'CT', 'DE', 'FL', 'GA',
    'HI', 'ID', 'IL', 'IN', 'IA', 'KS', 'KY', 'LA', 'ME', 'MD',
    'MA', 'MI', 'MN', 'MS', 'MO', 'MT', 'NE', 'NV', 'NH', 'NJ',
    'NM', 'NY', 'NC', 'ND', 'OH', 'OK', 'OR', 'PA', 'RI', 'SC',
    'SD', 'TN', 'TX', 'UT', 'VT', 'VA', 'WA', 'WV', 'WI', 'WY',
];

const FIRST_NAMES_MALE = [
    'James', 'John', 'Robert', 'Michael', 'William', 'David', 'Richard', 'Joseph', 'Thomas', 'Charles',
    'Christopher', 'Daniel', 'Matthew', 'Anthony', 'Donald', 'Mark', 'Paul', 'Steven', 'Andrew', 'Kenneth',
];

const FIRST_NAMES_FEMALE = [
    'Mary', 'Patricia', 'Jennifer', 'Linda', 'Elizabeth', 'Barbara', 'Susan', 'Jessica', 'Sarah', 'Karen',
    'Nancy', 'Lisa', 'Margaret', 'Betty', 'Sandra', 'Ashley', 'Dorothy', 'Kimberly', 'Emily', 'Donna',
];

const LAST_NAMES = [
    'Smith', 'Johnson', 'Williams', 'Brown', 'Jones', 'Garcia', 'Miller', 'Davis', 'Rodriguez', 'Martinez',
    'Hernandez', 'Lopez', 'Gonzalez', 'Wilson', 'Anderson', 'Thomas', 'Taylor', 'Moore', 'Jackson', 'Martin',
    'Lee', 'Perez', 'Thompson', 'White', 'Harris', 'Sanchez', 'Clark', 'Ramirez', 'Lewis', 'Robinson',
    'Walker', 'Young', 'Allen', 'King', 'Wright', 'Scott', 'Torres', 'Nguyen', 'Hill', 'Flores',
];

const CITIES = [
    'New York', 'Los Angeles', 'Chicago', 'Houston', 'Phoenix', 'Philadelphia', 'San Antonio',
    'San Diego', 'Dallas', 'San Jose', 'Austin', 'Jacksonville', 'Fort Worth', 'Columbus',
    'Charlotte', 'San Francisco', 'Indianapolis', 'Seattle', 'Denver', 'Washington',
    'Boston', 'El Paso', 'Nashville', 'Detroit', 'Oklahoma City', 'Portland', 'Las Vegas',
    'Memphis', 'Louisville', 'Baltimore', 'Milwaukee', 'Albuquerque', 'Tucson', 'Fresno',
    'Sacramento', 'Miami', 'Atlanta', 'Minneapolis',
];

/**
 * Simple deterministic random number generator with seed.
 */
class DeterministicRandom
{
    private int $seed;
    private int $state;

    public function __construct(int $seed)
    {
        $this->seed = $seed;
        $this->state = $seed;
    }

    public function nextInt(int $min, int $max): int
    {
        $this->state = (1103515245 * $this->state + 12345) & 0x7fffffff;
        return $min + ($this->state % ($max - $min + 1));
    }

    public function choice(array $array): mixed
    {
        $index = $this->nextInt(0, count($array) - 1);
        return $array[$index];
    }
}

/**
 * Generate a realistic first name based on gender.
 */
function generateFirstName(string $gender, DeterministicRandom $rng): string
{
    if ($gender === 'Male') {
        return $rng->choice(FIRST_NAMES_MALE);
    } elseif ($gender === 'Female') {
        return $rng->choice(FIRST_NAMES_FEMALE);
    } else {
        // Unknown gender - pick from either
        return $rng->nextInt(0, 1) === 0
            ? $rng->choice(FIRST_NAMES_MALE)
            : $rng->choice(FIRST_NAMES_FEMALE);
    }
}

/**
 * Generate a realistic age string.
 */
function generateAge(DeterministicRandom $rng): string
{
    $choice = $rng->nextInt(0, 99);
    if ($choice < 5) {
        return 'Unknown';
    } elseif ($choice < 10) {
        return '40s';
    } else {
        return (string)$rng->nextInt(13, 99);
    }
}

/**
 * Generate a record date within the week.
 */
function generateDate(string $weekStart, DeterministicRandom $rng): string
{
    $daysOffset = $rng->nextInt(0, 6);
    return date('Y-m-d', strtotime($weekStart . ' +' . $daysOffset . ' days'));
}

/**
 * Generate a unique article URL.
 */
function generateArticleUrl(int $index): string
{
    return 'https://example.com/fit-' . str_pad((string)$index, 6, '0', STR_PAD_LEFT);
}

/**
 * Generate a record.
 */
function generateRecord(string $weekStart, int $index, DeterministicRandom $rng): array
{
    $race = $rng->choice(RACES);
    $gender = $rng->choice(GENDERS);

    return [
        'name' => generateFirstName($gender, $rng) . ' ' . $rng->choice(LAST_NAMES),
        'age' => generateAge($rng),
        'race' => $race,
        'gender' => $gender,
        'image_url' => '',
        'date' => generateDate($weekStart, $rng),
        'city' => $rng->choice(CITIES),
        'state' => $rng->choice(STATES),
        'officers' => '',
        'article_url' => generateArticleUrl($index),
    ];
}

/**
 * Generate a week of records.
 */
function generateWeek(string $weekStart, int $weekIndex, int $recordsPerWeek, DeterministicRandom $rng): array
{
    $records = [];
    $baseIndex = $weekIndex * $recordsPerWeek;

    for ($i = 0; $i < $recordsPerWeek; $i++) {
        $records[] = generateRecord($weekStart, $baseIndex + $i, $rng);
    }

    usort($records, static function (array $a, array $b): int {
        return strcmp($b['date'], $a['date']) ?: strcmp($a['name'], $b['name']);
    });

    return $records;
}

/**
 * Check if a path is under a public/ or public_html/ directory.
 */
function isPublicDirectory(string $path): bool
{
    $normalized = realpath($path) ?: $path;

    // Check if path contains /public/ or /public_html/
    if (str_contains($normalized, '/public/') || str_contains($normalized, '/public_html/')) {
        return true;
    }

    // Also check if it's directly under a directory named public or public_html
    $parts = explode(DIRECTORY_SEPARATOR, $normalized);
    foreach ($parts as $i => $part) {
        if ($part === 'public' || $part === 'public_html') {
            // If there are more parts after this, it's under public/
            if ($i < count($parts) - 1) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Write a file with the FIT marker.
 */
function writeFitFile(string $path, string $content): void
{
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        throw new RuntimeException("Cannot create directory: $dir");
    }

    if (file_put_contents($path, $content) === false) {
        throw new RuntimeException("Cannot write file: $path");
    }
}

/**
 * Build the fit store.
 */
function build_fit_store(string $outputDir, int $targetRecords = 15550, int $seed = 42): void
{
    // Validate output directory
    if (isPublicDirectory($outputDir)) {
        throw new RuntimeException("Refusing to write under public/ or public_html/ directory: $outputDir");
    }

    // Create output directory
    if (!is_dir($outputDir) && !mkdir($outputDir, 0755, true)) {
        throw new RuntimeException("Cannot create output directory: $outputDir");
    }

    $rng = new DeterministicRandom($seed);

    // Calculate number of weeks needed
    // We want approximately 690 weeks with ~15550 total records
    // 15550 / 690 ≈ 22.5 records per week, but we need integer records
    // Let's use a mix of weeks with different record counts for realism

    $recordsPerWeekOptions = [20, 21, 22, 23, 24, 25];
    $totalRecords = 0;
    $weeks = [];
    $weekStart = '2013-01-07'; // First Monday of 2013
    $endDate = '2026-12-28'; // Near end of 2026

    $weekIndex = 0;
    while (strtotime($weekStart) <= strtotime($endDate) && $totalRecords < $targetRecords) {
        $recordsThisWeek = $rng->choice($recordsPerWeekOptions);

        // Don't exceed target
        if ($totalRecords + $recordsThisWeek > $targetRecords) {
            $recordsThisWeek = $targetRecords - $totalRecords;
        }

        if ($recordsThisWeek <= 0) {
            break;
        }

        $weekEnd = date('Y-m-d', strtotime($weekStart . ' +6 days'));
        $weeks[] = [
            'start' => $weekStart,
            'end' => $weekEnd,
            'records' => generateWeek($weekStart, $weekIndex, $recordsThisWeek, $rng),
            'record_count' => $recordsThisWeek,
        ];

        $totalRecords += $recordsThisWeek;
        $weekStart = date('Y-m-d', strtotime($weekStart . ' +7 days'));
        $weekIndex++;
    }

    // Write each week file
    foreach ($weeks as $weekData) {
        $week = [
            'fit_marker' => FIT_MARKER,
            'source' => (object)[
                'name' => 'Mapping Police Violence',
                'url' => 'https://mappingpoliceviolence.org/',
                'release' => null,
                'route' => 'xlsx',
                'max_incident_date' => $weekData['end'],
            ],
            'credit' => 'Data: Mapping Police Violence',
            'coverage' => (object)[
                'start' => $weekData['start'],
                'end' => $weekData['end'],
            ],
            'totals' => (object)[
                'window' => $weekData['record_count'],
                'all_time' => $targetRecords,
                'all_time_since' => '2013-01-01',
                'all_time_through' => $weekData['end'],
                'all_time_basis' => 'synthetic fit data',
            ],
            'records' => $weekData['records'],
            'schema' => 'jdv-data/1',
            'exhibit' => 'police-murders',
            'layer' => 'weekly_window',
            'updated' => $weekData['end'],
            'updated_at' => $weekData['end'] . 'T12:00:00Z',
        ];

        $json = json_encode($week, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $filename = $outputDir . '/police-week-' . $weekData['start'] . '.json';
        writeFitFile($filename, $json);
    }

    // Write police-rooms.json index
    $indexRecords = [];
    foreach ($weeks as $weekData) {
        $json = json_encode([
            'fit_marker' => FIT_MARKER,
            'source' => (object)[
                'name' => 'Mapping Police Violence',
                'url' => 'https://mappingpoliceviolence.org/',
                'release' => null,
                'route' => 'xlsx',
                'max_incident_date' => $weekData['end'],
            ],
            'credit' => 'Data: Mapping Police Violence',
            'coverage' => (object)[
                'start' => $weekData['start'],
                'end' => $weekData['end'],
            ],
            'totals' => (object)[
                'window' => $weekData['record_count'],
                'all_time' => $targetRecords,
                'all_time_since' => '2013-01-01',
                'all_time_through' => $weekData['end'],
                'all_time_basis' => 'synthetic fit data',
            ],
            'records' => $weekData['records'],
            'schema' => 'jdv-data/1',
            'exhibit' => 'police-murders',
            'layer' => 'weekly_window',
            'updated' => $weekData['end'],
            'updated_at' => $weekData['end'] . 'T12:00:00Z',
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        $hash = hash('sha256', $json);

        $indexRecords[] = (object)[
            'week_start' => $weekData['start'],
            'week_end' => $weekData['end'],
            'month' => substr($weekData['start'], 0, 7),
            'file' => 'police-week-' . $weekData['start'] . '.json',
            'count' => $weekData['record_count'],
            'sha256' => $hash,
            'pull_sha256' => hash('sha256', FIT_MARKER),
            'approved_at' => $weekData['end'] . 'T12:00:00Z',
            'revision' => 1,
            'previous_sha256' => null,
            'photos_withheld' => 0,
        ];
    }

    // Sort index records by week_start descending (newest first)
    usort($indexRecords, function($a, $b) {
        return strcmp($b->week_start, $a->week_start);
    });

    $index = [
        'fit_marker' => FIT_MARKER,
        'source' => (object)[
            'name' => 'Mapping Police Violence',
            'url' => 'https://mappingpoliceviolence.org/',
            'release' => null,
        ],
        'credit' => 'Data: Mapping Police Violence',
        'coverage' => (object)[
            'start' => $weeks[0]['start'],
            'end' => $weeks[count($weeks) - 1]['end'],
        ],
        'totals' => (object)[
            'rooms' => count($weeks),
            'records' => $totalRecords,
        ],
        'records' => $indexRecords,
        'schema' => 'jdv-data/1',
        'exhibit' => 'police-murders',
        'layer' => 'rooms_index',
        'updated' => $weeks[0]['end'],
        'updated_at' => $weeks[0]['end'] . 'T12:00:00Z',
    ];

    $indexJson = json_encode($index, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    writeFitFile($outputDir . '/police-rooms.json', $indexJson);

    // Write latest-week symlink target
    if (!empty($weeks)) {
        $latestWeek = end($weeks);
        $latestJson = json_encode([
            'fit_marker' => FIT_MARKER,
            'source' => (object)[
                'name' => 'Mapping Police Violence',
                'url' => 'https://mappingpoliceviolence.org/',
                'release' => null,
                'route' => 'xlsx',
                'max_incident_date' => $latestWeek['end'],
            ],
            'credit' => 'Data: Mapping Police Violence',
            'coverage' => (object)[
                'start' => $latestWeek['start'],
                'end' => $latestWeek['end'],
            ],
            'totals' => (object)[
                'window' => $latestWeek['record_count'],
                'all_time' => $targetRecords,
                'all_time_since' => '2013-01-01',
                'all_time_through' => $latestWeek['end'],
                'all_time_basis' => 'synthetic fit data',
            ],
            'records' => $latestWeek['records'],
            'schema' => 'jdv-data/1',
            'exhibit' => 'police-murders',
            'layer' => 'weekly_window',
            'updated' => $latestWeek['end'],
            'updated_at' => $latestWeek['end'] . 'T12:00:00Z',
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        writeFitFile($outputDir . '/police-latest-week.json', $latestJson);
    }

    echo "Fit store created in: $outputDir\n";
    echo "Total records: $totalRecords\n";
    echo "Total weeks: " . count($weeks) . "\n";
    echo "All files marked with: " . FIT_MARKER . "\n";
}

// CLI entry point
if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    if ($argc !== 2) {
        fwrite(STDERR, "Usage: php build_fit_store.php /path/to/output/directory\n");
        exit(1);
    }

    $outputDir = rtrim($argv[1], '/');

    try {
        build_fit_store($outputDir);
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, "Error: " . $e->getMessage() . "\n");
        exit(1);
    }
}
