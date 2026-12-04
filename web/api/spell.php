<?php
declare(strict_types=1);

// Evita que warnings/deprecaciones de PHP rompan la salida JSON
ini_set('display_errors', '0');
ini_set('log_errors', '1');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../src/Ortografia.php';
$query = trim((string)($_GET['q'] ?? ''));
if ($query === '' || strlen($query) > 400) {
    http_response_code(400);
    echo json_encode(['error' => 'Consulta inválida'], JSON_UNESCAPED_UNICODE);
    exit;
}
$solr = getenv('SOLR_URL') ?: 'http://localhost:8983/solr/proyecto';
$sugerencia = (new Ortografia($solr))->sugerir($query);
echo json_encode(['consulta' => $query, 'sugerencia' => $sugerencia], JSON_UNESCAPED_UNICODE);
