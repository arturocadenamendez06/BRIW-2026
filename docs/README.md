# BRIW 2026 — Arranque del proyecto

Requisitos: Docker + Docker Compose, PHP (para `web/`), Python 3 (para los scripts de
verificación y el crawler de P1).

## 1. Levantar Solr (core `proyecto`)

```bash
# Linux/macOS
./solr/scripts/reset_y_cargar.sh

# Windows (PowerShell)
.\solr\scripts\reset_y_cargar.ps1
```

Levanta Solr 10 desde cero con el configset versionado en `solr/conf/` y deja el core
`proyecto` vacío. Verificar con: `python solr/scripts/verificar_solr.py`
(código de salida 0 = esquema correcto) y, para R2/R9:
`python solr/scripts/verificar_analisis.py`.

**Nota sobre espacio en disco**: el `autoSoftCommit` del core (`solr/conf/solrconfig.xml`)
está en 5 s y el suggester (R5) ya no usa `EdgeNGramFilterFactory` como analizador — ver
`docs/INTEGRACION_REPORTE.md` (T4) para el detalle de un bug real que se encontró y corrigió
(un intervalo de 1 s + un n-grama en el analizador del suggester hacían que la construcción
del diccionario de autocompletado entrara en un bucle que escribía decenas de GB en `/tmp`
dentro del contenedor y agotaba el disco). `solr/docker-compose.yml` también limita los logs
del contenedor (`max-size: 10m`, `max-file: 3`) como defensa adicional.

Para levantarlo con un corpus de prueba ya cargado:

```bash
# Linux/macOS
./solr/scripts/reset_y_cargar.sh --cargar solr/datos_prueba/corpus_prueba.json

# Windows (PowerShell) — -Cargar o --cargar funcionan igual
.\solr\scripts\reset_y_cargar.ps1 --cargar solr\datos_prueba\corpus_prueba.json
```

`solr/datos_prueba/corpus_prueba.json` son los 30 documentos del corpus didáctico del kit
docente (`referencias/.../corpus/corpus_didactico.json`) ya adaptados al contrato de
esquema (`id`, `url`, `titulo`, `contenido`, `categoria`, `dominio`, `profundidad`). El
JSON original del kit **no** se puede cargar directamente: trae un campo `tema` que no
existe en el contrato y Solr lo rechaza con `unknown field 'tema'`. Es solo para pruebas
rápidas de Solr, no para la entrega; P1 entrega el indexador real con el corpus del
crawler.

## 2. Crawler + indexación (P1)

El corpus real se genera con `crawler/crawler.py` (BFS respetuoso de `robots.txt`, con
delay, límite de tamaño por página y filtrado de extensiones no-HTML) y se carga junto con
el resto de documentos al reiniciar el core:

```bash
# Volver a correr el crawler (opcional; el JSON ya versionado es suficiente para demo)
python crawler/crawler.py --seeds crawler/seeds.txt --output crawler/documentos_web.json \
  --max-pages 280 --max-depth 3 --delay 1.0 --max-per-seed 47
```

`crawler/seeds.txt` usa el formato `URL<TAB>categoria`: la categoría de cada semilla se
propaga a todas las páginas descubiertas a partir de ella (BFS), para que la faceta
`categoria` (R7) tenga valores útiles sobre el corpus real. Una línea sin tabulador cae en
el comportamiento retrocompatible (categoría derivada del primer segmento de la ruta de la
URL). `--max-per-seed` limita cuántos documentos puede aportar cada semilla/categoría.

Para indexar el JSON resultante sobre el core `proyecto` (incluido en el reinicio, ver
sección 1):

```bash
./solr/scripts/reset_y_cargar.sh --cargar crawler/documentos_web.json      # Linux/macOS
.\solr\scripts\reset_y_cargar.ps1 --cargar crawler\documentos_web.json     # Windows
```

También existe `crawler/indexar.py` (lee el JSON, filtra a las claves del contrato de
esquema, fuerza `id = url`, indexa por lotes) como alternativa si el core ya está arriba y
solo se quiere reindexar sin recrear el contenedor.

## 3. Aplicación web (P3/P4)

```bash
php -S localhost:8010 -t web
```

Se usa el puerto `8010` en vez del `8000` porque este último puede estar ocupado por otros
servicios Docker locales. La URL de acceso es `http://localhost:8010/`. La app lee la URL
de Solr desde la variable de entorno `SOLR_URL` (por defecto
`http://localhost:8983/solr/proyecto`, ver `web/config.php`); para apuntar a otro host/
puerto, exportar `SOLR_URL` antes de levantar el servidor PHP.

### Autocompletado (R5) y estructura de clases

El contrato de clases original asignaba `web/src/Sugerencias.php` a P4. Por decisión del
equipo, esa lógica quedó enteramente en `web/api/suggest.php` (que llama directamente al
handler `/suggest` de Solr) sin una capa de clase equivalente a `Ortografia`/`Facetas`: no
hay `Sugerencias.php` en el repo, y no se va a crear.

### `pagerank`

El campo `pagerank` permanece en `solr/conf/schema.xml` (tipo `pfloat`, con `docValues`),
pero **no se calcula en esta entrega** (el crawler no produce pagerank real) y el boost
`bf=mul(pagerank,...)` fue retirado de `web/src/SolrClient.php`/`web/config.php`. R4 se
demuestra con `qf`/`pf`/`ps`/`tie` y el toggle base/ponderado, sin pagerank.

## Contrato de esquema

El esquema vive en `solr/conf/schema.xml` (no `managed-schema`): decisión documentada en el
propio archivo, usa `ClassicIndexSchemaFactory` para mantener el esquema versionado y
editable por el equipo en vez de administrado dinámicamente por Solr. Ver también
`docs/CAMBIOS_ESQUEMA.md` para el detalle de campos, tipos y las decisiones de análisis
lingüístico/sinonimia (`docs/P2_resultados.md`). Los fragmentos de `solrconfig.xml`
(spellcheck, highlight, suggest) ya están fusionados; ver `solr/fragmentos/README.md`
para el estado y el procedimiento si hace falta modificarlos.

## Empaquetado final (ZIP de entrega, a mano)

No existe (ni se crea) `solr/scripts/empaquetar_zip.py`. El ZIP se arma manualmente:

1. Nombre del archivo: `Apellido1Apellido2Apellido3Apellido4.zip` (apellidos del equipo).
2. Incluir las carpetas: `crawler/`, `web/`, `solr/` (con `solr/conf/`, `solr/fragmentos/`,
   `solr/scripts/`, `solr/datos_prueba/`), `tests/`, `docs/` (con `docs/capturas/` y
   `docs/VIDEO.txt` ya completado).
3. Excluir explícitamente: `.git/`, `.venv/`, `__pycache__/`, `referencias/` y cualquier
   archivo temporal (`*.pyc`, logs de Docker, etc.).
4. Comprimir la carpeta raíz del proyecto (no cada subcarpeta por separado) para que al
   descomprimir se reconstruya la misma estructura relativa que usa este README.

En Windows (PowerShell), por ejemplo:

```powershell
Compress-Archive -Path crawler,web,solr,tests,docs,README.md -DestinationPath ApellidosEquipo.zip
```

(ajustar la lista de rutas a lo que exista en la raíz; revisar el resultado antes de
entregar para confirmar que no quedó nada de la lista de exclusión arriba).
