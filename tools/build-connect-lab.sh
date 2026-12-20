#!/usr/bin/env bash
# Build the isolated pair from this checkout, without touching any installed site.
set -euo pipefail
cd "$(dirname "$0")/.."
dest=${1:?Indica una carpeta nueva de destino}
mkdir "$dest"
dest=$(cd "$dest" && pwd)
core="$dest/amir-booking"
mkdir "$core"
git archive HEAD amir-booking.php assets includes languages templates composer.json composer.lock | tar -xf - -C "$core"
grep -q "AMIR_DB_VERSION.*'1.50.0'" "$core/amir-booking.php"
grep -q "AMIR_VERSION.*'5.13.31'" "$core/amir-booking.php"
grep -q 'Version: 0.18.0' tourflow-connect/tourflow-connect.php
cp -R tourflow-connect "$dest/"
cd "$core"
"${PHP_BIN:-php}" "${COMPOSER_PHAR:-$(command -v composer)}" install --no-dev --no-plugins --no-scripts --no-interaction --prefer-dist
cd "$dest"
find amir-booking/includes tourflow-connect -name '*.php' -print0 | xargs -0 -n1 "${PHP_BIN:-php}" -l >/dev/null
"${PHP_BIN:-php}" -l amir-booking/amir-booking.php
zip -qr tourflow-lab-5.13.31-db1.50.0.zip amir-booking
zip -qr tourflow-connect-0.18.0-lab.zip tourflow-connect
for file in *.zip; do unzip -tq "$file"; sha256sum "$file"; done
