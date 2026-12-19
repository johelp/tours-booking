# GetYourGuide · TourFlow Connect 0.9.0

Rama tourflow/operaciones. Solo para un WordPress desechable con TourFlow 5.13.28 y DB 1.48.0. No instalar en producción ni sobre la línea comercial 5.13.66.1-rc3. [Guía del portal y configuración](tourflow-connect/PLATAFORMAS.md) · [Laboratorio anterior](RELEVO-CONNECT-080.md).

## Alcance

Primer paso de las seis operaciones obligatorias, parcialmente cubierto. El GET de disponibilidad está desactivado por defecto. Lee las plazas reales del sitio de ensayo para horarios fijos individuales. Las operaciones de escritura siguen restringidas al simulador interno. Sin contacto con el portal de pruebas, certificación, mediciones de carga o publicación de cupos. La autenticación HTTPS se simuló en WordPress CLI. Para la prueba pública se requiere una URL de staging con TLS y credenciales propias.

Escenario ficticio de La Herradura con aforo 10 y cuatro kayaks dobles. Cinco pasajeros a 30 € suman 150 € en el cálculo interno y ocupan tres unidades de 07:00 a 10:00 más 30 minutos de preparación. El GET informa plazas, sin precios.

| Inicio del alquiler | Inicial | Con la salida reservada | Tras cancelar |
|---|---:|---:|---:|
| 09:00 | 8 | 2 | 8 |
| 10:15 | 8 | 2 | 8 |
| 10:30 | 8 | 8 | 8 |

El lote independiente mantiene seis plazas. La ocupación se redondea por reserva. Próximo bloque de desarrollo según la guía oficial de integración en .agents/skills/gyg-integration, pasos 6 a 9. Implementar reserva temporal y liberación con referencias persistentes y protección contra reintentos, después confirmación, tickets y cancelación, avisos salientes y homologación. Validar todas las modalidades obligatorias para varios operadores.

## Reproducción

Los dos contratos JSON de tools/gyg/openapi proceden de [Supplier](https://integrator.getyourguide.com/assets/api_documentation/supplier-api-supplier-endpoints.bundled.json) y [GYG](https://integrator.getyourguide.com/assets/api_documentation/supplier-api-gyg-endpoints.bundled.json). Se comprobó su equivalencia con los YAML recibidos. Con Java 21 y PHP 8.4 se generaron modelos y cliente saliente. Solo los modelos necesarios y el serializador se empaquetan. El cliente saliente aún no se usa.

```bash
work=$(mktemp -d)
PHP_BIN=php8.4 tools/gyg/generate.sh "$work/sdk"
tools/gyg/export-models.sh "$work/sdk"
git diff --exit-code -- tourflow-connect/generated
PHP_BIN=php8.4 tools/build-connect-lab.sh "$work/dist"
```

Instalar y activar ambos ZIP en un WordPress local desechable con InnoDB, administrador 1 y WP_ENVIRONMENT_TYPE local. Usar Composer para las dependencias de desarrollo del repositorio y Python con jsonschema. WP_ROOT debe apuntar al sitio de ensayo. Las pruebas escriben en la base de datos.

```bash
set -eo pipefail
export TF_TEST_DISPOSABLE=yes
export WP_ROOT="${WP_ROOT:?Indica el WordPress local desechable}"
php8.4 tests/connect-gyg.php | python tests/check-gyg-contract.py
for suite in inventory mappings monitor lab; do php8.4 "tests/connect-$suite.php"; done
php8.4 vendor/bin/phpunit --fail-on-warning
```

Resultados con los ZIP extraídos en WordPress. GET 17 comprobaciones, inventario 31, vínculos 18, monitor 28 y laboratorio 40. Verificación de esquema sobre 14 respuestas y 12 ejemplos oficiales. PHPUnit 162 pruebas y 327 aserciones. Panel sin desbordamiento horizontal en Chromium a 320, 390, 768, 1024 y 1280 px.

SHA-256 de los archivos entregados. El contenido extraído del núcleo coincide con el de la compilación anterior. Las fechas del empaquetado pueden cambiar la suma al regenerar.

```text
03d7af4463870805e54129d07084ca02b1487c9aafbaf299910df66211b2336d  tourflow-connect-0.9.0-lab.zip
83bf9fd8019734b2c875cfdb6080c7b150efed3c85778f7c1746a699867564b0  tourflow-lab-5.13.28-db1.48.0.zip
```
