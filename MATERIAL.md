# Material y agenda diaria · TourFlow 5.13.25

## Ensayo de La Herradura

1. En un WordPress de pruebas con tablas InnoDB, instala el núcleo y comprueba la zona horaria. Si utilizas Connect, actualiza también a 0.7.1 antes de vincular material.
2. Crea una salida a las 07:00 con fin a las 10:00, cupo 10, y un alquiler de 09:00 a 11:00. Cada horario debe tener inicio y fin distintos.
3. En **/gestor → Material → Añadir material**, crea «Kayak doble» con 4 unidades, 2 personas por unidad y 30 minutos de preparación posterior. Marca las dos actividades. La foto puede ser una URL HTTPS de la biblioteca de medios. El proveedor vacío indica material propio. Las fechas opcionales de disponibilidad incluyen ambos días.
4. Registra una reserva para tres personas en la salida. Consume dos unidades de 07:00 a 10:30. El alquiler admite como máximo cuatro personas más si la tarifa y el cupo lo permiten. Una actividad que empieza a las 10:30 ya no comparte la ocupación anterior.
5. Bloquea una unidad de 09:00 a 10:00 por mantenimiento. El alquiler admite dos personas. Comprueba el pico diario de tres unidades ocupadas. Quita el bloqueo desde el día afectado y vuelve a comprobar.
6. Abre **Calendario → Ver material** desde el horario para consultar los equipos vinculados. También verás reservas de otras actividades que usan esos equipos. El enlace de vuelta conserva la fecha.

## Cómo se calcula

Cada reserva redondea hacia arriba el total de adultos, niños y bebés dividido entre las personas por unidad. Dos reservas de una persona ocupan dos kayaks dobles. Los equipos vinculados son requisitos simultáneos. Para ofrecer elección entre individual y doble crea actividades separadas en esta versión. Los lotes de distintos proveedores tampoco se suman entre sí.

El motor limita el cupo con el recurso más restrictivo y la ocupación máxima simultánea. El inventario se recalcula a partir de horarios, reservas y bloqueos. Pending, awaiting_payment, confirmed y cancellation_requested ocupan material mientras mantengan esos estados. Revisa las solicitudes de pago sin resolver. Si falta un horario necesario para calcular el stock cercano, se cierra el cupo por precaución.

El calendario mensual suma plazas por horario. Si las franjas se solapan, no interpretes esa suma como unidades independientes. Consulta el día y la hora antes de vender. Para salidas privadas revisa fits_party en la API con el tamaño real del grupo.

## Límites operativos

- Editar reglas, horarios o vínculos recalcula también las reservas anteriores. Antes de retirar un vínculo revisa las salidas vendidas. Un bloqueo o reducción de stock puede generar faltantes. La agenda los señala sin cancelar reservas.
- Se trabaja en hora local del sitio, con horarios de menos de 24 horas y hasta 720 minutos de preparación posterior. Evita las horas ambiguas del cambio de horario estacional. Si la preparación termina fuera de vigencia, no se acepta la solicitud.
- La agenda es por lote. Quedan pendientes seguimiento por unidad, entrega y devolución, selección de variantes en una misma compra, asignaciones fijas por salida y sincronización externa. No publicar cupos condicionados por equipos en marketplaces.
- El laboratorio Connect 0.7.1 bloquea las altas y consultas de cupo para tours vinculados a material. No desactives la protección para probar canales.
- Validar en un entorno de pruebas los flujos propios de pago, importación y modificaciones externas. Las escrituras directas a la base de datos no pasan por los controles del gestor.

## Verificación técnica

Con WordPress local desechable, núcleo y Connect activos y catálogo de material vacío, ejecutar desde el repositorio `WP_ROOT=/ruta/a/wordpress TF_TEST_DISPOSABLE=yes php tests/equipment.php`. La prueba crea dos actividades y reservas ficticias, usa procesos PHP simultáneos y limpia sus datos al terminar. No ejecutar en producción.
