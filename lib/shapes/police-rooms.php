<?php
return [
    'layer'=>'rooms_index', 'required_fields'=>[],
    'record_required_fields'=>['week_start','week_end','month','file','count','sha256','pull_sha256','approved_at','revision','previous_sha256','photos_withheld'],
    'coverage_required'=>[], 'totals_required'=>['rooms','records'],
    'validate'=>function ($data) {
        $hash = static fn($v) => is_string($v) && preg_match('/^[a-f0-9]{64}$/D', $v);
        if ($data->source->name !== 'Mapping Police Violence' || $data->source->url !== 'https://mappingpoliceviolence.org/'
            || $data->source->release !== null || $data->credit !== 'Data: Mapping Police Violence')
            throw new RuntimeException('Invalid index source');
        $last = null; $count = 0; $start = null;
        foreach ($data->records as $r) {
            if (!jdv_date($r->week_start) || !jdv_date($r->week_end)
                || gmdate('N', strtotime($r->week_start . ' UTC')) !== '1'
                || gmdate('Y-m-d', strtotime($r->week_start . ' +6 days UTC')) !== $r->week_end
                || $r->month !== substr($r->week_start, 0, 7)
                || $r->file !== 'police-week-' . $r->week_start . '.json'
                || ($last !== null && $r->week_start >= $last)
                || !is_int($r->count) || $r->count < 1 || !$hash($r->sha256) || !$hash($r->pull_sha256)
                || !is_string($r->approved_at) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $r->approved_at)
                || strtotime($r->approved_at) === false
                || !is_int($r->revision) || $r->revision < 1
                || ($r->revision === 1 ? $r->previous_sha256 !== null : !$hash($r->previous_sha256))
                || !is_int($r->photos_withheld) || $r->photos_withheld < 0 || $r->photos_withheld > $r->count)
                throw new RuntimeException('Invalid room entry');
            $last = $start = $r->week_start; $count += $r->count;
        }
        if (!$data->records || $data->totals->rooms !== count($data->records) || $data->totals->records !== $count
            || $data->coverage->start !== $start || $data->coverage->end !== $data->records[0]->week_end)
            throw new RuntimeException('Invalid index totals');
    }
];
