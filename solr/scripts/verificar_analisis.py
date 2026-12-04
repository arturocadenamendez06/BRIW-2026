#!/usr/bin/env python3
"""Valida R2 (preprocesamiento en español) y R9 (sinonimia) contra el core "proyecto".

Dos tipos de prueba:
  1. Análisis de campo (endpoint /solr/proyecto/analysis/field): normalización de
     mayúsculas/acentos, eliminación de stopwords, convergencia de stemming, y
     comparación sinónimos-en-consulta vs. línea base (sin sinónimos) usando
     "text_spell" (sin sinónimos) como control frente a "text_es" (con sinónimos).
  2. Extremo a extremo: indexa el corpus didáctico del kit docente (adaptado al
     contrato de esquema) + un documento sintético con "corriendo", consulta, y
     verifica que los documentos correctos se recuperan. Limpia los documentos de
     prueba al finalizar (dominio empieza por "prueba_").

Código de salida: 0 si todas las aserciones pasan, 1 en cualquier otro caso.
"""
import json
import pathlib
import sys
import urllib.error
import urllib.parse
import urllib.request

for _stream in (sys.stdout, sys.stderr):
    if hasattr(_stream, "reconfigure"):
        _stream.reconfigure(encoding="utf-8")

BASE = "http://localhost:8983/solr"
CORE = "proyecto"
CORPUS_KIT = (
    pathlib.Path(__file__).resolve().parents[2]
    / "referencias" / "kit_docente_solr_RI_v2" / "estudiante"
    / "02_recuperacion_informacion" / "corpus" / "corpus_didactico.json"
)

fallos = []


def check(condicion, mensaje):
    if not condicion:
        fallos.append(mensaje)
        print(f"  [FALLÓ] {mensaje}")
    else:
        print(f"  [ok] {mensaje}")


def obtener_json(url, timeout=10):
    with urllib.request.urlopen(url, timeout=timeout) as r:
        return json.load(r)


def post_json(path, payload, timeout=15):
    url = f"{BASE}/{CORE}/{path}"
    data = json.dumps(payload).encode("utf-8")
    req = urllib.request.Request(url, data=data, headers={"Content-Type": "application/json"}, method="POST")
    try:
        with urllib.request.urlopen(req, timeout=timeout) as r:
            return json.load(r)
    except urllib.error.HTTPError as e:
        body = e.read().decode("utf-8", errors="replace")
        raise RuntimeError(f"POST {path} falló ({e.code}): {body}")


def analizar(fieldtype, index_text=None, query_text=None):
    params = {"analysis.fieldtype": fieldtype, "wt": "json"}
    if index_text is not None:
        params["analysis.fieldvalue"] = index_text
    if query_text is not None:
        params["analysis.query"] = query_text
    url = f"{BASE}/{CORE}/analysis/field?" + urllib.parse.urlencode(params)
    data = obtener_json(url)
    ft = data["analysis"]["field_types"][fieldtype]
    resultado = {}
    if "index" in ft:
        resultado["index"] = [tok["text"] for tok in ft["index"][-1]]
    if "query" in ft:
        resultado["query"] = [tok["text"] for tok in ft["query"][-1]]
    return resultado


def tokens_index(fieldtype, texto):
    return analizar(fieldtype, index_text=texto)["index"]


def tokens_query(fieldtype, texto):
    return analizar(fieldtype, query_text=texto)["query"]


def prueba_analisis_campo():
    print("\n=== 1. Análisis de campo (text_es) ===")

    a = tokens_index("text_es", "BÚSQUEDA de Información")
    b = tokens_index("text_es", "busqueda de informacion")
    check(a == b, f"'BÚSQUEDA de Información' == 'busqueda de informacion' (index): {a} == {b}")

    a = tokens_index("text_es", "Árbol")
    b = tokens_index("text_es", "arbol")
    check(a == b, f"'Árbol' == 'arbol' (normalización de acentos): {a} == {b}")

    toks = tokens_index("text_es", "el de la que mas")
    check(toks == [], f"stopwords 'el de la que mas' se eliminan por completo: queda {toks}")

    # Nota: "investigacion"/"investigaciones" NO converge con SnowballPorter(es) (ver
    # docs/P2_resultados.md, limitación documentada); se usa "paginas"/"pagina" en su lugar
    # como ejemplo de conflación de plural/singular ya verificado.
    for w1, w2 in [("corriendo", "correr"), ("corriendo", "corre"),
                   ("energias", "energia"), ("paginas", "pagina")]:
        t1 = tokens_index("text_es", w1)
        t2 = tokens_index("text_es", w2)
        check(t1 == t2, f"stemming converge: '{w1}' -> {t1}  vs  '{w2}' -> {t2}")


def prueba_sinonimos_vs_baseline():
    print("\n=== 2. Sinónimos en consulta (text_es) vs. línea base sin sinónimos (text_spell) ===")

    q_automovil_es = set(tokens_query("text_es", "automovil"))
    idx_coche_es = set(tokens_index("text_es", "coches"))
    check(
        bool(q_automovil_es & idx_coche_es),
        f"CON sinónimos: consulta 'automovil' comparte términos con índice de 'coches' "
        f"({q_automovil_es} interseccion {idx_coche_es})",
    )

    q_automovil_spell = set(tokens_query("text_spell", "automovil"))
    idx_coche_spell = set(tokens_index("text_spell", "coches"))
    check(
        not (q_automovil_spell & idx_coche_spell),
        f"LÍNEA BASE (text_spell, sin sinónimos): consulta 'automovil' NO comparte "
        f"términos con índice de 'coches' ({q_automovil_spell} vs {idx_coche_spell})",
    )


def cargar_corpus_kit():
    with open(CORPUS_KIT, encoding="utf-8") as f:
        items = json.load(f)
    docs = []
    for it in items:
        docs.append({
            "id": f"prueba_kit_{it['id']}",
            "url": f"http://prueba.local/{it['id']}",
            "titulo": it["titulo"],
            "contenido": it["contenido"],
            "categoria": it.get("categoria", "sin_categoria"),
            "dominio": "prueba_kit",
            "profundidad": 0,
        })
    return docs


def prueba_extremo_a_extremo():
    print("\n=== 3. Extremo a extremo: indexación + consulta ===")

    docs = cargar_corpus_kit()
    doc_stem = {
        "id": "prueba_stem_1",
        "url": "http://prueba.local/stem1",
        "titulo": "Prueba de stemming",
        "contenido": "Ella iba corriendo por el parque sin parar.",
        "categoria": "prueba",
        "dominio": "prueba_stem",
        "profundidad": 0,
    }

    print(f"  Indexando {len(docs)} documentos del corpus del kit + 1 documento sintético...")
    post_json("update?commit=true", docs + [doc_stem])

    r = obtener_json(f"{BASE}/{CORE}/buscar?q=automovil&wt=json&rows=20")
    ids = {d["id"] for d in r["response"]["docs"]}
    esperados = {"prueba_kit_D01", "prueba_kit_D02", "prueba_kit_D03"}
    check(
        esperados.issubset(ids),
        f"consulta 'automovil' recupera D01 (automóviles), D02 (coches) y D03 (vehículos) "
        f"vía sinónimos: encontrados {ids & esperados} de {esperados}",
    )

    r = obtener_json(f"{BASE}/{CORE}/buscar?q=correr&wt=json&rows=5")
    ids = {d["id"] for d in r["response"]["docs"]}
    check(
        "prueba_stem_1" in ids,
        f"consulta 'correr' recupera el documento indexado con 'corriendo' (stemming): {ids}",
    )

    print("  Limpiando documentos de prueba (dominio prueba_*)...")
    post_json("update?commit=true", {"delete": {"query": "dominio:prueba_kit"}})
    post_json("update?commit=true", {"delete": {"query": "dominio:prueba_stem"}})


def main():
    try:
        prueba_analisis_campo()
        prueba_sinonimos_vs_baseline()
        prueba_extremo_a_extremo()
    except Exception as e:
        print(f"\nERROR inesperado: {e}", file=sys.stderr)
        sys.exit(1)

    print()
    if fallos:
        print(f"FALLÓ la verificación: {len(fallos)} aserción(es) no cumplidas.")
        sys.exit(1)

    print("OK: todas las aserciones de R2 (preprocesamiento) y R9 (sinonimia) pasaron.")
    sys.exit(0)


if __name__ == "__main__":
    main()
