<?php
declare(strict_types=1);

/**
 * Exhibit honesty notes keyed by slug, copied word for word from docs/DATA-SOURCES.md.
 *
 * @return array<string, string>
 */
return [
    'police-murders' => 'the source holds no date of birth, so plaques show age only. When a photo is missing or cannot be loaded, the gallery shows a default profile image with the person’s name.',
    'government-killings' => 'the figures are TMK\'s as published. They replace the old dashboard\'s compiled figures, and the totals differ from the old dashboard by design, not by error. TMK counts targeted killing episodes; famine deaths and war deaths as such sit outside its rule.',
    'gaza' => 'daily counts and the named list are two different datasets and can differ. The named list holds no per-person date of death and no photos. The two layers stay separate and labelled: counts by day on the timeline, names on a separate wall. A name card never sits on a specific death day. The source itself notes the named list is an undercount.',
    'media-mentions' => 'the aggregator reflects its query list only. It is a sample of attention, not all coverage.',
    'ice' => 'records are anonymised; there are no names and no photos. Release files have had known errors in the past (the DDP flags these), so totals carry the release date.',
    'incarceration' => 'county prison data ends earlier than jail data. Small-county figures in non-census years are source estimates. Vera licence terms govern reuse of its dataset; BJS data is federal public data.',
];
