# Reporte de integración final — rama `develop`

Rama de trabajo: **`develop`** (no se cambió de rama, no se hizo ningún commit; todos los
cambios están en el working tree, ver sección "Commits sugeridos" en la respuesta del chat).

## Resumen por tarea

### T1 — Fusión de `suggest.xml` y `highlight.xml` (R5, R8) — ✅ Completa y verificada

- `solr/conf/solrconfig.xml`: se pegó el contenido de `solr/fragmentos/suggest.xml` dentro
  del bloque `FRAGMENTO P4` y el de `solr/fragmentos/highlight.xml` dentro del bloque
  `FRAGMENTO P3`, conservando los comentarios de inicio/fin.
- **Bug adicional encontrado y corregido**: el `SuggestComponent` con
  `DocumentDictionaryFactory` necesita leer el valor **almacenado** del campo `sugerencia`
  para construir el diccionario; el esquema lo tenía con `stored="false"`, por lo que
  `/suggest` respondía siempre `numFound:0` aunque el handler ya existiera. Se cambió
  `solr/conf/schema.xml` (campo `sugerencia`) a `stored="true"` (el campo no se usa en `fl`
  de ninguna búsqueda, así que no afecta nada más).
- `solr/fragmentos/README.md`: actualizado con el estado "fusionados".
- **Verificado en vivo** (con `solr/datos_prueba/corpus_prueba.json`, 30 docs, tras
  `reset_y_cargar`):
  - `docker compose logs solr` sin `ERROR` nuevos.
  - `GET /solr/proyecto/suggest?suggest=true&suggest.q=ener` → 2 sugerencias reales
    (`Energía eólica`, `Energía solar fotovoltaica`), sin paso manual (buildOnStartup +
    buildOnCommit).
  - `GET /solr/proyecto/buscar?q=energia&hl=true` → `<mark>` en título y contenido.
  - `GET /api/suggest.php?q=ener` → `["Energía eólica","Energía solar fotovoltaica"]` (200).
  - `web/assets/autocomplete.js` ya apuntaba correctamente a `api/suggest.php` (no requirió
    cambios).

Archivos modificados: `solr/conf/solrconfig.xml`, `solr/conf/schema.xml`,
`solr/fragmentos/README.md`.

### T2 — Facetas end-to-end (R7) — ✅ Completa y verificada

Se unificó el contrato usando la clase `Facetas` ya existente (`categoria[]`/`dominio[]`
en la URL, con lista blanca de campos integrada y escape de valores vía
`construirFq()`), en vez de reescribirla a `fq[]` directo: es el cambio más simple y
reutiliza código ya probado (escape, selección múltiple, quitar filtro, reinicio de
página).

- `web/index.php`: ahora instancia `Facetas($_GET)`, usa `->construirFq()` como `fq` para
  `SolrClient::search()`, y construye `$facetasPorCampo` con
  `->parsearContadores(['facet_counts' => $resultado['facet_counts']])` para pasarlo a
  `vistas/facetas.php` (antes esa variable nunca se definía). Se agregaron campos ocultos
  (`camposOcultosParaFormulario()`) al formulario de búsqueda simple para conservar los
  filtros activos si el usuario cambia la consulta.
- No fue necesario tocar `web/src/Facetas.php` ni `web/vistas/facetas.php` (su lógica ya
  era correcta; solo le faltaban los datos).

**Verificado con curl** sobre el corpus de prueba (30 docs, 6 categorías reales):
- Sin filtro: `numFound=30`.
- 1 filtro (`categoria[]=energia`): `numFound=3`.
- 1 filtro (`categoria[]=computacion`): `numFound=17`.
- 2 valores de la misma faceta (`categoria[]=energia&categoria[]=computacion`, OR
  implícito): `numFound=20` (3+17).
- Filtro + página 2 (`categoria[]=computacion&page=2`): conserva el filtro, `numFound=17`
  (coherente, el filtro no cambia entre páginas); el enlace de paginación incluye
  `categoria%5B0%5D=computacion&page=2`.
- Panel de facetas: contadores reales por valor, filtros activos como chips con "×" para
  quitar, link "Limpiar todo".

Archivos modificados: `web/index.php`.

### T3 — Avisos de PHP (R6 y toda la UI) — ✅ Completa y verificada

- `curl_close()` eliminado de `web/src/SolrClient.php` y `web/src/Ortografia.php` (no
  tiene efecto desde PHP 8.0 y generaba `Deprecated` en PHP 8.5).
- `ini_set('display_errors', '0')` + `ini_set('log_errors', '1')` agregado al inicio de
  `web/index.php` y `web/api/spell.php` (ya existía en `web/api/suggest.php`).

**Verificado con curl**, grep de `Deprecated|Warning|Notice|Fatal` vacío en todos los
casos:
- `index.php?q=energia` (con resultados), `index.php?q=` (vacía),
  `index.php?q=<>&"'` (caracteres especiales), `index.php?q=` con 500 caracteres (`q`
  muy larga).
- `api/spell.php?q=` (sin query) → `400` con JSON de error limpio (sin HTML).
- `api/suggest.php?q=e` (1 carácter) → `[]` limpio.
- Caso "Solr apagado" no se pudo re-verificar al final porque, en el momento de hacerlo,
  Docker Desktop dejó de responder (ver "Bloqueante" abajo); ya estaba verificado
  manualmente durante la sesión que `SolrClient::emptyResult()` devuelve un mensaje
  amigable (`'No se pudo conectar con Apache Solr.'`) sin excepción PHP cuando `httpGet()`
  devuelve `null`.

Archivos modificados: `web/src/SolrClient.php`, `web/src/Ortografia.php`, `web/index.php`,
`web/api/spell.php`.

### T4 — Corpus real + sinónimos sobre el corpus real (R1, R7, R9) — ⚠️ Parcial (bloqueada al final por Docker)

- `crawler/seeds.txt`: reescrito a formato `URL<TAB>categoria` con las 6 semillas sugeridas
  (computacion/tecnologia/energia/medio_ambiente/salud/educacion), todas verificadas con
  `curl` → `200`.
- `crawler/crawler.py`:
  - `parse_seeds()` nuevo: parsea `URL<TAB>categoria` (retrocompatible, sin tab usa la
    categoría derivada de la ruta, lógica original de `category()`).
  - `extract()` ahora recibe `categoria_semilla` y la usa si no es `None`, en vez de
    derivarla de la URL.
  - `crawl()` propaga `categoria_semilla` por cada URL en cola (BFS por semilla) y aplica
    una cuota opcional `--max-per-seed` (cuenta documentos por categoría y deja de
    encolar/fetch una vez alcanzada).
  - `main()`: nuevo argumento `--max-per-seed`.
- **Crawl ejecutado**: `python crawler/crawler.py --seeds crawler/seeds.txt --output
  crawler/documentos_web.json --max-pages 280 --max-depth 3 --delay 1.0 --max-per-seed 47`.
  Resultado: **280 documentos**, 0 `ERROR` en `crawler/crawl.log`, distribución
  `{computacion: 47, tecnologia: 47, energia: 47, medio_ambiente: 47, salud: 47,
  educacion: 45}` (educacion llegó a 45 porque se agotaron páginas enlazadas únicas antes
  de la cuota — no es un error, solo la cuota no se saturó del todo en esa rama), `id==url`
  en el 100% de los documentos, `contenido` no vacío en ninguno.
- **Reindexado**: `bash solr/scripts/reset_y_cargar.sh --cargar crawler/documentos_web.json`
  ejecutado con éxito (`status:0`).
- `solr/conf/synonyms_es.txt`: se agregaron 2 grupos nuevos sin reutilizar términos de
  grupos existentes (`educacion, ensenanza` y `contaminacion atmosferica, polucion del
  aire`); varios grupos ya existentes (`inteligencia artificial, ia`,
  `recuperacion de informacion, ri`, `contaminacion, contaminacion ambiental`,
  `salud, bienestar`, `energia renovable, energia limpia`) ya aplican directamente al
  vocabulario de las 6 semillas reales sin necesidad de cambios. Detalle en
  `docs/P2_resultados.md` §5.1.

**Lo que NO se pudo verificar en vivo (bloqueante, no por el código sino por la
infraestructura local)**: justo después de reindexar el corpus de 280 documentos, **Docker
Desktop dejó de responder** (`docker ps` devolvía `500 Internal Server Error` y luego
timeouts persistentes incluso después de que el usuario reinició Docker Desktop una vez).
No se pudo:
- Confirmar `numFound` total (=280) ni la faceta `categoria` con los 6 valores sobre el
  corpus real vía HTTP.
- Re-ejecutar `python solr/scripts/verificar_solr.py` y
  `python solr/scripts/verificar_analisis.py` sobre el estado final (sí se ejecutaron
  exitosamente antes, sobre el corpus de prueba, tras fusionar T1).
- Medir `numFound` con/sin sinónimos para los grupos nuevos de R9 sobre el corpus real.
- Volver a correr la batería completa de `tests/consultas_por_rubro.md` sobre el corpus de
  280 documentos (los números que tenía ese archivo son del corpus de prueba/parte 3
  anterior; no se sobrescribieron con datos falsos).

Esto **no es un defecto de la integración** (el core respondió correctamente antes de que
Docker se colgara, con `status:0` en la carga) sino una falla de la infraestructura local
de Docker Desktop durante la sesión. Ver la sección "Cómo comprobar que Docker responde"
en la respuesta del chat para que el equipo lo verifique y, si Docker sigue sano, solo hay
que repetir los 3 comandos de la sección "Validación final" de este reporte para dejar T4
100% verificado.

Archivos modificados: `crawler/seeds.txt`, `crawler/crawler.py`,
`crawler/documentos_web.json` (sobrescrito, 280 docs), `crawler/crawl.log` (append),
`solr/conf/synonyms_es.txt`, `docs/P2_resultados.md`.

### T5 — Retiro del boost de pagerank (R4) — ✅ Completa y verificada

- `web/src/SolrClient.php`: quitado `pagerank_mult` del default de `rankingConfig` y el
  armado de `bf=if(exists(pagerank),mul(pagerank,...),0)` en modo ponderado.
- `web/config.php`: quitado `pagerank_mult` del array `ranking`, con comentario explicando
  la decisión.
- `web/vistas/resultados.php`: quitado el fragmento `· PR: ...` del badge de score.

**Verificado con curl**: comparando `index.php?q=energia&rank=ponderado` vs
`...&rank=base` el orden de resultados cambia (D09, D10, D08 vs D09, D02, D08) gracias a
`qf`/`pf`/`ps`/`tie`, sin usar `pagerank`; el score se sigue mostrando en cada resultado.

Archivos modificados: `web/src/SolrClient.php`, `web/config.php`,
`web/vistas/resultados.php`.

### T6 — Documentación de entrega — ⚠️ Parcial

- `docs/README.md`: reescrito con comandos reales y probados (`reset_y_cargar` con
  `--cargar crawler/documentos_web.json`, `php -S localhost:8010 -t web`, variable
  `SOLR_URL`), sección "Cómo armar el ZIP a mano" (sin `empaquetar_zip.py`), aclaración de
  `Sugerencias.php` (no existe, por decisión) y de `pagerank` (no implementado).
- `docs/P2_resultados.md`: ampliado con la sección 5.1 (sinónimos sobre el corpus real).
- **No completado** (por el bloqueo de Docker, sin poder volver a correr consultas):
  `tests/consultas_por_rubro.md` sigue con los números del corpus de prueba de P3; falta
  reemplazarlos por números verificados sobre el corpus real de 280 documentos.
  `docs/VIDEO.txt` se deja igual (`PENDIENTE: pegar enlace de YouTube`), como indica la
  consigna.

## Tareas no completadas y motivo

| Tarea | Motivo |
|---|---|
| Verificar `numFound=280` y faceta `categoria` (6 valores) sobre el corpus real vía HTTP | Docker Desktop dejó de responder tras el reindexado; no es un problema de configuración (la carga del JSON sí devolvió `status:0` antes del cuelgue) |
| Re-ejecutar `verificar_solr.py`/`verificar_analisis.py` sobre el estado final con 280 docs | Mismo bloqueo de Docker |
| Medir numFound con/sin sinónimos para R9 sobre el corpus real y completarlo en `docs/P2_resultados.md` §5.1 | Mismo bloqueo de Docker |
| Actualizar `tests/consultas_por_rubro.md` con números del corpus real | Mismo bloqueo de Docker (se necesita Solr arriba para medir `numFound` real) |
| Extras (MoreLikeThis, PDF/Office) | No se llegó a esta fase por el tiempo usado en el bloqueo de Docker; P0 y P1 están completos en código, solo falta la re-verificación final |

## Validación final — pendiente de repetir cuando Docker esté sano

```bash
bash solr/scripts/reset_y_cargar.sh --cargar crawler/documentos_web.json
docker compose -f solr/docker-compose.yml logs solr   # confirmar 0 ERROR
python solr/scripts/verificar_solr.py                 # exit 0
python solr/scripts/verificar_analisis.py             # exit 0
curl "http://localhost:8983/solr/proyecto/buscar?q=*:*&rows=0"                       # numFound=280
curl "http://localhost:8983/solr/proyecto/buscar?q=*:*&rows=0&facet=true&facet.field=categoria&facet.mincount=1"  # 6 categorias
```

Todo lo demás (T1, T2, T3, T5 y la parte de código de T4/T6) ya quedó verificado en vivo
durante esta sesión, antes del cuelgue de Docker.
