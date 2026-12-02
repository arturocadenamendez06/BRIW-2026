# Consultas de Prueba — Parte 3 (Booleana, Ranking y Snippets)

Este documento registra las 10 consultas de validación para los rubros *R3 (Búsqueda booleana), **R4 (Relevancia ponderada)* y *R8 (Snippets / Highlighting)* sobre el core proyecto.

| # | Rubro | Consulta de prueba | Parámetros / Vista | Comportamiento esperado |
|---|---|---|---|---|
| 1 | *R3* (Operador AND) | datos AND algoritmo | defType=edismax, q.op=AND | Recupera únicamente documentos que contengan ambos términos (lematizados por text_es). |
| 2 | *R3* (Operador OR) | coche OR automovil | defType=edismax, q.op=OR | Recupera documentos con cualquiera de los términos o sus sinónimos definidos en synonyms_es.txt. |
| 3 | *R3* (Operador NOT) | informacion NOT publicidad | defType=edismax, q.op=AND | Recupera documentos sobre "información" excluyendo aquellos que contengan "publicidad". |
| 4 | *R3* (Prefijos + y -) | +busqueda -comercial | defType=edismax | Exige la presencia obligatoria de "búsqueda" (+) y descarta resultados con "comercial" (-). |
| 5 | *R3* (Frase exacta) | "recuperacion de informacion" | defType=edismax | Coincidencia exacta de la secuencia completa en el mismo orden tras el análisis lingüístico. |
| 6 | *R3* (Búsqueda avanzada) | Todas: sistema · Ninguna: error | vista=avanzada | Construye dinámicamente (sistema) NOT error y filtra los resultados en el front. |
| 7 | *R4* (Relevancia ponderada) | inteligencia artificial | rank=ponderado (qf=titulo^4 contenido, pf=titulo^8 contenido^2, bf=pagerank) | Los documentos que contienen los términos en titulo y como frase exacta obtienen mayor score y suben al top. |
| 8 | *R4* (Base vs. Ponderado) | inteligencia artificial | Comparativa rank=base vs rank=ponderado con debug=1 | Evidencia el cambio en el ordenamiento de resultados y desglosa los pesos en el bloque explain. |
| 9 | *R8* (Snippets resaltados) | aprendizaje | hl=true, hl.method=unified, hl.fl=titulo,contenido | Genera fragmentos de ~180 caracteres con las coincidencias envueltas en <mark>...</mark> y escapado HTML seguro. |
| 10 | *R8* (Fallback de snippet) | *:* | hl=true | Al no haber términos resaltables, aplica el fallback mostrando los primeros 220 caracteres limpios del contenido. |