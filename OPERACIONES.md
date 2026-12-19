# TourFlow 5.13.28 · Guía de operaciones

Entra en /gestor con permiso de gestión de reservas o de administración. La agenda usa la fecha y hora configuradas en WordPress. En La Herradura conviene usar Europe/Madrid. Ensaya primero con reservas ficticias y salidas con hora de inicio y fin.

## Material en el punto de alquiler

1. Abre Material y elige Hoy. Localiza la referencia de la reserva confirmada. Antes de finalizar la actividad, pulsa Entregar en cada lote que retires. Se entregan juntas todas las unidades de ese lote asignadas a la reserva.
2. El sistema sustituye la ocupación prevista por la entrega real. Si adelantas la entrega, también verifica el tramo adicional. No se puede entregar dos veces ni superar las unidades disponibles. No reprogrames una salida ya entregada.
3. En Pendientes, indica cuántas unidades vuelven. Para una devolución parcial, registra solo las que recibes. Repite con las restantes cuando lleguen. Si dos dispositivos intentan actualizar el mismo estado, recarga antes de repetir la operación.
4. Si hay daños, indica cuántas de las unidades devueltas están afectadas y escribe una descripción breve sin datos del cliente. El material dañado queda fuera del cupo hasta pulsar Marcar como reparado. Si se repara antes de terminar el periodo reservado, se conserva ese periodo.
5. Revisa el historial de entregas y el calendario. Si hay menos material que reservas ya vendidas, coordina la sustitución. La herramienta no cancela ventas.

**Ejemplo.** Se entregan dos kayaks a las 07:00 con fin a las 10:00 y 30 minutos de preparación. Si vuelven a las 09:45, siguen ocupados hasta las 10:30. Si uno vuelve a las 10:20, queda ocupado hasta las 10:50. Desde las 10:00, cualquier unidad aún pendiente se descuenta también de las salidas futuras hasta que se registre su devolución. La cancelación administrativa de la reserva no devuelve físicamente el material.

En Material, asigna un código único por unidad del lote y guarda antes de imprimir las etiquetas QR. Usa hasta 32 caracteres por código con letras A–Z, números, punto, guion o guion bajo. Para probar, etiqueta dos bicicletas como BICI-01 y BICI-02. Escanea una con el móvil y entra en el gestor. Comprueba el código seleccionado antes de confirmar la entrega o devolución. Escanear solo abre la ficha. Si cambias el dominio o el código, vuelve a imprimir y probar la etiqueta. El historial se guarda con el inventario local. No hay archivo automático de movimientos antiguos. Revisa la política de conservación y el rendimiento antes de usarlo con grandes volúmenes.

## Monitores

1. En Monitores abre Añadir monitor. Indica nombre, idiomas, condición de externo si corresponde, titulación y fecha de vencimiento si procede. Selecciona las actividades que puede dirigir y el tiempo de traslado posterior.
2. Elige el día y asigna una salida. Se admiten varios responsables. El horario que muestra la ficha incluye el traslado posterior. Dos asignaciones pueden ser consecutivas si el traslado ya ha terminado.
3. En Ausencias y descansos introduce los dos extremos del intervalo. Si existe una asignación afectada, desasigna o cambia al responsable antes de registrar la ausencia.
4. En Calendario filtra por nombre o Sin asignar. Si ves Revisar tras cambiar un horario, desasigna la salida antigua y vuelve a asignarla con las horas actualizadas.

El control usa horarios activos y fechas fijas. Confirma la apertura real en Calendario, especialmente cuando haya reglas semanales o cierres excepcionales. En Monitores, deja Plazas por monitor en cero para recibir avisos sin limitar ventas. Si indicas cinco, cada monitor habilitado y asignado cubre cinco personas, incluidos bebés. En una salida de diez con cuatro reservas individuales y un monitor, queda una plaza si hay material. Retirar al monitor cierra las nuevas ventas y mantiene las reservas existentes. Revisa las alertas del inicio y reasigna al equipo desde el calendario. Verifica los documentos de titulación manualmente. Las asignaciones son por salida fechada. No hay turnos recurrentes ni asignación individual por reserva.

## Tarifas

Selecciona una actividad activa y abre Nueva tarifa. Define la modalidad y, si corresponde, el rango de grupo. Elige General o un horario específico. Deja ambas fechas vacías para una regla permanente o indica inicio y fin inclusivos para una temporada. Los importes se expresan en la moneda de la instalación. Una copia debe cubrir otro periodo, modalidad, horario o rango compatible.

**Publicar o actualizar aplica el cambio inmediatamente** a las cotizaciones nuevas. Comprueba los importes antes de guardar. Simular tarifas publicadas utiliza las filas guardadas y no crea reservas. La simulación calcula adultos y niños, sin extras ni descuentos. La venta y el coste del proveedor se muestran por separado en el gestor.

| Regla de ejemplo | Venta por adulto | Coste | Resultado para dos adultos |
|---|---:|---:|---:|
| General, todo el año | 30 € | 10 € | 60 € |
| General, julio y agosto | 35 € | 10 € | 70 € |
| Salida de las 07:00, julio y agosto | 40 € | 12,50 € | 80 € |

El horario específico prevalece sobre la regla general, incluso si la general es de temporada. Dentro del mismo horario se aplica primero la temporada. La comprobación de solapes se ejecuta en este editor y no corrige automáticamente datos anteriores o importados. Los cambios de precios no reescriben los importes guardados de las reservas. Si editas precios base también desde la ficha de actividad, vuelve a comprobarlos después de guardar allí.

## Pruebas

En una instalación local desechable y sin datos operativos reales, con WP_ROOT y TF_TEST_DISPOSABLE=yes, ejecuta tests/equipment.php y tests/operations.php mediante PHP CLI. El primero requiere Connect y catálogo vacío. El segundo requiere que no existan fichas de personal. Los ensayos crean datos temporales. El widget se verifica con tests/equipment-widget.py en Chromium con respuestas simuladas, sin efectuar cobros.
