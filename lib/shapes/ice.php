<?php
// The publisher selects the layer from the candidate.
$args = getopt('', ['exhibit:', 'candidate:', 'output-dir:']);
$candidate = isset($args['candidate']) ? @json_decode((string) @file_get_contents($args['candidate'])) : null;
$layer = $candidate->layer ?? 'ice_cases';
if (!in_array($layer, ['ice_cases', 'ice_detention_freshness'], true)) throw new RuntimeException('Unknown ICE layer');
return [
    'layer'=>$layer, 'required_fields'=>[], 'coverage_required'=>[],
    'record_required_fields'=>$layer === 'ice_cases' ? ['group','start','end','count'] : ['date'],
    'totals_required'=>$layer === 'ice_cases'
        ? ['cases','groups_day','groups_week','ddp_release_total','ddp_total_source'] : ['rows'],
    'validate'=>function ($d) use ($layer) {
        if (!is_string($d->source->release) || $d->source->release === '') throw new RuntimeException('Missing release');
        if ($layer === 'ice_detention_freshness') {
            $allowed = ['date','fiscal_year','total','arresting_agency_ice','arresting_agency_cbp',
                'crim_conviction','crim_pending_charge','crim_other','processing_disposition_expedited',
                'processing_disposition_nta','processing_disposition_reinstatement','processing_disposition_other',
                'facility_type_frc','facility_type_adult'];
            $seen = [];
            foreach ($d->records as $r) {
                if (array_diff(array_keys((array)$r), $allowed) || !jdv_date($r->date) || isset($seen[$r->date]))
                    throw new RuntimeException('Invalid freshness record');
                $seen[$r->date] = true;
                foreach ($r as $key=>$v) if ($key !== 'date' && $v !== null && (!is_int($v) || $v < 0))
                    throw new RuntimeException('Invalid count');
            }
            if ($d->totals->rows !== count($seen)) throw new RuntimeException('Invalid row total');
            return;
        }
        if (!in_array($d->source->route ?? null, ['ddp_download','hf_duckdb'], true)
            || !is_string($d->source->vera_commit ?? null)
            || !is_int($d->totals->ddp_release_total) || $d->totals->ddp_release_total !== $d->totals->cases
            || !is_string($d->totals->ddp_total_source) || $d->totals->ddp_total_source === '')
            throw new RuntimeException('Unverified DDP total');
        $sums = ['day'=>0,'week'=>0]; $groups = ['day'=>0,'week'=>0]; $seen = [];
        foreach ($d->records as $r) {
            if (array_diff(array_keys((array)$r), ['group','start','end','count'])
                || !isset($sums[$r->group]) || !jdv_date($r->start) || !jdv_date($r->end)
                || $r->start > $r->end || $r->start < $d->coverage->start || $r->end > $d->coverage->end
                || !is_int($r->count) || $r->count < 1 || isset($seen[$r->group][$r->start]))
                throw new RuntimeException('Invalid group');
            $seen[$r->group][$r->start] = true;
            $sums[$r->group] += $r->count; $groups[$r->group]++;
        }
        if ($sums['day'] !== $d->totals->cases || $sums['week'] !== $d->totals->cases
            || $groups['day'] !== $d->totals->groups_day || $groups['week'] !== $d->totals->groups_week)
            throw new RuntimeException('Invalid group totals');
    }
];
