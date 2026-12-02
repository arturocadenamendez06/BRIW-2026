# Fragmentos de configuración (P1 / P3 / P4)

**Estado (integración final):** los 3 fragmentos (`spell.xml`, `highlight.xml`, `suggest.xml`)
están **fusionados** en `solr/conf/solrconfig.xml`, dentro de sus bloques `FRAGMENTO P1/P3/P4`.
Verificado en vivo tras `reset_y_cargar`: `/spell`, `/buscar?hl=true` y `/suggest` responden
correctamente. Estos archivos se conservan como referencia histórica de cada parte.

`solr/solrconfig.xml` y `solr/schema.xml` (en `solr/conf/`) son propiedad de la Parte 2.
Nadie más los edita directamente. Si tu parte necesita agregar un componente de Solr
(spellcheck, highlight, suggest), sigue este procedimiento.

## 1. Dónde van tus archivos

Deja tu fragmento aquí, en `solr/fragmentos/`, con uno de estos nombres:

- `spell.xml` — P1 (corrección ortográfica)
- `highlight.xml` — P3 (snippets)
- `suggest.xml` — P4 (autocompletado)

## 2. Formato esperado

Un archivo XML que contenga **solo** los elementos que normalmente irían dentro de
`<config>...</config>`: típicamente un `<searchComponent name="...">` y, si aplica, un
`<requestHandler name="...">` que lo use, o un `<arr name="last-components">` para
agregarlo a un handler existente (por ejemplo `/buscar`). No incluyas la etiqueta
`<config>` ni dupliques `<schemaFactory>`, `<updateHandler>`, etc.

Ejemplo de forma (P1, spellcheck):

```xml
<searchComponent name="spellcheck" class="solr.SpellCheckComponent">
  <lst name="spellchecker">
    <str name="name">default</str>
    <str name="field">texto_spell</str>
    <str name="classname">solr.DirectSolrSpellChecker</str>
  </lst>
</searchComponent>
```

Nota para P1: el campo de spellcheck debe ser `texto_spell` (sin stopwords, sin stemmer,
sin sinónimos — ver `solr/conf/schema.xml`), para sugerir palabras reales y no raíces.

Nota para P3: usa `hl.method=unified`. Los campos `titulo` y `contenido` ya tienen
`termVectors="true" termPositions="true" termOffsets="true"` en el esquema, listos para
el unified highlighter.

Nota para P4: puedes basarte en el campo `sugerencia` (tipo `text_sugerencia`, ya recibe
`copyField` desde `titulo`) con un `SuggestComponent` + `AnalyzingInfixLookupFactory` u otro
lookup sobre ese mismo campo.

## 3. Procedimiento de fusión + reinicio + verificación

1. Coloca/actualiza tu `*.xml` en `solr/fragmentos/`.
2. Avisa al dueño de la Parte 2 (o, si tienes permiso, fusiona tú mismo): el contenido de
   tu archivo se pega dentro del bloque correspondiente en `solr/conf/solrconfig.xml`,
   entre los comentarios:
   ```xml
   <!-- ===== FRAGMENTO P1: spellcheck (spell.xml) — INICIO ===== -->
   ...
   <!-- ===== FRAGMENTO P1: spellcheck (spell.xml) — FIN ===== -->
   ```
3. Reinicia el core desde cero:
   - Linux/macOS: `./solr/scripts/reset_y_cargar.sh`
   - Windows: `.\solr\scripts\reset_y_cargar.ps1`
4. Valida que Solr arrancó sin errores ni WARN nuevos:
   `docker compose -f solr/docker-compose.yml logs solr`
5. Corre `python solr/scripts/verificar_solr.py` (código de salida 0 = OK).
6. Si tu componente agrega un endpoint propio (p. ej. `/spell`, `/suggest`), pruébalo
   manualmente con curl/Postman antes de dar por cerrada la integración.

Si tu fragmento rompe el arranque de Solr, revisa el mensaje de error en los logs: casi
siempre es un nombre de factory mal escrito o un archivo (`spellings.txt`, etc.) que falta
en `solr/conf/`. Si tu componente necesita un archivo de datos propio, agrégalo también en
`solr/conf/` y avísanos para que quede versionado.
