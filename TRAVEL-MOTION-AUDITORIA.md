# Travel Motion · Compatibilidad de TourFlow con Astro

**[RC3 · Estado y pruebas del plugin](RELEVO-RC3.md)** · [Contrato de reservas para webs y aplicaciones](API-RESERVAS-RC3.md). La guía de RC2 se conserva como historial.


**[Relevo RC2 · Travel Motion y siguiente prioridad de marketplaces](RELEVO-RC2.md)** · Candidata aislada para pruebas. El desarrollo de la candidata no autoriza cambios en producción.


**Actualización** · [Estado verificado sobre 5.13.66 y candidata de pruebas](ESTADO-66.md). Los resultados de la auditoría anterior se conservan como referencia histórica.

**Decisión previa a la oferta.** Se puede preparar la ficha de Baqueira y recibir consultas. Aplazar la venta online hasta verificar las variantes de habitación, el cupo y el pago. Para una sola salida, mantener el hotel y la presentación en Astro. Concentrar los cambios del núcleo en reservas, datos de pasajeros y cobros.

## Evidencia y límites

Las líneas citadas corresponden al [ZIP Pro Max 5.13.60](https://github.com/johelp/tourflow-builds/releases/tag/v5.13.60-pro_max), DB 1.47.0 y al satélite Redsys 0.1.2 de e8148e2. Se contrastó con [operaciones 4d6e333](https://github.com/johelp/tours-booking/tree/4d6e333), 5.13.28, DB 1.48.0. El árbol PHP de e8148e2 declara 5.13.21 y no reproduce por sí solo el ZIP. No mezclar sus versiones por orden numérico. Ver [paquetes y procedencia](PAQUETES-60.md).

La release descargable es 5.13.60. El adjunto indicado como 5.13.66 excedió el límite de transferencia. No se verificó su contenido. Tampoco se dispuso del sitio Astro, PROPUESTA.md o su mock. Los contratos propuestos son provisionales.

Pruebas REST internas en WordPress 6.8.3, MariaDB 11.8.9, PHP 8.4, datos ficticios, correo y HTTP externo bloqueados. No se conectaron bancos ni se ensayó la interfaz de Travel Motion.

| Prueba | Resultado |
|---|---|
| GET /config y /tours/{id} bajo /wp-json/amir/v1 | 200 con EUR, fecha fija, galería, extras, precios y exigencia de nombres |
| POST /bookings/quote con fixed_options e ID inexistente | 422 en 5.13.60. En 5.13.28 el motor no implementa variantes y una prueba por persona ignoró el ID |
| Doble, 2 viajeros, variante a 1.180 € | Extras de 88 × 2, 200 fijo y 40 × 2. Total 1.636 €, señal de ejemplo del 30 % de 490,80 € y saldo de 1.145,20 € |
| Cuádruple, 4 viajeros, variante a 1.358 € | Mismos extras para dos usuarios, 456 €. Total 1.814 €, señal 544,20 € y saldo 1.269,80 € |
| POST /bookings con dos nombres válidos y exigencia activada | 422 pidiendo los dos nombres. El controlador no los pasa al motor |
| Sin exigencia de nombres y con requires_payment=false | 500 al inicializar la pasarela deshabilitada para el ensayo. El parámetro no selecciona transferencia |

Las dos variantes y el rechazo se reprodujeron en el original y en RC1. La clasificación de los extras es ilustrativa. Las estimaciones incluyen desarrollo y pruebas locales por una persona. S hasta 1 jornada, M de 2 a 4, L de 5 a 10. Son orientativas, sin esperas de terceros ni recuperación de versiones. Para Caliafarm, Visit Sicily y Amir, conservar contratos existentes y activar cambios comerciales por sitio y tour, con valores predeterminados desactivados.

## P1 · Transferencia y conciliación manual

**Estado parcial. Riesgo alto.** En `includes/api/class-booking-controller.php:143–258,1138`, requires_payment es una salida de determinadas ramas. Un tour normal de pago genera pending e intenta la pasarela del sitio. El cobro diferido de proveedor produce pending_provider_approval, la solicitud de fecha date_requested y el total gratuito puede quedar confirmed. No reutilizar esos flujos para simular una transferencia.

- **Cupo y vencimiento.** `includes/core/class-availability-engine.php:65–86,335–402` y `class-booking-manager.php:211` cuentan pending y confirmed. Aunque confirm() admite awaiting_payment, este estado no garantiza cupo en esas consultas. `includes/core/class-pending-expiry.php:30–107` solo procesa pending. El plazo ordinario es 15 minutos y la gracia predeterminada de 360 minutos se aplica tras un fallo de pago. No ampliar estos plazos globalmente.
- **Imputación.** En `includes/admin/class-bookings-page.php:508–518,894–936`, «Cargar pago manual» guarda una referencia, fija manual y llama a confirm(). El manejador anuncia éxito sin comprobar el resultado. «Marcar saldo cobrado» guarda balance_paid_at sin enviar correo y existe envío manual del enlace de saldo. No hay un historial de abonos arbitrarios con importe, fecha y nota. `includes/core/class-booking-manager.php:946–1005` distingue confirmación y saldo. Una segunda llamada a confirm() sobre una reserva con depósito puede marcar el saldo. Nunca invocarla por cada abono.
- **Correos.** `includes/emails/class-email-dispatcher.php:13–66,1140` contempla confirmación con acceso al PDF, avisos de proveedor, solicitudes, fallo y saldo por evento. Faltan instrucciones bancarias y recibo por cada ingreso manual. Verificar que la plantilla activa del sitio conserva el enlace al voucher.

**Mínimo propuesto.** Incorporar a POST /bookings un selector opcional `payment_method: "bank_transfer"` autorizado en servidor solo para tours directos habilitados. Omitirlo mantiene la pasarela actual. Reutilizar la creación transaccional y pending. Persistir método y fecha límite al reservar. Ampliar PendingExpiry para respetar esa fecha antes de liberar cupo y cupón, sin vencer transferencias con el temporizador de tarjeta. Programar ejecución periódica fiable y revisar también al reservar. Excluir las transferencias vigentes de la liberación por email de PendingExpiry::release_for_customer() (línea 125, invocada por el carrito al reintentar). Evitar doble cobro mediante init-payment o un enlace online mientras siga abierta la transferencia.

Respuesta 201 de ejemplo, con importes en EUR y referencia ficticia. La fecha límite debe enviarse en ISO 8601 con zona horaria. El sitio ramifica por método y estado, evitando interpretar «sin pasarela» como «gratis».

```json
{
  "success": true, "booking_id": 123, "booking_ref": "TM-DEMO",
  "status": "pending", "payment_method": "bank_transfer",
  "payment_status": "unpaid", "currency": "EUR",
  "total_mxn": 1180, "amount_due_now": 354,
  "transfer": {
    "holder": "Titular de ejemplo", "bank": "Banco de ejemplo",
    "iban": "<IBAN del sitio>", "reference": "TM-DEMO",
    "expires_at": "2027-11-15T18:00:00+01:00"
  }
}
```

Configurar titular, banco, IBAN y plazo por sitio con permisos administrativos. Compartir los datos solo en la reserva autorizada y el correo correspondiente. En `booking.ts` adaptar la respuesta y en `BookingPanel.tsx` mostrar concepto, importe y fecha límite. Nunca confirmar una transferencia desde el navegador.

| Incremento | Esfuerzo | Criterio de aceptación |
|---|---|---|
| Alta, instrucciones, vencimiento y señal exacta seguida de saldo exacto | L | Una reserva reduce cupo inmediatamente y envía instrucciones. Un ingreso verificado confirma una vez, envía voucher y permite registrar el saldo. Sin ingreso, vence a payment_expired y recupera cupo. Una referencia repetida no confirma dos veces |
| Varios ingresos libres, incluidos pagos inferiores a la señal | M–L adicional | Registrar en céntimos importe, moneda, fecha, referencia única, operador y nota. Sumar bajo bloqueo. Con señal de 354 €, 100 + 254 confirman una sola vez. Los 826 restantes dejan payment_status=paid y status=confirmed. Evitar sobrepagos y revisar manualmente ingresos tardíos o parciales al vencer |
| «Ya he pagado» en la página verificada | S–M opcional | Con token de reserva, avisar una vez al equipo sin cambiar cupo, plazo ni estado. Ambos alias del shortcode están en includes/core/class-plugin.php:153,169 |
| Justificante privado | M adicional, aplazar | Acceso restringido, límites de tipo/tamaño, caducidad y eliminación. Evitar adjuntos públicos |

Si se exige la conciliación completa, los dos primeros incrementos forman el alcance. Para el piloto de dos pagos exactos también deben registrarse importes, fecha, nota y referencia y comprobarse el resultado de confirm(). No prometer fraccionamiento libre en ese piloto.

## P2 · Hotel informativo dentro del viaje

**Criterio confirmado por Travel Motion.** El producto es una salida de esquí. La operadora informa sobre el hotel que presta el servicio. Se excluyen TourFlow Rooms, el inventario hotelero, los calendarios de habitaciones, la venta por noche y la gestión de entradas y salidas. La gestión directa de alojamiento de Caliafarm queda intacta.

Doble y cuádruple son modalidades comerciales del paquete. Si la operadora configura option_stock, indica cuántas reservas de esa modalidad acepta para la salida. max_capacity limita viajeros. Ninguno consulta habitaciones libres en el hotel. No vincular la ficha editorial a precios, disponibilidad ni reservas de Rooms. Cambiar una foto o el régimen debe conservar los IDs de las modalidades ya vendidas.

**Edición recomendada para pruebas: Pro.** Se repitieron las dos cotizaciones de la tabla anterior en Pro RC1 sin los directorios rooms ni cart y dieron los mismos totales. Pro expone /config y los mismos bloqueos del checkout. Lite carece de esa ruta. Pro Max no es necesario por el hotel.

**S, riesgo bajo.** El detalle en `includes/api/class-tours-controller.php:390–427` devuelve description, gallery_images y detail_facts. El listado incluye cover_image y gallery_images. El editor convierte los adjuntos en URLs en `includes/cpt/class-tour-post-type.php:2340–2349`. Pueden cargarse nombre, estrellas y régimen como datos destacados y el texto en la descripción. La galería es del viaje completo y no distingue fotos del hotel.

Para esta salida mantener las 3–6 fotos y la ficha editorial en Astro, asociadas al tour. Si la operadora necesita editarlas desde TourFlow, añadir un único metadato localizado por tour y exponer en el detalle `hotel: {name, stars, board, description, images: string[]}` (M). Evitar ordenar fotos por convención o interpretar texto libre. Aceptación: cambiar de hotel sin alterar la portada, precios o disponibilidad. Omitir el bloque cuando esté vacío.

## P3 · Contenido y edición

**Ya disponible.** GET /tours/{id}?lang=es, controlador anterior y `includes/core/class-languages.php`, métodos itinerary_stops, detail_facts y faq_items. Forma relevante del detalle, abreviada:

```ts
type TourContent = {
  description: string; what_to_expect: string; itinerary: string;
  highlights: string[]; includes: string[]; excludes: string[];
  itinerary_stops: {title:string; desc:string; image_url:string; is_start:boolean}[];
  detail_facts: {icon:string; label:string; value:string}[];
  faq_items: {question:string; answer:string}[];
  gallery_images: string[]; fixed_date: string | null;
  require_participant_names: boolean; min_passengers: number;
}
```

Tratar textos ausentes como vacíos en el adaptador. Para el 4–8 de diciembre, fixed_date fija la salida del día 4. Representar la duración y el día 8 en el itinerario. No inferir disponibilidad hotelera por noche. El detalle se almacena temporalmente hasta 10 minutos. Comprobar invalidación tras editar.

- **S, riesgo bajo.** Usar excludes para «no incluye», detail_facts para «qué llevar», what_to_expect o FAQ para notas públicas e iconos en Astro. Los iconos de facts no se asocian a cada línea de includes. No exponer notas internas. No hay cancellation_policy estructurada por tour en este detalle. No confundir los textos globales de /config con las condiciones del viaje. Si hace falta, añadir opcionalmente `what_to_bring: string[]`, `public_notes: string` y `cancellation_text: string` sin cambiar arrays actuales (M). El texto comercial no cambia la lógica de reembolsos.
- **M, riesgo alto de pérdida al editar.** El administrador y /gestor comparten metaboxes. En `includes/panel/class-tours-section.php:186–200,239` el formulario es tfp-tour-form. En `includes/cpt/class-tour-post-type.php:1233,1345,1705,1737` itinerario, preguntas y variantes enlazan el envío a post. Los campos ocultos pueden conservar una copia vieja o llegar vacíos. Vincular cada serializador al formulario contenedor. Diferenciar ausente, JSON inválido y borrado explícito. Rechazar errores antes de escribir.
- **Bloqueo de venta, M–L.** En el mismo archivo, sync_schedules_prices (2552–2666) borra y reinserta precios genéricos. Prueba local del método en RC1 dentro de una transacción revertida: una opción con stock 1 y una reserva confirmada cambió de ID 3 a 4 al repetir su guardado. La reserva siguió en 3 y el recuento en 4 dio cero. Con JSON vacío quedaron cero opciones. Mantener el ID estable, validar pertenencia y actualizar por ID. Retirar sin destruir las variantes vendidas. No reasignar reservas por nombre o precio. Probar concurrencia con la última unidad.

**Aceptación.** En WordPress y /gestor móvil, editar únicamente el título, guardar dos veces y verificar por GET contenido, variantes, ID y cupos. Con una doble vendida y límite 1, otra doble debe rechazarse incluso tras guardar. La cuádruple debe continuar disponible.

## P4 · Pasajeros

**S en API y S en Astro, riesgo medio.** El detalle indica require_participant_names. Existe valor inicial global para tours nuevos (`class-tour-post-type.php:2845`). El motor valida adultos + niños, excluye bebés y guarda JSON (`includes/core/class-booking-manager.php:120–126,356,1886–1920`). Cuenta nombres no vacíos y saneados. El titular debe figurar si viaja. Un niño habilitado necesita nombre. El bebé sigue sujeto a las reglas de edad y aforo.

El carrito pasa participant_names (`includes/cart/class-cart-controller.php:320`). En cambio POST /bookings de 5.13.60 omite el parámetro. Añadir a create_args y a create_booking el mismo array de cadenas, por ejemplo `{"participant_names":["Ana Demo","Leo Demo"]}`. Activar los campos en BookingPanel solo cuando corresponda. La lista existente sirve para operaciones en `includes/core/class-manifest-generator.php` y `includes/panel/class-quick-section.php:900`.

Aceptar 1 adulto, 1 niño y 1 bebé con dos nombres. Rechazar uno solo si son obligatorios. Verificar ambos nombres en PDF y panel. Para nivel y talla, usar inicialmente special_requests con líneas numeradas, sin datos personales innecesarios. No prometer que las notas aparezcan en el manifiesto. Si se necesitan filtros o tallas individuales, extender el mismo formulario con datos opcionales asociados a cada posición (M, riesgo de privacidad medio). Evitar fechas de nacimiento si basta un rango de edad.

## P5 · Clases y suplemento

| Necesidad | Mínimo y aceptación | Coste y riesgo |
|---|---|---|
| 7 plazas con profesor | En una clase independiente fijar max_capacity=6. El séptimo cliente debe quedar fuera. No reducir el cupo del viaje si la clase es solo un extra. No se encontró Departures en este ZIP. Las reglas de calendario se ignoran con fixed_date (includes/core/class-availability-engine.php, método check) | S, bajo en clase separada |
| Tres alumnos del mismo nivel | min_passengers se aplica a una reserva, incluidos bebés. No agrega viajeros de reservas distintas (class-booking-manager.php:105,1871). Revisar niveles y confirmar grupos manualmente con tres compatibles. No bloquear al primer alumno individual | S manual, L si se automatiza |
| Habitación individual | Si sustituye a doble/cuádruple, crear otra opción con el precio total y stock propios tras resolver los ID. Extra flat solo para un suplemento único compatible con la base y sin inventario independiente. Aceptar una única imputación | S de configuración, medio por cupo |
| Material | Notas por viajero y revisión manual de tallas antes de confirmar. Un extra por unidad representa precio, no prueba que exista stock por talla | S, bajo |

## P6 · Contrato y moneda

- **Moneda y redondeo, S en Astro.** /config.currency da EUR en Pro y Pro Max. En Lite esa ruta no se registró. Los sufijos _mxn representan importes en la moneda base. No convertirlos otra vez. El formato PHP observado es €1,180.00 EUR. Para el español usar Intl.NumberFormat con es-ES y EUR. Mantener los campos históricos y mapear price, total, currency, deposit y remaining en booking.ts. Si se añaden alias públicos, deben ser aditivos y coincidir con los campos originales (S–M, riesgo bajo).
- **Cobro, M de validación, riesgo alto.** `includes/payments/class-stripe-gateway.php:32–63` usa moneda configurada y redondea a céntimos. En Redsys 0.1.2 revisar `includes/class-rftf-currency.php` y `class-rftf-gateway.php`, EUR=978. Para 490,80 € se esperan 49080 unidades menores. Stripe usa payment_intent_id en confirm-payment. Redsys usa formulario de redirección y notificación a /wp-json/redsys-for-tourflow/v1/notify. La vuelta del navegador no acredita el ingreso. Probar en sandboxes pago, rechazo, reintento, aviso duplicado, saldo y devolución. No se verificaron pagos externos.
- **Opciones, S de adaptación más corrección P3.** En GET /tours/{id}, tomar prices[].id donde person_type sea option. Enviar el mismo option_id en quote y bookings (`class-booking-controller.php:170,661,1157`). El importe del paquete se cobra una vez. Validar ocupación comercial por separado. El detalle no devuelve option_stock y filtra precios según fecha actual. La cotización comprueba la fecha de viaje y el alta revalida el stock bajo bloqueo (`class-pricing-engine.php:318–369`, `class-booking-manager.php:257–274`). Se cuentan reservas por variante y día, incluso algunos estados que no descuentan aforo general. Un ID obsoleto exige refrescar la ficha. No elegir otra habitación silenciosamente.
- **Extras, S.** Enviar addons como array de {id,qty}. Según `class-pricing-engine.php:147–158`, flat con cantidad positiva cobra una vez. per_unit se limita a adultos más niños. Usar la cantidad de usuarios reales de cada servicio. Si solo dos de cuatro alquilan, enviar 2. Consolidar cada ID y conciliar el desglose antes de pagar. Verificar con el operador qué modalidad corresponde a 88, 200 y 40 €.
- **CORS, S.** En Configuración, habilitar CORS y añadir cada origen de navegador exacto, con https, sin ruta y uno por línea (`includes/admin/class-settings-page.php`, `includes/core/class-cors.php`). Si el navegador llama a WordPress desde el dominio propio y desde una vista previa workers.dev, incluir ambos orígenes reales. Para Worker → WordPress, CORS no se aplica al servidor. En ese caso revisar navegador → Worker. Probar OPTIONS y POST JSON desde cada origen autorizado y verificar que otro origen no reciba permiso. CORS no sustituye autenticación.
- **Otras rutas.** Mantener GET /tours y /tours/{id}. Para /availability/month usar tour_id, year y month. El calendario general no acredita stock de un paquete. POST /groups-inquiry requiere name, email, groupSize y preferredDate (`includes/api/class-contact-controller.php`). Es una consulta sin retención.

## Orden de ejecución recomendado

1. Confirmar si la versión desplegable es 5.13.60 o 5.13.66 y repetir los casos contra la elegida. No aplicar el núcleo de operaciones sobre la base comercial.
2. Corregir la persistencia de variantes y los formularios compartidos. Verificar no regresión en Caliafarm, Visit Sicily y Amir con tours por persona, grupo, sin depósito y con proveedores.
3. Alinear option_id, moneda, extras y nombres. Comparar las respuestas reales y el mock de Astro en modo transferencia. Probar dos reservas concurrentes para el último paquete disponible.
4. Si el primer canal de venta exige transferencia, implementar P1 antes de habilitar reservas. Si se acepta tarjeta sola, validar Redsys en pruebas y ocultar transferencia hasta completarla.
5. Completar la ficha con campos actuales, hotel editorial y clases coordinadas por el equipo. Diferir módulos genéricos, adjuntos, automatización del saldo y lógica de agencia.
