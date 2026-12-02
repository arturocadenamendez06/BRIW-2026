# Plan de trabajo – Proyecto Final: Buscador en español con Solr

**Entrega:** 2 de diciembre · **Equipo:** 4 personas · **Archivo:** `Apellido1Apellido2Apellido3Apellido4.ZIP`
**Versión 2** (rebalanceada: 7 / 8 / 8 / 7 pts base, antes 4 / 8 / 10 / 10).

---

## 0. Resumen del reparto

| Parte | Responsable de… | Rubros (pts) | Base | Extra posible | Carga total |
|---|---|---|---:|---|---:|
| **P1** | Crawling + Corrección ortográfica | R1 (4) + R6 (3) | 7 | +2 Importación PDF/Office | **9** |
| **P2** | Análisis lingüístico + Sinonimia + infraestructura Solr | R2 (4) + R9 (4) | 8 | — | **8 + integración** |
| **P3** | Consulta booleana + Ranking + Snippets + front base | R3 (2) + R4 (4) + R8 (2) | 8 | — | **8 + front** |
| **P4** | Autocompletado + Facetas | R5 (3) + R7 (4) | 7 | +2 Recomendación (MoreLikeThis) | **9** |
| | | | **30** | **+4 máx.** | |

**Por qué está equilibrado**
- P2 y P3 tienen 8 pts, pero P2 arrastra la infraestructura/ZIP final y P3 el front base: por eso no reciben extras.
- P1 y P4 tienen 7 pts y cada uno toma un extra (+2) → quedan en 9 de carga.
- El crawler (P1) tiene mucho tiempo de espera (corrida del crawl), que se aprovecha para construir el spellcheck.
- Se respeta que **R3, R4, R8 son una sola capa (consulta)** y **R5, R7 una sola capa (navegación/UI)**: menos conflictos de código.

---

## 1. Decisiones técnicas base (acordar HOY)

| Decisión | Propuesta | Motivo |
|---|---|---|
| Solr | Docker `solr:10.0.0` (`kit_docente_solr_RI_v2/01_instalacion/docker-compose.yml`) | Es el entorno del kit y los manuales |
| Core | **`proyecto`** (`command: ["solr-precreate","proyecto"]`) | No mezclar con `ri` / `bri` / `bri_php` |
| Front-end | PHP 8.1 sin frameworks, base `php_solr_08` (`Integracion_Solr_PHP.zip`) | Ya trae `SolrClient.php`, edismax, paginación y escape HTML |
| Crawler | Python, base `03_recuperacion_web/crawler/crawler_basico.py` | BFS + extracción de título/texto/enlaces |
| Indexación | Base `03_recuperacion_web/solr/indexar_web.py` + `configurar_campos_web.py` | Ya envía JSON a `/update` |
| Esquema | **Un solo** `managed-schema` versionado | Lo edita solo P2 |
| `solrconfig.xml` | **Un solo** archivo, lo edita solo P2 | Los demás entregan fragmentos en `solr/fragmentos/` |

### Contrato de esquema (todos lo respetan)

| Campo | Tipo | Notas |
|---|---|---|
| `id` | string | = `url` |
| `url` | string | |
| `titulo` | `text_es` | stored + indexed |
| `contenido` | `text_es` | stored + `termVectors`/offsets para highlight |
| `categoria` | string (docValues) | **faceta** |
| `dominio` | string (docValues) | **faceta** |
| `profundidad` | pint | opcional como faceta/boost |
| `pagerank` | pfloat | opcional (boost) |
| `sugerencia` | `text_sugerencia` (edge n-gram) | P4 lo pide a P2 |
| `_texto_` | `text_es` | `copyField` de `titulo`+`contenido` (también para spellcheck) |

`text_es`: StandardTokenizer → LowerCase → ASCIIFolding → StopFilter (español) → stemmer español. Sinónimos **solo en `queryAnalyzer`**.

### Estructura del repositorio

```
proyecto/
├── solr/
│   ├── docker-compose.yml
│   ├── conf/ managed-schema, solrconfig.xml, synonyms_es.txt, stopwords_es.txt   (P2)
│   ├── fragmentos/  spell.xml (P1) · suggest.xml (P4) · highlight.xml (P3)       (se fusionan en solrconfig por P2)
│   └── scripts/ reset_y_cargar.sh, verificar_solr.py
├── crawler/  crawler.py, indexar.py, seeds.txt, extractores/                     (P1)
├── web/
│   ├── index.php, config.php
│   ├── src/ SolrClient.php (P3), Facetas.php (P4), Sugerencias.php (P4), Ortografia.php (P1)
│   ├── api/ suggest.php (P4), spell.php (P1)
│   ├── vistas/ resultados.php (P3), facetas.php (P4), avanzada.php (P3)
│   └── assets/ autocomplete.js (P4), estilos.css
├── docs/  capturas/, README.md, guion_video.md
└── tests/ consultas_por_rubro.md
```

---

## 2. Parte 1 — Adquisición de datos y corrección ortográfica
**Rubros:** R1 Crawling (4) + R6 Sugerencias de corrección (3) · **Extra opcional:** +2 PDF/Office

### R1 · Crawler e indexación
- `crawler.py`: cola BFS, conjunto de visitados, límite de profundidad y de páginas, restricción de dominio, `User-Agent`, retardo, `robots.txt`, normalización de URL (quitar `#`, duplicados), manejo de timeouts/HTTP/encoding.
- Extracción: `titulo`, texto limpio (sin `script/style/nav/footer`), `url`, `dominio`, `profundidad` y **`categoria`** (derivada de la ruta o sección; es la base de la faceta de P4).
- `indexar.py`: envío por lotes a `/update?commit=true`, idempotente (mismo `id` = url actualiza).
- Elegir sitio(s) semilla en español con secciones claras → `seeds.txt` (referencia: `estudiante/03_recuperacion_web/nutch/seeds.txt`).
- Meta: **≥150–300 páginas** HTML, log de ejecución sin errores ni warnings.

### R6 · Corrección ortográfica ("¿Quiso decir…?")
- Fragmento `solr/fragmentos/spell.xml`: `SpellCheckComponent` con `DirectSolrSpellChecker` sobre `_texto_`, handler `/spell`, `spellcheck.collate=true`, `spellcheck.maxCollations`.
- `web/src/Ortografia.php` + `web/api/spell.php`: llama a Solr, devuelve la mejor colación.
- Mensaje "¿Quiso decir: **…**?" con enlace que relanza la búsqueda (P3 lo muestra en `resultados.php` por un `include`).
- ⚠️ El kit **no** trae spellcheck preconfigurado (el manual lo marca como extensión): se arma desde cero.

### Extra (+2)
Importar PDF/Office con Solr Cell (`/update/extract`) o Tika, con al menos 3–5 documentos de prueba indexados y visibles en búsqueda.

**Entregables:** `crawler/`, `seeds.txt`, `documentos_web.json`, `spell.xml`, `Ortografia.php`, `spell.php`, log del crawl, capturas.
**Dependencias:** necesita el esquema de **P2** para indexar (puede iniciar guardando JSON en disco). Alimenta a **P3 y P4** con corpus real. **Ruta crítica ⚠️:** subir 30–50 docs en las primeras 24 h. El spellcheck depende de tener corpus indexado.

---

## 3. Parte 2 — Motor Solr: análisis lingüístico y sinonimia
**Rubros:** R2 Preprocesamiento de texto en español (4) + R9 Expansión semántica / sinonimia (4)
**Rol adicional:** dueño de `managed-schema`, `solrconfig.xml`, Docker y **ZIP final**.

### R2 · Preprocesamiento
- `fieldType text_es`: tokenización, minúsculas, `ASCIIFoldingFilterFactory`, `StopFilterFactory` (`stopwords_es.txt`, base `docente/soluciones/02_recuperacion_informacion/stopwords/stopwords_es.txt`), stemmer (`SpanishLightStemFilterFactory` o `SnowballPorterFilterFactory language="Spanish"`; base `.../stemming/configurar_stemming.py`).
- Validar con **Analysis** de Solr Admin y capturar (antes/después): `BÚSQUEDA de Información` → términos normalizados; `corriendo` ↔ `correr`.
- Tipo `text_sugerencia` (edge n-gram) para P4.

### R9 · Sinonimia
- `SynonymGraphFilterFactory` en `queryAnalyzer` con `synonyms_es.txt` (base `.../sinonimos/sinonimos.txt`: automóvil/coche/vehículo) ampliado a **30–50 grupos** del dominio del corpus.
- ⚠️ Orden del analizador: sinónimos **antes** del stemmer, o escribir los sinónimos ya normalizados. Probar en Analysis.
- Prueba de aceptación: buscar `automóvil` recupera documentos que solo dicen `coche`.

### Infraestructura e integración
- `docker-compose.yml` con core `proyecto`, `verificar_solr.py`, `reset_y_cargar.sh` (down -v + esquema + carga).
- Fusionar `fragmentos/*.xml` de P1, P3, P4 en un único `solrconfig.xml`; handler `/buscar` (edismax) con defaults.
- Congelar esquema el 1 dic PM; armar el **ZIP final** (app + config del motor + capturas + enlace a video).

**Entregables:** `solr/conf/*`, capturas de Analysis, `reset_y_cargar.sh`, ZIP.
**Dependencias:** ninguna al inicio; **bloquea** a P1 (indexar) y a P3/P4 (campos). Publicar esquema v1 en el **día 1**; cualquier cambio posterior obliga a reindexar → avisar al equipo.

---

## 4. Parte 3 — Motor de consulta: booleana, ranking y snippets
**Rubros:** R3 Búsqueda booleana (2) + R4 Relevancia ponderada (4) + R8 Snippets (2)
**Rol adicional:** dueño del front base (`index.php`, `SolrClient.php`) y del **video**.

### R3 · Booleana
- Operadores `AND / OR / NOT`, `+ / -`, frases `"…"`; en edismax `q.op` y `mm`.
- `vistas/avanzada.php`: campos "todas / alguna / ninguna / frase exacta" que construyen la consulta.
- Referencia de consultas: Anexo B del Manual de configuración (`contenido:(energía NOT solar)`, `contenido:"índice invertido"`).

### R4 · Relevancia ponderada
- `qf=titulo^4 contenido`, `pf` (boost de frase), `bf`/`boost` (p. ej. `pagerank`), BM25 por defecto.
- Vista de depuración con `score` y `debugQuery` / `explain`.
- Comparar base vs. ponderada con `02_recuperacion_informacion/evaluacion/evaluar.py` (P@5, Recall@10); opcional `reordenar_bm25_pagerank.py`.

### R8 · Snippets
- Fragmento `highlight.xml`: `hl=true`, `hl.fl=contenido`, `hl.method=unified`, `hl.fragsize`, `hl.tag.pre/post=<mark>`; fallback si no hay fragmento.
- Parseo de `highlighting` en `SolrClient.php`; escape de HTML **sin romper** `<mark>`.

### Front base
- Extender `php_solr_08/src/SolrClient.php`: `search()`, paginación, validación de entrada, aceptar `fq[]` (de P4) y exponer hooks para facetas/spellcheck.
- `index.php` + `resultados.php` (título, URL, snippet, score, categoría).
- **Video corto (YouTube)** y guion de demo.

**Entregables:** `index.php`, `SolrClient.php`, `resultados.php`, `avanzada.php`, `highlight.xml`, 10 consultas de prueba documentadas.
**Dependencias:** corpus (P1) y esquema/analizador (P2). P4 y P1 se acoplan a su front mediante `include` y archivos separados (evitar conflictos de merge).

---

## 5. Parte 4 — Asistencia y navegación
**Rubros:** R5 Sugerencias en el llenado (3) + R7 Búsqueda facetada (4) · **Extra opcional:** +2 Recomendación

### R5 · Autocompletado
- Opción A: `SuggestComponent` (`/suggest`, `AnalyzingInfixSuggester` o `FuzzyLookupFactory`) sobre `titulo`. Opción B: edge n-grams en el campo `sugerencia`. Elegir una (B es más simple de depurar).
- `api/suggest.php` + `assets/autocomplete.js` con `fetch` y *debounce* 250 ms; navegación con teclado; escape de HTML.
- Fragmento `suggest.xml` para que P2 lo fusione.

### R7 · Facetas
- `facet=true&facet.field=categoria&facet.field=dominio` (+ rango `profundidad`/`fecha` si aplica), `facet.mincount=1`.
- `fq` por selección (múltiple), contadores, quitar filtro, **conservar filtros al paginar y al cambiar de consulta**.
- `vistas/facetas.php` como panel lateral; `Facetas.php` arma los `fq` y se lo entrega a `SolrClient::search()` de P3.

### Extra (+2)
"Documentos similares" con `MoreLikeThis` (`mlt=true&mlt.fl=contenido&mlt.count=5`, material `3 Recomendación.pdf`), enlace "Similares" en cada resultado.

**Entregables:** `suggest.php`, `autocomplete.js`, `Facetas.php`, `facetas.php`, `suggest.xml`, capturas.
**Dependencias:** esquema (P2: `categoria`, `dominio`, `sugerencia` como docValues/n-gram) y datos (P1). Puede avanzar desde ya con `corpus_didactico.json` (30 docs) mientras llega el corpus real. Se integra con el front de P3.

---

## 6. Mapa de dependencias

```
P2 (esquema v1) ─► P1 (crawl + indexa) ─► corpus real ─► P3 ◄─► P4
     │                    │ spell.xml                       ▲       ▲
     └── solrconfig.xml ◄─┴── highlight.xml (P3) ── suggest.xml (P4)
```
Fusión de `solrconfig.xml`: solo **P2**. Fusión de `SolrClient.php`/`index.php`: solo **P3**.


## 7. Notas sobre los materiales nuevos (verificadas)

- **`kit_docente_solr_RI_v2.zip`**: aprovechable directo → `estudiante/03_recuperacion_web/crawler/crawler_basico.py`, `solr/indexar_web.py`, `solr/configurar_campos_web.py`, `pagerank/calcular_pagerank.py`, `nutch/seeds.txt`; para P2 → `docente/soluciones/02_recuperacion_informacion/{stopwords,stemming,sinonimos}`; para P3 → `evaluacion/evaluar.py` y `docente/soluciones/03_recuperacion_web/ranking/reordenar_bm25_pagerank.py`. **No** incluye suggest, spellcheck, facetas ni snippets ni `StopFilter`/stemmer/sinónimos activos por defecto (el tipo `text_es_ri` del v1 solo tiene lowercase + folding).
- **`Integracion_Solr_PHP.zip`** (`php_solr_08/`): `config.php`, `src/SolrClient.php`, `index.php`, `tests/test.php`. Mejor base de front que la Práctica 08.
- **`Practica_08_Integracion_Solr_Java_PHP.zip`**: usa colección `bri` y `text_general`; solo referencia (`solucion/php/index.php`). Apuntar siempre a `proyecto` y `text_es`.
- **Manual de instalación / configuración**: Anexo B (consultas de referencia) para R3/R4/R7/R8; §15.4 confirma que suggest y spellcheck son extensiones a construir.