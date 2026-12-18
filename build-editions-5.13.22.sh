#!/usr/bin/env bash
set -euo pipefail

VERSION="5.13.22"
SRC="$(cd "$(dirname "$0")" && pwd)"
OUT="$SRC/dist-zips"
PHP="${PHP:-php}"
COMPOSER_BIN="${COMPOSER_BIN:-$(command -v composer)}"
mkdir -p "$OUT"
STAGE="$(mktemp -d "$OUT/.build.XXXXXXXX")"
trap 'rm -rf "$STAGE"' EXIT
cd "$SRC"
test -s composer.lock
grep -Fq "define( 'AMIR_VERSION',     '$VERSION' );" amir-booking.php
"$PHP" "$COMPOSER_BIN" validate --no-check-publish
"$PHP" "$COMPOSER_BIN" audit --locked --no-dev

# ── Archivos/carpetas 100% propios de Pro Max — excluidos de Lite Y de Pro ──
PROMAX_ONLY=(
  "includes/rooms"
  "includes/cart"
  "includes/discovery"
  "includes/admin/class-global-addons-page.php"
  "templates/single-flow_room.php"
  "templates/archive-flow_room.php"
  "templates/parts/room-data.php"
)

# ── Archivos 100% propios de Pro/Pro Max — excluidos solo de Lite (§14.2) ──
LITE_EXTRA=(
  "includes/api/class-wishlist-controller.php"
  "includes/api/class-config-controller.php"
  "includes/admin/class-wishlist-page.php"
  "includes/admin/class-providers-page.php"
  "includes/admin/class-provider-payouts-page.php"
  "includes/core/class-marketing.php"
  "templates/single-amir_tour-immersive.php"
)

build_edition () {
  local edition="$1"      # lite | pro | pro_max
  local folder="$2"       # nombre de carpeta interna del plugin (dentro del ZIP)
  local plugin_name="$3"  # texto del header "Plugin Name:"
  # stage_root es único por edición aunque $folder se repita entre ediciones
  # (Pro y Pro Max comparten "amir-booking") — si no, la segunda pisaría a la
  # primera al escribir en el mismo path de stage.
  local stage_root="$STAGE/$edition"
  local dir="$stage_root/$folder"

  echo "== Armando $edition ($folder) =="
  mkdir -p "$dir"

  cp -R assets includes languages templates composer.json composer.lock "$dir/"
  sed -e "s/define( 'AMIR_EDITION', 'pro' )/define( 'AMIR_EDITION', '$edition' )/" \
      -e "s/^ \* Plugin Name:  TourFlow$/ * Plugin Name:  $plugin_name/" \
      amir-booking.php > "$dir/amir-booking.php"
  grep -Fq "define( 'AMIR_EDITION', '$edition' );" "$dir/amir-booking.php"

  if [ "$edition" != "pro_max" ]; then
    for f in "${PROMAX_ONLY[@]}"; do rm -rf "${dir:?}/$f"; done
  fi
  if [ "$edition" = "lite" ]; then
    for f in "${LITE_EXTRA[@]}"; do rm -f "${dir:?}/$f"; done
  fi

  ( cd "$dir" && "$PHP" "$COMPOSER_BIN" install --no-dev --no-interaction --no-scripts --no-plugins -q )
  cmp composer.lock "$dir/composer.lock"
  "$PHP" tools/install-pdf-fonts.php "$dir"
  local batch=1
  if "$PHP" -r "exit(PHP_VERSION_ID >= 80300 ? 0 : 1);"; then batch=50; fi
  find "$dir" -name "*.php" -print0 | xargs -0 -n "$batch" "$PHP" -l > "$stage_root/lint.log" || {
    cat "$stage_root/lint.log" >&2
    return 1
  }

  local zipname="tourflow-v${VERSION}-${edition}.zip"
  ( cd "$stage_root" && zip -rq "$STAGE/$zipname" "$folder" -x '*.DS_Store' )
  echo "$edition -> $(find "$dir" -type f | wc -l | tr -d ' ') archivos -> $OUT/$zipname"
}

build_edition "lite"    "amir-booking"      "TourFlow Lite"
build_edition "pro"     "amir-booking"      "TourFlow"
build_edition "pro_max" "amir-booking"      "TourFlow Pro Max"

mv "$STAGE"/*.zip "$OUT/"
echo "== Listo =="
ls -la "$OUT"
