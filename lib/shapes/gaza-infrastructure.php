<?php
return [
    'layer'=>'infrastructure', 'required_fields'=>[],
    'record_required_fields'=>['date'], 'coverage_required'=>[], 'totals_required'=>['days'],
    'validate'=>function ($data) {
        $seen = [];
        foreach ($data->records as $r) {
            if (!jdv_date($r->date) || isset($seen[$r->date])) throw new RuntimeException('Invalid infrastructure date');
            $seen[$r->date] = true;
            foreach ((array)$r as $category=>$counts) {
                if ($category === 'date') continue;
                if (!in_array($category, ['residential','educational_buildings','places_of_worship','civic_buildings'], true)
                    || !is_object($counts)) throw new RuntimeException('Invalid infrastructure category');
                foreach ($counts as $key=>$value)
                    if (!in_array($key, ['destroyed','damaged','ext_destroyed','ext_damaged','mosques_destroyed','mosques_damaged','churches_destroyed','ext_mosques_destroyed','ext_mosques_damaged','ext_churches_destroyed'], true)
                        || ($value !== null && !is_int($value))) throw new RuntimeException('Invalid infrastructure count');
            }
        }
        if ($data->totals->days !== count($seen)) throw new RuntimeException('Invalid infrastructure totals');
    }
];
