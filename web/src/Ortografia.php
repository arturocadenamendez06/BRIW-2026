<?php
declare(strict_types=1);

/** Integración sencilla con el handler /spell del core proyecto. */
final class Ortografia
{
    public function __construct(private string $solrUrl = 'http://localhost:8983/solr/proyecto') {}

    public function sugerir(string $consulta): ?string
    {
        $consulta = trim($consulta);
        if ($consulta === '' || strlen($consulta) > 400) return null;
        $params = http_build_query([
            'q' => $consulta,
            'spellcheck.q' => $consulta,
            'spellcheck' => 'true',
            'spellcheck.collate' => 'true',
            'wt' => 'json',
            'rows' => 0,
        ], '', '&', PHP_QUERY_RFC3986);
        $url = rtrim($this->solrUrl, '/') . '/spell?' . $params;
        $ch = curl_init($url);
        if ($ch === false) return null;
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6,
            CURLOPT_CONNECTTIMEOUT => 3]);
        $body = curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($body) || $http !== 200) return null;
        $json = json_decode($body, true);
        if (!is_array($json)) return null;
        $spell = $json['spellcheck'] ?? [];
        foreach (($spell['collations'] ?? []) as $item) {
            if (is_string($item)) continue;
            if (is_array($item) && isset($item['collationQuery'])) {
                $suggestion = trim((string)$item['collationQuery']);
                return strcasecmp($suggestion, $consulta) === 0 ? null : $suggestion;
            }
        }
        // Solr suele devolver collations: ["collation", "corrección", ...]
        $values = $spell['collations'] ?? [];
        for ($i = 0; $i < count($values) - 1; $i++) {
            if ($values[$i] === 'collation' && is_string($values[$i+1])) {
                $s = trim($values[$i+1]);
                return strcasecmp($s, $consulta) === 0 ? null : $s;
            }
        }
        return null;
    }
}
