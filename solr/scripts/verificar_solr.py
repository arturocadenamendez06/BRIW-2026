#!/usr/bin/env python3
"""Verifica que Solr y el core "proyecto" responden y que el esquema cumple el contrato.

Adaptado de referencias/kit_docente_solr_RI_v2/01_instalacion/scripts/verificar_solr.py
(ese script apuntaba al core "ri" y solo comprobaba STATUS; aquí se valida además que
todos los campos y tipos del contrato de esquema existan con el tipo esperado).

Código de salida: 0 si todo está correcto, 1 en cualquier otro caso.
"""
import json
import sys
import urllib.error
import urllib.request

for _stream in (sys.stdout, sys.stderr):
    if hasattr(_stream, "reconfigure"):
        _stream.reconfigure(encoding="utf-8")

BASE = "http://localhost:8983/solr"
CORE = "proyecto"

CAMPOS_ESPERADOS = {
    "id": "string",
    "url": "string",
    "titulo": "text_es",
    "contenido": "text_es",
    "categoria": "string",
    "dominio": "string",
    "profundidad": "pint",
    "pagerank": "pfloat",
    "fecha": "pdate",
    "sugerencia": "text_sugerencia",
    "texto_spell": "text_spell",
    "_texto_": "text_es",
}


def obtener_json(url, timeout=10):
    with urllib.request.urlopen(url, timeout=timeout) as r:
        return json.load(r)


def main():
    errores = []

    try:
        status = obtener_json(f"{BASE}/admin/cores?action=STATUS&core={CORE}&wt=json")
        if CORE not in status.get("status", {}) or not status["status"][CORE]:
            errores.append(f"El core '{CORE}' no existe o no está activo.")
    except Exception as e:
        print(f"ERROR: no se pudo contactar a Solr ({e}).", file=sys.stderr)
        sys.exit(1)

    try:
        ping = obtener_json(f"{BASE}/{CORE}/admin/ping?wt=json")
        if ping.get("status") != "OK":
            errores.append(f"/admin/ping del core '{CORE}' no respondió OK: {ping}")
    except Exception as e:
        errores.append(f"No se pudo hacer ping al core '{CORE}': {e}")

    try:
        esquema = obtener_json(f"{BASE}/{CORE}/schema?wt=json")
        campos = {f["name"]: f["type"] for f in esquema["schema"]["fields"]}
        for nombre, tipo_esperado in CAMPOS_ESPERADOS.items():
            if nombre not in campos:
                errores.append(f"Falta el campo '{nombre}' en el esquema.")
            elif campos[nombre] != tipo_esperado:
                errores.append(
                    f"El campo '{nombre}' tiene tipo '{campos[nombre]}', se esperaba '{tipo_esperado}'."
                )

        copy_fields = esquema["schema"].get("copyFields", [])
        pares_esperados = {
            ("titulo", "_texto_"),
            ("contenido", "_texto_"),
            ("titulo", "texto_spell"),
            ("contenido", "texto_spell"),
            ("titulo", "sugerencia"),
        }
        pares_reales = {(c["source"], c["dest"]) for c in copy_fields}
        faltantes = pares_esperados - pares_reales
        for src, dst in faltantes:
            errores.append(f"Falta copyField de '{src}' a '{dst}'.")

        unique_key = esquema["schema"].get("uniqueKey")
        if unique_key != "id":
            errores.append(f"uniqueKey es '{unique_key}', se esperaba 'id'.")
    except urllib.error.HTTPError as e:
        errores.append(f"No se pudo leer /schema del core '{CORE}': {e}")
    except Exception as e:
        errores.append(f"Error validando el esquema: {e}")

    if errores:
        print("FALLÓ la verificación de Solr/esquema:")
        for e in errores:
            print(f"  - {e}")
        sys.exit(1)

    print(f"OK: Solr y el core '{CORE}' disponibles; esquema cumple el contrato "
          f"({len(CAMPOS_ESPERADOS)} campos verificados).")
    sys.exit(0)


if __name__ == "__main__":
    main()
