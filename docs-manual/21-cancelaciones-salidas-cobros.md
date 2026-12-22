# 21. Cancelaciones, salidas y cobros adicionales

Disponible desde la versión 5.13.50.

## Política de cancelación por tour

En el editor del tour, dentro de **⚙ Configuración del tour → ↩️ Cancelaciones y reembolsos**:

- **Estándar** (default): 7 días o más 100 % · 3 a 6 días 50 % · menos de 3 sin reembolso.
- **Personalizada**: reembolso total con al menos N días u horas, un tramo parcial opcional (con su porcentaje) y nada después. Hay dos botones para precargar *7 días / 48 horas* y *14 días / 7 días*.

"Días" cuenta días de calendario. "Horas" cuenta horas exactas hasta la hora de inicio del horario reservado, en la zona horaria de **Ajustes → Generales** (revisala: tiene que ser la del lugar donde se hace el tour).

Cada reserva guarda la política vigente al reservar. Cambiar el tour no afecta reservas ya hechas; las anteriores a esta versión conservan la estándar.

El cliente ve su política en el widget, el email de confirmación y el voucher (el email y el voucher consolidados de un carrito Pro Max no incluyen la política). Con política personalizada, esas líneas reemplazan al texto global de Personalización para ese tour.

## Cancelar una reserva

En **Reservas → (reserva) → Cancelar reserva** elegí el motivo:

- **Clima** o **mínimo no alcanzado**: reembolso 100 %.
- **A pedido del cliente**: indicá **cuándo llegó el pedido** (ej. la hora del email). El importe se calcula para ese momento y se muestra antes de confirmar.

Si el cliente usó la solicitud de cancelación online, la reserva queda en "Solicita cancelación" con la hora ya guardada; **Aprobar cancelación y reembolsar** la procesa.

El reembolso sale solo por la pasarela. Si algo no pudo salir (cobro en efectivo, error de la pasarela), el panel avisa **cuánto devolver a mano**. No uses "Cambiar estado manualmente" para cancelar: no reembolsa.

## Totales por salida

Una **salida** es un tour en una fecha, sumando todos sus horarios. En el editor, **👥 Totales por salida**:

- **Cupo máximo por salida**: tope compartido entre horarios (ej. 40 entre dos puntos de encuentro).
- **Mínimo por salida** y **días de anticipación**: si la salida no llega con reservas confirmadas, llega un email al administrador (uno por salida). No bloquea ni cancela nada.

El "Mín. personas por reserva" es otra cosa: rechaza reservas individuales chicas. Para exigir un total, dejalo en 1 y usá el mínimo por salida.

Los avisos dependen de WP-Cron. En un sitio con poco tráfico conviene configurar un cron real en el hosting que llame a `wp-cron.php`.

## Pantalla Salidas

**TourFlow → 🚌 Salidas** (también en el panel de gestión) muestra cada fecha con los confirmados por horario contra mínimo y máximo. Dentro de una salida podés:

- **Enviar un mensaje** a todos los pasajeros (se manda tal cual lo escribís).
- **Cancelar la salida completa** (clima o mínimo): reembolso total a cada reserva y, si querés, cierre de la fecha. La columna "Reembolso" marca lo que haya que devolver a mano. Si la página tarda o se corta, volvé a entrar: lo ya cancelado no se repite.
- **Anular un extra** en toda la salida y reembolsarlo (ej. una actividad suspendida).

Para anular un extra de una sola reserva: **Reservas → (reserva) → Extras → Anular y reembolsar**.

## Cobros adicionales

En una reserva confirmada, **➕ Cobros adicionales**: elegí un extra del tour o escribí un concepto, poné el importe total y **Agregar cobro**. El cliente recibe un link a una página de pago; también podés copiarlo, anularlo mientras esté pendiente o marcarlo como cobrado en persona.

- Si la reserva se cancela, la política se aplica también a los adicionales pagados, y los pendientes se anulan.
- Un pago que llega sobre un cobro anulado se devuelve solo.
- El **webhook** de la pasarela tiene que estar configurado: es el que registra el pago si el cliente cierra la página.
- Los reportes de ingresos todavía no suman los cobros adicionales ni restan los extras anulados.

### Seña en solicitudes a pedido

Al aprobar una solicitud, **Cobrar ahora solo una seña (%)** hace que el link cobre ese porcentaje. El saldo se pide después con **Enviar link de pago del saldo**.

## Cambios de fecha

Al reprogramar, el panel indica si el pedido está dentro del plazo de la política (el mismo del último tramo con reembolso). Es solo un aviso. Si cambia el precio, agregá un cobro adicional.
