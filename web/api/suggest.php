<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

// Evita que warnings de PHP rompan la salida JSON
ini_set('display_errors', '0');

$q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';

// Evitar consultas vacías o de 1 carácter
if (mb_strlen($q, 'UTF-8') < 2) {
    echo json_encode([], JSON_UNESCAPED_UNICODE);
    exit;
}

// URL base de Solr: prioriza variable de entorno y cae a localhost por defecto
$solrBaseUrl = getenv('SOLR_URL') ?: 'http://localhost:8983/solr/proyecto';
$solrBaseUrl = rtrim($solrBaseUrl, '/');

$queryParams = http_build_query([
    'suggest' => 'true',
    'suggest.q' => $q,
    'suggest.count' => 6,
], '', '&', PHP_QUERY_RFC3986);

$url = $solrBaseUrl . '/suggest?' . $queryParams;

$context = stream_context_create([
    'http' => [
        'method' => 'GET',
        'timeout' => 3.0,
        'ignore_errors' => true,
        'header' => "Accept: application/json\r\n",
    ],
]);

$rawResponse = @file_get_contents($url, false, $context);

if ($rawResponse === false) {
    http_response_code(502);
    echo json_encode([
        'error' => 'No se pudo conectar con Solr',
        'suggestions' => [],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$data = json_decode($rawResponse, true);

if (!is_array($data)) {
    http_response_code(502);
    echo json_encode([
        'error' => 'Respuesta JSON inválida desde Solr',
        'suggestions' => [],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Extrae las cadenas sugeridas desde suggest.<diccionario>.<q>.suggestions
 * Soporta tanto el nombre 'sugerenciaSuggester' como cualquier otro diccionario configurado.
 */
$suggestions = [];
$suggestBlock = $data['suggest'] ?? [];

if (is_array($suggestBlock)) {
    foreach ($suggestBlock as $dictionaryName => $queriesMap) {
        if (!is_array($queriesMap)) {
            continue;
        }
        foreach ($queriesMap as $queryKey => $resultBlock) {
            if (!is_array($resultBlock) || empty($resultBlock['suggestions']) || !is_array($resultBlock['suggestions'])) {
                continue;
            }
            foreach ($resultBlock['suggestions'] as $item) {
                if (isset($item['term']) && is_string($item['term'])) {
                    $term = trim($item['term']);
                    if ($term !== '') {
                        $suggestions[] = $term;
                    }
                }
            }
        }
    }
}

// Eliminar duplicados conservando el orden
$suggestions = array_values(array_unique($suggestions));

echo json_encode($suggestions, JSON_UNESCAPED_UNICODE);