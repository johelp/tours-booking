# Connect 0.11.0 · Confirmación, tickets y cambios

TourFlow 5.13.29, DB 1.49.0, rama tourflow/operaciones. Solo para un WordPress desechable y datos ficticios. El núcleo permanece igual. No mezclar con la candidata de TravelMotion. [Configuración del piloto](tourflow-connect/PLATAFORMAS.md) · [Carrito y pruebas reproducibles](RELEVO-GYG-0100.md).

## Operación en el sitio de ensayo

1. Finalizar o dejar caducar las retenciones de 0.10.0. Sustituir el satélite y configurar usuario y contraseña de entrada propios de esta instalación. Activar TFC_GYG_TEST, TFC_GYG_HOLDS y TFC_GYG_BOOKINGS con el booleano true. Las compras están desactivadas por defecto.
2. En /gestor → Canales revisar las rutas activas. Configurar enlaces permanentes y HTTPS. Ejecutar reserve con el ejemplo de 0.10.0 y fecha futura. Conservar reservationReference, que identifica la retención.
3. Enviar POST /wp-json/tourflow-gyg/1/book/ con la misma salida y cantidades. Sustituir el marcador y mantener la fecha elegida.

```json
{"data":{"productId":"KAYAK-DOBLE","gygBookingReference":"DEMO-001","reservationReference":"REFERENCIA_DEVUELTA","dateTime":"2027-07-01T09:00:00+02:00","currency":"EUR","bookingItems":[{"category":"ADULT","count":5,"retailPrice":3000}],"travelers":[{"firstName":"Ana","lastName":"Prueba","email":"demo@example.invalid","phoneNumber":"+34 000"}],"comment":""}}
```

4. Debe devolver bookingReference y cinco códigos QR_CODE diferentes aunque solo llegue el titular. Repetir devuelve la misma compra y códigos. Los tickets se guardan bajo la referencia local en tfc_gyg_sales. El escáner de TourFlow aún no valida estos códigos. El cambio de estado y los tickets se escriben en la misma transacción InnoDB. El bruto del ejemplo es 150 EUR, sin anotar cobro directo ni liquidación.
5. Para modificar, repetir reserve y book con dos pasajeros y la misma referencia GYG. Guardar las nuevas referencias. Enviar POST /wp-json/tourflow-gyg/1/cancel-booking/ para la compra anterior.

```json
{"data":{"productId":"KAYAK-DOBLE","gygBookingReference":"DEMO-001","bookingReference":"REFERENCIA_COMPRA_ANTERIOR"}}
```

6. Con cuatro dobles libres al inicio, quedan dos plazas tras confirmar cinco viajeros. La nueva compra ocupa el cuarto doble hasta cancelar la antigua. Después quedan seis plazas y la nueva compra sigue vigente. Si no hay unidades para ambas compras, el cambio no puede garantizarse y se conserva la original. Una segunda anulación devuelve BOOKING_ALREADY_CANCELED.

## Verificación

Ejecutar los comandos de la guía 0.10.0 con ambos paquetes actuales. El ensayo connect-inventory incluye los casos de compra y cancelación. Entorno local con HTTPS simulado y sin tráfico al proveedor.

- 207 comprobaciones WordPress con los ZIP extraídos. Disponibilidad 18, inventario y carrito 94, migración 9, vínculos 18, monitor 28 y laboratorio 40.
- 162 pruebas PHPUnit y 327 aserciones. Dos procesos concurrentes obtuvieron idénticos tickets. Se simuló un fallo al confirmar y se comprobó la reversión de los tickets.
- 65 respuestas y 22 ejemplos oficiales. El validador local exige data en EmptySuccessResponse y comprueba los dos ejemplos ambiguos de grupos contra su rama concreta. Los contratos originales se mantienen sin cambios.
- Chromium sin desbordamiento horizontal con la sección de pruebas abierta a 320, 390, 768, 1024 y 1280 px.

## Pendientes antes de conectar clientes

Los ensayos solo cubren el piloto de plazas individuales con horarios fijos. Faltan notificaciones de cupo, grupos, periodos, pruebas de carga, comprobación externa de HTTPS y autorización de GetYourGuide. Confirmar la admisión de un dominio y credenciales por instalación. No se han enviado datos al portal. Las compras del piloto no incluyen extras, conciliación bancaria, reembolsos, validación de entradas ni entrega de correos. La tabla de ensayo no tiene política de retención para producción.

La siguiente fase es POST /1/notify-availability-update. Publicar cambios selectivos de disponibilidad absoluta mediante cola persistente. Cubrir ventas directas, cierres, cancelaciones, mantenimiento y actividades que comparten lote. Evitar retransmitir las reducciones del propio canal. Separar las claves de salida de las de entrada.

SHA-256 del satélite 0.11.0 `071da85ade40599a1cbf63fdd0653caab830c4a8e18151d4a45747230e490a70`.
