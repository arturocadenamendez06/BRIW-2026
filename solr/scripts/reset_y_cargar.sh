#!/usr/bin/env bash
# Reinicia el core "proyecto" desde cero (configset de solr/conf/) y, opcionalmente, carga un JSON.
# Uso:
#   ./reset_y_cargar.sh                  -> core vacío y listo
#   ./reset_y_cargar.sh --cargar ruta.json
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SOLR_DIR="$(dirname "$SCRIPT_DIR")"
CORE="proyecto"
BASE_URL="http://localhost:8983/solr"
CARGA=""

while [[ $# -gt 0 ]]; do
  case "$1" in
    --cargar)
      CARGA="$2"
      shift 2
      ;;
    *)
      echo "Argumento no reconocido: $1" >&2
      exit 1
      ;;
  esac
done

# Resolver antes de cambiar de directorio: la ruta de --cargar es relativa al directorio
# desde el que se invocó el script, no a solr/.
if [[ -n "$CARGA" ]]; then
  case "$CARGA" in
    /*) ;;
    *) CARGA="$(pwd)/$CARGA" ;;
  esac
fi

cd "$SOLR_DIR"

echo "==> Deteniendo y eliminando contenedor + volumen de Solr..."
docker compose down -v

echo "==> Levantando Solr con el configset de solr/conf/..."
docker compose up -d

echo "==> Esperando a que el core '$CORE' responda..."
MAX_INTENTOS=60
intento=0
until curl -sf "$BASE_URL/$CORE/admin/ping" >/dev/null 2>&1; do
  intento=$((intento + 1))
  if [[ $intento -ge $MAX_INTENTOS ]]; then
    echo "ERROR: el core '$CORE' no respondió tras $((MAX_INTENTOS * 2)) segundos." >&2
    docker compose logs solr --tail=100 >&2
    exit 1
  fi
  sleep 2
done
echo "==> Core '$CORE' disponible."

if [[ -n "$CARGA" ]]; then
  if [[ ! -f "$CARGA" ]]; then
    echo "ERROR: no existe el archivo a cargar: $CARGA" >&2
    exit 1
  fi
  echo "==> Cargando documentos desde '$CARGA'..."
  curl -sf "$BASE_URL/$CORE/update?commit=true" \
    -H "Content-Type: application/json" \
    --data-binary "@$CARGA"
  echo ""
  echo "==> Carga completada."

  # Construir el diccionario de autocompletado
  echo "==> Construyendo diccionario de autocompletado..."

  curl -fsS --max-time 60 \
    "$BASE_URL/$CORE/suggest?suggest=true&suggest.build=true&wt=json"

  echo ""
  echo "==> Diccionario de autocompletado construido."

else
  echo "==> Sin --cargar: el core queda vacío."
fi

echo "==> Listo."


