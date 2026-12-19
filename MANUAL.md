# Manual de TourFlow

TourFlow es el plugin de WordPress que usa tu negocio para publicar tours, recibir reservas online, cobrar (con Stripe o Mercado Pago) y gestionar todo el día a día de la operación: calendario, disponibilidad, partners, cupones, reportes y comunicación automática con tus clientes por email.

Este manual está escrito para vos, el operador — el dueño o el staff que usa el panel de administración día a día. No asume conocimientos de programación.

> Versión del plugin al momento de escribir este manual: **v5.11.2**. Actualizado en esta ronda: capítulo nuevo [19](docs-manual/19-panel-de-gestion.md) — el panel de gestión propio (`tu-sitio.com/gestor/`) que permite operar Tours, Habitaciones (Pro Max), Reservas, Calendario, Modo campo, Disponibilidad y Partners+Liquidación sin entrar nunca a WordPress. El resto de esta nota de versión (features sin capítulo propio: Marketplace de proveedores, habitaciones/Pro Max fuera del panel nuevo, flujo continuo, GDPR, multi-idioma 3+, personalización visual v3+, wishlist con reserva real, video en la ficha, flujo Explorar, split payments de Mercado Pago) sigue vigente de una ronda anterior (v5.7.7) — quedan pendientes de documentar en una sesión dedicada aparte. Algunas funciones marcadas como "próximamente" en capítulos viejos ya están terminadas y no se actualizó la nota — verificá contra el panel si tenés dudas.

## Índice

1. [Primeros pasos](docs-manual/01-primeros-pasos.md) — qué es TourFlow, instalación, cómo publicar tu primera página de reservas
2. [Cargar un tour](docs-manual/02-cargar-un-tour.md) — cada campo del editor de tours, con ejemplos
3. [Precios y horarios](docs-manual/03-precios-y-horarios.md) — precio por persona vs. por grupo
4. [Restricciones de edad](docs-manual/04-restricciones-de-edad.md) — edad mínima, tours solo para adultos
5. [Disponibilidad](docs-manual/05-disponibilidad.md) — días operativos y excepciones
6. [Servicios extra (add-ons)](docs-manual/06-servicios-extra.md)
7. [Cupones de descuento](docs-manual/07-cupones.md) — tipos, cómo crearlos, links con descuento automático
8. [Lista de interés](docs-manual/08-lista-de-interes.md) — vender tours antes de publicarlos
9. [Partners y referidos](docs-manual/09-partners.md) — links de referido y comisiones
10. [Pasarelas de pago](docs-manual/10-pasarelas-de-pago.md) — Stripe vs. Mercado Pago
11. [Moneda](docs-manual/11-moneda.md)
12. [Idiomas](docs-manual/12-idiomas.md) — activar un idioma nuevo
13. [Personalización visual del widget](docs-manual/13-personalizacion-widget.md) — colores y tipografía
14. [Marketing](docs-manual/14-marketing.md) — Meta Pixel, Google Ads, GA4
15. [Emails automáticos](docs-manual/15-emails-automaticos.md) — cuáles se mandan y cuándo
16. [Panel de administración](docs-manual/16-panel-administracion.md) — recorrido de cada pantalla
17. [Preguntas frecuentes / solución de problemas](docs-manual/17-faq.md)
18. [Tipos de tour y experiencia](docs-manual/18-tipos-de-tour.md) — los siete modos de disponibilidad combinables, con ejemplos armados
19. [Panel de gestión](docs-manual/19-panel-de-gestion.md) — operar Tours, Reservas, Calendario y más sin entrar a WordPress

---

### Cómo leer este manual

Cada capítulo es independiente — podés ir directo al tema que necesitás resolver hoy. Si es tu primera vez con TourFlow, seguí el orden: **Primeros pasos → Cargar un tour → Precios y horarios** te dejan con tu primer tour publicado y reservable.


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
