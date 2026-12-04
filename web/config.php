<?php
declare(strict_types=1);

return [
    'solr_url'        => getenv('SOLR_URL') ?: 'http://localhost:8983/solr/proyecto',
    'search_handler'  => '/buscar',
    'rows_per_page'   => 10,
    'max_query_len'   => 400,
    'app_title'       => 'Buscador BRIW 2026',
    // Ponderación por defecto (R4). pagerank: campo presente en el esquema,
    // no se calcula ni se usa como boost en esta entrega (ver docs/README.md).
    'ranking' => [
        'qf'  => 'titulo^4 contenido',
        'pf'  => 'titulo^8 contenido^2',
        'ps'  => 2,
        'tie' => '0.1',
    ],
];