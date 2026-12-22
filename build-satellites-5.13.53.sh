#!/bin/bash
# Build de los satélites de pago — 2026-11-30, junto al núcleo 5.13.53.
#   redsys-for-tourflow          0.1.3  reconoce los cobros adicionales
#   mercadopago-split-tourflow   0.1.3  reconoce los cobros adicionales
#
# No borra nada ni pisa un ZIP existente. php -l en Docker antes de empaquetar.
set -euo pipefail

SRC="$(cd "$(dirname "$0")" && pwd)"
OUT="${OUT_DIR:-$SRC/dist-zips}"
STAGE="$(mktemp -d "${TMPDIR:-/tmp}/tourflow-satellites.XXXXXX")"

for slug in redsys-for-tourflow mercadopago-split-tourflow; do
  version=$(sed -n 's/^ \* Version: *\([0-9.]*\)$/\1/p' "$SRC/$slug/$slug.php" | head -1)
  zip="$OUT/${slug}-v${version}.zip"
  [ -e "$zip" ] && { echo "Ya existe $zip: subí la versión o movelo antes de rearmarlo."; exit 1; }

  rsync -a --exclude '.DS_Store' --exclude 'tests' --exclude 'vendor' --exclude '*.md' --exclude '*.html' \
    "$SRC/$slug"/ "$STAGE/$slug"/

  docker run --rm -v "$STAGE/$slug":/app -w /app php:8.1-cli sh -c \
    'find . -name "*.php" -print0 | xargs -0 -n1 php -l > /tmp/lint.log 2>&1 || { grep -v "^No syntax errors" /tmp/lint.log; exit 1; }'

  ( cd "$STAGE" && zip -rqX "$zip" "$slug" -x '*.DS_Store' )
  echo "Listo: $zip ($(find "$STAGE/$slug" -type f | wc -l | tr -d ' ') archivos)"
done
