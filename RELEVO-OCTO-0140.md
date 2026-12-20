# Connect 0.14.0 · Reservas OCTO

Rama tourflow/operaciones. Usar el código fuente del núcleo 5.13.30 DB 1.50.0 con Connect 0.14.0 en un sitio de ensayo desechable. Esta versión no se ha fusionado con la candidata comercial de TravelMotion. Sin paquetes ZIP.

## Configuración

1. Seguir la [guía del catálogo](RELEVO-OCTO-0130.md) para el token Bearer, operador, productos y enlaces de horarios. Usar HTTPS, Europe/Madrid, datos ficticios y tablas InnoDB. Bloquear pagos, correos y conexiones reales.
2. Actualizar el núcleo de operaciones. La migración comprueba el ENUM booking_source y añade octo al final conservando los valores anteriores. El filtro de reservas y el calendario identifican el origen. El reembolso corresponde al canal externo.
3. En wp-config.php añadir `define('TFC_OCTO_BOOKINGS', true);` exclusivamente en el piloto. La misma credencial de la instalación podrá reservar, consultar y cancelar todas las reservas OCTO de sus productos habilitados. Usar un único distribuidor de ensayo por instalación. No compartir el token entre distribuidores. Al desactivar el indicador se retiran las cuatro rutas de reserva y se conservan los datos.
4. Verificar el indicador de modo en /gestor → Canales. Los cambios usan la API OCTO. La ruta administrativa /lab sigue bloqueando escrituras con ese origen.

## Ensayo por persona

Base /wp-json/tourflow-octo/v1 con Authorization Bearer y JSON. Extraer el id de la salida de POST /availability. Sustituir el marcador y generar un UUID nuevo por compra. Reutilizar el mismo UUID y la misma solicitud ante reintentos. Sin UUID, cada creación genera uno nuevo.

**POST /bookings**

```json
{"uuid":"fb73703e-0521-4948-afeb-2f7b76b6ce64","productId":"KAYAK-DOBLE","optionId":"DEFAULT","availabilityId":"ID_DE_LA_SALIDA","expirationMinutes":15,"unitItems":[{"unitId":"adult"},{"unitId":"adult"},{"unitId":"adult"},{"unitId":"adult"},{"unitId":"adult"}]}
```

La retención ON_HOLD guarda cinco plazas y tres dobles. Dura 15 minutos por defecto, admite entre 1 y 60 y vence como máximo al inicio de la actividad. El importe es la tarifa local de TourFlow. No hay transacción económica.

**POST /bookings/{uuid}/confirm**

```json
{"resellerReference":"DEMO-001","contact":{"firstName":"Ana","lastName":"Prueba","emailAddress":"demo@example.invalid"}}
```

Confirma la fila existente. GET /bookings/{uuid} consulta el estado y POST /bookings/{uuid}/cancel acepta un objeto con reason opcional. Cancelar dos veces mantiene el resultado. Una reserva vencida no se puede confirmar y una utilizada no se puede anular. El piloto utiliza listado de participantes con contacto del titular, sin tickets ni correos. No admite actualización de unidades en la confirmación, ampliación de retención, modificación, listado masivo, grupos o reembolsos por API.

La tabla local tfc_octo_bookings se crea al primer uso. Guarda la relación con la reserva del núcleo, el catálogo y horario originales, identificadores, huellas de solicitudes, fechas y motivo de cancelación. Los datos del titular se conservan en el núcleo. Eliminar el sitio de ensayo después de las pruebas. Pendiente política de conservación y borrado para producción.

## Verificación local

Usar el WordPress local desechable sin vínculos ni material previos y las dependencias de la [guía de lectura](RELEVO-OCTO-0130.md). El validador comprueba la huella de la especificación OCTO 1.0.

```bash
set -eo pipefail
export TF_TEST_DISPOSABLE=yes
export WP_ROOT="${WP_ROOT:?Indica un WordPress local desechable}"
spec=$(mktemp)
curl -fsSL https://raw.githubusercontent.com/octotravel/openapi/2f2c3a01f96667109602169c6a5cdf78ca7ab033/OCTO-API.yaml -o "$spec"
php8.4 tests/connect-upgrade.php
TF_TEST_OCTO=yes php8.4 tests/connect-inventory.php | python tests/check-octo-contract.py "$spec"
TF_TEST_OCTO=yes TF_OCTO_WRITE=yes php8.4 tests/connect-inventory.php | python tests/check-octo-contract.py "$spec" --bookings
php8.4 vendor/bin/phpunit --fail-on-warning
```

- 37 respuestas comprobadas en nueve rutas con escrituras activas y 13 en cinco rutas en modo lectura. Se simula HTTPS en WordPress CLI. Los errores fuera del esquema se comprueban por separado.
- Dos procesos con el mismo UUID recibieron idéntica reserva. Con UUID distintos y cinco viajeros por compra, solo uno pudo ocupar tres de los cuatro dobles. Un fallo simulado de inserción en la tabla auxiliar revirtió la ocupación. GetYourGuide reflejó las plazas restantes.
- 357 comprobaciones sumando ejecuciones con preparación compartida. Disponibilidad 20, inventario y compras 94, avisos 35, OCTO lectura 39 y reservas 72, migración 11, vínculos 18, monitor 28 y laboratorio 40. PHPUnit 162 pruebas y 327 aserciones. Panel de 320 a 1280 px sin desbordamiento horizontal.

Pendientes la prueba con un distribuidor OCTO real y las autorizaciones específicas de cada marketplace. La etiqueta de Viator del simulador sigue siendo interna.
