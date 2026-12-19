#!/usr/bin/env bash
# Fuera del repositorio. Genera solo el ZIP de pruebas, sin desplegarlo.
set -euo pipefail
here=$(cd "$(dirname "$0")" && pwd)
source_zip=${1:?Indica el ZIP original Pro Max 5.13.66}
output=${2:?Indica una carpeta nueva de destino}
echo "9c6825a51e52bc7a1a72d32a57799f2389a16434aee75977f72b81e4dc340818  $source_zip" | sha256sum -c -
mkdir "$output"
unzip -q "$source_zip" -d "$output"
patch --batch --fuzz=0 -p1 -d "$output/amir-booking" < "$here/changes.diff"
cd "$output"
find amir-booking/includes -name '*.php' -print0 | xargs -0 -n1 "${PHP_BIN:-php}" -l >/dev/null
"${PHP_BIN:-php}" -l amir-booking/amir-booking.php
zipfile=tourflow-v5.13.66.1-rc3-pro_max.zip
zip -qr "$zipfile" amir-booking
unzip -tq "$zipfile"
sha256sum "$zipfile"
