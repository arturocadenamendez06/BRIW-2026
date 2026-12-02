<?php
declare(strict_types=1);

class Facetas
{
    /** @var array<string, string> campo Solr => etiqueta visible */
    private array $camposFacetas;

    /** @var array<string, list<string>> campo Solr => valores seleccionados */
    private array $seleccionados = [];

    private string $consultaActual;
    private int $paginaActual;
    private string $basePath;

    /**
     * @param array<string, mixed> $params Parámetros de entrada (típicamente $_GET)
     * @param array<string, string> $camposFacetas Mapa de campo Solr a etiqueta legible
     * @param string $basePath Ruta base para construir enlaces (ej. 'resultados.php' o '')
     */
    public function __construct(
        array $params = [],
        array $camposFacetas = [
            'categoria' => 'Categoría',
            'dominio'   => 'Dominio',
        ],
        string $basePath = ''
    ) {
        $this->camposFacetas = $camposFacetas;
        $this->basePath = $basePath;
        $this->consultaActual = isset($params['q']) ? trim((string) $params['q']) : '';
        $this->paginaActual = isset($params['page']) ? max(1, (int) $params['page']) : 1;

        foreach (array_keys($this->camposFacetas) as $campo) {
            $this->seleccionados[$campo] = $this->normalizarValores($params[$campo] ?? []);
        }
    }

    /**
     * Normaliza un parámetro GET (string o array) a una lista limpia de valores únicos.
     *
     * @param mixed $raw
     * @return list<string>
     */
    private function normalizarValores(mixed $raw): array
    {
        $valores = is_array($raw) ? $raw : [$raw];
        $limpios = [];

        foreach ($valores as $valor) {
            if (!is_scalar($valor)) {
                continue;
            }
            $texto = trim((string) $valor);
            if ($texto !== '' && !in_array($texto, $limpios, true)) {
                $limpios[] = $texto;
            }
        }

        return $limpios;
    }

    /**
     * Escapa un valor para usarlo dentro de comillas dobles en un Filter Query (fq) de Solr.
     */
    private function escaparValorFq(string $valor): string
    {
        return str_replace(['\\', '"'], ['\\\\', '\\"'], $valor);
    }

    /**
     * Construye el arreglo de Filter Queries (fq) listo para pasar a SolrClient::search().
     * Múltiples valores en el mismo campo usan OR entre paréntesis; distintos campos se combinan como AND.
     *
     * @return list<string>
     */
    public function construirFq(): array
    {
        $fqs = [];

        foreach ($this->seleccionados as $campo => $valores) {
            if (empty($valores)) {
                continue;
            }

            $expresiones = array_map(
                fn(string $v): string => $campo . ':"' . $this->escaparValorFq($v) . '"',
                $valores
            );

            $fqs[] = count($expresiones) > 1
                ? '(' . implode(' OR ', $expresiones) . ')'
                : $expresiones[0];
        }

        return $fqs;
    }

    /**
     * Parsea facet_counts.facet_fields de la respuesta JSON de Solr.
     * Solr devuelve arreglos planos alternados: ["valor1", 12, "valor2", 5].
     *
     * @param array<string, mixed> $solrResponse Respuesta decodificada de Solr
     * @return array<string, array<int, array{valor: string, conteo: int, activa: bool}>>
     */
    public function parsearContadores(array $solrResponse): array
    {
        $facetFields = $solrResponse['facet_counts']['facet_fields'] ?? [];
        $resultado = [];

        foreach ($this->camposFacetas as $campo => $etiqueta) {
            $rawList = is_array($facetFields[$campo] ?? null) ? $facetFields[$campo] : [];
            $items = [];

            for ($i = 0, $total = count($rawList); $i + 1 < $total; $i += 2) {
                $valor = (string) $rawList[$i];
                $conteo = (int) $rawList[$i + 1];

                if ($valor === '' || $conteo <= 0) {
                    continue;
                }

                $items[] = [
                    'valor'  => $valor,
                    'conteo' => $conteo,
                    'activa' => in_array($valor, $this->seleccionados[$campo] ?? [], true),
                ];
            }

            $resultado[$campo] = $items;
        }

        return $resultado;
    }

    /**
     * Devuelve los filtros activos en formato plano para mostrar chips/etiquetas y quitarlos.
     *
     * @return list<array{campo: string, etiqueta_campo: string, valor: string, quitar_url: string}>
     */
    public function obtenerFiltrosActivos(): array
    {
        $activos = [];

        foreach ($this->seleccionados as $campo => $valores) {
            foreach ($valores as $valor) {
                $activos[] = [
                    'campo'          => $campo,
                    'etiqueta_campo' => $this->camposFacetas[$campo] ?? $campo,
                    'valor'          => $valor,
                    'quitar_url'     => $this->urlAlternarFiltro($campo, $valor),
                ];
            }
        }

        return $activos;
    }

    /**
     * Genera una URL alternando (agregando o quitando) un valor de faceta,
     * conservando 'q' y los demás filtros, y reiniciando 'page' a 1.
     */
    public function urlAlternarFiltro(string $campo, string $valor): string
    {
        $copia = $this->seleccionados;
        $actuales = $copia[$campo] ?? [];

        if (in_array($valor, $actuales, true)) {
            $copia[$campo] = array_values(array_filter(
                $actuales,
                static fn(string $v): bool => $v !== $valor
            ));
        } else {
            $copia[$campo][] = $valor;
        }

        return $this->construirUrl($this->consultaActual, $copia, 1);
    }

    /**
     * Genera una URL limpiando todos los filtros activos, pero conservando la consulta 'q'.
     */
    public function urlLimpiarFiltros(): string
    {
        $vacios = array_fill_keys(array_keys($this->camposFacetas), []);
        return $this->construirUrl($this->consultaActual, $vacios, 1);
    }

    /**
     * Genera una URL para cambiar de página conservando 'q' y todos los filtros activos.
     */
    public function urlPagina(int $pagina): string
    {
        return $this->construirUrl($this->consultaActual, $this->seleccionados, max(1, $pagina));
    }

    /**
     * Genera campos <input type="hidden"> para que un formulario de búsqueda (al cambiar 'q')
     * conserve automáticamente los filtros activos y reinicie la paginación.
     *
     * @return list<array{name: string, value: string}>
     */
    public function camposOcultosParaFormulario(): array
    {
        $inputs = [
            ['name' => 'page', 'value' => '1'],
        ];

        foreach ($this->seleccionados as $campo => $valores) {
            foreach ($valores as $valor) {
                $inputs[] = [
                    'name'  => $campo . '[]',
                    'value' => $valor,
                ];
            }
        }

        return $inputs;
    }

    /**
     * @param array<string, list<string>> $seleccion
     */
    private function construirUrl(string $q, array $seleccion, int $pagina): string
    {
        $query = [];

        if ($q !== '') {
            $query['q'] = $q;
        }

        foreach ($seleccion as $campo => $valores) {
            if (!empty($valores)) {
                $query[$campo] = array_values($valores);
            }
        }

        if ($pagina > 1) {
            $query['page'] = $pagina;
        }

        $qs = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        return $qs !== '' ? ($this->basePath . '?' . $qs) : ($this->basePath !== '' ? $this->basePath : '?');
    }

    /**
     * @return array<string, string>
     */
    public function getCamposFacetas(): array
    {
        return $this->camposFacetas;
    }

    /**
     * @return array<string, list<string>>
     */
    public function getSeleccionados(): array
    {
        return $this->seleccionados;
    }

    public function getConsultaActual(): string
    {
        return $this->consultaActual;
    }

    public function getPaginaActual(): int
    {
        return $this->paginaActual;
    }
}