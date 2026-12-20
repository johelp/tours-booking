# TourFlow

### Sistema de reservas online para tours, experiencias y alojamiento

---

## Cuatro formas de gestionar una reserva

Ejemplos de configuración para una demostración comercial.

### Caliafarm · Alojamiento propio

Una familia elige tres noches. El equipo consulta qué habitación está libre durante toda la estancia y prepara la llegada desde el calendario de Rooms. La disponibilidad se gestiona por noche.

### Visit Sicily · Excursiones en una web propia

Una pareja descubre una excursión en la web de la agencia, consulta horarios y reserva dos plazas. La web conserva su diseño y consulta el catálogo, los precios y el cupo de TourFlow por API.

### Travel Motion · Un viaje con hotel incluido

Para la salida de esquí a Baqueira, el viajero elige paquete doble o cuádruple y añade extras. El hotel se describe en la ficha. El equipo controla el cupo por paquete y puede ocultar Rooms. La conciliación por transferencia está en pruebas.

### Kayak en La Herradura · Alquileres y salidas guiadas

Si salen tres kayaks dobles al amanecer, quedan tres menos para alquilar durante esas horas. En el laboratorio, una reserva de cinco personas ocupa tres dobles y deja los individuales disponibles. El equipo puede comprobar el cupo desde el móvil. En pruebas locales con el formato de GetYourGuide, el carrito retiene el material durante una hora y lo libera al cancelar. Al agotarse o reabrirse una franja, TourFlow prepara un aviso con las plazas disponibles. Hemos probado las compras, los tickets y estos avisos con un receptor simulado. El piloto OCTO permite cambiar de horario y ampliar retenciones. En ambos pilotos probamos grupos privados y entradas con horario abierto. Desde el móvil se pueden revisar los vínculos y las incidencias de cada canal. En el laboratorio, el administrador puede gestionar material y canales desde WordPress mientras el equipo usa /gestor. Cada instalación puede fijar su proveedor de Viator, revisar el catálogo CSV y vincular cada hora a una salida local antes de habilitar reservas ficticias. La conexión con cada distribuidor sigue pendiente de validación.

---

## ¿Qué es TourFlow?

TourFlow es una plataforma de reservas online pensada para operadores de tours y experiencias — buceo, snorkel, caminatas, city tours, aventura, gastronomía, retiros con alojamiento, y cualquier actividad que se venda por cupo y por fecha.

Le permite a un operador turístico vender sus propias experiencias directamente desde su sitio web, con cobro automático, disponibilidad en tiempo real y gestión completa del día a día — sin depender de marketplaces externos que cobran comisión por cada venta.

TourFlow existe en **tres ediciones** — Lite, Pro y Pro Max — pensadas para acompañar al operador según la etapa en la que está su negocio. Más abajo, la diferencia completa.

## El problema que resuelve

Hoy, la mayoría de los operadores chicos y medianos reservan por WhatsApp, planillas de cálculo o marketplaces de terceros (GetYourGuide, Viator, TripAdvisor) que se quedan con una comisión importante de cada venta y controlan la relación con el cliente final.

TourFlow le devuelve ese control al operador:

- **El cliente reserva y paga directo en el sitio del operador** — sin intermediarios, sin comisión por venta.
- **Todo el proceso es automático**: disponibilidad, cobro, confirmación, comprobante — no hace falta que alguien esté del otro lado del teléfono.
- **El operador es dueño de sus datos** — de sus clientes, sus reservas, su historial de ventas.
- **Quien opera el día a día no necesita saber usar WordPress** — el panel de gestión propio de TourFlow tiene su propia dirección y su propio login (ver más abajo).

## Para quién es

- Operadores de tours y experiencias, de cualquier tamaño.
- Agencias que venden tours propios o de terceros.
- Operadores que además ofrecen alojamiento (retiros, cabañas, habitaciones) y quieren vender todo junto en un solo pago.
- Destinos turísticos que quieren ofrecer un sistema de reservas propio en vez de pagar comisión a un marketplace.

## Cómo se ve para el cliente final

1. Entra al sitio del operador y ve el catálogo de tours disponibles, con fotos, precio, duración e idiomas.
2. Elige un tour, ve el detalle completo — descripción, qué incluye, punto de encuentro — y elige fecha y horario con disponibilidad real, actualizada al instante.
3. Completa sus datos y paga con tarjeta (u otros medios, según el país).
4. Recibe la confirmación por email al instante, con un comprobante (voucher) con código QR.
5. El día del tour, el guía escanea el QR desde su celular para hacer el check-in.

Todo eso sin que nadie del lado del operador tenga que intervenir manualmente.

## Cómo lo gestiona el operador

Desde el **panel de gestión propio de TourFlow** (una dirección propia dentro del sitio, con su propio login) el equipo del operador puede cargar y editar tours, revisar y aprobar reservas, ver el calendario, escanear vouchers en el punto de encuentro, dar de alta partners y liquidar sus comisiones — **sin entrar nunca al panel de administración de WordPress**. Es especialmente valioso para operadores que ya tienen un sitio web hecho a medida (headless) sobre TourFlow: de cara a su equipo, es simplemente "el sistema", sin que nadie necesite saber que corre sobre WordPress por debajo.

## Tres ediciones: Lite, Pro y Pro Max

**TourFlow Lite** trae todo lo necesario para operar un negocio de tours real de punta a punta — no es una demo ni una versión recortada al punto de ser inútil, es el sistema completo de reservas, con su propio panel de gestión.

**TourFlow Pro** suma las herramientas de crecimiento, presentación premium e integración que un operador necesita cuando ya está vendiendo y quiere vender más, llegar a más mercados, o construir su propio canal digital más allá del sitio web.

**TourFlow Pro Max** suma un motor completo de reservas de alojamiento (habitaciones, temporadas, check-in/check-out) y un carrito combinado — tour + habitación + extras en un solo pago — pensado para operadores que venden experiencias con estadía, al nivel de las plataformas de reserva más grandes.

| | **Lite** | **Pro** | **Pro Max** |
|---|---|---|---|
| Catálogo de tours y ficha de detalle (fotos, video, itinerario) | ✓ | ✓ (+ 2do estilo de presentación) | ✓ |
| Motor de reservas completo (disponibilidad, cupones, extras, cancelación) | ✓ | ✓ | ✓ |
| Cobro con Stripe y Mercado Pago | ✓ | ✓ | ✓ |
| Programa de afiliados (partners) con comisión automática | ✓ | ✓ | ✓ |
| Modo campo (check-in por código QR) | ✓ | ✓ | ✓ |
| Reportes y Dashboard operativo | ✓ | ✓ | ✓ |
| **Panel de gestión propio, sin entrar a WordPress** | ✓ | ✓ | ✓ |
| Personalización básica (colores, logo, textos) | ✓ | ✓ | ✓ |
| Piezas listas para insertar en cualquier página: cupo restante en tiempo real, links de fecha para campañas | ✓ | ✓ | ✓ |
| Itinerario visual tipo línea de tiempo + datos destacados por tour | — | ✓ | ✓ |
| Segunda plantilla de presentación (estilo inmersivo) | — | ✓ | ✓ |
| Idiomas adicionales, sin límite | — | ✓ | ✓ |
| Medición con Meta Pixel, Google Ads y Analytics | — | ✓ | ✓ |
| Lista de interés para tours que todavía no abrieron | — | ✓ | ✓ |
| Reventa de tours de terceros con margen propio y liquidación automática | — | ✓ | ✓ |
| API REST abierta para app móvil o sitio 100% a medida | — | ✓ | ✓ |
| Reservas de habitaciones/alojamiento (disponibilidad por temporada, check-in/check-out) | — | — | ✓ |
| Carrito combinado: tour + habitación + extras en un solo pago | — | — | ✓ |
| Flujo de búsqueda "Explorar" (estilo Booking.com) + barra para el home | — | — | ✓ |
| Depósito parcial por tour (resto en persona o por link de pago) | — | — | ✓ |
| Sincronización con Google Calendar | — | — | ✓ |

## Por qué pasar a Pro

- **Convierte mejor**: una presentación más rica (itinerario visual, datos destacados) genera más confianza antes de pagar — es el mismo estándar visual que usan las plataformas líderes del rubro.
- **Mide y optimiza**: saber de dónde viene cada reserva (Meta Pixel, Google Ads, Analytics) permite invertir mejor el presupuesto de marketing en vez de operar a ciegas.
- **Llega a más mercados**: activar idiomas más allá de español e inglés abre la puerta a turismo internacional sin depender de traducir a mano.
- **No pierde ninguna venta futura**: la lista de interés convierte el interés temprano en un tour que todavía no tiene fecha en una venta real apenas se confirma.
- **Abre nuevas líneas de ingreso**: revender tours de terceros con margen propio, o construir una app móvil o un sitio 100% a medida sobre la misma base de datos y motor de reservas.

## Por qué pasar a Pro Max

- **Vende alojamiento junto con la experiencia**: retiros, cabañas o habitaciones con su propio motor de disponibilidad por temporada, sin un plugin de hotelería aparte.
- **Un solo pago por una compra completa**: el cliente arma tour + habitación + extras en un mismo carrito, en vez de tres pagos separados.
- **Embudo de búsqueda como el de las plataformas grandes**: el flujo "Explorar" deja que el cliente busque por fecha y huéspedes desde una barra en el home, sin pasos fijos.
- **Flexibilidad de cobro**: depósito parcial al reservar, saldo cobrado después en persona o por un link — útil para paquetes de varios días.

## Flexibilidad de integración (Pro y Pro Max)

TourFlow funciona embebido en cualquier sitio (vía WordPress, con piezas simples de insertar en cualquier página), pero no depende de eso: las ediciones Pro y Pro Max también exponen toda su funcionalidad a través de una API REST abierta, lista para que un equipo de desarrollo construya una aplicación móvil o un sitio web completamente a medida (headless), con el mismo motor de reservas por debajo. En estos casos, el panel de gestión propio (incluido en las tres ediciones) es lo que le da al operador una forma de gestionar el día a día sin depender del equipo de desarrollo ni de WordPress.

## Hacia dónde vamos

**Lite** — el foco es estabilidad y pulido del núcleo: mejoras continuas al flujo de reserva, plantillas de email editables, y todo lo que haga el día a día más simple para un operador que recién arranca.

**Pro y Pro Max** — el foco es crecimiento y diferenciación: seguir sumando las herramientas que un operador necesita para escalar más allá de su propio sitio, e integraciones con plataformas externas (por ejemplo, split de pagos automático con proveedores vía Mercado Pago, en evaluación).

Las tres ediciones comparten el mismo núcleo — cualquier mejora al motor de reservas, a los pagos, a la seguridad o al panel de gestión llega a las tres por igual.

## En resumen

TourFlow le da a un operador turístico todo lo que hoy resuelve armando un mix de WhatsApp, planillas y marketplaces externos — pero en un solo sistema, propio, automático, y sin ceder comisión ni el control de la relación con sus clientes. Lite para arrancar con todo lo esencial, Pro para crecer y llegar a más mercados, Pro Max para vender experiencia y alojamiento juntos.


### Turismo activo y canales externos

El conector permite consultar plazas y crear reservas pendientes. WhatsApp necesita un servicio adicional. El inventario local ya permite compartir material por actividad. La conexión comercial con marketplaces sigue pendiente. Consulta las [pruebas y límites de los satélites](REVISION-SATELITES.md).


## TourFlow 5.13.22 · Turismo activo

Desde /gestor puedes consultar la agenda, elegir un día del calendario, ver las plazas locales por horario y abrir las reservas de una actividad por origen y estado. En móvil, pulsa el teléfono de la ficha para llamar. Bot Connector 0.3.0 incorpora extras y consultas para grupos. La conexión directa con marketplaces sigue en pruebas locales.

[Novedades y pruebas](NOVEDADES-5.13.22.md) · [Plan de desarrollo de canales, material, precios y monitores](ROADMAP.md)


## TourFlow 5.13.24 y Connect 0.7.0

Viator figura como origen diferenciado. En el [laboratorio de canales](tourflow-connect/README.md) se prueban disponibilidad, bloqueo temporal, confirmación, consulta de estado, reintentos y cancelación en una instalación aislada. El núcleo añade Viator al esquema de orígenes y deja la devolución del cobro en manos del canal. Haz copia de seguridad antes de actualizar. Las plataformas externas siguen pendientes de validación.

Con el laboratorio activo, abre **/gestor → Canales** para vincular productos y opciones con horarios, buscar vínculos y pausarlos. La configuración por código sigue disponible en modo de solo lectura. Las pruebas utilizan cupo local y no publican cambios en los marketplaces.

En **/gestor → Monitor de canales** puedes revisar incidencias y comparar el cupo local con una cifra introducida manualmente. El [protocolo de validación](tourflow-connect/SANDBOX.md) explica cómo preparar WordPress y qué verificar con el proveedor.

## TourFlow 5.13.26 · Material y planificación

En **/gestor → Material** puedes vincular un lote a varias actividades y controlar su ocupación por franja desde el móvil. El calendario enlaza con la agenda diaria. Consulta la [guía de material](MATERIAL.md) para probar la combinación de salidas y alquileres, revisar la disponibilidad de proveedores y registrar mantenimiento. Puedes combinar equipos en una misma reserva en el widget individual y en el formulario manual de Reservas. El planning filtra salidas por actividad, hora de inicio, origen y estado del material. Las alertas distinguen entre ocupación completa, faltantes y horarios o vigencia por revisar.

## TourFlow 5.13.28 · Operaciones desde /gestor

Registra entregas y devoluciones parciales, aparta equipos dañados y asigna monitores a salidas. En Tarifas puedes publicar y simular importes por temporada, horario y rango de grupo. Puedes limitar las ventas por plazas por monitor. Desde el inicio del gestor revisa retrasos, reparaciones y salidas con personal insuficiente. Las etiquetas QR identifican cada unidad al entregarla o devolverla. Consulta la [guía de operaciones](OPERACIONES.md) antes de usar los módulos.
