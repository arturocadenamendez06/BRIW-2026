# Pendientes y avisos de la Parte 2 para P1 / P3 / P4

## Para P1 (crawling, indexador, corrección ortográfica)

- El core `proyecto` está listo y vacío por defecto. Para cargar el corpus real:
  `solr/scripts/reset_y_cargar.sh --cargar <ruta_a_tu_json>` (o `.ps1` en Windows). El
  JSON debe traer los documentos ya con los nombres de campo del contrato: `id` (=url),
  `url`, `titulo`, `contenido`, `categoria`, `dominio`, `profundidad` (y opcionalmente
  `pagerank`, `fecha`).
- Tu `searchComponent` de spellcheck debe apuntar a `field="texto_spell"` (ver
  `solr/fragmentos/README.md`). Ese campo NO tiene stopwords/stemmer/sinónimos a propósito.
- Cuando definan los sitios semilla reales, avísennos: ampliaremos
  `solr/conf/synonyms_es.txt` con el vocabulario real del corpus (por ahora tiene 36
  grupos basados en el corpus didáctico del kit + términos generales de RI/web).
- Pega tu fragmento de spellcheck en `solr/fragmentos/spell.xml` (ver procedimiento en
  `solr/fragmentos/README.md`).

## Para P3 (booleana, ranking edismax, snippets)

- El handler `/buscar` ya existe en `solrconfig.xml` con `defType=edismax`,
  `qf=titulo^4 contenido`, `df=_texto_`, `rows=10`, `wt=json`. Afinen `mm`, `bf`/`boost`
  (p. ej. con `pagerank`) y demás parámetros de ranking vía parámetros de request o
  ampliando los defaults de ese handler — avísennos si necesitan que cambiemos el handler
  base en vez de pasar parámetros en cada consulta.
- `titulo` y `contenido` ya tienen `termVectors="true" termPositions="true"
  termOffsets="true"` en el esquema, pensado para `hl.method=unified`. Pega tu
  `searchComponent`/defaults de highlight en `solr/fragmentos/highlight.xml`.
- Si necesitas un campo adicional para snippets o boosting que no esté en el contrato,
  dínoslo antes de agregarlo tú mismo al esquema (lo agregamos nosotros y lo registramos
  en `docs/CAMBIOS_ESQUEMA.md`).

## Para P4 (sugerencias, facetas)

- `categoria` y `dominio` son `string` con `docValues="true"`, listos para `facet.field`.
- El campo `sugerencia` (tipo `text_sugerencia`, edge n-gram 2–20) ya recibe `copyField`
  desde `titulo`. Pega tu `searchComponent`/`requestHandler` de `SuggestComponent` en
  `solr/fragmentos/suggest.xml`.
- Si prefieres sugerencias también desde `contenido` (no solo `titulo`), avísanos para
  agregar ese `copyField`.

## Pendiente nuestro (Parte 2)

- Las capturas de `docs/capturas/P2_analysis_README.md` están especificadas pero no
  tomadas (requieren un navegador manual sobre Solr Admin); falta que alguien del equipo
  las capture siguiendo esa guía antes de empaquetar el ZIP final.
- `docs/VIDEO.txt` con el enlace de YouTube queda como placeholder hasta que el video
  exista (ver `docs/README.md`).
- Ampliar `synonyms_es.txt` en cuanto P1 confirme los sitios semilla reales.
