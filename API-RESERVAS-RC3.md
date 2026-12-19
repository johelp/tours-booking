# TourFlow · Contrato de reservas para cualquier web

**Versión de pruebas 5.13.66.1-rc3 Pro Max.** Entregar esta guía a quien implemente la web o la aplicación. Confirmar con el administrador que se instaló la candidata. El pago por transferencia se habilita expresamente por sitio y tour desde /gestor/transferencias. El piloto admite EUR y venta directa de tours. Las demás modalidades siguen su flujo habitual.

## Recorrido del cliente

Todas las rutas parten de /wp-json/amir/v1. Usar HTTPS. Los identificadores y las cifras siguientes son ficticios.

1. Consultar GET /config para la moneda y GET /tours/{id} para los datos de la salida. Ofrecer transferencia solo cuando bank_transfer_available sea true, el total sea positivo y se trate de venta directa. Si falta el campo, ocultar esa opción. Las webs eligen el diseño y los contenidos editoriales.
2. Obtener horarios con GET /tours/{id}/schedules y refrescar GET /tours/{id}/prices antes de comprar. En fixed_options usar el id de la fila de tipo option como option_id. En una salida de fecha fija, sold_out y remaining indican el stock de la variante. Un valor null no garantiza plazas libres. Comprobar también la disponibilidad de la salida. El detalle general puede estar cacheado.
3. Enviar POST /bookings/quote con tour_id, schedule_id, date, adults, children, babies, lang, option_id si procede y addons como lista de objetos con id y qty. Cotizar no retiene cupo. Los importes con sufijo _mxn están expresados en la moneda base. No reconvertirlos.
4. Recoger las aceptaciones reales del cliente y los nombres requeridos. Enviar una sola vez POST /bookings con JSON. Omitir payment_method para conservar la pasarela habitual. Ejemplo de transferencia para una opción de dos personas sin extras.

```json
{
  "tour_id": 25, "schedule_id": 14, "date": "2028-02-05",
  "option_id": 92, "adults": 2, "children": 0, "babies": 0,
  "addons": [], "lang": "es", "customer_name": "Persona Demo",
  "customer_email": "demo@example.invalid",
  "participant_names": ["Persona Demo", "Acompañante Demo"],
  "policy_accepted": true, "terms_accepted": true,
  "payment_method": "bank_transfer"
}
```

5. Ante HTTP 201 comprobar primero payment_method. Con bank_transfer, mostrar la referencia, el importe a ingresar y las instrucciones. No abrir una pasarela ni marcar la reserva como confirmada. La respuesta siguiente ilustra una señal del 30 %.

```json
{
  "success": true, "booking_id": 123, "booking_ref": "BK-DEMO",
  "payment_method": "bank_transfer", "status": "pending", "payment_status": "unpaid",
  "requires_payment": true, "currency": "EUR", "total_mxn": 1180,
  "amount_due_now": 354, "instructions_sent": true,
  "transfer": {
    "holder": "Titular de muestra", "bank": "Banco de muestra",
    "iban": "<IBAN configurado>", "reference": "BK-DEMO",
    "expires_at": "2028-02-03T10:00:00+01:00"
  }
}
```

El servidor limita el plazo a la hora local de salida. Sin horario asignado usa el comienzo del día de la actividad. Mostrar expires_at con zona horaria. Si instructions_sent es false, conservar las instrucciones en pantalla y ofrecer contacto con el operador. La reserva ya existe. Incluso cuando es true, el dato solo indica que WordPress aceptó el envío.

6. Consultar GET /bookings/{ref} con el parámetro token del enlace privado o email del titular. El alta no entrega un token. Evitar credenciales en registros, analítica y cachés. No guardar IBAN ni enlaces privados en almacenamiento persistente del navegador. La consulta devuelve payment_status y balance_due para transferencias, sin repetir la cuenta bancaria.

| Estado de reserva | Estado de pago | Mensaje al cliente |
|---|---|---|
| pending | unpaid | Pendiente de ingreso |
| pending | partial | Abono registrado, falta completar la señal. Si venció, contactar con el operador |
| confirmed | partial | Plaza confirmada y saldo restante indicado por balance_due |
| confirmed | paid | Reserva pagada |
| payment_expired | unpaid | Plazo agotado. Consultar disponibilidad antes de reservar otra vez |

Mostrar cualquier cancelación según status aunque existan abonos previos. balance_due expresa lo pendiente del total, no la parte que falta de la señal. El operador registra los ingresos en el gestor. El cliente recibe el enlace privado al voucher al confirmar, si está activado. El QR se genera localmente. La ruta GET /bookings/{ref}/pdf exige autorización y rechaza transferencias pendientes o canceladas.

## Errores y reintentos

- 403 indica autorización insuficiente. Solicitar el enlace correcto sin exponer datos.
- 409 indica una operación incompatible, como iniciar tarjeta para una transferencia o descargar el voucher antes de confirmar.
- 422 requiere revisar los campos y refrescar precio, horario y disponibilidad. La última unidad puede haber sido vendida por otro canal.
- 429 requiere esperar. Ante corte o respuesta incierta, comprobar con el operador si se creó la reserva. El alta pública todavía carece de clave de idempotencia. Desactivar el botón mientras se procesa y evitar reintentos automáticos.
- El navegador nunca acredita abonos. Un error de correo no justifica volver a crear una reserva.
