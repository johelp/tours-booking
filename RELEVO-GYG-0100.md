# Connect 0.10.0 · Carrito de GetYourGuide

Solo para un WordPress desechable de un operador. Instalar juntos TourFlow 5.13.29 DB 1.49.0 y Connect 0.10.0. No usar estos paquetes para actualizar la candidata de TravelMotion ni producción. [Configuración del sitio](tourflow-connect/PLATAFORMAS.md) · [Pruebas anteriores](RELEVO-GYG-090.md).

## Un operador por instalación

Cada operador mantiene sus productos, cuenta de proveedor, credenciales de ensayo e inventario en su propio WordPress. No se ha implementado una pasarela central. La cuenta comercial y el registro técnico del integrador son distintos. Antes de registrar clientes confirmar con GetYourGuide si admite distintas URL y credenciales por instalación del mismo software y qué categoría exige. No usar claves comunes en sitios de terceros.

## Qué probar

Tras configurar la consulta, activar TFC_GYG_HOLDS con el booleano true solo en el sitio aislado. Requiere HTTPS y HTTP Basic. POST /wp-json/tourflow-gyg/1/reserve/ con una fecha futura del producto, zona Europe/Madrid y horario configurado. Usar una referencia nueva en cada caso independiente.

```json
{"data":{"productId":"KAYAK-DOBLE","gygBookingReference":"DEMO-001","dateTime":"2027-07-01T09:00:00+02:00","bookingItems":[{"category":"ADULT","count":5}]}}
```

Con cuatro dobles libres y diez plazas de aforo quedan dos plazas para las franjas solapadas. La operación guarda tres dobles. Repetir conserva reservationReference y reservationExpiration. La misma referencia con cantidades cambiadas se rechaza. Cancelar mediante POST /wp-json/tourflow-gyg/1/cancel-reservation/ sustituyendo el marcador por la referencia devuelta.

```json
{"data":{"gygBookingReference":"DEMO-001","reservationReference":"REFERENCIA_DEVUELTA"}}
```

La repetición de la cancelación es inocua. Las compras confirmadas quedan protegidas. La retención caduca a los 60 minutos. El núcleo incorpora amir_bookings.hold_until_utc, un instante Unix opcional que evita aplicar el plazo del pago directo. Se libera al consultar cupo del canal o ejecutar la limpieza del núcleo. Comprobar cron en el hosting. El simulador /lab conserva referencias independientes.

## Evidencia local y límites

171 comprobaciones en WordPress con los ZIP instalados. Migración 9, disponibilidad 17, inventario y carrito 59, vínculos 18, monitor 28 y laboratorio 40. PHPUnit 162 pruebas y 327 aserciones. Panel comprobado de 320 a 1280 px. Para repetir, utilizar el entorno desechable descrito en la guía anterior con los nuevos paquetes y sin vínculos previos.

```bash
set -eo pipefail
export TF_TEST_DISPOSABLE=yes
export WP_ROOT="${WP_ROOT:?Indica un WordPress local desechable}"
php8.4 tests/connect-upgrade.php
php8.4 tests/connect-gyg.php | python tests/check-gyg-contract.py
php8.4 tests/connect-inventory.php | python tests/check-gyg-contract.py --cart
for suite in mappings monitor lab; do php8.4 "tests/connect-$suite.php"; done
php8.4 vendor/bin/phpunit --fail-on-warning
```

Se comprobaron 36 respuestas locales y 17 ejemplos del proveedor. El validador traduce nullable de OpenAPI 3.0 y exige data en EmptySuccessResponse para distinguir los errores de cancelación. El ejemplo oficial de límites de grupo coincide con dos esquemas y se valida solo con su rama específica. Se conservan intactos los contratos originales. No implica certificación. Las pruebas usan el enrutador REST de WordPress con HTTPS simulado.

Pendiente de implementar book, cancel-booking, cambios de reserva, tickets, avisos salientes y modalidades de grupo y periodo. Antes de abrir el servicio, ensayar TLS y autenticación reales, JSON malformado en el servidor WordPress, concurrencia, rendimiento y certificación del proveedor. Este carrito de laboratorio usa datos ficticios y no procesa pagos.

## TravelMotion y material

TravelMotion continúa en [RC3](RELEVO-RC3.md), con hotel informativo, tarifas por variante, nombres, señal, saldo, conciliación manual y voucher. Revisar configuración de suplementos, agrupación manual por nivel, tallas y cupos de clases con el operador. Pendientes las pruebas en hosting y Redsys. El [inventario compartido](MATERIAL.md) de turismo activo solo está disponible en operaciones. No se han unificado estas versiones.

## SHA-256

```text
51bd1a7bdfea581919616793629fec53b07c9ae7847840be6a4736cc7fd7a59c  tourflow-connect-0.10.0-lab.zip
736cc4e701c54a18034335fbe9517e874eb67ff3844a4fd720f21c9f9668a3c7  tourflow-lab-5.13.29-db1.49.0.zip
```
