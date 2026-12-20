<?php
// Each adapter supplies a file and the functions used by query and metadata callers.
return [
    'police-murders' => [
        'file' => __DIR__ . '/police-murders.php',
        'query' => 'jdv_query_police',
        'meta' => 'jdv_police_meta',
    ],
];
