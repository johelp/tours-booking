[← Volver al índice](../MANUAL.md)

# 20. Instalar el panel como app (PWA)

El [Panel de gestión](19-panel-de-gestion.md) se puede instalar en el celular o la compu como si fuera una app propia — ícono en la pantalla de inicio, se abre en su propia ventana (sin la barra de direcciones del navegador), y puede recibir notificaciones push de nueva reserva, cancelación o solicitud pendiente *(si tenés instalado el satélite de notificaciones — ver más abajo)*.

No hace falta descargar nada de ninguna tienda de apps: es el propio navegador el que ofrece "instalarlo", a partir de la misma URL de siempre (`tu-sitio.com/gestor/`).

## Android (Chrome)

1. Entrá a `tu-sitio.com/gestor/` e iniciá sesión normalmente.
2. Tocá el menú de tres puntos (⋮) arriba a la derecha de Chrome.
3. Elegí **"Agregar a pantalla de inicio"** o **"Instalar app"** (el texto exacto varía según la versión de Chrome).
4. Confirmá el nombre — queda el ícono del panel en tu pantalla de inicio, listo para abrir como cualquier otra app.

## iPhone/iPad (Safari)

Requiere **Safari en iOS/iPadOS 16.4 o más reciente** — versiones anteriores no soportan notificaciones push para apps instaladas así (el resto de la instalación funciona igual, pero sin push).

1. Entrá a `tu-sitio.com/gestor/` en **Safari** (no funciona desde Chrome en iPhone — ahí Safari es el único navegador con el motor real por debajo) e iniciá sesión.
2. Tocá el ícono de compartir (el cuadrado con la flecha hacia arriba), abajo en el centro.
3. Elegí **"Agregar a pantalla de inicio"**.
4. Confirmá el nombre y tocá "Agregar".

## Escritorio (Chrome/Edge)

1. Entrá a `tu-sitio.com/gestor/` e iniciá sesión.
2. Buscá el ícono de instalación (⊕ o un monitor con una flecha) en la barra de direcciones, a la derecha.
3. Hacé clic en "Instalar" — queda como una app de escritorio aparte, con su propio ícono en el dock/barra de tareas.

## El ícono de la app

Usa el **Site Icon** de tu sitio (el mismo favicon que configuraste en **Configuración → General → Identidad del sitio** de WordPress) — si todavía no cargaste uno ahí, el panel usa el logo de marca configurado en TourFlow, o un ícono genérico como último recurso.

## Si no aparece la opción de instalar

- Confirmá que estás en `https://` (no `http://`) — los navegadores no ofrecen instalar sitios sin conexión segura.
- Probá recargar la página una vez más — el navegador necesita haber cargado el manifest (`manifest.webmanifest`) antes de ofrecer la instalación, y a veces tarda un instante la primera vez.
- En iPhone, confirmá que estás usando Safari (no Chrome/Firefox para iOS) y que la versión de iOS es 16.4+.

## Notificaciones push (opcional, requiere el satélite `tourflow-push-notifications`)

Instalar el panel como app **no** activa automáticamente las notificaciones push — son dos cosas separadas. Si tu instalación tiene el satélite de notificaciones:

1. Un operador con permisos de administrador tiene que generar las claves VAPID una sola vez, desde **TourFlow → 🔔 Notificaciones push**.
2. Una vez instalado el panel como app (los pasos de arriba), vas a ver un botón flotante para activar las notificaciones — tocalo y aceptá el permiso que pide el navegador/sistema operativo.
3. A partir de ahí, vas a recibir un push cuando entre una reserva nueva confirmada, se cancele una, o quede una solicitud de fecha/proveedor pendiente de aprobar.

En iPhone, las notificaciones push **solo funcionan si instalaste el panel como app primero** (Safari no las permite dentro de una pestaña normal) — es la razón real de instalarlo así en ese caso, más allá de la comodidad del ícono.
