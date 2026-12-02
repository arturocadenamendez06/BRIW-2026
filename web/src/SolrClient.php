<?php
declare(strict_types=1);

final class SolrClient
{
    private string $baseUrl;
    private string $handler;
    private array $rankingConfig;

    public function __construct(array $config = [])
    {
        $this->baseUrl = rtrim($config['solr_url'] ?? 'http://localhost:8983/solr/proyecto', '/');
        $this->handler = '/' . ltrim($config['search_handler'] ?? '/buscar', '/');
        $this->rankingConfig = $config['ranking'] ?? [
            'qf'            => 'titulo^4 contenido',
            'pf'            => 'titulo^8 contenido^2',
            'ps'            => 2,
            'tie'           => '0.1',
            'pagerank_mult' => 10.0,
        ];
    }

    /**
     * Construye una consulta booleana a partir de los campos de búsqueda avanzada (R3).
     */
    public static function construirConsultaAvanzada(
        string $todas = '',
        string $alguna = '',
        string $ninguna = '',
        string $frase = '',
        string $campo = '_texto_'
    ): string {
        $partes = [];
        $prefijo = ($campo !== '' && $campo !== '_texto_') ? $campo . ':' : '';

        // 1. Frase exacta: "..."
        $frase = trim(str_replace('"', '', $frase));
        if ($frase !== '') {
            $partes[] = $prefijo . '"' . $frase . '"';
        }

        // 2. Todas estas palabras: AND
        $tokensTodas = self::tokenizar($todas);
        if (!empty($tokensTodas)) {
            $grupo = implode(' AND ', array_map(fn($t) => $prefijo . $t, $tokensTodas));
            $partes[] = count($tokensTodas) > 1 ? "($grupo)" : $grupo;
        }

        // 3. Cualquiera de estas palabras: OR
        $tokensAlguna = self::tokenizar($alguna);
        if (!empty($tokensAlguna)) {
            $grupo = implode(' OR ', array_map(fn($t) => $prefijo . $t, $tokensAlguna));
            $partes[] = count($tokensAlguna) > 1 ? "($grupo)" : $grupo;
        }

        // 4. Ninguna de estas palabras: NOT
        $tokensNinguna = self::tokenizar($ninguna);
        foreach ($tokensNinguna as $t) {
            $partes[] = 'NOT ' . $prefijo . $t;
        }

        return trim(implode(' ', $partes));
    }

    private static function tokenizar(string $texto): array
    {
        $limpio = preg_replace('/[^\p{L}\p{N}_-]+/u', ' ', trim($texto)) ?? '';
        $partes = preg_split('/\s+/', trim($limpio), -1, PREG_SPLIT_NO_EMPTY);
        return $partes ?: [];
    }

    /**
     * Detecta si la consulta usa operadores booleanos explícitos (AND, OR, NOT, +, -, comillas).
     */
    public static function tieneOperadoresBooleanos(string $q): bool
    {
        return (bool) preg_match('/(\bAND\b|\bOR\b|\bNOT\b|["\(\)]|(?<=^|\s)[+-]\S)/u', $q);
    }

    /**
     * Ejecuta búsqueda en Solr con soporte para R3 (booleana), R4 (ranking), R8 (snippets) y P4 (fq/facetas).
     *
     * @param string $q Consulta del usuario
     * @param array $options [
     *   'page'       => int (1-based),
     *   'rows'       => int,
     *   'fq'         => string[],        // Filtros de facetas (P4)
     *   'facet'      => bool,            // Activar facetas en la misma petición (P4)
     *   'facet_fields'=> string[],       // ej. ['categoria', 'dominio']
     *   'modo_rank'  => 'ponderado'|'base',
     *   'q_op'       => 'OR'|'AND',
     *   'debug'      => bool,
     *   'sort'       => string,
     * ]
     */
    public function search(string $q, array $options = []): array
    {
        $q = trim($q);
        if ($q === '') {
            return $this->emptyResult('', 1, 10);
        }

        $page      = max(1, (int)($options['page'] ?? 1));
        $rows      = max(1, min(50, (int)($options['rows'] ?? 10)));
        $start     = ($page - 1) * $rows;
        $modoRank  = ($options['modo_rank'] ?? 'ponderado') === 'base' ? 'base' : 'ponderado';
        $debug     = !empty($options['debug']);
        $fqList    = array_values(array_filter((array)($options['fq'] ?? []), fn($v) => is_string($v) && trim($v) !== ''));

        // Si el usuario escribió operadores booleanos explícitos, respetamos q.op=AND y mm=100%
        $esBooleana = self::tieneOperadoresBooleanos($q);
        $qOp = $options['q_op'] ?? ($esBooleana ? 'AND' : 'OR');

        $params = [
            'q'       => $q,
            'defType' => 'edismax',
            'df'      => '_texto_',
            'q.op'    => $qOp,
            'start'   => $start,
            'rows'    => $rows,
            'fl'      => 'id,url,titulo,contenido,categoria,dominio,profundidad,pagerank,fecha,score',
            'wt'      => 'json',

            // R8: Snippets con Unified Highlighter
            'hl'                  => 'true',
            'hl.method'           => 'unified',
            'hl.fl'               => 'titulo,contenido',
            'hl.snippets'         => 2,
            'hl.fragsize'         => 180,
            'hl.tag.pre'          => '<mark>',
            'hl.tag.post'         => '</mark>',
            'hl.requireFieldMatch'=> 'false',
        ];

        // R4: Relevancia ponderada vs base
        if ($modoRank === 'ponderado') {
            $params['qf']  = $this->rankingConfig['qf'];
            $params['pf']  = $this->rankingConfig['pf'];
            $params['ps']  = $this->rankingConfig['ps'];
            $params['tie'] = $this->rankingConfig['tie'];
            $mult = (float)$this->rankingConfig['pagerank_mult'];
            if ($mult > 0) {
                $params['bf'] = "if(exists(pagerank),mul(pagerank,{$mult}),0)";
            }
            if (!$esBooleana) {
                $params['mm'] = '2<-1 5<80%';
            }
        } else {
            // Modo base (sin boosts de campo, frase ni pagerank) para comparativa R4
            $params['qf'] = 'titulo contenido';
        }

        if (!empty($options['sort'])) {
            $params['sort'] = (string)$options['sort'];
        }

        if ($debug) {
            $params['debugQuery'] = 'true';
        }

        // Hook para facetas (P4)
        if (!empty($options['facet'])) {
            $params['facet'] = 'true';
            $params['facet.mincount'] = 1;
            $params['facet.field'] = $options['facet_fields'] ?? ['categoria', 'dominio'];
        }

        $queryString = $this->buildQueryString($params, $fqList);
        $url = $this->baseUrl . $this->handler . '?' . $queryString;

        $raw = $this->httpGet($url);
        if ($raw === null) {
            return $this->emptyResult($q, $page, $rows, 'No se pudo conectar con Apache Solr.');
        }

        $json = json_decode($raw, true);
        if (!is_array($json)) {
            return $this->emptyResult($q, $page, $rows, 'Respuesta inválida de Solr.');
        }

        if (isset($json['error'])) {
            $msg = $json['error']['msg'] ?? 'Error de sintaxis en la consulta.';
            return $this->emptyResult($q, $page, $rows, (string)$msg);
        }

        $response     = $json['response'] ?? [];
        $numFound     = (int)($response['numFound'] ?? 0);
        $docs         = $response['docs'] ?? [];
        $highlighting = $json['highlighting'] ?? [];
        $explainMap   = $json['debug']['explain'] ?? [];

        $resultados = [];
        foreach ($docs as $doc) {
            $id        = (string)($doc['id'] ?? '');
            $tituloRaw = (string)($doc['titulo'] ?? 'Sin título');
            $contRaw   = (string)($doc['contenido'] ?? '');
            $hlDoc     = $highlighting[$id] ?? [];

            // Título resaltado o escapado
            if (!empty($hlDoc['titulo'][0])) {
                $tituloHtml = self::sanitizarHighlight((string)$hlDoc['titulo'][0]);
            } else {
                $tituloHtml = htmlspecialchars($tituloRaw, ENT_QUOTES, 'UTF-8');
            }

            // Snippet resaltado o fallback (R8)
            $tieneSnippet = false;
            if (!empty($hlDoc['contenido'])) {
                $fragmentos = array_map(
                    fn($f) => self::sanitizarHighlight((string)$f),
                    $hlDoc['contenido']
                );
                $snippetHtml = implode(' … ', $fragmentos);
                $tieneSnippet = true;
            } else {
                $snippetHtml = self::generarFallback($contRaw, 220);
            }

            $resultados[] = [
                'id'           => $id,
                'url'          => (string)($doc['url'] ?? $id),
                'titulo'       => $tituloRaw,
                'titulo_html'  => $tituloHtml,
                'snippet_html' => $snippetHtml,
                'tiene_hl'     => $tieneSnippet,
                'categoria'    => (string)($doc['categoria'] ?? 'general'),
                'dominio'      => (string)($doc['dominio'] ?? ''),
                'profundidad'  => $doc['profundidad'] ?? null,
                'pagerank'     => $doc['pagerank'] ?? null,
                'score'        => isset($doc['score']) ? (float)$doc['score'] : 0.0,
                'explain'      => isset($explainMap[$id]) ? (is_string($explainMap[$id]) ? $explainMap[$id] : json_encode($explainMap[$id], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) : null,
            ];
        }

        return [
            'ok'          => true,
            'error'       => null,
            'query'       => $q,
            'numFound'    => $numFound,
            'page'        => $page,
            'rows'        => $rows,
            'totalPages'  => (int)ceil($numFound / $rows),
            'qTime'       => (int)($json['responseHeader']['QTime'] ?? 0),
            'modo_rank'   => $modoRank,
            'docs'        => $resultados,
            'facet_counts'=> $json['facet_counts'] ?? null,
            'debug_info'  => $json['debug'] ?? null,
            'solr_url'    => $url,
        ];
    }

    /**
     * Escapa todo el HTML excepto las etiquetas <mark> y </mark> generadas por Solr (R8).
     */
    public static function sanitizarHighlight(string $html): string
    {
        $tokenOpen  = '___MARK_OPEN___';
        $tokenClose = '___MARK_CLOSE___';
        $temp = str_replace(['<mark>', '</mark>'], [$tokenOpen, $tokenClose], $html);
        $escaped = htmlspecialchars($temp, ENT_QUOTES, 'UTF-8');
        return str_replace([$tokenOpen, $tokenClose], ['<mark>', '</mark>'], $escaped);
    }

    /**
     * Fallback limpio si Unified Highlighter no produjo fragmentos.
     */
    public static function generarFallback(string $contenido, int $maxLen = 220): string
    {
        $limpio = trim(preg_replace('/\s+/u', ' ', $contenido) ?? '');
        if ($limpio === '') {
            return '<em>Sin vista previa disponible para este documento.</em>';
        }
        if (mb_strlen($limpio, 'UTF-8') > $maxLen) {
            $limpio = mb_substr($limpio, 0, $maxLen, 'UTF-8') . '…';
        }
        return htmlspecialchars($limpio, ENT_QUOTES, 'UTF-8');
    }

    private function buildQueryString(array $params, array $fqList): string
    {
        $parts = [];
        foreach ($params as $key => $val) {
            if (is_array($val)) {
                foreach ($val as $item) {
                    $parts[] = rawurlencode((string)$key) . '=' . rawurlencode((string)$item);
                }
            } else {
                $parts[] = rawurlencode((string)$key) . '=' . rawurlencode((string)$val);
            }
        }
        foreach ($fqList as $fq) {
            $parts[] = 'fq=' . rawurlencode($fq);
        }
        return implode('&', $parts);
    }

    private function httpGet(string $url): ?string
    {
        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_CONNECTTIMEOUT => 3,
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($body) || ($code !== 200 && $code !== 400)) {
            return null;
        }
        return $body;
    }

    private function emptyResult(string $q, int $page, int $rows, ?string $error = null): array
    {
        return [
            'ok'           => $error === null,
            'error'        => $error,
            'query'        => $q,
            'numFound'     => 0,
            'page'         => $page,
            'rows'         => $rows,
            'totalPages'   => 0,
            'qTime'        => 0,
            'modo_rank'    => 'ponderado',
            'docs'         => [],
            'facet_counts' => null,
            'debug_info'   => null,
            'solr_url'     => '',
        ];
    }
}