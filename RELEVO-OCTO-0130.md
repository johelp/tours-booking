# Connect 0.13.0 · Viator y compatibilidad OCTO

Rama tourflow/operaciones. Ensayo con TourFlow 5.13.29 y DB 1.49.0 en WordPress desechable. El cambio de prioridad adelanta la compatibilidad con otros distribuidores. Grupos y horarios abiertos de GetYourGuide continúan pendientes. Sin ZIP ni cambios de esquema.

## Decisión por canal

| Vía | Situación | Siguiente comprobación |
|---|---|---|
| Viator | [Requisitos del proveedor](https://docs.viator.com/supplier-api/technical/#section/Prerequisites) verificados. Exige operadores registrados en Viator que usen el sistema, evaluación y aprobación formal. | Identificar operador y autorización. Consultar a Viator antes de iniciar el adaptador. |
| Tripadvisor | No hay un contrato independiente confirmado para este operador. | Preguntar si la distribución pasa por Viator y cómo reconocer una misma venta para evitar duplicados. |
| OCTO | [Estándar abierto de conectividad](https://github.com/octotravel/openapi/blob/2f2c3a01f96667109602169c6a5cdf78ca7ab033/OCTO-API.yaml). Catálogo y lectura de disponibilidad probados localmente. | Confirmar con cada distribuidor si consume OCTO como comprador, versión, capacidades y condiciones comerciales. |
| GetYourGuide | [Seis operaciones ensayadas](RELEVO-GYG-0120.md) en el piloto de plazas individuales con horario fijo. | Pruebas oficiales, grupos, periodos y registro técnico por instalación. |

OCTO es un formato común. No aporta tráfico por sí mismo ni acredita conectividad con Viator, Civitatis, RocRoi u otro distribuidor. Se mantiene una instalación por cliente. El laboratorio permite una sola credencial OCTO de ensayo por instalación. Antes de probar con más distribuidores hay que separar permisos, tokens, límites y trazabilidad por destinatario.

## Viator · Preparación de la solicitud

1. Confirmar que el operador ya registrado utiliza TourFlow, identificar su cuenta y una actividad con horario y cupo. Una web informativa por sí sola no acredita el registro. [Alta de proveedores](https://supplier.viator.com/sign-up-info).
2. Obtener autorización del operador para presentarlo. Completar el borrador inferior. No enviar secretos ni datos de viajeros.
3. Pedir a [integraciones de Viator](https://docs.viator.com/supplier-api/technical/#tag/Contact-us) evaluación, alcance, versiones JSON, condiciones para dominios independientes y acceso a pruebas. Las nuevas integraciones utilizan JSON. Confirmar el alcance de disponibilidad y precios v2, opciones, retención de precio y plazas, compra, cambios, anulaciones y avisos.
4. Tras la admisión, seguir el [proceso oficial](https://docs.viator.com/supplier-api/technical/#tag/Implementation-approach). Viator prepara el entorno y los vínculos de productos para certificación. El host https://toursgds.sandbox.viator.com corresponde a llamadas hacia Viator. No usarlo como dominio de TourFlow. La etiqueta Viator del simulador /lab sigue siendo interna.

### Borrador sin enviar

**To** SupplierAPI@viator.com

**Subject** TourFlow reservation system — eligibility and sandbox onboarding

Hello Viator API Integrations team,

We develop TourFlow, a WordPress reservation system for tours and equipment rentals. Each operator uses a separate installation, domain and supplier account. We would like to confirm eligibility for a direct Reservation System API integration.

Our proposed pilot is [operator name and public Viator listing, once authorized]. The activity has fixed start times, per-person pricing and equipment shared across departures and rentals.

Could you confirm the enrollment requirements, whether each installation can have its own endpoint and credentials, the required JSON operations and versions, and the process for sandbox mapping and certification? We would also like to understand how bookings distributed through Tripadvisor are identified.

Thank you,
[Name and company]

## OCTO · Prueba de lectura

Activar únicamente en un sitio de ensayo con WP_ENVIRONMENT_TYPE local, development o staging y TOURFLOW_CONNECT_LAB en true. No depende de activar GetYourGuide. Configurar enlaces permanentes y HTTPS. Usar un token aleatorio exclusivo de al menos 32 caracteres, fuera del repositorio.

```php
define('TFC_OCTO_TEST', true);
define('TFC_OCTO_TOKEN', getenv('TFC_OCTO_TOKEN'));
define('TFC_OCTO_SUPPLIER', 'operador-demo');
define('TFC_OCTO_PRODUCTS', ['KAYAK-DOBLE']);
```

En /gestor → Canales elegir OCTO · Consulta. Crear un vínculo por horario con el mismo producto, tour y lote de dobles y distintos códigos internos de opción. Solo se exponen productos autorizados y el nombre del sitio. Cada producto ofrece una opción DEFAULT y una unidad adult por viajero. El piloto utiliza texto español, edad de 18 a 99 años respetando un mínimo de actividad superior, y corte al inicio de la salida. Son supuestos de ensayo, no condiciones comerciales verificadas. No se ofrecen precios, extras, reservas, tickets ni cancelaciones OCTO.

La URL base es /wp-json/tourflow-octo/v1 con Authorization Bearer. Si el servidor elimina la cabecera habrá que revisar el proxy. No colocar el token en la URL.

| Método | Ruta | Uso |
|---|---|---|
| GET | /supplier | Identidad del operador |
| GET | /products | Catálogo permitido |
| GET | /products/{id} | Opción y horarios del producto |
| POST | /availability/calendar | Mejor cupo de una salida por día, sin sumar horarios que comparten material |
| POST | /availability | Plazas por hora, día, intervalo o identificadores de salida |

Ejemplo para una fecha futura con tres viajeros. Admite intervalos inclusivos de hasta 31 días. Una consulta con availabilityIds debe omitir las fechas.

```json
{"productId":"KAYAK-DOBLE","optionId":"DEFAULT","localDate":"2027-07-01","units":[{"id":"adult","quantity":3}]}
```

El calendario resume el máximo disponible para una salida. Para decidir si una petición cabe, consultar su horario concreto. La disponibilidad puede cambiar hasta reservar. Las rutas no autorizan escrituras. La limpieza normal de retenciones vencidas del núcleo puede ejecutarse durante las lecturas.

## Evidencia local y reproducción

En la instalación local desechable de [las pruebas anteriores](RELEVO-GYG-0120.md), sin vínculos ni material previos, usar PHP 8.4 y Python con PyYAML y jsonschema. El comprobador verifica la suma del YAML antes de interpretarlo.

```bash
set -eo pipefail
export TF_TEST_DISPOSABLE=yes
export WP_ROOT="${WP_ROOT:?Indica un WordPress local desechable}"
spec=$(mktemp)
curl -fsSL https://raw.githubusercontent.com/octotravel/openapi/2f2c3a01f96667109602169c6a5cdf78ca7ab033/OCTO-API.yaml -o "$spec"
TF_TEST_OCTO=yes php8.4 tests/connect-inventory.php | python tests/check-octo-contract.py "$spec"
```

En el ensayo de cuatro dobles ambos lectores devolvieron 8/8/8 plazas. Al retener cinco viajeros en un canal simulado devolvieron 2/2/8. Se rechazó la disponibilidad para tres viajeros en la primera salida hasta cancelar la retención. Se comprobó HTTPS simulado, autorización, límites de fecha, producto ajeno, identificadores, aislamiento y rechazo de escrituras.

El contrato OCTO 1.0 validó 13 cuerpos de respuesta en cinco rutas. El rechazo de producto desconocido se prueba por separado porque el esquema de detalle solo define éxito. No equivale a certificación ni a una prueba en la plataforma de un distribuidor. Regresión de 283 comprobaciones WordPress sumando ejecuciones con preparación compartida, 162 pruebas PHPUnit y 327 aserciones. Panel sin desbordamiento de 320 a 1280 píxeles.
