<?php
$fields = ['episode_id','perpetrator','target_group','country','start_date','end_date','deaths',
    'severity_ordinal','civil_war','international_war','intent','trigger_description','ending_description'];
return [
    'layer'=>'tmk_episodes', 'required_fields'=>['annual'],
    'record_required_fields'=>$fields,
    'coverage_required'=>['start'=>'year','end'=>'year'],
    'totals_required'=>['episodes','annual_rows'],
    'validate'=>function ($data) use ($fields) {
        if ($data->coverage->start !== '1946' || $data->coverage->end !== '2022'
            || ($data->source->release ?? null) !== '1.2'
            || !is_array($data->annual) || count($data->annual) === 0
            || $data->totals->episodes !== count($data->records)
            || $data->totals->annual_rows !== count($data->annual)) {
            throw new RuntimeException('Invalid TMK coverage, release or totals');
        }
        foreach ($data->records as $record) {
            if (array_diff(array_keys((array)$record), $fields)) throw new RuntimeException('Unexpected TMK record field');
        }
        foreach ($data->annual as $record) {
            if (!is_object($record)) throw new RuntimeException('Invalid TMK annual row');
        }
    }
];
