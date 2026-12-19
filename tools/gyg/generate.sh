#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
out=${1:?Indica un directorio de salida nuevo}
mkdir "$out"
jar="$out/generator.jar"
curl -fsSL https://repo.maven.apache.org/maven2/org/openapitools/openapi-generator-cli/7.15.0/openapi-generator-cli-7.15.0.jar -o "$jar"
echo "4da1a7cdb78c3a43b1eab0648891135e8c3547d2eedba0dd69daf377f865f366  $jar" | sha256sum -c -
for spec in supplier gyg; do
    flags=()
    if [ "$spec" = supplier ]; then
        flags=(--global-property models,modelTests=false,modelDocs=false,supportingFiles=ObjectSerializer.php:ModelInterface.php:Configuration.php)
    fi
    java -jar "$jar" generate -g php -i "openapi/$spec.json" -o "$out/$spec" \
      --additional-properties "invokerPackage=TourFlowConnect\\Generated\\${spec},hideGenerationTimestamp=true" "${flags[@]}"
    find "$out/$spec/lib" -name '*.php' -print0 | xargs -0 -n 40 "${PHP_BIN:-php}" -l
done
