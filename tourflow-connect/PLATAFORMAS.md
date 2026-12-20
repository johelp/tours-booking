# Conexiones de proveedor · Connect 0.20.0

[Configurar el proveedor de Viator por instalación](https://github.com/johelp/tours-booking/blob/tourflow/operaciones/RELEVO-VIATOR-0200.md). En staging se empieza en revisión. Para simular reservas activar el perfil de pruebas.

[Vincular cada hora de Viator a una salida local](https://github.com/johelp/tours-booking/blob/tourflow/operaciones/RELEVO-VIATOR-0190.md). Consultas de laboratorio por hora con start_time.

[Guía del catálogo CSV de Viator](https://github.com/johelp/tours-booking/blob/tourflow/operaciones/RELEVO-VIATOR-0180.md). Solo referencia local, sin sincronización con el proveedor.

[Cambios OCTO, grupos privados, horario abierto y diagnóstico móvil](https://github.com/johelp/tours-booking/blob/tourflow/operaciones/RELEVO-CONNECT-0170.md). Las modalidades se activan por producto.
## OCTO y Viator

[Guía de consulta OCTO y preparación de Viator](https://github.com/johelp/tours-booking/blob/tourflow/operaciones/RELEVO-OCTO-0130.md). OCTO se activa por separado, con token Bearer propio. Por defecto permite consultar catálogo y disponibilidad. Para habilitar [reservas OCTO](https://github.com/johelp/tours-booking/blob/tourflow/operaciones/RELEVO-OCTO-0140.md) en el sitio desechable se requiere TFC_OCTO_BOOKINGS en true y DB 1.50.0. Viator sigue pendiente de admisión.
## GetYourGuide · Piloto de reservas por persona

Usar solo el [WordPress desechable del laboratorio](SANDBOX.md) con TourFlow 5.13.31 DB 1.50.0. Configurar Europe/Madrid y enlaces permanentes. En /gestor → Canales vincular cada horario a GetYourGuide con producto KAYAK-DOBLE, opciones distintas, un mismo tour por persona, aforo finito y el mismo lote de dobles. Activar después en wp-config.php además de TOURFLOW_CONNECT_LAB.

```php
define('TFC_GYG_USER', getenv('TFC_GYG_USER'));
define('TFC_GYG_PASSWORD', getenv('TFC_GYG_PASSWORD'));
define('TFC_GYG_PRODUCTS', ['KAYAK-DOBLE']);
define('TFC_GYG_TEST', true);
// Opcional, habilita escrituras en el inventario de ensayo.
define('TFC_GYG_HOLDS', true);
// Requiere las dos opciones anteriores. Solo datos ficticios.
define('TFC_GYG_BOOKINGS', true);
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
2. POST /1/reserve/ y /1/cancel-reservation/ probados localmente. Retención de 60 minutos UTC con material compartido y liberación al cancelar o caducar. Los reintentos idénticos mantienen referencia y vencimiento. Para el piloto se exige al menos un adulto, una línea por categoría, ADULT, CHILD o INFANT según el tour. No se admiten grupos. Un carrito pendiente con cantidades distintas no reemplaza al original. El plazo del pago directo se conserva.
3. POST /1/book/ confirma la misma fila, conserva el material y genera un código QR_CODE por plaza. Devuelve los mismos tickets al repetir. POST /1/cancel-booking/ valida producto, referencia de GetYourGuide y referencia de compra. Rechaza compras utilizadas, pasadas o ya canceladas. Para cambios se crea un nuevo carrito con la misma referencia de GetYourGuide y otra hora o cantidad, se confirma y luego se cancela la compra antigua. Es necesario disponer de cupo para ambas durante el cambio. Sin gestión de extras ni escaneo de tickets externos.
4. POST /1/notify-availability-update probado con receptor simulado. Ver configuración de avisos al final. No se ha realizado ningún envío al proveedor.
5. Completar modalidades, validar en el portal y registrar los casos de certificación. [Documentación de disponibilidad](https://integrator.getyourguide.com/documentation/supplier_endpoints#operation/get-get-availabilities).

## Viator y Tripadvisor

[Viator · Prerequisites](https://docs.viator.com/supplier-api/technical/#section/Prerequisites) exige operadores registrados en Viator que usen el sistema, evaluación técnica y aprobación formal. Confirmar elegibilidad antes de desarrollar. Aclarar si Tripadvisor distribuye las mismas ventas mediante Viator para evitar duplicados.

## Criterio de avance

1. Registrar versión, fuente, ejemplo anonimizado de petición y respuesta para cada operación. No incluir secretos ni datos personales. Validar en un simulador local antes de exponer un adaptador independiente del laboratorio.
2. Ensayar una venta oficial de prueba, reenvío, cancelación, expiración e indisponibilidad concurrente. Documentar ID de caso y resultado anonimizado por canal. Mantener el cobro externo separado de transferencias y pasarelas directas.
3. Tras cada cambio de reserva o de material, recalcular todos los productos y franjas afectados, incluidos alquileres de otros tours y el tiempo de preparación. Publicar cupo absoluto según lo que acepte cada canal. Mantener el último estado aceptado y diferenciar una observación manual de una respuesta del proveedor.
4. Sincronizar en producción solo tras autorización y pruebas del proveedor. Bókun es opcional. RocRoi y Civitatis quedan pendientes de comprobar acceso técnico.

## Actualización desde 0.10.0

Dejar vencer o cancelar los carritos de prueba anteriores antes de actualizar. Se crea la tabla local tfc_gyg_sales al iniciar el nuevo circuito. Los carritos antiguos carecen de su registro asociado. El piloto guarda el contacto principal, nombres facilitados y comentarios en la reserva. En la tabla auxiliar conserva horario, identificadores, tickets y bruto en unidades menores. Solo traslada el bruto al total del núcleo si ambas monedas son EUR. No registra ingresos en pasarelas ni envía correos de confirmación. Vaciar el sitio desechable tras las pruebas. No exponer tickets ni datos personales en registros.

## Avisos de cupo en el laboratorio

Activación opcional e independiente. Requiere TFC_GYG_TEST y TFC_GYG_PRODUCTS. Usar un WordPress desechable por operador. El servidor de producción del contrato está excluido. No activar salidas a la red hasta que GetYourGuide confirme el host y entregue las credenciales de ensayo para esa dirección.

```php
define('TFC_GYG_NOTIFY', true);
define('TFC_GYG_NOTIFY_DAYS', 7);
define('TFC_GYG_HIGH_DEMAND', ['KAYAK-DOBLE']);
define('TFC_GYG_TEST_BASE', getenv('TFC_GYG_TEST_BASE'));
define('TFC_GYG_OUT_USER', getenv('TFC_GYG_OUT_USER'));
define('TFC_GYG_OUT_PASSWORD', getenv('TFC_GYG_OUT_PASSWORD'));
```

La base debe ser el origen HTTPS de pruebas autorizado bajo getyourguide.com, sin ruta. Se añade /1/notify-availability-update sin barra final. No reutilizar la contraseña de entrada. Sin destino válido el proceso observa cambios y conserva los avisos pendientes sin enviarlos. Configurar el destino correcto antes de empezar el ensayo oficial. Quitar TFC_GYG_NOTIFY detiene el proceso al siguiente init y conserva la cola de ese sitio.

En /gestor → Canales se muestran última revisión, número de horarios pendientes, última aceptación y espera. Ante rechazo definitivo, revisar producto, autorización y datos antes de usar **Reanudar tras corregir** con un administrador. No confundir aceptación HTTP 202 con publicación verificada. Nunca entregar el acceso de WordPress al canal.

WP-Cron intenta ejecutar tfc_gyg_notify_tick cada minuto. En sitios con poco tráfico hace falta un cron del servidor. Se comparan observaciones consecutivas del cupo absoluto de cada horario. Se inicia con una lectura local sin publicar catálogo. No hay un envío por cada escritura. Una ocupación que se cree y cancele entre dos lecturas no produce cambios visibles. Las actividades de fecha fija usan su propio día. El resto usa una ventana desde hoy de 1 a 60 días, por defecto 7. Las consultas ordinarias del canal siguen cubriendo los demás cambios y fechas.

Se avisa al agotarse o reabrir, y al cambiar a menos de siete plazas en productos marcados de alta demanda dentro de los 60 días siguientes. Si aumentan las plazas ocupadas por GetYourGuide en ese mismo producto y hora, se omite la reducción. Las demás franjas que compartan material se recalculan por separado. Sincronizar cambios mixtos del mismo horario entre dos lecturas puede depender de la consulta del canal.
