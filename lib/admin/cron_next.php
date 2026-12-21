<?php
declare(strict_types=1);

/** UTC cron subset. The day-of-month and weekday fields follow cron's OR rule. */
function jdv_admin_cron_next(string $expression, int $after): int|string
{
    $fields = preg_split('/\s+/', trim($expression));
    $bounds = [[0,59],[0,23],[1,31],[1,12],[0,7]];
    if (count($fields) !== 5) return 'unknown';
    $values = [];
    foreach ($fields as $i => $field) {
        if ($field === '*') {
            $values[$i] = null;
            continue;
        }
        if (!preg_match('/^\d+(?:,\d+)*$/D', $field)) return 'unknown';
        $values[$i] = [];
        foreach (explode(',', $field) as $part) {
            if (strlen($part) > 2 || (int)$part < $bounds[$i][0] || (int)$part > $bounds[$i][1]) return 'unknown';
            $v = (int)$part;
            $values[$i][] = $i === 4 && $v === 7 ? 0 : $v;
        }
    }
    // Search calendar days and eligible hours/minutes, including leap years.
    $start = intdiv($after, 60) * 60 + 60;
    $day = (int)floor($start / 86400) * 86400;
    $end = $day + 146097 * 86400; // one Gregorian calendar cycle
    for (; $day < $end; $day += 86400) {
        if ($values[3] !== null && !in_array((int)gmdate('n', $day), $values[3], true)) continue;
        $dom = $values[2] === null || in_array((int)gmdate('j', $day), $values[2], true);
        $dow = $values[4] === null || in_array((int)gmdate('w', $day), $values[4], true);
        if ($values[2] !== null && $values[4] !== null ? !($dom || $dow) : !($dom && $dow)) continue;
        for ($hour = 0; $hour < 24; $hour++) {
            if ($values[1] !== null && !in_array($hour, $values[1], true)) continue;
            for ($minute = 0; $minute < 60; $minute++) {
                if ($values[0] !== null && !in_array($minute, $values[0], true)) continue;
                $candidate = $day + $hour * 3600 + $minute * 60;
                if ($candidate >= $start) return $candidate;
            }
        }
    }
    return 'unknown';
}
