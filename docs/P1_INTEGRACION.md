# Parte 1 — Crawling e indexación + corrección ortográfica

Base de integración: rama `Parte1` (infraestructura Solr del equipo). **No cambiar `schema.xml`**: P2 ya creó `texto_spell` y los campos del corpus.

## Requisitos

Python 3.10+, `pip install -r crawler/requirements.txt`; Docker para Solr; PHP con extensión cURL.

## 1. Crawler (ejecutar desde la raíz del repositorio)

```bash
python crawler/crawler.py --max-pages 200 --max-depth 4 --delay 1
```

Cambiar `crawler/seeds.txt` a una web con contenidos públicos en español y permiso de crawling. Se respeta robots.txt; en sitios restrictivos el corpus puede ser menor que la meta y deberá cambiarse el seed. Se genera `crawler/documentos_web.json` y `crawler/crawl.log`. La categoría se deriva del primer segmento de la ruta. El crawler restringe al host inicial, evita tipos de archivo no HTML y limita a 2 MB por página.

**Importante:** el script no garantiza 150 páginas. Validar cantidad y calidad de los documentos. Si el sitio bloquea solicitudes automáticas, no eludirlo: buscar otro sitio con acceso permitido.

## 2. Cargar a Solr

```bash
docker compose -f solr/docker-compose.yml up -d
python crawler/indexar.py --input crawler/documentos_web.json
curl 'http://localhost:8983/solr/proyecto/select?q=*:*&rows=0&wt=json'
```

La carga es idempotente por `id=url`. El crawler no elimina otros documentos que ya existieran en el índice.

## 3. Corrección ortográfica — requiere fusión de P2

Enviar a José el contenido de `solr/fragmentos/spell.xml` para que lo inserte entre los marcadores P1 en `solr/conf/solrconfig.xml`. Después reiniciar el core según su procedimiento (ver `solr/fragmentos/README.md`).

```bash
curl -G 'http://localhost:8983/solr/proyecto/spell' --data-urlencode 'q=recuperacion de informasion' --data-urlencode 'spellcheck.q=recuperacion de informasion' --data-urlencode 'spellcheck=true'
```

Verificar que la respuesta tiene `spellcheck.collations` o `spellcheck.suggestions`. Para probar PHP:

```bash
php -S localhost:8000 -t web
curl 'http://localhost:8000/api/spell.php?q=informasion'
```

P3 debe incluir en la vista `resultados.php` un enlace escapado que busque la sugerencia. Fragmento de ejemplo:

```php
<?php
$sugerencia = (new Ortografia())->sugerir($consulta);
if ($sugerencia !== null) {
    echo '¿Quiso decir: <a href="/?q='.rawurlencode($sugerencia).'">'
       .htmlspecialchars($sugerencia, ENT_QUOTES, 'UTF-8').'</a>?';
}
?>
```

## 4. Pruebas y evidencia

1. Registrar cantidad, errores y URL semilla en `crawler/crawl.log`.
2. Abrir `/select?q=*:*&rows=0` y comprobar documentos.
3. Hacer tres consultas con errores de ortografía conocidos del corpus.
4. Mostrar que el enlace «¿Quiso decir?» relanza una búsqueda.
5. Guardar capturas en `docs/capturas/`.
6. Informar a José del dominio/corpus elegido para que ajuste sus sinónimos.

## 5. Extra opcional

PDF/Office no incluido: construirlo solo después de validar R1 y R6. Usar Apache Tika o Solr Cell y documentar tres a cinco documentos comprobables.
