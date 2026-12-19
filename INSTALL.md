# TourFlow (Amir Booking) — Guía de instalación y despliegue

[Sincronizar desde otro equipo y preparar WordPress](SINCRONIZAR.md) · TourFlow 5.13.28 · Bot Connector 0.4.0

## Requisitos del servidor

| Requisito | Mínimo | Recomendado |
|-----------|--------|-------------|
| PHP       | 8.1    | 8.2+        |
| WordPress | 6.0    | 6.4+        |
| MySQL     | 5.7    | 8.0+        |
| Composer  | 2.x    | 2.x         |

PHP 8.1 es un mínimo real, no aspiracional: `endroid/qr-code` (generación del QR del voucher) requiere `^8.1` como dependencia directa.

---

## Instalación en desarrollo local

### 1. Instalar el plugin

```bash
# Copiar a WordPress
cp -r amir-booking/ /path/to/wp-content/plugins/

# Instalar dependencias PHP
cd /path/to/wp-content/plugins/amir-booking
composer install --no-dev --optimize-autoloader
```

### 2. Widget React

`assets/js/booking-widget.js` y `assets/js/admin.js` ya vienen compilados en el repositorio. El código fuente (`react-src/`) todavía no está versionado — hasta que se recupere y se agregue al repo, cualquier cambio al widget requiere reconstruir esa carpeta desde cero o localizar el original.

### 3. Activar en WordPress

WordPress Admin → Plugins → **TourFlow** → Activar

Al activar se crean automáticamente:
- 7 tablas en la base de datos (`wp_amir_*`)
- El rol **Tour Manager**
- Los cron jobs de tareas diarias y horarias

---

## Configuración inicial

### 1. Stripe

1. Ir a **TourFlow → Configuración**
2. Pegar las claves de Stripe (test y live)
3. Configurar el **Webhook** en el dashboard de Stripe:
   - URL: `https://tudominio.com/wp-json/amir/v1/bookings/stripe-webhook`
   - Eventos a escuchar:
     - `payment_intent.succeeded`
     - `payment_intent.payment_failed`
     - `charge.refunded`
4. Copiar el **Webhook Secret** (whsec_…) a la configuración

### 2. Crear el primer tour

1. **TourFlow → Tours (editar) → Nuevo tour**
2. Completar:
   - Título (español) + Nombre EN
   - Imagen destacada (foto principal)
   - Galería de fotos
   - Horarios y precios
   - Punto de encuentro con coordenadas
   - Días operativos (checkbox en la meta box Disponibilidad)
3. **Publicar**

El tour queda automáticamente disponible en:
- `/tour/nombre-del-tour/` — página individual
- `/tours/` — listado de todos los tours

### 3. Agregar el widget de reserva

**Opción A — Shortcode (cualquier página o tema):**
```
[flow_booking tour_id="1"]
[flow_booking tour_id="1" lang="en"]
```
(`[amir_booking ...]` sigue funcionando como alias de compatibilidad para instalaciones viejas — `flow_*` es el nombre a usar de acá en adelante.)

**Opción B — Elementor:**
1. Abrir la página del tour en el editor de Elementor
2. Buscar el widget **"Botón Reservar Tour"** en la categoría Amir Adventours
3. Arrastrarlo al canvas → configurar modo (inline / modal / link)

**Opción C — Template automático:**
El template `single-amir_tour.php` del plugin ya incluye el widget en la columna derecha. Funciona sin configuración adicional si el tema no tiene su propio `single-amir_tour.php`.

### 4. Crear usuario Tour Manager

```
WordPress Admin → Usuarios → Añadir nuevo
Rol: Tour Manager
```

Al hacer login irá directamente al Dashboard operativo.

---

## Templates del tema

Para personalizar la apariencia, copiar los templates del plugin al tema:

```bash
# Página individual de tour
cp plugins/amir-booking/templates/single-amir_tour.php themes/mi-tema/

# Listado de tours (/tours/)
cp plugins/amir-booking/templates/archive-amir_tour.php themes/mi-tema/
```

WordPress detecta automáticamente los templates en el tema y los usa en lugar de los del plugin.

---

## Uso con Elementor Loop Builder

1. **Elementor Pro → Templates → Loop Item → Crear nuevo**
2. En "Query" seleccionar Post Type: **Tours**
3. Usar los **Dynamic Tags** del plugin:
   - `Tour: Precio desde (MXN)` → campo de texto/precio
   - `Tour: Duración` → badge de duración
   - `Tour: Nombre EN` → para sitios en inglés
   - `Tour: Edad mínima` → chip de información
   - `Tour: URL foto principal` → imagen dinámica
4. Insertar el widget **"Tarjeta de Tour"** o **"Botón Reservar Tour"**
5. Usar el widget en cualquier página con **Loop Grid** de Elementor

---

## Despliegue en cPanel (producción)

### vendor/ ya no viaja en el repositorio

Desde esta versión, `vendor/` está en `.gitignore` — no se versiona en git. Antes de empaquetar el ZIP de despliegue hay que generarlo localmente:

```bash
composer install --no-dev --optimize-autoloader
```

La mayoría de hostings compartidos (cPanel) no dan acceso a Composer por SSH, así que el flujo correcto es: correr `composer install` en tu máquina, y **sí incluir** la carpeta `vendor/` ya generada dentro del ZIP que subes (el `.gitignore` solo aplica al repositorio, no al artefacto de despliegue).

### Subir archivos

```bash
# Desde local, con vendor/ ya generado por composer install
zip -r amir-booking-prod.zip amir-booking/ \
  --exclude "*/node_modules/*" \
  --exclude "*/react-src/src/*" \
  --exclude "*/.git/*" \
  --exclude "*/dev-notes/*" \
  --exclude "*/tests/*"
```

Subir via File Manager de cPanel a `public_html/wp-content/plugins/`

### Compilar en local, subir compilado

El directorio `react-src/` NO necesita estar en producción. Solo se necesitan los archivos compilados:
- `assets/js/booking-widget.js`
- `assets/css/booking-widget.css`

### Configurar WP-Cron

En cPanel, es recomendable deshabilitar el pseudo-cron de WordPress y usar un cron real:

1. En `wp-config.php`: `define('DISABLE_WP_CRON', true);`
2. En cPanel → Cron Jobs, agregar:
   ```
   */15 * * * * wget -q -O /dev/null https://tudominio.com/wp-cron.php?doing_wp_cron
   ```

### Permisos de directorios

```bash
chmod 755 wp-content/uploads/amir-booking/
# WordPress crea estas carpetas automáticamente al generar PDFs y QRs
```

---

## Variables de configuración (wp-options)

| Clave | Descripción | Default |
|-------|-------------|---------|
| `amir_stripe_mode` | `test` o `live` | `test` |
| `amir_stripe_pk_test` | Publishable key test | — |
| `amir_stripe_sk_test` | Secret key test | — |
| `amir_stripe_pk_live` | Publishable key live | — |
| `amir_stripe_sk_live` | Secret key live | — |
| `amir_stripe_webhook_secret` | Webhook secret | — |
| `amir_admin_email` | Email para alertas del operador | admin WP |
| `amir_wa_phone` | Número WhatsApp (solo dígitos) | `5219831649541` |
| `amir_pending_expire_mins` | Minutos para expirar pending | `15` |
| `amir_payment_grace_mins` | Plazo de gracia (min) tras un pago rechazado: mantiene el cupo y el cliente recibe un email para actualizar la tarjeta. `0` = sin plazo | `360` |
| `amir_review_delay_days` | Días post-tour para email reseña | `1` |
| `amir_usd_rate_mode` | `auto` o `manual` | `auto` |
| `amir_usd_rate_manual` | Tipo de cambio manual USD→MXN | `17` |
| `amir_google_review_url` | URL reseñas Google | — |
| `amir_tripadvisor_review_url` | URL reseñas TripAdvisor | — |
| `amir_delete_data_on_uninstall` | Borrar datos al desinstalar | `0` |
| `amir_currency` | Moneda de cobro | `MXN` |
| `amir_verify_page_id` | ID de la página `/verificar-reserva/` | — (autogenerado) |
| `amir_brand_logo_url` / `amir_brand_color` / `amir_company_name` | Marca blanca para emails y voucher | — |
| `amir_license_plan` / `amir_license_key` | Plan activo del `LicenseManager` | `pro` / `saas-managed` |

---

## Shortcodes disponibles

```
[flow_booking tour_id="X"]                Widget de reserva para el tour X
[flow_booking tour_id="X" lang="en"]      Widget en inglés
[flow_tour_list]                          Grilla de todos los tours activos
[flow_tour_list lang="en" layout="list"]  Grilla o lista, en inglés
[flow_verify_booking]                     Página de verificación pública (requiere ?ref= + ?token= o ?email=)
```

`amir_booking`/`amir_tour_list`/`amir_verify_booking`/`amir_wishlist`/`amir_provider_action` siguen registrados como alias de compatibilidad (mismo comportamiento, nombre viejo) — no hace falta migrar contenido ya publicado.

La página `/verificar-reserva/` con `[flow_verify_booking]` se crea automáticamente en la activación (opción `amir_verify_page_id`).

---

## REST API endpoints

```
GET  /wp-json/amir/v1/tours                          → Listado de tours
GET  /wp-json/amir/v1/tours/{id}                     → Detalle + horarios + precios
GET  /wp-json/amir/v1/tours/{id}/schedules           → Horarios del tour
GET  /wp-json/amir/v1/tours/{id}/prices              → Precios vigentes

GET  /wp-json/amir/v1/availability/month?tour_id=X&year=Y&month=M
GET  /wp-json/amir/v1/availability/day?tour_id=X&date=YYYY-MM-DD
GET  /wp-json/amir/v1/prices?tour_id=X&date=YYYY-MM-DD

POST /wp-json/amir/v1/bookings/quote                 → Cotizar precio
POST /wp-json/amir/v1/bookings                       → Crear reserva + Stripe PI
GET  /wp-json/amir/v1/bookings/{ref}?token=…|email=…  → Consultar reserva (requiere token o email)
POST /wp-json/amir/v1/bookings/{ref}/cancel           → Cancelar (requiere token o email)
POST /wp-json/amir/v1/bookings/{ref}/request-cancel   → Solicitar cancelación (requiere token o email)
GET  /wp-json/amir/v1/bookings/{ref}/pdf?token=…|email=… → Descargar voucher PDF
GET  /wp-json/amir/v1/bookings/by-payment/{pi_id}     → Buscar por PaymentIntent
POST /wp-json/amir/v1/bookings/{id}/confirm-payment   → Confirmar pago (verificado contra Stripe)
POST /wp-json/amir/v1/bookings/{id}/status            → Cambiar estado (requiere manage_options)
POST /wp-json/amir/v1/bookings/stripe-webhook         → Webhook Stripe
```

Todos los endpoints públicos que devuelven datos de un cliente aplican throttling básico por IP — ver la sección "Seguridad de acceso público a reservas" en README.md.

---

## Estructura del código

Ver la sección "Estructura de archivos" en [README.md](README.md) — se documenta una sola vez para no quedar desalineada entre los dos archivos.


## TourFlow 5.13.22 · Turismo activo

Desde /gestor puedes consultar la agenda, elegir un día del calendario, ver las plazas locales por horario y abrir las reservas de una actividad por origen y estado. En móvil, pulsa el teléfono de la ficha para llamar. Bot Connector 0.3.0 incorpora extras y consultas para grupos. La conexión directa con marketplaces sigue en pruebas locales.

[Novedades y pruebas](NOVEDADES-5.13.22.md) · [Plan de desarrollo de canales, material, precios y monitores](ROADMAP.md)


## TourFlow 5.13.24 y Connect 0.7.0

Viator figura como origen diferenciado. En el [laboratorio de canales](tourflow-connect/README.md) se prueban disponibilidad, bloqueo temporal, confirmación, consulta de estado, reintentos y cancelación en una instalación aislada. El núcleo añade Viator al esquema de orígenes y deja la devolución del cobro en manos del canal. Haz copia de seguridad antes de actualizar. Las plataformas externas siguen pendientes de validación.

Con el laboratorio activo, abre **/gestor → Canales** para vincular productos y opciones con horarios, buscar vínculos y pausarlos. La configuración por código sigue disponible en modo de solo lectura. Las pruebas utilizan cupo local y no publican cambios en los marketplaces.

En **/gestor → Monitor de canales** puedes revisar incidencias y comparar el cupo local con una cifra introducida manualmente. El [protocolo de validación](tourflow-connect/SANDBOX.md) explica cómo preparar WordPress y qué verificar con el proveedor.

## TourFlow 5.13.26 · Material y planificación

En **/gestor → Material** puedes vincular un lote a varias actividades y controlar su ocupación por franja desde el móvil. El calendario enlaza con la agenda diaria. Consulta la [guía de material](MATERIAL.md) para probar la combinación de salidas y alquileres, revisar la disponibilidad de proveedores y registrar mantenimiento. Puedes combinar equipos en una misma reserva en el widget individual y en el formulario manual de Reservas. El planning filtra salidas por actividad, hora de inicio, origen y estado del material. Las alertas distinguen entre ocupación completa, faltantes y horarios o vigencia por revisar.

Haz una copia de seguridad. Prueba primero en WordPress aislado con InnoDB. Si utilizas el laboratorio, actualiza también Connect a 0.7.1 antes de vincular material.

5.13.26 añade la columna nullable equipment_selection a la tabla de reservas. Haz copia de archivos y base de datos. Actualiza primero en pruebas y comprueba la versión de esquema 1.48.0 en la rama de operaciones tras el [ajuste de compatibilidad](INFORME-ESTABILIZACION.md) y los permisos ALTER de la instalación. Vacía la caché del widget tras actualizar. Antes de convertir lotes en alternativas revisa las reservas existentes siguiendo [Material](MATERIAL.md).

## TourFlow 5.13.28 · Operaciones desde /gestor

Registra entregas y devoluciones parciales, aparta equipos dañados y asigna monitores a salidas. En Tarifas puedes publicar y simular importes por temporada, horario y rango de grupo. Puedes limitar las ventas por plazas por monitor. Desde el inicio del gestor revisa retrasos, reparaciones y salidas con personal insuficiente. Las etiquetas QR identifican cada unidad al entregarla o devolverla. Consulta la [guía de operaciones](OPERACIONES.md) antes de usar los módulos.

Conserva una copia de archivos y base de datos. Actualiza primero en pruebas y vacía las cachés del widget. Esta entrega mantiene el esquema 1.47.0 y utiliza opciones del sitio para fichas y movimientos. No cambia la configuración de los marketplaces.
