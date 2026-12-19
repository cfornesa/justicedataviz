<?php
return [
    'layer'=>'stories_30d', 'required_fields'=>[],
    'record_required_fields'=>['headline','outlet_or_subreddit','published','topic',
        'query_term','platform','date_pulled','url','matched_terms'],
    'coverage_required'=>[], 'totals_required'=>['window','by_topic'],
    'validate'=>function ($data) {
        $platforms = $data->source->platforms ?? null;
        if (!is_object($platforms) || !in_array($platforms->google_news ?? null, ['ok','failed'], true)
            || !in_array($platforms->reddit ?? null, ['ok','failed','blocked'], true)
            || !is_string($data->source->status_text ?? null)
            || $data->coverage->end !== $data->updated
            || $data->coverage->start !== gmdate('Y-m-d', strtotime($data->updated . ' UTC') - 30 * 86400)
            || !is_object($data->totals->by_topic)) throw new RuntimeException('Invalid media source or coverage');
        $counts = array_fill_keys(array_keys((array)$data->totals->by_topic), 0);
        $seen = [];
        foreach ($data->records as $r) {
            foreach (['headline','outlet_or_subreddit','query_term','platform','date_pulled','url','topic'] as $key)
                if (!is_string($r->$key) || trim($r->$key) === '') throw new RuntimeException("Empty media field: $key");
            if (!in_array($r->platform, ['google_news','reddit'], true)
                || $platforms->{$r->platform} !== 'ok' || !isset($counts[$r->topic])
                || !jdv_date($r->published) || $r->published < $data->coverage->start
                || $r->published > $data->coverage->end || $r->date_pulled !== $data->updated
                || !filter_var($r->url, FILTER_VALIDATE_URL) || !in_array(parse_url($r->url, PHP_URL_SCHEME), ['http','https'], true)
                || !is_array($r->matched_terms) || !$r->matched_terms || $r->matched_terms[0] !== $r->query_term)
                throw new RuntimeException('Invalid media record');
            foreach ($r->matched_terms as $term)
                if (!is_string($term) || trim($term) === '') throw new RuntimeException('Invalid matched term');
            $key = json_encode([$r->platform,$r->url,$r->topic]);
            if (isset($seen[$key])) throw new RuntimeException('Duplicate media record');
            $seen[$key] = true;
            $counts[$r->topic]++;
        }
        foreach ($counts as $topic=>$count)
            if ($data->totals->by_topic->$topic !== $count) throw new RuntimeException('Invalid media topic count');
        if ($data->totals->window !== count($data->records)) throw new RuntimeException('Invalid media total');
    }
];
