# Pendientes de verificación en vivo

Lista de todo lo que está construido y documentado pero **todavía no pasó por un WordPress real en un sitio público** (o, cuando se indica, falta probarlo en un dispositivo o cuenta externa). Armada el 2026-10-04 a partir de `CLAUDE.md` y `CONTRIBUTING.md`. Secciones D/E/F revisadas y actualizadas el 2026-11-17 contra pruebas reales en `book.caliafarm.com` — el resto de las secciones (A, B, C, G-L) sigue reflejando el estado del 2026-10-04, sin revalidar en esta ronda.

Lo que sí se verificó en el sandbox **local** (Docker, MariaDB y MySQL 8) está marcado como "local". Eso no reemplaza una prueba en un sitio real.

Marcá cada ítem cuando lo pruebes y anotá la fecha y el sitio.

---

## A. Versiones recientes (núcleo v5.13.x) — prioridad

### v5.13.60 (pro_max, 2026-12-07) — ZIP generado (`dist-zips/tourflow-v5.13.60-pro_max.zip`), sin instalar todavía — ver CONTRIBUTING.md § 16.150

- [x] **Generar el ZIP** — armado sobre el baseline `tourflow-v5.13.58.2-pro_max.zip` ya verificado en scratch (212 tests, 175 en verde, 37 esperados por ausencia de Pro Max 2); edición/versión/DB confirmadas dentro del ZIP (`pro_max` / `5.13.60` / `1.47.0`), `php -l` limpio en los 6 archivos tocados.
- [ ] **"Próxima reserva" en Coming up** (Panel rápido → Dashboard) — confirmar que aparece la reserva más próxima real sin importar cuánto falte, con el link "+N más de esta compra" apuntando bien a Reservas.
- [ ] **Cupo por variante de `fixed_options`** — cargar un número en "Cantidad disponible" de una opción (ej. una de las habitaciones de Sicilia Mia) y confirmar: (1) con cupo disponible, reserva normal; (2) agotado, el widget muestra el error de disponibilidad al cotizar; (3) opciones SIN este campo cargado (todas las existentes hoy) siguen funcionando exactamente igual que antes — probar esto último primero, es lo que más importa no romper.
- [ ] **Migración de DB** — confirmar que `amir_prices.option_stock` se crea sola al actualizar (1.46.0 → 1.47.0), sin perder datos.
- [ ] **lite/pro** — todavía NO tienen este rebase (decisión del cliente: esperar a que esas 2 ediciones reciban primero el fix de layout que hoy solo tiene pro_max).

### v5.13.50 — cancelaciones, salidas y cobros adicionales *(local: OK con pasarela simulada)*

- [ ] **Backup y actualización** — confirmar que la base pasa a 1.50.0 y que los tours quedan con política estándar.
- [ ] **Zona horaria** de Ajustes → Generales = la del destino (los tramos en horas dependen de ella).
- [ ] **Stripe en modo test** — cobro adicional: pagar desde el link (tarjeta normal y una con 3-D Secure) y confirmar que queda "Pagado" también cerrando la pestaña (webhook).
- [ ] **Stripe en modo test** — cancelación con 50 % de una reserva con un adicional pagado: dos reembolsos parciales en el panel de Stripe.
- [ ] **Saldo de depósito** (Pro Max) pagado online: queda registrado.
- [ ] **Mercado Pago**, si el sitio lo usa: cobro adicional y su webhook (no se probó).
- [ ] **Salidas** — cancelar una salida de prueba con varias reservas; revisar emails y columna "Reembolso".
- [ ] **Aviso de mínimo** — cron real en el hosting y email recibido.
- [ ] **Widget** Discovery/Explore con un tour de política propia (solo se probó el clásico).

- [ ] **Empaquetado v5.13.9** — instalar `tourflow-v5.13.9-*.zip` en un sitio real y confirmar que actualiza sin duplicar carpeta. *(local: los 3 ZIPs armados y verificados por versión/edición/archivos; plugin activo en el sandbox local sin fatales — falta un sitio real)*
- [ ] **MySQL 8 — instalación nueva** — confirmar en un hosting con MySQL 8 que TourFlow crea todas las tablas. *(local: OK)*
- [ ] **Regla base de días activos** — tour con los 7 días activos muestra disponibilidad; tour con días bloqueados los respeta. *(local: OK)*
- [ ] **Reimportar demo de tours** — falla con `Duplicate entry` en el tour borrador (§ 16.105, pendiente de corregir). Confirmar y decidir.
- [ ] **Pago rechazado con Stripe** — tarjeta `4000 0000 0000 0002`: la reserva queda `pending`, llega el email `PaymentFailedEmail`, y reintentar con `4242 4242 4242 4242` confirma la reserva.
- [ ] **Webhook de Stripe** — verificar que está suscripto `payment_intent.payment_failed`.
- [ ] **Plazo de gracia** — configurar 1 h, forzar un fallo, esperar, y confirmar que el cupo se libera.
- [ ] **Pago tardío** — pagar una reserva ya vencida con cupo libre (se recupera) y con cupo ocupado (se reembolsa sola).
- [ ] **Tours "grupo" (`price_model='group'`)** — con más de 1 persona se pueden reservar; con carrera, no se sobreventa. Probar con un tour real tipo Sicilia Mia.
- [ ] **Migración de la UNIQUE KEY** de `amir_provider_payouts` / `amir_partner_payouts` — probada solo en instalación nueva. Falta una instalación existente (1.39 → 1.40+).
- [ ] **Cupón de un solo uso con 100%** — no permite reservas gratis repetidas.
- [ ] **Cancelar reserva** — exige `access_token`; el email solo sirve para lectura.
- [ ] **Asunto de emails de contacto** (`/amir/v1/contact`, `/groups-inquiry`) — usa el nombre de la empresa, no `[Caliafarm]`.
- [ ] **`price_model='fixed_options'`** (v5.13.22, 2026-11-18) — cargar un tour real con 2+ opciones con nombre (ej. recrear Sicilia Mia: "Ulivo $56"/"Girasole $98") en el editor y confirmar que el repeater guarda bien; reservar en el widget clásico con cada opción y confirmar que el total cobrado es el fijo de la opción sin importar la cantidad de personas; confirmar que el email/voucher/detalle admin muestran la opción elegida.
- [ ] **Voucher PDF personalizable** (v5.13.25, 2026-11-19) — cargar una plantilla HTML real en `tourflow-custom-emails` → "🎫 Voucher PDF" (pestaña "Voucher de carrito", la que de verdad se usa en Pro Max) y confirmar contra una reserva real que el PDF descargado respeta el HTML cargado, no solo la vista previa del navegador (TCPDF soporta mucho menos CSS). Probar también la pestaña "Voucher individual" si el sitio usa el widget clásico sin carrito.
- [ ] **Aviso al admin consolidado por carrito** (v5.13.25 → v5.13.26, 2026-11-19) — reservar un carrito de 2+ ítems (ej. habitación + experiencia) en `book.caliafarm.com` y confirmar en el correo/log del admin que llega UN SOLO email "[Nueva reserva] CARRITO …" con todos los ítems listados, no uno por ítem ni el de "[Nueva reserva de habitación]" aparte (bug real de v5.13.25 corregido en v5.13.26, sin confirmar en vivo todavía).
- [ ] **Login al panel `/gestor/` sin terminar en "en construcción"** (v5.13.27 → v5.13.28, 2026-11-19) — loguearse como Tour Manager/Panel rápido en `book.caliafarm.com` y confirmar que aterriza en el panel, no en `caliafarm.com`. El 404 de `/gestor` (pretty URL) sigue sin confirmar — si persiste, probar guardar Configuración → Enlaces permanentes de nuevo.
- [x] **"Diseño roto" del Panel rápido — causa real: faltaba `wp-core-ui` en el `<body>` del panel (v5.13.33).** Confirmado en vivo el 2026-11-24 — los botones ya se ven con la forma nativa de WordPress.
- [x] **Bug real de fondo encontrado y corregido: `QuickSection` nunca mostró una sola reserva desde que existe (v5.13.0), por un JOIN faltante a `amir_tour_schedules` (v5.13.42, 2026-11-24)** — confirmado en vivo el mismo día, el cliente ya ve reservas reales.
- [x] **Agrupamiento por carrito "+N más de esta compra" en el Panel rápido (v5.13.43)** — confirmado en vivo 2026-11-25, el badge apareció correctamente con una compra real de room+experiencia.
- [ ] **Disponibilidad de solo lectura en el Panel rápido (v5.13.35, 2026-11-24)** — nuevo ítem de menú "Disponibilidad" con pestañas Tours/Habitaciones (Pro Max). Confirmar que el calendario de cada tour/habitación coincide con lo que ve el Tour Manager en `/gestor/disponibilidad` (mismo motor, debería ser idéntico) y que no aparecen botones de editar/agregar reglas para este rol.
- [ ] **PWA + notificaciones push + mensaje al cliente** (v5.13.30 + satélite `tourflow-push-notifications` 0.1.0, 2026-11-21) — instalar el satélite, generar las claves VAPID (TourFlow → 🔔 Notificaciones push), y: (1) confirmar que Chrome/Android ofrece "Agregar a inicio" en `/gestor/`; (2) activar notificaciones desde el botón flotante y confirmar que llega un push real al crear/cancelar una reserva o al quedar algo pendiente de aprobar; (3) en iOS, instalar primero como PWA (Safari ≥16.4) antes de probar el push, ahí no funciona sin instalar; (4) probar "Enviarle un mensaje" desde una tarjeta del Panel rápido y confirmar que el cliente recibe el email. Nada de esto pasó por un navegador real todavía — solo un smoke test aislado de la librería `minishlink/web-push`.
- [ ] **Repaso de usabilidad del editor de tours** (v5.13.44, 2026-11-26) — abrir TourFlow → Tours → editar un tour en wp-admin y confirmar: (1) aparece la guía colapsable "¿Qué tipo de tour necesito?" arriba del formulario (antes solo existía en el Panel de gestión); (2) el encabezado "👇 Estos bloques responden..." aparece antes de las secciones de Fecha fija/Solo a pedido/Armá tu tour/Venta separada; (3) cambiar "Modelo de precio" muestra el aviso nuevo junto al selector; (4) cargar un mínimo de personas mayor a la capacidad máxima y guardar — debe ajustarse solo y mostrar el aviso amarillo "se ajustó automáticamente"; (5) clic en cualquier label de texto (ej. "Orden de listado", "Punto de encuentro") enfoca el input correspondiente (asociación `for`/`id`, ~80 campos); (6) los hints nuevos de "Orden de listado"/"ID de TripAdvisor"/"ID de GetYourGuide" aparecen correctos. En el Panel de gestión (`/gestor/tours`), confirmar que el botón sticky de arriba ahora dice "Guardar tour" (antes "Guardar" genérico). Nada de esto pasó por un WordPress real todavía.
- [ ] **Toggle de voucher PDF + fix de fechas combinadas en el email del carrito** (v5.13.48 — reemplaza a v5.13.47, nunca instalado, 2026-12-01) — (1) En Configuración → General, destildar "Ofrecer el voucher PDF en el email de confirmación", reservar, y confirmar que el email llega sin el botón de descarga pero con el resto de los datos y "Ver estado de mi reserva" intacto; volver a tildarlo y confirmar que el botón vuelve. (2) Con el satélite `tourflow-custom-emails` v0.4.3 y una plantilla personalizada de "Confirmación de compra combinada" que use `{{tour_date}}`: reservar un carrito con un tour y una habitación en fechas SIN relación (ej. distintos meses) y confirmar que el email ya NO muestra un rango inventado tipo "16 abril → 11 agosto" — debe decir "Ver el detalle de cada ítem más abajo". Reservar también un carrito con una SOLA habitación y confirmar que `{{tour_date}}` sigue mostrando su propio check-in → check-out correctamente. Reproducido originalmente contra la reserva real `cart_group_id=5d884528-3eec-4a21-8bf2-cf918c668dae` en `book.caliafarm.com` — ídem confirmar ahí si sigue accesible.
- [ ] **Motor Dompdf del voucher PDF personalizado + plantilla Clásica** (v5.13.49 / tourflow-custom-emails 0.4.4, 2026-12-01) — en TourFlow → 🎫 Voucher PDF, probar las DOS plantillas base: "📄 Cargar plantilla base (moderna)" y "📜 Cargar plantilla base (clásica)" (papel crema + título en letra script), en el voucher individual y en el de carrito, guardar, y confirmar con una reserva REAL (no "Ver vista previa", que nunca pasa por Dompdf) que el PDF descargado se ve bien: `border-radius`/`box-shadow`/fondo de color directo, y la fuente script de la plantilla clásica se ve correctamente (no un serif genérico — señal de que la fuente no cargó). Confirmar que NINGÚN emoji aparece como cuadrado vacío. Confirmar que con 0 ítems pendientes NO aparece ningún aviso de "pendiente de confirmación". Confirmar que el voucher DEFAULT (sin ninguna plantilla guardada) sigue viéndose exactamente igual que siempre (TCPDF, sin cambios).
- [ ] **Fix del fallback de {{tour_date}} en el email de carrito** (v5.13.49, 2026-12-01) — con el mismo `cart_group_id=5d884528-3eec-4a21-8bf2-cf918c668dae` (o cualquier carrito con 2+ ítems en fechas sin relación) y una plantilla de "Confirmación" normal (NO la de "Confirmación de compra combinada"), confirmar que `{{tour_date}}` ahora muestra el nombre y la fecha de cada ítem en texto (ej. "Tour (16 abr 2027), Habitación (11 ago → 13 ago 2027)") en vez de una frase vacía de contenido.
- [ ] **Calendario del Panel rápido + optimización de Reservas** (v5.13.45, 2026-11-29) — entrar como rol Panel rápido (staff o cobro) a `/gestor/rapido-calendario` y confirmar: (1) aparece "Calendario" como 3er ítem del menú (entre Reservas y Disponibilidad); (2) el grid mensual muestra un badge "👥 N" (personas, no cantidad de reservas) por día con actividad, y navegar ← Anterior/Siguiente → cambia de mes correctamente; (3) en un sitio Pro Max con habitaciones, un día con check-outs muestra el badge ámbar "↘ N" aparte del de personas; (4) clic en un día muestra el desglose por experiencia + check-ins/check-outs de habitaciones, sin ningún monto visible para el rol sin cobro. En Reservas ("Bookings"), confirmar que los botones de 7/14/30/60 días y el rango libre quedan colapsados detrás de "🔧 Más opciones de rango" (se abren solos si ya había un rango custom activo) y que aparece "Mostrando N reserva(s)" arriba de la lista. Nada de esto pasó por un WordPress real todavía.
- [x] **Fix del conteo de personas duplicado en el Calendario del Panel rápido** (v5.13.50, 2026-12-03) — **Confirmado en vivo el mismo día**: el cliente instaló y confirmó con un día real que el badge "👥 N" ya no duplica a las mismas personas (experiencia + habitación, mismo carrito).
- [ ] **Links de Partners apuntando al frontend público, no al backend** (v5.13.57, incluido en el mismo ZIP que el fix de abajo — corrige a v5.13.54/56, nunca instaladas) — confirmar que ya está cargada la "URL pública del sitio" en Configuración → 🌐 Frontend externo (`https://caliafarm.com`; las 2 rutas que v5.13.54 agregó ahí se quitaron, no hace falta cargar nada más). Después, en TourFlow → 🤝 Partners, generar/ver el link de un partner (tanto el de "todos los tours" como el de un tour puntual) y confirmar que el link y el QR apuntan directo a `caliafarm.com` (el home), nunca a `book.caliafarm.com`. Probar también abriendo ese link en una pestaña nueva y confirmando que la cookie de tracking del partner se siga capturando igual (sin cambios ahí).
- [ ] **Nombre de integrantes + notas de habitaciones en Dashboard/Calendario/Reservas del panel** (v5.13.57, 2026-12-04) — con una reserva real de un tour con "requiere nombre de cada integrante" activado, confirmar que el Dashboard (Hoy/Mañana), el Calendario (clic en el día) y Reservas (listado y detalle) ya muestran los nombres reales (👤 Juan, María...) junto al cliente, no solo "2 adultos". Con una reserva de habitación con una solicitud especial cargada, confirmar que la tabla de Check-ins/Check-outs del Dashboard/Calendario ya tiene columna "Notas" con esa solicitud (antes solo los tours la tenían). **Pendiente sin resolver, necesita la URL exacta**: al tocar el número de referencia de una reserva en estas pantallas, si sigue sin llevar al detalle completo (se queda en el listado de "Reservas"), copiar la URL completa que queda en la barra de direcciones después de tocarlo — es la pieza que falta para terminar de diagnosticar esto (revisado a fondo en el código sin encontrar la causa; la hipótesis más probable es un caché de página del hosting, mismo patrón ya visto antes en este sitio).

## B. Bot connector (`tourflow-bot-connector` 0.1.0)

- [ ] Los 4 endpoints (`/catalog`, `/items/{tipo}/{id}`, `/availability`, `/booking-link`) con un WordPress real. *(local: OK)*
- [ ] Generar la API key, usarla desde un bot real, y revocarla. Confirmar que sin key devuelve 401.
- [ ] Habitaciones: `/booking-link` devuelve el archive general (no hay permalink propio). Decidir si alcanza.

## C. Automatizaciones (`tourflow-automations` 0.1.0) — nuevo

- [ ] **Zapier** con cuenta real: Catch Hook recibe el evento de prueba y se mapean los campos.
- [ ] **Make** con cuenta real: Custom Webhook recibe el evento de prueba.
- [ ] **n8n** con instancia real: nodo Webhook recibe el evento de prueba.
- [ ] **Verificación de firma** en n8n con el nodo de HMAC (Zapier no es confiable para esto, ver guía § 5).
- [ ] **Cron real del servidor** (`wp cron event run --due-now` cada minuto) y que los reintentos salen a su hora.
- [ ] **Evento real de punta a punta** — una reserva real confirmada llega a la planilla.
- [ ] **Cancelación, pago rechazado, saldo cobrado, pendiente de proveedor** — ninguno probado con un receptor real todavía (solo `confirmed`).

## D. Panel de gestión sin wp-admin (núcleo v5.11.x)

- [x] **Login en `/gestor/` desde el login normal de WordPress** — confirmado en vivo en `book.caliafarm.com`, 2026-11-16 (v5.13.17): el puente nuevo (`ManagerAuth::bridge_from_wp_login()`) funciona para una cuenta de Panel rápido. **Sigue sin confirmar específicamente para una cuenta con rol "Tour Manager"** — el sitio no tiene ninguna cuenta con ese rol todavía, falta crear una y probar.
- [ ] Tours y Habitaciones: guardado completo (precio, horarios, galería). Es la única superficie con `wp.media` fuera de wp-admin.
- [ ] Drawer mobile en un celular real (no solo en el harness estático).
- [ ] Reservas, Calendario, Disponibilidad, Partners, Liquidación.
- [ ] Modo Campo: escaneo de QR con la cookie del panel.
- [ ] Idioma del panel = idioma del sitio (no el del perfil), incluido el Dashboard, que todavía puede quedar en el idioma del perfil (limitación conocida).
- [ ] **Nav del editor de tours** (v5.13.8) — barra sticky con un link por metabox + botón "Guardar" duplicado arriba; confirmar que funciona bien en un celular real.

## E. Panel rápido — roles nuevos (v5.13.0 → v5.13.20)

- [x] Crear un usuario `amir_quick_staff` — confirmado en vivo en `book.caliafarm.com` (ya existía 1 cuenta real).
- [x] Confirmar que el menú queda recortado a una sola sección ("Panel rápido") — confirmado en vivo.
- [ ] Crear un usuario `amir_quick_cashier` y confirmar que ve pagado/falta por reserva y puede marcar el saldo cobrado — todavía sin probar con una cuenta real de este rol específico.
- [ ] Tecleando la URL a mano (`?tourflow_manager_page=tours`, etc.) no se accede a otras secciones — verificado solo por lectura de código.
- [ ] Listado en tarjetas en un celular real (375 px y 320 px) — solo verificado con harness estático.
- [ ] **Contacto (`tel:`/`mailto:`) y requerimientos** (v5.13.19) — con una reserva real que tenga teléfono/email/solicitudes especiales cargados.
- [ ] **Reservas pasadas + rango de fechas libre** (v5.13.20) — confirmar que "Pasadas" trae reservas reales con fecha ya ocurrida, y que el selector Desde/Hasta funciona.
- [ ] **Estadísticas del período** (v5.13.20) — "Personas en tours"/"Personas alojadas" contra un rango con reservas reales ya completadas, para confirmar que el número coincide con lo esperado (no cuenta de más ni de menos).
- [ ] **Estética alineada al Dashboard** (`.tfp-card`/`.tfp-stats`, v5.13.20) — confirmar visualmente en el sitio real, no solo en el harness estático.

## F. Emails

- [ ] **Plantilla completa personalizable** (`tourflow-custom-emails`, v5.13.16/18) — con el fix de `CartConfirmationEmail::type_key()` (v5.13.18) ya instalado, hacer una reserva real de un solo ítem en `book.caliafarm.com` y confirmar que llega el diseño de Calia Farm, y que una reserva de carrito con 2+ ítems sigue con el diseño multi-ítem de siempre (no probado explícitamente, solo verificado por lectura de código).
- [ ] **Bloque HTML personalizado** (v5.12.0) — banner real de Caliafarm en Gmail y Outlook (esos clientes son más estrictos que un navegador).
- [ ] **Plantillas en inglés** — con el idioma del admin en inglés, todos los textos se ven en inglés.
- [ ] **Link de pago** (v5.6.21) — el mensaje personalizado llega en el email.
- [ ] **Solicitud de fecha** (v5.6.9/v5.6.10) — el cliente recibe el aviso y el rechazo con mensaje.

## G. Pagos y proveedores

- [ ] **MercadoPago Checkout Pro** — con credenciales de prueba reales de una cuenta de MP.
- [ ] **Redsys** (`redsys-for-tourflow` 0.1.1) — pasarela de prueba de Redsys; firma, notificación async y reembolso. Ninguno pasó por un sitio real.
- [ ] **MercadoPago Split** (`mercadopago-split-tourflow` 0.1.1) — depende de que MP apruebe a TourFlow como marketplace (dependencia externa sin confirmar) y de un proveedor de prueba con cuenta propia.
- [ ] **Marketplace de proveedores** (v2.2.x) — aprobación por email sin login, recordatorio a 24 h y auto-cancelación a 48 h.
- [ ] **Habitaciones de proveedor externo** (v5.13.7) — reservar una habitación con proveedor asignado + costo por noche, confirmar que el email le llega al proveedor, aprobar desde el link, y que aparece la fila en Liquidación de proveedores. *(local: plugin activo sin fatales, circuito no ejercitado todavía)*
- [ ] **Carrito mixto propio + proveedor** (v5.13.7/v5.13.8) — un solo cobro, el voucher general distingue "confirmado" de "esperando al proveedor" por ítem (checklist completo de 6 pasos en `GUIA-CIRCUITO-PROVEEDORES-EXTERNOS.md § 7`).
- [ ] **Cancelación/reembolso y saldo cobrado de una habitación de proveedor** (v5.13.8) — confirmar que el email le llega al cliente (bug recién corregido, nunca probado en un envío real).
- [ ] **Timing de datos del cliente al proveedor** (`amir_provider_reveal_client_at`, v5.13.9) — probar los dos modos ("al solicitar"/"al aprobar") y confirmar que `ProviderClientDetailsEmail` sale recién al aprobar en el segundo modo.
- [ ] **Depósito = comisión del operador** (v5.13.9) — aprobar una reserva de proveedor pagada con depósito y confirmar que NO se genera fila en el ledger de liquidación.
- [ ] **Liquidación de partners** (v5.10.6) — la comisión se registra al confirmar una reserva con `partner_id`.
- [ ] **Depósito parcial** (v5.7.0) — cobro del porcentaje, saldo en efectivo y link de pago del saldo.
- [ ] **Venta suelta de producto digital** (`[flow_product]`, v5.10.0) — checkout, pago y descarga tokenizada.
- [ ] **Voucher del carrito** (v5.10.1) — confirmar en el sitio real de Caliafarm que el link ya no da "Acceso no autorizado".
- [ ] **Voucher PDF** (v5.7.10, v5.6.25) — el logo SVG usa el texto de respaldo; confirmar en un sitio real que el PDF se genera.

## H. Reservas y flujo de compra

- [ ] **Reserva directa por tour** (`skip_upsell`, v5.7.2).
- [ ] **Mínimo de personas por reserva individual** (v5.7.7) — confirmar que no bloquea tours que ya tenían el campo cargado para el aviso del cron (matiz documentado en § 16.81).
- [ ] **Requiere nombre de cada integrante** — en widget clásico, Discovery y Explore (v5.8.0).
- [ ] **Auto-scroll en mobile** (v5.8.3) — en iPhone y Android reales.
- [ ] **Tarjeta "¿Cuándo querés ir?"** (v5.8.3) — la estética sigue pendiente de un feedback concreto del cliente.
- [ ] **Explorar** (`[flow_explore]`, v5.6.0) — búsqueda, detalle, carrito, extras y checkout de punta a punta.
- [ ] **Sugerencia escalonada en Explorar** (v5.6.22) — habitaciones y extras después del primer ítem.
- [ ] **Armá tu tour** (`custom_quote`, v5.6.18) — la aprobación en wp-admin con precio editable.
- [ ] **Lista de interés / "avísame cuando abra"** — link de pago al abrir el tour.
- [ ] **Tours solo para adultos** — el widget oculta niños y bebés.
- [ ] **Tours de fecha fija** — solicitud de otra fecha desde el widget clásico.
- [ ] **Solicitar fecha / solo a pedido** — flujo completo desde el email hasta el link de pago.
- [ ] **Reactivar una solicitud rechazada** (v5.6.20).
- [ ] **Cargar pago manual y cambiar estado manualmente** desde el detalle de la reserva (v5.6.19).
- [ ] **Confirmación de pago** — pantalla honesta y reintento si `confirm-payment` falla (v5.4.3).
- [ ] **Cupón del 100%** — confirma directo sin pasarela (v5.7.14).
- [ ] **Habitaciones: fechas de reservas vencidas o canceladas se liberan** (v5.13.4).

## I. Shortcodes y frontend público

- [ ] `[flow_booking_variants]` (v5.8.4) — selector de variantes de Sicilia Mia.
- [ ] `[flow_tour_list]` — `columns="4"` y `limit` (v5.6.6), y color de marca (v5.8.3).
- [ ] `[flow_tour_dates]`, `[flow_spots_left]`, `[flow_search_bar]` (v5.6.7).
- [ ] `[flow_discovery]` con `show_catalog="yes"` (v5.6.26).
- [ ] `[flow_product]` en modo catálogo sin `addon_id` (v5.10.3).
- [ ] Estilo **Fullwidth** del widget (v5.6.16).
- [ ] **Video** YouTube y Vimeo en la ficha (v5.6.1).
- [ ] **FAQ por tour** en las dos plantillas de ficha (v5.9.0).
- [ ] **Plantilla inmersiva** de la ficha (v3.0.0).
- [ ] Botones y calendario frente a un **theme agresivo** (v5.7.4 a v5.7.6) — confirmar en el sitio real del cliente.
- [ ] **Fotos de tours** — la foto principal aparece tras cambiarla (v5.6.3), y las tarjetas muestran foto con URLs sin extensión (v5.6.2).
- [ ] **Sincronizar tours** no borra galerías (v5.6.3).
- [ ] **Caracteres especiales** (emoji, tildes) se guardan bien (v5.6.4).
- [ ] **Imágenes de galería** en tamaño `large`, no el original (v5.10.4).
- [ ] **Pixeles** de Meta y GA4 — los eventos llegan (v2.0.1). `Purchase` sigue sin dispararse en `PayBooking.jsx`.
- [ ] **Frontend headless de Caliafarm** — URL pública (`FrontendUrl`) en los emails y pixeles del frontend (v5.10.5).

## J. Administración

- [ ] **Traducción del editor de tours y del admin** al inglés, con el idioma de perfil en inglés (v5.7.9 a v5.7.14). Falta confirmar en un WordPress real.
- [ ] **Menú de administración en inglés** — los 4 encabezados de sección siguen en español (pendiente, § 16.90).
- [ ] **Disponibilidad** — vista previa de calendario y plantilla "Bloquear todo el año" (v5.7.14, v5.8.2).
- [ ] **Editor de tours**: secciones colapsables (v5.6.15), itinerario con varias paradas (v5.7.0), precios y margen en vivo (v5.3.1).
- [ ] **Extras globales** con foto (v5.10.2) y con ID visible (v5.10.3).
- [ ] **Reportes**: export CSV descarga el archivo (v5.8.0), manifiesto de pasajeros en PDF.
- [ ] **TourFlow Cleaner** (`tourflow-cleaner` 0.1.2) — limpiar datos de prueba, con la confirmación de dos pasos.
- [ ] **Notificaciones** — las del Cleaner no quedan huérfanas (v5.8.0).
- [ ] **Colapsar todo del itinerario** (v5.6.13).
- [ ] **Links del menú de Tours y Habitaciones** cargan bien (v5.1.2).
- [ ] **Separadores del menú** no son clicables (v5.0.2).
- [ ] **Permisos de Tour Manager** — el rol puede guardar tours y habitaciones (v5.11.1).
- [ ] **Datos de demo** — "Cargar tours de ejemplo" publica 6 tours (v5.5.0), con la limitación de que la regla de disponibilidad se corrigió en v5.13.6 y falta confirmar en un sitio real.

## K. Integraciones y configuración

- [ ] **Google Calendar** — un sentido, al confirmar o reprogramar una reserva.
- [ ] **GDPR** — checkbox de consentimiento con hash, banner de cookies, anonimización (v5.7.14: se auditó, no se probó).
- [ ] **Multi-idioma** (it, fr, pt) — textos de emails, voucher y widget.
- [ ] **Personalización del widget** — color, tipografía y radio (v2.x).
- [ ] **Descuento vía URL** para partners (`?coupon=CODE`).
- [ ] **Moneda configurable** (ARS, USD, EUR) — los importes se muestran bien en el widget y en los emails.

## L. Sin fecha de verificación todavía (ideas o decisiones abiertas)

- [ ] Microinteracciones: sin especificar qué puntos concretos.
- [ ] Generador de tours con IA: idea del cliente, sin construir.
- [ ] Widget embebible para partners (idea del 2026-08-25): sin diseñar.
- [ ] Plan de pago en 3 etapas (Sicilia Mia): cobro automático programado no existe, solo cobro manual del saldo.
- [ ] Ocultar tours de listados del archive nativo de WordPress: no filtra `archive-amir_tour.php`.

## Cobros adicionales con pasarelas satélite (v5.13.53 + satélites 0.1.3)

- [ ] Redsys en entorno de pruebas del banco: pagar un cobro adicional desde su link, ver que la notificación lo marque pagado, rechazar un pago y reintentar.
- [ ] Redsys: devolver un cobro. **Ojo**: `refund()` informa fallo aunque Redsys apruebe la devolución (pendiente de corregir); revisar el portal antes de devolver a mano.
- [ ] MP Split con una cuenta de proveedor real: pagar y devolver un cobro adicional. Después de actualizar, abrir el wp-admin una vez para que se actualice la tabla del split.

## Saldos de depósito marcados por error (corregido en v5.13.52)

- [ ] En cada sitio que use depósitos, buscar reservas cuyo saldo quedó marcado como cobrado a segundos de confirmarse (cambiar `wp_` por el prefijo real; es solo lectura). Cada resultado hay que revisarlo contra la pasarela: si el saldo no se cobró, sigue pendiente de cobro.

```sql
SELECT b.booking_ref, b.customer_name, b.tour_date, b.total_mxn, b.deposit_pct, b.confirmed_at, b.balance_paid_at
FROM wp_amir_bookings b
WHERE b.deposit_pct > 0
  AND b.balance_paid_at IS NOT NULL
  AND b.confirmed_at IS NOT NULL
  AND TIMESTAMPDIFF(SECOND, b.confirmed_at, b.balance_paid_at) BETWEEN 0 AND 300
ORDER BY b.tour_date;
```

## Pro Max 2 (v5.13.51 / v5.13.52)

- [ ] Actualizar un sitio real desde 5.13.43 Pro (en local se probó desde 5.13.15 y 5.13.46: no hay ZIP de 5.13.43).
- [ ] Subir el ZIP desde wp-admin con «Reemplazar el actual» (en local se hizo con wp-cli `plugin install --force`).
- [ ] Revisar Configuración y Personalización en el wp-admin del sitio (idioma del usuario, selector de logo con la biblioteca de medios).
- [ ] Con módulos Pro Max prendidos: compra por carrito de un tour con política propia y cupo por salida.

