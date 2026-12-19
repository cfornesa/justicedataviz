<?php
// The shared publisher selects the layer from the candidate for this multi-layer exhibit.
$args = getopt('', ['exhibit:', 'candidate:', 'output-dir:']);
$candidate = isset($args['candidate']) ? @json_decode((string) @file_get_contents($args['candidate'])) : null;
$layer = $candidate->layer ?? 'vera_jail';
if (!in_array($layer, ['vera_jail', 'vera_prison', 'bjs_prisoners'], true)) {
    throw new RuntimeException('Unknown incarceration layer');
}
return [
    'layer'=>$layer, 'required_fields'=>['year'],
    'record_required_fields'=>$layer === 'bjs_prisoners'
        ? ['year','population'] : ['county_fips','county_name','state_abbr','pop','rate'],
    'coverage_required'=>['start'=>'year','end'=>'year'],
    'totals_required'=>$layer === 'bjs_prisoners' ? ['population'] : ['counties','counties_without_value','sum_pop'],
    'validate'=>function ($data) use ($layer) {
        if (!is_int($data->year) || $data->coverage->start !== (string)$data->year
            || $data->coverage->end !== (string)$data->year || !is_string($data->source->note ?? null)
            || !is_string($data->source->release) || $data->source->release === '') {
            throw new RuntimeException('Invalid incarceration coverage or source');
        }
        if ($layer === 'bjs_prisoners') {
            $r = $data->records[0];
            if (count($data->records) !== 1 || $r->year !== $data->year
                || !is_int($r->population) || $r->population < 0
                || $data->totals->population !== $r->population) {
                throw new RuntimeException('Invalid BJS population');
            }
            return;
        }
        $seen = []; $sum = 0;
        foreach ($data->records as $r) {
            if (array_diff(array_keys((array)$r), ['county_fips','county_name','state_abbr','pop','rate'])
                || !is_string($r->county_fips) || !preg_match('/^\d{5}$/D', $r->county_fips)
                || isset($seen[$r->county_fips]) || !is_string($r->county_name) || $r->county_name === ''
                || !is_string($r->state_abbr) || !preg_match('/^[A-Z]{2}$/D', $r->state_abbr)
                || !is_numeric($r->pop) || !is_numeric($r->rate) || $r->pop < 0 || $r->rate < 0) {
                throw new RuntimeException('Invalid county record');
            }
            $seen[$r->county_fips] = true;
            $sum += $r->pop;
        }
        if ($data->totals->counties !== count($seen)
            || !is_int($data->totals->counties_without_value) || $data->totals->counties_without_value < 0
            || !is_numeric($data->totals->sum_pop) || abs($sum - $data->totals->sum_pop) > 0.00001) {
            throw new RuntimeException('Invalid county totals');
        }
    }
];
