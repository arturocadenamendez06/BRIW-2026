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

*Pendiente de que P1 entregue el crawler/indexador.* Una vez entregado, el comando para
indexar el corpus real sobre el core `proyecto` debe documentarse aquí (normalmente un
script Python que haga `POST` a `http://localhost:8983/solr/proyecto/update?commit=true`).

## 3. Aplicación web (P3/P4)

*Pendiente de que P3 entregue `SolrClient.php`/`index.php`.* Una vez entregado:

```bash
php -S localhost:8000 -t web/
```

## Contrato de esquema

Ver `docs/CAMBIOS_ESQUEMA.md` para el detalle de campos, tipos y las decisiones de
análisis lingüístico/sinonimia (`docs/P2_resultados.md`). Si tu parte necesita agregar un
componente a `solrconfig.xml` (spellcheck, highlight, suggest), ver
`solr/fragmentos/README.md`.

## Empaquetado final (noche del 1 de diciembre)

```bash
python solr/scripts/empaquetar_zip.py <Apellido1Apellido2Apellido3Apellido4>
```

Genera `<nombre>.zip` en la raíz del repo con todo el proyecto (excluyendo
`referencias/`, `.git/`, `__pycache__/` y archivos temporales). Usar `--dry-run` para
probar sin escribir el archivo.
