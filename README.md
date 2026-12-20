# TourFlow — Plugin WordPress

**[TourFlow 5.13.32 · Operaciones en wp-admin y /gestor](RELEVO-ADMIN-51332.md)** · Laboratorio DB 1.50.0 con Connect 0.20.0.

**[Connect 0.20.0 · Perfil Viator por instalación y guía de sandbox](RELEVO-VIATOR-0200.md)** · TourFlow 5.13.31 DB 1.50.0. Pruebas internas, sin conexión externa con Viator.

**[Connect 0.19.0 · Vínculos Viator por salida](RELEVO-VIATOR-0190.md)** · [Catálogo CSV](RELEVO-VIATOR-0180.md). Laboratorio local. API de Viator pendiente.

**[Connect 0.17.0 · Modificaciones OCTO, grupos, horarios abiertos y diagnóstico](RELEVO-CONNECT-0170.md)** · [Reservas OCTO](RELEVO-OCTO-0140.md) · [GetYourGuide](RELEVO-GYG-0120.md). Laboratorio con TourFlow 5.13.31 DB 1.50.0.


**[RC3 · Estado y pruebas del plugin](RELEVO-RC3.md)** · [Contrato de reservas para webs y aplicaciones](API-RESERVAS-RC3.md). La guía de RC2 se conserva como historial.


**[Relevo RC2 · Travel Motion y siguiente prioridad de marketplaces](RELEVO-RC2.md)** · Candidata aislada para pruebas. El desarrollo de la candidata no autoriza cambios en producción.


**Actualización** · [Estado verificado sobre 5.13.66 y candidata de pruebas](ESTADO-66.md). Los resultados de la auditoría anterior se conservan como referencia histórica.

Actualización posterior · [Paquetes derivados de 5.13.60](PAQUETES-60.md) y [auditoría de Travel Motion](TRAVEL-MOTION-AUDITORIA.md). La referencia de producción recuperada se verificó por separado.

**Producción en estabilización.** Consulta el [informe de estabilización](INFORME-ESTABILIZACION.md) antes de integrar operaciones con producción.

[Sincronizar desde otro equipo y preparar WordPress](SINCRONIZAR.md) · TourFlow 5.13.28 · Bot Connector 0.4.0

Sistema de reservas y gestión de tours para operadoras turísticas. Sin WooCommerce. Multisite-ready.

Nació como "Amir Booking" para Amir Adventours Bacalar; el código ya está rebrandeado a un producto genérico (`LicenseManager` con planes `starter`/`pro`/`enterprise`, soporte Network Admin para instalar en varios sites de una red Multisite, opciones de marca blanca). Por ahora se distribuye como plugin único — la decisión de operarlo como plataforma Multisite para múltiples operadores está abierta y no bloquea su uso como plugin independiente.

## Estructura de archivos

Esta es la estructura **real** del código (no una referencia aspiracional — si un archivo no está listado acá, no existe en el plugin):

```
amir-booking.php                      # Entry point, constantes, autoloader, hooks de activación
composer.json / composer.lock         # Dependencias PHP (TCPDF, endroid/qr-code)
.gitignore                            # vendor/ y node_modules/ no se versionan — ver INSTALL.md

includes/
├── core/
│   ├── class-plugin.php              # Singleton principal, orquesta módulos
│   ├── class-installer.php           # Crea/actualiza/elimina tablas en DB (single + Multisite)
│   ├── class-availability-engine.php # Motor de disponibilidad + reglas de prioridad
│   ├── class-pricing-engine.php      # Motor de precios (percapita + grupo) + tipo de cambio
│   ├── class-booking-manager.php     # Crear/confirmar/cancelar/reprogramar reservas
│   ├── class-rate-limiter.php        # Throttling por IP para endpoints públicos
│   ├── class-voucher-generator.php   # PDF del voucher + QR de verificación
│   ├── class-cron-manager.php        # Tareas programadas (recordatorios, reseñas, mínimo pax)
│   ├── class-tour-manager-role.php   # Rol WP con redirect al dashboard del plugin
│   ├── class-template-loader.php     # Carga templates del plugin si el tema no tiene
│   ├── class-license-manager.php     # Stub de licencias/planes (SaaS-ready, no bloquea nada hoy)
│   ├── class-assets.php              # Registro de CSS/JS frontend
│   ├── class-i18n.php                # Internacionalización
│   └── class-shortcodes.php          # [flow_booking], [flow_tour_list], [flow_verify_booking], [flow_spots_left], [flow_tour_dates], [flow_search_bar] (alias legacy: amir_*)
│
├── cpt/
│   └── class-tour-post-type.php      # CPT amir_tour + meta boxes + sync a DB
│
├── elementor/
│   ├── class-elementor-integration.php  # Registro de widgets + Dynamic Tags + Loop compat.
│   └── elementor-widgets.php            # Botón Reservar Tour, Tarjeta de Tour, Dynamic Tags
│
├── api/
│   ├── class-tours-controller.php        # GET /amir/v1/tours
│   ├── class-availability-controller.php # GET /amir/v1/availability/*
│   ├── class-booking-controller.php      # POST/GET /amir/v1/bookings + Stripe webhook
│   └── class-prices-controller.php       # GET /amir/v1/prices
│
├── admin/
│   ├── class-admin-menu.php          # Menú WP Admin + badge de notificaciones
│   ├── class-dashboard-page.php      # Dashboard operativo diario
│   ├── class-bookings-page.php       # Listado + detalle + acciones de reservas
│   ├── class-availability-page.php   # Gestión visual de reglas de disponibilidad
│   ├── class-partners-page.php       # Partners (CRUD + stats + QR)
│   ├── class-reports-page.php        # Reportes y exportaciones
│   ├── class-settings-page.php       # Stripe, marca, tipo de cambio, sincronización de tours
│   ├── class-network-admin.php       # Panel de Network Admin (solo Multisite)
│   └── class-notification-badge.php  # Badge de notificaciones en el menú admin
│
├── emails/
│   └── class-email-dispatcher.php    # Despachador + las 4 plantillas HTML bilingües inline
│
└── partners/
    └── class-partner-tracker.php     # Tracking de URLs, cookies, generación QR

assets/
├── css/
│   ├── admin.css                     # Estilos del panel admin
│   ├── booking-widget.css            # CSS del widget de reservas (generado por build)
│   └── tour-cards.css                # CSS de tarjetas para Elementor y el archive
└── js/
    ├── admin.js                      # JS plano del admin — es su propia fuente, se edita directo
    └── booking-widget.js             # Compilado desde react-src/ — no editar directo, ver nota abajo

templates/
├── single-amir_tour.php              # Página individual del tour
└── archive-amir_tour.php             # Listado /tours/

react-src/                            # Fuente del widget de reservas (React + Vite)
├── package.json / vite.config.js
└── src/
    ├── booking-widget.jsx             # Entry point: monta BookingWidget y TourList
    ├── BookingWidget.jsx               # Flujo completo de reserva (7 pasos)
    ├── TourList.jsx                    # Grilla de tours ([flow_tour_list])
    ├── api.js                          # Cliente de la REST API
    ├── i18n.js                         # Traducciones ES/EN
    └── styles/widget.css               # Fuente de assets/css/booking-widget.css

dev-notes/                            # Material de referencia, NO es código del plugin
├── stripe.md                         # Guía de buenas prácticas de integración Stripe
├── context-notes.txt                 # Notas de contexto de una sesión de desarrollo previa
└── agents-skills/                    # Skill de desarrollo WP para asistentes de IA
```

> **`react-src/` ya está recuperado (commit `1a9b62d`).** El widget de reservas es React (Vite). Para compilar: `cd react-src && npm install && npm run build` — genera `assets/js/booking-widget.js` y `assets/css/booking-widget.css`. `admin.js` (panel de admin) es JS plano, no pasa por este build, se edita directo.
>
> **Historial de bugs que se parchearon a mano sobre el bundle compilado antes de recuperar la fuente** (ya portados a `react-src/`, mencionados acá solo como referencia de por qué el bundle y la fuente podían divergir):
> - **v1.3.1** — el paso "Tus datos" perdía el foco del input en cada carácter en mobile: el componente de campo estaba definido **dentro** de `StepDetails` en vez de a nivel de módulo (bug clásico de React: identidad de componente nueva en cada render → desmonta/remonta el `<input>`). Ahora es `CustomerField`, a nivel de módulo, recibe `value`/`error`/`onChange` como props.
> - **v1.3.3** — faltaba la clave de traducción `lang_pref_hint` (la función de traducción devuelve la clave cruda si no la encuentra, así que se veía el texto literal en pantalla), y no existía forma de ingresar un cupón en el checkout. Ambos ya están en `react-src/`.
>
> Al reconciliar se encontró además que `react-src/src/styles/widget.css` no tenía varios ajustes responsive que sí estaban en el CSS shippeado (padding mobile-first, tamaños de fuente escalonados por breakpoint) — de una sesión anterior que los aplicó directo al compilado sin volver a la fuente. Ya están reconciliados; **si vas a tocar el CSS, edita `react-src/src/styles/widget.css` y compilá, no `assets/css/booking-widget.css` directo** (ese archivo ahora es un artefacto de build, se sobreescribe).
>
> `vite.config.js` tenía además un bug propio: el output del CSS apuntaba a `assets/js/` en vez de `assets/css/` (donde el plugin realmente lo carga). Ya corregido.

## Seguridad de acceso público a reservas

Las reservas se identifican con un `booking_ref` **secuencial** (`AMIR-2026-00001`, `-00002`, …), así que nunca es suficiente por sí solo para autorizar el acceso a los datos de un cliente. Todos los puntos de acceso público a una reserva —la página `/verificar-reserva/`, `GET /bookings/{ref}`, la cancelación pública y la descarga del voucher PDF— exigen **una de estas dos credenciales**:

- `access_token`: valor aleatorio de 32 bytes generado por reserva, incluido automáticamente en los links de email, en el QR del voucher y en el link de descarga del PDF. Es la credencial fuerte y la que se debe usar siempre que sea posible.
- `email` del cliente: se mantiene como alternativa para no romper flujos donde el token todavía no llega (p. ej. mientras se actualiza el widget de React), pero es una credencial más débil.

Los endpoints públicos aplican además un throttling básico por IP (`RateLimiter`, en `class-rate-limiter.php`) para frenar intentos de fuerza bruta contra referencias consecutivas.

## Tablas de base de datos

| Tabla | Descripción |
|-------|-------------|
| `wp_amir_tours` | Tours con toda su info bilingüe |
| `wp_amir_tour_schedules` | Horarios de cada tour |
| `wp_amir_prices` | Precios por tipo de persona / rango de grupo |
| `wp_amir_availability_rules` | Reglas de bloqueo/permitir con prioridades |
| `wp_amir_partners` | Partners con tokens de tracking |
| `wp_amir_bookings` | Reservas completas (incluye `access_token`, `custom_email_note`) |
| `wp_amir_notifications` | Notificaciones admin |

En Multisite, cada site de la red tiene su propio juego de tablas (`wp_N_amir_*`).

## Endpoints REST API

```
GET  /wp-json/amir/v1/tours                         → Listado de tours activos
GET  /wp-json/amir/v1/tours/{id}                     → Detalle de tour

GET  /wp-json/amir/v1/availability/month?tour_id=X&year=Y&month=M
GET  /wp-json/amir/v1/availability/day?tour_id=X&date=YYYY-MM-DD
GET  /wp-json/amir/v1/availability/schedules?tour_id=X&date=YYYY-MM-DD

POST /wp-json/amir/v1/bookings/quote                → Cotizar precio
POST /wp-json/amir/v1/bookings                       → Crear reserva + Stripe PaymentIntent
GET  /wp-json/amir/v1/bookings/{ref}?token=…|email=…  → Verificar reserva (requiere token o email)
POST /wp-json/amir/v1/bookings/{ref}/cancel           → Cancelar reserva (requiere token o email)
POST /wp-json/amir/v1/bookings/{ref}/request-cancel   → Solicitar cancelación (requiere token o email)
GET  /wp-json/amir/v1/bookings/{ref}/pdf?token=…|email=… → Descargar voucher PDF
GET  /wp-json/amir/v1/bookings/by-payment/{pi_id}     → Buscar reserva por PaymentIntent
POST /wp-json/amir/v1/bookings/{id}/confirm-payment   → Confirmar pago (verificado contra Stripe)
POST /wp-json/amir/v1/bookings/{id}/status            → Cambiar estado (requiere manage_options)
POST /wp-json/amir/v1/bookings/stripe-webhook         → Webhook Stripe (firmado)
```

## Modelos de precio

### Modelo A: Per-capita
Precio por tipo de persona. La capacidad se controla sumando `adults + children + babies`.

### Modelo B: Grupo (Catamarán)
Precio fijo por rango de personas (ej: 1-2 → $X, 3 → $Y, 4 → $Z).
Una reserva bloquea el horario completo (tour privado).

## Motor de disponibilidad — Reglas de prioridad

Las reglas se evalúan por prioridad (mayor = gana). La primera que aplica determina el resultado.

```
Ejemplo: Kayak Amanecer — miércoles bloqueados excepto junio

Regla 1: block, weekdays=[3], priority=10, date_from=NULL, date_until=NULL
  → Bloquea todos los miércoles siempre

Regla 2: allow, weekdays=[3], priority=20, date_from=2026-06-01, date_until=2026-06-30
  → Permite los miércoles en junio

Motor evalúa → En junio: regla 2 (prioridad 20) gana → PERMITE
             → Fuera de junio: solo aplica regla 1 → BLOQUEA
```

## Política de cancelación

| Días antes del tour | Cargo | Reembolso |
|--------------------|-------|-----------|
| 7+ días | 0% | 100% |
| 3-6 días | 50% | 50% |
| 0-2 días | 100% | 0% |
| Clima / Mínimo pax | 0% | 100% |

## Desarrollo local

1. Copiar la carpeta del plugin a `wp-content/plugins/`
2. Instalar dependencias PHP: `composer install` (ver INSTALL.md — `vendor/` ya no se versiona en git)
3. Activar el plugin en WP Admin → Plugins
4. Las tablas se crean automáticamente al activar (o se migran solas si ya existían de una versión anterior)
5. Para compilar el widget de reservas: `cd react-src && npm install && npm run build` (genera `assets/js/booking-widget.js` y `assets/css/booking-widget.css`). No hace falta para `admin.js`, que es JS plano.
6. Tests unitarios (lógica de dominio, sin base de datos real): `composer install && vendor/bin/phpunit`. CI corre esto mismo en cada push/PR (`.github/workflows/ci.yml`).

## Variables de entorno / Opciones de WordPress

| Opción WP | Descripción |
|-----------|-------------|
| `amir_stripe_mode` | `test` o `live` |
| `amir_stripe_pk_test` / `amir_stripe_sk_test` | Keys de Stripe en modo test |
| `amir_stripe_pk_live` / `amir_stripe_sk_live` | Keys de Stripe en modo live |
| `amir_stripe_webhook_secret` | Secret para verificar webhooks de Stripe |
| `amir_currency` | Moneda de cobro (default `MXN`) |
| `amir_usd_rate_mode` | `auto` (API) o `manual` |
| `amir_usd_rate_manual` | Tipo de cambio manual USD/MXN |
| `amir_admin_email` | Email del operador para alertas |
| `amir_pending_expire_mins` | Minutos antes de liberar reservas pending (default: 15) |
| `amir_review_delay_days` | Días post-tour para enviar solicitud de reseña (default: 1) |
| `amir_verify_page_id` | ID de la página `/verificar-reserva/` creada en la activación |
| `amir_brand_logo_url` / `amir_brand_color` / `amir_company_name` | Marca blanca (logo, color, nombre) usada en emails y voucher |
| `amir_license_plan` / `amir_license_key` | Plan activo (`starter`/`pro`/`enterprise`), gestionado por `LicenseManager` |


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
