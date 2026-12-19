<?php
return [
    'layer'=>'daily_counts', 'required_fields'=>[],
    'record_required_fields'=>['date','killed','killed_cum','injured','injured_cum','report_source'],
    'coverage_required'=>[], 'totals_required'=>['days','sum_daily_killed','latest_killed_cum','latest_date'],
    'validate'=>function ($data) {
        $seen = []; $sum = 0;
        foreach ($data->records as $r) {
            if (array_diff(array_keys((array)$r), ['date','killed','killed_cum','injured','injured_cum','report_source'])
                || !jdv_date($r->date) || isset($seen[$r->date])) throw new RuntimeException('Invalid counts record');
            $seen[$r->date] = true;
            foreach (['killed','killed_cum','injured','injured_cum'] as $k)
                if ($r->$k !== null && !is_int($r->$k)) throw new RuntimeException('Invalid count');
            $sum += $r->killed ?? 0;
        }
        $last = end($data->records);
        if ($data->totals->days !== count($seen) || $data->totals->sum_daily_killed !== $sum
            || $data->totals->latest_date !== $last->date || $data->totals->latest_killed_cum !== $last->killed_cum)
            throw new RuntimeException('Invalid counts totals');
    }
];
