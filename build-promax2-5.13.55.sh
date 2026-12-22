#!/bin/bash
# Build de «TourFlow Pro Max 2» — v5.13.55 (2026-12-03).
#
# Pro Max 2 5.13.53 + los arreglos que la otra línea publicó como
# 5.13.47 → 5.13.50 y 5.13.54 (ya aplicados en el working tree).
#
# Arma SOLO este paquete: no toca otros ZIP y no borra nada.
#
# vendor/ sale del ZIP Pro Max 5.13.54 (el primero con dompdf que sigue en
# dist-zips; los 5.13.46 que usaban los builds anteriores ya no están). El
# autoloader se regenera con composer dentro de Docker. Antes de empaquetar
# corre php -l y la suite de tests; si algo falla no se genera el ZIP.
set -euo pipefail

VERSION="5.13.55"
SRC="$(cd "$(dirname "$0")" && pwd)"
OUT="${OUT_DIR:-$SRC/dist-zips}"
BASE_ZIP="$SRC/dist-zips/tourflow-v5.13.54-pro_max.zip"
ZIP="$OUT/tourflow-pro-max-2-v${VERSION}.zip"
STAGE="$(mktemp -d "${TMPDIR:-/tmp}/tourflow-promax2.XXXXXX")"
DIR="$STAGE/amir-booking"

[ -f "$BASE_ZIP" ] || { echo "Falta $BASE_ZIP (de ahí sale vendor/)"; exit 1; }
[ -e "$ZIP" ] && { echo "Ya existe $ZIP: subí la versión o movelo antes de rearmarlo."; exit 1; }

echo "== Tests"
docker run --rm -v "$SRC":/app -w /app php:8.1-cli \
  php vendor/bin/phpunit --do-not-cache-result tests/unit

mkdir -p "$DIR"

# Lista de inclusión (no de exclusión): nada que aparezca suelto en el repo
# (auditorías, scripts viejos, satélites) puede colarse en el paquete.
for item in amir-booking.php composer.json includes assets templates languages; do
  rsync -a --exclude '.DS_Store' --exclude '*.md' --exclude '*.orig' "$SRC/$item" "$DIR/"
done
# El editor de importación enlaza este prompt desde Configuración.
cp "$SRC/PROMPT-IMPORTAR-TOUR.md" "$DIR/"

( cd "$STAGE" && unzip -q "$BASE_ZIP" 'amir-booking/vendor/*' )
if unzip -Z1 "$BASE_ZIP" | grep -qx 'amir-booking/composer.lock'; then
  ( cd "$STAGE" && unzip -q "$BASE_ZIP" 'amir-booking/composer.lock' )
fi
[ -f "$DIR/vendor/dompdf/dompdf/src/Dompdf.php" ] || { echo "El vendor/ base no trae dompdf"; exit 1; }

sed -i '' "s/define( 'AMIR_EDITION', 'pro' )/define( 'AMIR_EDITION', 'pro_max' )/" "$DIR/amir-booking.php"
sed -i '' "s/^ \* Plugin Name:  TourFlow$/ * Plugin Name:  TourFlow Pro Max 2/" "$DIR/amir-booking.php"
grep -q "define( 'AMIR_EDITION', 'pro_max' )" "$DIR/amir-booking.php" || { echo "No se pudo fijar la edición"; exit 1; }
grep -q "Plugin Name:  TourFlow Pro Max 2" "$DIR/amir-booking.php" || { echo "No se pudo fijar el nombre"; exit 1; }
grep -q "Version:      ${VERSION}" "$DIR/amir-booking.php" || { echo "La versión del código no es ${VERSION}"; exit 1; }

echo "== Autoloader"
docker run --rm -v "$STAGE":/app -w /app/amir-booking composer:2 \
  dump-autoload --no-dev --optimize --quiet

echo "== Sintaxis"
docker run --rm -v "$STAGE":/app -w /app/amir-booking php:8.1-cli sh -c \
  'find . -name "*.php" -print0 | xargs -0 -n1 php -l > /tmp/lint.log 2>&1 || { grep -v "^No syntax errors" /tmp/lint.log; exit 1; }'

( cd "$STAGE" && zip -rqX "$ZIP" amir-booking -x '*.DS_Store' )

echo "Listo: $ZIP ($(find "$DIR" -type f | wc -l | tr -d ' ') archivos)"
echo "Stage: $STAGE"
