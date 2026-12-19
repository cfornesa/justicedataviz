<?php
return [
    'layer'=>'weekly_window', 'required_fields'=>[],
    'record_required_fields'=>['name','age','race','gender','image_url','date','city','state','officers','article_url'],
    'coverage_required'=>[], 'totals_required'=>['window','all_time','all_time_since','all_time_through','all_time_basis'],
    'validate'=>function ($data) {
        $s = $data->source;
        if (!in_array($s->route ?? null, ['xlsx','csv'], true) || !jdv_date($s->max_incident_date ?? null)
            || !jdv_date($data->totals->all_time_since) || !jdv_date($data->totals->all_time_through)
            || $data->totals->all_time_through !== $s->max_incident_date
            || $data->totals->window !== count($data->records)
            || !($data->totals->all_time === null || (is_int($data->totals->all_time) && $data->totals->all_time >= count($data->records)))
            || !is_string($data->totals->all_time_basis)
            || $data->coverage->start > $data->coverage->end) throw new RuntimeException('Invalid Police totals or source');
        $previous = null;
        foreach ($data->records as $record) {
            if (!jdv_date($record->date) || $record->date < $data->coverage->start || $record->date > $data->coverage->end)
                throw new RuntimeException('Invalid Police record date');
            foreach ((array) $record as $value) if (!is_string($value)) throw new RuntimeException('Invalid Police field');
            if ($previous && ($record->date > $previous->date
                || ($record->date === $previous->date && strcmp($record->name, $previous->name) < 0)))
                throw new RuntimeException('Invalid Police record order');
            $previous = $record;
        }
    }
];
