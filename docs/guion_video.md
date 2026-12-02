# Guion de Demostración en Video — Buscador en Español con Solr (BRIW 2026)

*Duración estimada:* 2 minutos 30 segundos  
*Objetivo:* Demostrar la integración de crawling, análisis lingüístico en español, búsqueda booleana, ranking ponderado, snippets, corrección ortográfica y facetas.

---

### Escena 1: Infraestructura Solr y Corpus Indexado (P1 + P2) — 35 seg
* *En pantalla:* Terminal con docker compose ps y navegador en Solr Admin (http://localhost:8983/solr/#/proyecto/query).
* *Voz en off:* "Mostramos el contenedor de Apache Solr 10 activo con el core proyecto. El crawler en Python extrajo y limpió páginas en español respetando robots.txt y las indexó en Solr. En la pestaña Analysis de Solr Admin verificamos que text_es aplica minúsculas, eliminación de acentos, stopwords, stemming en español y expansión de sinónimos en tiempo de consulta."

### Escena 2: Búsqueda Simple, Booleana y Avanzada (P3 — R3) — 45 seg
* *En pantalla:* Interfaz web en http://localhost:8000.
* *Acciones:*
  1. Ejecutar una consulta con operadores booleanos: datos AND NOT privacidad y una frase exacta: "recuperacion de informacion".
  2. Hacer clic en *Avanzada (Booleana), llenar los campos *"Todas estas palabras" y "Ninguna de estas palabras" y ejecutar.
* *Voz en off:* "En la interfaz PHP soportamos operadores booleanos AND, OR, NOT, prefijos +/- y frases exactas con edismax. Además, la vista Avanzada construye automáticamente la expresión booleana para el usuario."

### Escena 3: Ranking Ponderado vs. Base y Snippets (P3 — R4 y R8) — 45 seg
* *En pantalla:* Resultados de búsqueda en http://localhost:8000 con la casilla *Debug* activada.
* *Acciones:*
  1. Mostrar el score de los primeros resultados, los fragmentos resaltados en amarillo (<mark>) y desplegar *Explicación del score (Solr explain)*.
  2. Hacer clic en *Cambiar a ranking base* para observar cómo cambia el orden respecto al ranking ponderado (titulo^4, phrase boost y pagerank).
* *Voz en off:* "El motor utiliza Unified Highlighter para generar snippets seguros resaltando coincidencias. Con el modo Debug comparamos el ranking base contra el ranking ponderado, comprobando cómo los documentos con coincidencias en el título y mayor PageRank escalan posiciones."

### Escena 4: Corrección Ortográfica, Autocompletado y Facetas (P1 + P4) — 25 seg
* *En pantalla:* Barra de búsqueda y panel lateral de filtros.
* *Acciones:*
  1. Escribir una consulta con error ortográfico (ej. informasion), mostrar el banner "¿Quiso decir…?" y hacer clic para corregirla.
  2. Escribir un prefijo para mostrar el autocompletado y filtrar resultados por categoria o dominio manteniendo la paginación.
* *Voz en off:* "Finalmente, integramos el corrector ortográfico con /spell, sugerencias en tiempo real y navegación facetada sin perder el contexto de búsqueda."