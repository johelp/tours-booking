# Conexiones de proveedor · Connect 0.10.0

## GetYourGuide · Piloto de disponibilidad

Usar solo el [WordPress desechable del laboratorio](SANDBOX.md) con TourFlow 5.13.29 DB 1.49.0. Configurar Europe/Madrid y enlaces permanentes. En /gestor → Canales vincular cada horario a GetYourGuide con producto KAYAK-DOBLE, opciones distintas, un mismo tour por persona, aforo finito y el mismo lote de dobles. Activar después en wp-config.php además de TOURFLOW_CONNECT_LAB.

```php
define('TFC_GYG_USER', getenv('TFC_GYG_USER'));
define('TFC_GYG_PASSWORD', getenv('TFC_GYG_PASSWORD'));
define('TFC_GYG_PRODUCTS', ['KAYAK-DOBLE']);
define('TFC_GYG_TEST', true);
// Opcional, habilita escrituras en el inventario de ensayo.
define('TFC_GYG_HOLDS', true);
```

Crear secretos exclusivos de ensayo en el servidor. Usar un usuario sin dos puntos y una contraseña aleatoria. No reutilizar WordPress, el acceso al portal ni las credenciales de salida que asignará GetYourGuide. Evitar guardar cabeceras en registros. Desactivar TFC_GYG_TEST para retirar la ruta.

### Formulario Test Configuration

- System Type → confirmar con GetYourGuide si admite una integración independiente por cliente. Reservation System corresponde al software para múltiples operadores. Custom system for a single supplier solo si aprueban esa clasificación para la instalación. El piloto es **Time point for Individuals**. Cinco personas compran cinco plazas aunque ocupen tres kayaks. Las cuatro casillas aparecen marcadas en la captura. El [contrato multicliente](https://integrator.getyourguide.com/documentation/overview) exige también grupos y periodos de apertura, pendientes de implementación.
- Username y Password → valores de los dos secretos de entrada anteriores. Introducirlos solo en el portal oficial.
- Host → dominio público de pruebas sin protocolo ni ruta, por ejemplo sandbox.tudominio.es. Port → 443. Path propuesto → `/wp-json/tourflow-gyg` para WordPress en raíz si el portal añade `/1/get-availabilities/`. Verificar la URL compuesta antes de enviar.
- Comprobar HTTPS real, reenvío de Authorization a PHP, ausencia de caché, redirecciones y barreras de inicio de sesión. Probar desde fuera con y sin credenciales. Esperar JSON con data.availabilities o errorCode AUTHORIZATION_FAILURE, ambos HTTP 200. Nunca compartir rutas privadas /lab. La captura por sí sola no acredita conectividad.
- Cada cliente tiene su propio WordPress, cuenta de proveedor, productos y stock. Separar las cuentas comerciales de las credenciales técnicas del integrador. Confirmar con GetYourGuide si permite un host y secretos por instalación. No distribuir credenciales comunes entre clientes. El piloto conecta un único sitio, sin servidor central.

Ejemplo de comprobación de lectura sobre una fecha futura de verano en Madrid. Reemplazar dominio y fecha. curl pide la contraseña de forma interactiva.

```sh
curl --user "$TFC_GYG_USER" --get 'https://sandbox.tudominio.es/wp-json/tourflow-gyg/1/get-availabilities/' \
  --data-urlencode 'productId=KAYAK-DOBLE' \
  --data-urlencode 'fromDateTime=2027-07-01T00:00:00+02:00' \
  --data-urlencode 'toDateTime=2027-07-01T23:59:59+02:00'
```

### Secuencia de integración

1. GET /1/get-availabilities/ implementado localmente para horarios fijos y plazas individuales. Fechas locales inclusivas con desplazamiento, máximo 366 días. Sin Price over API. Un producto desconocido genera INVALID_PRODUCT y puede desactivar la opción. Un vínculo autorizado incompleto genera INTERNAL_SYSTEM_FAILURE. Comprobar tiempos bajo carga antes de homologar.
2. POST /1/reserve/ y /1/cancel-reservation/ probados localmente. Retención de 60 minutos UTC con material compartido y liberación al cancelar o caducar. Los reintentos idénticos mantienen referencia y vencimiento. Para el piloto se exige al menos un adulto, una línea por categoría, ADULT, CHILD o INFANT según el tour. No se admiten modificaciones con la misma referencia ni grupos. El plazo del pago directo se conserva.
3. POST /1/book/ y /1/cancel-booking/ pendientes. Confirmar la retención existente mediante confirm. El book interno crea otra venta. Guardar referencias, tickets y respuesta para reintentos idénticos. Distinguir modificaciones con la misma referencia GYG y cancelación de la venta anterior.
4. POST /1/notify-availability-update saliente pendiente. Cola persistente, 202 aceptado, espera ante 429. Enviar cambios relevantes de cupo, cierres y reaperturas, sin reflejar a GYG sus propias reducciones.
5. Completar modalidades, validar en el portal y registrar los casos de certificación. [Documentación de disponibilidad](https://integrator.getyourguide.com/documentation/supplier_endpoints#operation/get-get-availabilities).

## Viator y Tripadvisor

[Viator · Prerequisites](https://docs.viator.com/supplier-api/technical/#section/Prerequisites) exige operadores registrados en Viator que usen el sistema, evaluación técnica y aprobación formal. Confirmar elegibilidad antes de desarrollar. Aclarar si Tripadvisor distribuye las mismas ventas mediante Viator para evitar duplicados.

## Criterio de avance

1. Registrar versión, fuente, ejemplo anonimizado de petición y respuesta para cada operación. No incluir secretos ni datos personales. Validar en un simulador local antes de exponer un adaptador independiente del laboratorio.
2. Ensayar una venta oficial de prueba, reenvío, cancelación, expiración e indisponibilidad concurrente. Documentar ID de caso y resultado anonimizado por canal. Mantener el cobro externo separado de transferencias y pasarelas directas.
3. Tras cada cambio de reserva o de material, recalcular todos los productos y franjas afectados, incluidos alquileres de otros tours y el tiempo de preparación. Publicar cupo absoluto según lo que acepte cada canal. Mantener el último estado aceptado y diferenciar una observación manual de una respuesta del proveedor.
4. Sincronizar en producción solo tras autorización y pruebas del proveedor. Bókun es opcional. RocRoi y Civitatis quedan pendientes de comprobar acceso técnico.
