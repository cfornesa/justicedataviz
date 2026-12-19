<?php
return [
    'layer'=>'named_list', 'required_fields'=>[],
    'record_required_fields'=>['en_name','name','dob','sex','age'],
    'coverage_required'=>['start'=>'nullable','end'=>'nullable'], 'totals_required'=>['records'],
    'validate'=>function ($data) {
        if ($data->coverage->start !== null || $data->coverage->end !== null
            || $data->totals->records !== count($data->records)) throw new RuntimeException('Invalid named totals or coverage');
        foreach ($data->records as $r) {
            if (array_diff(array_keys((array)$r), ['en_name','name','dob','sex','age']))
                throw new RuntimeException('Invalid named record');
        }
    }
];
