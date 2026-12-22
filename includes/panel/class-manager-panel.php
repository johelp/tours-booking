<?php
namespace TourFlow\Panel;

defined( 'ABSPATH' ) || exit;

/**
 * Panel de gestión sin wp-admin — fase 1 (Dashboard, Reservas, Calendario,
 * Disponibilidad, Partners, Liquidación de partners, Modo Campo). Ver
 * PROMPT-PANEL-GESTOR.md para el diseño completo (fase 2: Tours — el único
 * refactor real de fondo que queda —, Emails, Log de pagos, este último
 * excluido a propósito por decisión del cliente). Partners es de cara al
 * OPERADOR (ver/dar de alta partners, generar sus links/QR, liquidar
 * comisiones) — nunca un login para que un partner externo entre por su
 * cuenta, eso no se pidió.
 *
 * Patrón confirmado con el cliente contra su otro producto EventFlow
 * (`Organizer_Panel`): página propia en el frontend público de WP (fuera de
 * /wp-admin/), auth por cookie propia (ManagerAuth, nunca la de wp-admin),
 * y — la parte que evita duplicar toda la lógica de negocio de las
 * pantallas admin existentes — al validar la cookie se hace
 * `wp_set_current_user()` SOLO para esta request (nunca se emite cookie de
 * sesión real de WP) y desde ahí se invoca directo `BookingsPage::render()`/
 * `CalendarPage::render()` tal cual, con su propia base de URL para que sus
 * links internos (paginación, ver detalle, nueva reserva) apunten adentro
 * del panel en vez de a wp-admin — ver el nuevo parámetro `$base_url` que
 * se sumó a esas clases para esto, exactamente igual a como ya funcionaban
 * desde AdminMenu (mismo método, sin bifurcar el código).
 *
 * A diferencia de Organizer_Panel: acá los formularios de esas pantallas ya
 * postean a la URL actual (sin `action=""` explícito, WordPress estándar),
 * así que no hace falta el truco de admin-post.php con la variante
 * `_nopriv_` — el mismo `template_redirect` que atiende el GET atiende el
 * POST también, sin registrar nada más.
 *
 * **Segundo mecanismo de auth, más importante de lo que parece**: Modo
 * Campo (`FieldPage`) escanea QR vía `admin-ajax.php` con
 * `wp_ajax_amir_field_scan_lookup` — un hook que WordPress solo dispara si
 * `is_user_logged_in()` es true, y esa función mira la cookie REAL de
 * wp-admin, no la nuestra. `wp_set_current_user()` en `maybe_render()`
 * solo dura lo que dura ESTA request — la llamada `fetch()` del escaneo es
 * una request HTTP nueva y separada, donde el gestor vuelve a verse como
 * anónimo. Por eso `determine_current_user` (el filtro que WordPress usa
 * para resolver "quién sos" al arrancar cualquier request — page load,
 * admin-ajax.php, REST) se engancha acá: si nadie más resolvió un usuario
 * real (prioridad 20, después del chequeo normal de cookie de wp-admin) y
 * la cookie propia del panel es válida, se usa ese `user_id`.
 *
 * **Acotado a propósito** (hallazgo de auditoría de seguridad, 2026-09-24):
 * antes esto corría sin ninguna condición, así que una cookie del panel
 * robada/reusada valía como "logueado" contra CUALQUIER request autenticado
 * del sitio (cualquier AJAX/REST de TourFlow o de cualquier otro plugin
 * instalado), no solo contra el escaneo de QR para el que se pensó — no es
 * una escalación de privilegios (`ManagerAuth::verify_token()` revalida la
 * capability real en cada request de todos modos), pero ensanchaba
 * innecesariamente el radio de una cookie filtrada. `request_needs_panel_auth()`
 * limita el filtro a los dos únicos casos reales que lo necesitan: la
 * llamada AJAX de Modo Campo, y cualquier request al panel mismo (`/gestor/`
 * con pretty permalinks, o `?tourflow_manager_page=...` si el sitio usa
 * permalinks planos — ver `url()` más abajo).
 */
class ManagerPanel {

	const QUERY_VAR      = 'tourflow_manager_page';
	const REWRITE_VERSION_OPTION = 'tourflow_manager_rewrite_version';
	const REWRITE_VERSION        = '2';

	public static function register(): void {
		add_action( 'init', [ self::class, 'add_rewrite_rules' ] );
		add_filter( 'query_vars', [ self::class, 'add_query_vars' ] );
		add_action( 'template_redirect', [ self::class, 'maybe_render' ] );
		add_action( 'init', [ self::class, 'maybe_flush_rewrite_rules' ], 20 );
		add_filter( 'determine_current_user', [ self::class, 'maybe_authenticate_from_cookie' ], 20 );
		add_filter( 'redirect_canonical', [ self::class, 'suppress_canonical_redirect' ], 10, 2 );
	}

	/**
	 * Bug crítico real reportado por el cliente (2026-11-19, book.caliafarm.com
	 * en vivo): CUALQUIER URL del panel (`/gestor/`, `/gestor/{page}`, o el
	 * fallback `index.php?tourflow_manager_page=...`) terminaba en el sitio
	 * público "We're updating our site" en vez de mostrar el panel. Causa
	 * real, confirmada con `curl -L` siguiendo la cadena completa de
	 * redirects: WordPress mismo, no el `.htaccess` ni Cloudflare (ambos
	 * descartados contra la config real). `redirect_canonical()` (del
	 * núcleo de WP, hook `template_redirect`, corre ANTES que
	 * `maybe_render()`) hace dos cosas con cualquier request que no
	 * reconoce como un post/page real: (1) "simplifica" `index.php?x` a
	 * `/?x` quitando el `index.php`; (2) como `/?x` sin ningún query var
	 * reconocido (p/page_id/pagename/etc.) resuelve como `is_front_page()`,
	 * redirige al dominio de `home_url()` — que en esta instalación
	 * headless es `caliafarm.com`, no `book.caliafarm.com`. Pasa en las TRES
	 * formas de la URL por igual, porque las tres terminan canonizándose a
	 * la misma cosa.
	 *
	 * Fix: el punto de extensión que el propio `redirect_canonical()`
	 * expone para este caso exacto — devolver `false` desde este filtro
	 * cancela el redirect, sin tocar nada de la lógica de canonicalización
	 * para el resto del sitio.
	 */
	public static function suppress_canonical_redirect( $redirect_url, $requested_url ) {
		if ( ! empty( $_GET[ self::QUERY_VAR ] ) || get_query_var( self::QUERY_VAR ) ) {
			return false;
		}
		return $redirect_url;
	}

	/**
	 * Nunca pisa una resolución real (prioridad 20, corre después de que
	 * WordPress ya intentó su propia cookie de auth) — si `$user_id` ya
	 * viene con algo, se devuelve tal cual. Acotado a los requests que
	 * realmente lo necesitan, ver `request_needs_panel_auth()` — nunca abre
	 * wp-admin (no se emite ninguna cookie de sesión real de WP acá).
	 */
	public static function maybe_authenticate_from_cookie( $user_id ) {
		if ( $user_id || ! self::request_needs_panel_auth() ) {
			return $user_id;
		}
		return ManagerAuth::current_user_id() ?: $user_id;
	}

	/**
	 * true solo para los dos casos que de verdad necesitan que la cookie del
	 * panel cuente como "logueado" fuera de `maybe_render()` (que ya hace su
	 * propio `wp_set_current_user()` para la request de la página del panel
	 * en sí — este chequeo cubre además esa MISMA request, antes de que
	 * `template_redirect` llegue a `maybe_render()`, y la request AJAX
	 * separada del escaneo de QR). Se apoya en `$_SERVER`/`$_GET` crudos (no
	 * en `get_query_var()`) porque `determine_current_user` puede disparar
	 * antes de que WordPress termine de parsear la request actual.
	 */
	private static function request_needs_panel_auth(): bool {
		if ( wp_doing_ajax() && ( $_REQUEST['action'] ?? '' ) === 'amir_field_scan_lookup' ) {
			return true;
		}

		if ( ! empty( $_GET[ self::QUERY_VAR ] ) ) {
			return true;
		}

		$path = parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ) ?: '';
		return (bool) preg_match( '#(^|/)gestor(/|$)#', $path );
	}

	public static function add_rewrite_rules(): void {
		add_rewrite_rule( '^gestor/?$', 'index.php?' . self::QUERY_VAR . '=dashboard', 'top' );
		add_rewrite_rule( '^gestor/([a-z-]+)/?$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
		// "Agregar a inicio" (PWA, pedido del cliente 2026-11-21) — dos rutas
		// con extensión, por eso van ANTES de la regla genérica de arriba (no
		// matchean `[a-z-]+`, así que no había colisión, pero el orden
		// explícito documenta la intención). Ambas públicas — ver maybe_render(),
		// se sirven antes del gate de login porque no llevan nada sensible.
		add_rewrite_rule( '^gestor/manifest\.webmanifest$', 'index.php?' . self::QUERY_VAR . '=pwa-manifest', 'top' );
		add_rewrite_rule( '^gestor/sw\.js$', 'index.php?' . self::QUERY_VAR . '=pwa-sw', 'top' );
	}

	public static function add_query_vars( array $vars ): array {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/**
	 * `/gestor/` es solo la entrada "linda" — igual que Ticket_Web_View de
	 * EventFlow, la URL canónica interna es por query string, inmune a que
	 * el sitio tenga permalinks "simples" (sin mod_rewrite) activados.
	 *
	 * `site_url('index.php')`, NUNCA la raíz `/` ni `home_url()` — bug real
	 * reportado por el cliente (2026-11-19, book.caliafarm.com en vivo): tras
	 * loguearse como Tour Manager/Panel rápido, `ManagerAuth::
	 * bridge_from_wp_login()` lo manda acá, pero el `.htaccess` de este sitio
	 * (headless, § CLAUDE.md) tiene una regla que redirige la raíz EXACTA
	 * (`RewriteRule ^$ https://caliafarm.com/? [R=302,L]`, "la portada de
	 * book redirige al sitio público") al dominio público — y esa regla
	 * matchea contra el PATH solamente, así que `/` con cualquier querystring
	 * (`home_url('/')+?tourflow_manager_page=...`) también cae ahí, ANTES de
	 * que WordPress llegue a correr. `index.php` como path explícito nunca
	 * matchea `^$` (path vacío) y WordPress lo resuelve exactamente igual
	 * que la raíz con query string — mismo truco que la URL "fea" de
	 * permalinks (`index.php?p=123`), inmune además a que las reglas de
	 * rewrite de `/gestor/` no estén flusheadas. `get_site_url()` en vez de
	 * `home_url()` por la misma razón de siempre (`Core\FrontendUrl`, misma
	 * trampa al revés: un link INTERNO del panel no debe usar `home_url()`,
	 * que en headless puede ser otro dominio).
	 */
	public static function url( string $page, array $extra = [] ): string {
		return add_query_arg( array_merge( [ self::QUERY_VAR => $page ], $extra ), get_site_url( null, '/index.php' ) );
	}

	// ==================== PWA: "Agregar a inicio" ====================
	// Pedido explícito del cliente (2026-11-21): el panel instalado como app
	// en la pantalla de inicio del celular, para el uso diario de Piera y
	// cualquier otro rol. `manifest.webmanifest` + un service worker mínimo
	// alcanzan para que Chrome/Android ofrezcan "Agregar a inicio"; en iOS
	// (Safari ≥ 16.4) alcanza con los meta `apple-mobile-web-app-*` del
	// `<head>` de render_shell() — ningún service worker hace falta ahí para
	// la instalación en sí, solo para recibir push (ver satélite
	// `tourflow-push-notifications`).

	/** URL del logo configurado si existe (cualquier formato) o el ícono genérico bundleado — nunca falla, siempre hay algo que mostrar. */
	/**
	 * Pedido explícito del cliente (2026-11-24): "utiliza el favicon como
	 * icono" — `get_site_icon_url()` es el Site Icon nativo de WordPress
	 * (Configuración → General → Identidad del sitio, lo que WordPress usa
	 * como favicon real), primera opción porque es lo que el cliente ya
	 * configura pensando en "cómo se ve esto en una pestaña/ícono" — el
	 * logo de marca (`amir_brand_logo_url`, pensado para emails/vouchers,
	 * no necesariamente cuadrado) y el SVG genérico del plugin quedan como
	 * fallback, en ese orden, por si el sitio no tiene Site Icon cargado.
	 */
	private static function pwa_icon_url(): string {
		$favicon = get_site_icon_url( 512 );
		if ( $favicon ) {
			return $favicon;
		}
		$logo = trim( (string) get_option( 'amir_brand_logo_url', '' ) );
		return $logo !== '' ? $logo : AMIR_PLUGIN_URL . 'assets/images/panel-icon.svg';
	}

	private static function pwa_icon_type(): string {
		$url = self::pwa_icon_url();
		return preg_match( '/\.svg(\?|$)/i', $url ) ? 'image/svg+xml' : 'image/png';
	}

	/**
	 * `start_url` apunta al dashboard vía `index.php` (ver url(), misma razón:
	 * una instalación headless puede tener la raíz "/" capturada por una
	 * regla de `.htaccess` ajena al plugin). `scope` acota la PWA a `/gestor/`
	 * — nunca el sitio público, que puede ser otro dominio por completo.
	 */
	private static function render_manifest(): void {
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		header( 'Cache-Control: public, max-age=3600' );

		$company = get_option( 'amir_company_name', 'TourFlow' );
		$color   = get_option( 'amir_brand_color', '#1D9E75' );
		$icon    = [
			'src'   => self::pwa_icon_url(),
			'sizes' => 'any',
			'type'  => self::pwa_icon_type(),
			'purpose' => 'any maskable',
		];

		echo wp_json_encode( [
			'name'             => $company . ' — ' . self::tt( 'Panel de gestión', 'Management panel' ),
			'short_name'       => self::tt( 'Panel', 'Panel' ),
			// `scope` tiene que CONTENER a `start_url` por path, no solo por
			// dominio — el navegador lo ignora si no (warning real:
			// "Manifest: property 'scope' ignored. Start url should be
			// within scope of scope URL", reportado 2026-11-24). `start_url`
			// usa `/index.php?...` (desde v5.13.27, para esquivar la regla
			// del .htaccess que redirige la raíz de book.* al sitio
			// público — ver `url()`), así que `scope` tiene que usar ese
			// mismo path, no `/gestor/` (que es un path DISTINTO a
			// `/index.php`, aunque el rewrite los haga equivalentes).
			'start_url'        => self::url( 'dashboard' ),
			'scope'            => get_site_url( null, '/index.php' ),
			'display'          => 'standalone',
			'orientation'      => 'portrait',
			'background_color' => '#f0f6f3',
			'theme_color'      => $color,
			'lang'             => self::lang(),
			'icons'            => [ $icon ],
		] );
	}

	/**
	 * Mínimo indispensable para que Chrome considere al sitio "instalable"
	 * (fetch pass-through, sin caché propia — cachear HTML del panel sería
	 * peligroso, siempre tiene que verse el estado real de las reservas).
	 * Filtro aditivo para que un satélite de notificaciones push sume sus
	 * propios listeners (`push`/`notificationclick`) sin que el núcleo
	 * dependa de que ese satélite esté instalado — ver GUIA-PLUGINS-SATELITE-
	 * TOURFLOW.md, el mismo criterio que `amir_email_render_html`/
	 * `amir_voucher_render_html`: el default ya es correcto sin satélite.
	 */
	private static function render_service_worker(): void {
		header( 'Content-Type: application/javascript; charset=utf-8' );
		header( 'Cache-Control: no-cache' );
		header( 'Service-Worker-Allowed: /gestor/' );

		$default_js = "self.addEventListener('install', () => self.skipWaiting());\n"
			. "self.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()));\n"
			. "// Sin caché propia a propósito: el panel siempre debe mostrar datos en vivo.\n";

		echo apply_filters( 'tourflow_manager_service_worker', $default_js );
	}

	/**
	 * Las reglas de rewrite recién funcionan después de un flush — no hay
	 * evento de "activar plugin" para instalaciones que ya lo tenían
	 * instalado y solo actualizan de versión, así que se autocorrige acá
	 * (mismo criterio que Installer::ensure_booking_status_enum()).
	 */
	public static function maybe_flush_rewrite_rules(): void {
		if ( get_option( self::REWRITE_VERSION_OPTION ) !== self::REWRITE_VERSION ) {
			flush_rewrite_rules();
			update_option( self::REWRITE_VERSION_OPTION, self::REWRITE_VERSION );
		}
	}

	public static function maybe_render(): void {
		$page = get_query_var( self::QUERY_VAR );
		if ( ! $page ) {
			return;
		}

		// Manifest/service worker — PÚBLICOS a propósito (antes del gate de
		// login más abajo): el navegador los pide sin cookies para decidir si
		// el sitio es "instalable", y no llevan ningún dato de la reserva ni
		// del operador. Ver render_manifest()/render_service_worker().
		if ( $page === 'pwa-manifest' ) {
			self::render_manifest();
			exit;
		}
		if ( $page === 'pwa-sw' ) {
			self::render_service_worker();
			exit;
		}

		// `nocache_headers()` por sí solo no alcanza en este hosting — el
		// cliente reportó (2026-11-24) que la lista de "Ver reservas" del
		// Panel rápido devuelve SIEMPRE la misma respuesta ("33/24, No
		// bookings") sin importar el rango o el término de búsqueda que se
		// le pase por querystring, incluso confirmando que el parámetro
		// `search=` SÍ llega al servidor — síntoma clásico de un plugin de
		// caché de página de HOSTING (LiteSpeed Cache, ya sospechado antes
		// en este mismo sitio, CONTRIBUTING.md § 16.77) cacheando esta ruta
		// ignorando el querystring, pese a los headers HTTP estándar de
		// `nocache_headers()`. `DONOTCACHEPAGE` es la convención que
		// LiteSpeed Cache/WP Super Cache/W3TC/WP Rocket respetan de forma
		// explícita para EXCLUIR una página — más confiable que depender
		// solo de `Cache-Control`. El header `X-LiteSpeed-Cache-Control`
		// es el mecanismo propio de LiteSpeed Cache para el mismo fin,
		// documentado por ese plugin, por si la constante no alcanza.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
		header( 'Content-Type: text/html; charset=utf-8' );

		// Refuerzo adicional (2026-11-24, el cliente siguió viendo
		// respuestas desactualizadas incluso purgando caché y probando en
		// incógnito, lo que descarta Cloudflare y el caché del propio
		// navegador — ver CONTRIBUTING.md § 16.136): el plugin "LiteSpeed
		// Cache" para WordPress expone su PROPIO hook, documentado para que
		// plugins de terceros marquen una página como no-cacheable desde
		// DENTRO de WordPress — más directo que depender de que el módulo
		// de caché del SERVIDOR interprete bien un header HTTP genérico.
		// `do_action()` no falla si el plugin LiteSpeed Cache no está
		// instalado (un hook sin listeners registrados no hace nada).
		do_action( 'litespeed_control_set_nocache', 'TourFlow manager panel — contenido por sesión, nunca cacheable' );

		if ( $page === 'logout' ) {
			ManagerAuth::clear_cookie();
			wp_safe_redirect( self::url( 'login' ) );
			exit;
		}

		if ( $page === 'login' ) {
			self::render_login();
			exit;
		}

		$user_id = ManagerAuth::current_user_id();
		if ( ! $user_id ) {
			wp_safe_redirect( self::url( 'login' ) );
			exit;
		}

		// Truco central (ver docstring de la clase): a partir de acá,
		// current_user_can()/wp_nonce_field()/check_admin_referer() de
		// cualquier clase admin ya existente funcionan sin cambios — nunca
		// se emitió una cookie de sesión real de WP, esto vive solo en el
		// contexto de PHP de esta request puntual.
		wp_set_current_user( $user_id );

		// "Panel rápido" (2026-09-15, ver QuickSection) — un usuario con
		// SOLO alguno de los dos roles chicos (sin manage_amir_booking/
		// manage_options) queda encerrado en esa única sección, sin importar
		// qué URL del panel haya pedido — mismo criterio de "no mostrar lo
		// que no puede usar" que ya aplica is_ssl()/capabilities en el resto
		// del panel, pero acá hace falta un gate explícito porque el switch
		// de abajo no valida capability por caso (cada sub-render() sí lo
		// hace, pero eso solo evita el wp_die, no lo manda al lugar correcto).
		if ( self::is_quick_only() && ! in_array( $page, [ 'rapido', 'rapido-reservas', 'rapido-calendario', 'rapido-disponibilidad' ], true ) ) {
			wp_safe_redirect( self::url( 'rapido' ) );
			exit;
		}

		switch ( $page ) {
			case 'rapido':
				self::render_shell(
					self::tt( 'Panel rápido', 'Quick panel' ),
					self::nav( 'rapido' ) . self::capture( function () {
						QuickSection::render_dashboard( self::url( 'rapido' ), self::lang() );
					} )
				);
				break;

			case 'rapido-reservas':
				self::render_shell(
					self::tt( 'Reservas', 'Bookings' ),
					self::nav( 'rapido-reservas' ) . self::capture( function () {
						QuickSection::render_reservas( self::url( 'rapido-reservas' ), self::lang() );
					} )
				);
				break;

			case 'rapido-calendario':
				self::render_shell(
					self::tt( 'Calendario', 'Calendar' ),
					self::nav( 'rapido-calendario' ) . self::capture( function () {
						QuickSection::render_calendario( self::url( 'rapido-calendario' ), self::lang() );
					} )
				);
				break;

			case 'rapido-disponibilidad':
				self::render_shell(
					self::tt( 'Disponibilidad', 'Availability' ),
					self::nav( 'rapido-disponibilidad' ) . self::capture( function () {
						QuickSection::render_disponibilidad( self::url( 'rapido-disponibilidad' ), self::lang() );
					} )
				);
				break;

			case 'tours':
				self::render_shell(
					self::tt( 'Tours', 'Tours' ),
					self::nav( 'tours' ) . self::main( function () {
						ToursSection::render( self::url( 'tours' ), self::lang() );
					} ),
					true,
					ToursSection::needs_media()
				);
				break;

			case 'habitaciones':
				self::render_shell(
					self::tt( 'Habitaciones', 'Rooms' ),
					self::nav( 'habitaciones' ) . self::main( function () {
						RoomsSection::render( self::url( 'habitaciones' ), self::lang() );
					} ),
					true,
					RoomsSection::needs_media()
				);
				break;

			case 'disponibilidad-habitaciones':
				self::render_shell(
					self::tt( 'Disponibilidad de habitaciones', 'Room availability' ),
					self::nav( 'disponibilidad-habitaciones' ) . self::main( function () {
						if ( ! \AmirBooking\Core\Plugin::rooms_enabled() ) {
							wp_die( esc_html( self::tt( 'El módulo de habitaciones está desactivado. Actívalo en Configuración → Módulos.', 'The rooms module is turned off. Turn it on in Settings → Modules.' ) ) );
						}
						if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_amir_booking' ) ) {
							wp_die( esc_html( self::tt( 'No tienes permisos suficientes para acceder a esta página.', 'You do not have sufficient permissions to access this page.' ) ) );
						}
						( new \TourFlow\Rooms\RoomAvailabilityPage() )->render( self::url( 'disponibilidad-habitaciones' ) );
					} )
				);
				break;

			case 'reservas':
				self::render_shell(
					self::tt( 'Reservas', 'Bookings' ),
					self::nav( 'reservas' ) . self::main( function () {
						$p = new \AmirBooking\Admin\BookingsPage();
						$p->set_lang( self::lang() );
						$p->render( self::url( 'reservas' ) );
					} )
				);
				break;

			case 'calendario':
				self::render_shell(
					self::tt( 'Calendario', 'Calendar' ),
					self::nav( 'calendario' ) . self::main( function () {
						$p = new \AmirBooking\Admin\CalendarPage();
						$p->set_lang( self::lang() );
						$p->render( self::url( 'calendario' ), self::url( 'reservas' ) );
					} )
				);
				break;

			case 'modo-campo':
				// Sin self::nav() en el body a propósito: FieldPage ya trae su
				// propio header compacto pensado para celular ("← Volver" /
				// "Panel completo →") — la sidebar de escritorio del panel
				// solo restaría espacio en una pantalla angosta.
				self::render_shell(
					self::tt( 'Modo campo', 'Field mode' ),
					self::capture( function () {
						$p = new \AmirBooking\Admin\FieldPage();
						$p->set_lang( self::lang() );
						$p->render( self::url( 'modo-campo' ) );
					} )
				);
				break;

			case 'disponibilidad':
				self::render_shell(
					self::tt( 'Disponibilidad', 'Availability' ),
					self::nav( 'disponibilidad' ) . self::main( function () {
						$p = new \AmirBooking\Admin\AvailabilityPage();
						$p->set_lang( self::lang() );
						$p->render( self::url( 'disponibilidad' ) );
					} )
				);
				break;

			case 'partners':
				self::render_shell(
					self::tt( 'Partners', 'Partners' ),
					self::nav( 'partners' ) . self::main( function () {
						$p = new \AmirBooking\Admin\PartnersPage();
						$p->set_lang( self::lang() );
						$p->render( self::url( 'partners' ), self::url( 'reservas' ) );
					} )
				);
				break;

			case 'liquidacion-partners':
				self::render_shell(
					self::tt( 'Liquidación de partners', 'Partner payouts' ),
					self::nav( 'liquidacion-partners' ) . self::main( function () {
						$p = new \AmirBooking\Admin\PartnerPayoutsPage();
						$p->set_lang( self::lang() );
						$p->render();
					} )
				);
				break;

			case 'dashboard':
			default:
				self::render_dashboard();
				break;
		}
		exit;
	}

	// ==================== LOGIN ====================

	private static function render_login(): void {
		$error = '';

		if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) === 'POST' ) {
			if ( \AmirBooking\Core\RateLimiter::too_many_attempts(
				'tourflow_manager_login_' . \AmirBooking\Core\RateLimiter::client_ip(), 10, 5 * MINUTE_IN_SECONDS
			) ) {
				$error = self::tt( 'Demasiados intentos — probá de nuevo en unos minutos.', 'Too many attempts — try again in a few minutes.' );
			} else {
				$token = ManagerAuth::login(
					sanitize_text_field( wp_unslash( $_POST['username'] ?? '' ) ),
					(string) ( $_POST['password'] ?? '' )
				);

				if ( $token ) {
					ManagerAuth::set_cookie( $token );
					wp_safe_redirect( self::url( 'dashboard' ) );
					exit;
				}
				$error = self::tt( 'Usuario o contraseña incorrectos.', 'Incorrect username or password.' );
			}
		}

		$company = get_option( 'amir_company_name', 'TourFlow' );

		self::render_shell(
			self::tt( 'Panel de gestión', 'Management panel' ),
			'<div class="tfp-login-wrap">
				<div class="tfp-login-card">
					<div class="tfp-login-brand">' . esc_html( $company ) . '</div>
					<h1>' . esc_html( self::tt( 'Panel de gestión', 'Management panel' ) ) . '</h1>
					' . ( $error ? '<p class="tfp-error">' . esc_html( $error ) . '</p>' : '' ) . '
					<form method="post">
						<label>' . esc_html( self::tt( 'Usuario', 'Username' ) ) . '<input type="text" name="username" required autofocus autocomplete="username"></label>
						<label>' . esc_html( self::tt( 'Contraseña', 'Password' ) ) . '<input type="password" name="password" required autocomplete="current-password"></label>
						<button type="submit" class="tfp-btn tfp-btn--primary">' . esc_html( self::tt( 'Entrar', 'Sign in' ) ) . '</button>
					</form>
				</div>
			</div>',
			false
		);
	}

	// ==================== DASHBOARD ====================

	private static function render_dashboard(): void {
		$dashboard = new \AmirBooking\Admin\DashboardPage();
		$dashboard->set_bookings_base_url( self::url( 'reservas' ) );

		$today    = current_time( 'Y-m-d' );
		$tomorrow = date( 'Y-m-d', strtotime( '+1 day' ) );

		$today_data    = $dashboard->get_day_summary( $today );
		$tomorrow_data = $dashboard->get_day_summary( $tomorrow );

		$rooms_enabled  = \AmirBooking\Core\Plugin::rooms_enabled();
		$today_rooms    = $rooms_enabled ? $dashboard->get_room_day_summary( $today ) : [ 'arrivals' => [], 'departures' => [] ];
		$tomorrow_rooms = $rooms_enabled ? $dashboard->get_room_day_summary( $tomorrow ) : [ 'arrivals' => [], 'departures' => [] ];

		ob_start();
		\AmirBooking\Admin\DashboardPage::day_list_styles();
		$day_list_css = ob_get_clean();

		$google_card = '';
		if ( $rooms_enabled ) {
			$connected = \AmirBooking\Core\GoogleCalendarSync::is_connected();
			$google_card = '<div class="tfp-card tfp-google-card">
				<div class="tfp-card-title">📆 ' . esc_html( self::tt( 'Google Calendar', 'Google Calendar' ) ) . '</div>'
				. ( $connected
					? '<p class="tfp-ok">✅ ' . esc_html( self::tt( 'Conectado — las reservas confirmadas se sincronizan solas.', 'Connected — confirmed bookings sync automatically.' ) ) . '</p>'
					: '<p class="tfp-warn">⚠️ ' . esc_html( self::tt( 'No conectado — pedile al administrador que lo conecte desde TourFlow → Configuración.', 'Not connected — ask the administrator to connect it from TourFlow → Settings.' ) ) . '</p>' )
				. '</div>';
		}

		// Accesos rápidos — mismo criterio que el resto del panel: reusar URLs
		// ya existentes de las pantallas reales (Tours/Reservas ya soportan
		// ?action=new) en vez de duplicar formularios. Pedido implícito del
		// cliente al pedir "óptimo, práctico" para la operación diaria — la
		// acción más común (cargar algo nuevo) queda a un clic desde la
		// pantalla de entrada del panel, no a 2-3 navegaciones.
		$quick_actions = '<a class="tfp-quick-action" href="' . esc_url( add_query_arg( 'action', 'new', self::url( 'reservas' ) ) ) . '"><span class="tfp-quick-icon">📋</span>' . esc_html( self::tt( 'Nueva reserva', 'New booking' ) ) . '</a>'
			. '<a class="tfp-quick-action" href="' . esc_url( add_query_arg( 'action', 'new', self::url( 'tours' ) ) ) . '"><span class="tfp-quick-icon">🏄</span>' . esc_html( self::tt( 'Nuevo tour', 'New tour' ) ) . '</a>'
			. '<a class="tfp-quick-action" href="' . esc_url( self::url( 'modo-campo' ) ) . '"><span class="tfp-quick-icon">📱</span>' . esc_html( self::tt( 'Escanear voucher', 'Scan voucher' ) ) . '</a>'
			. '<a class="tfp-quick-action" href="' . esc_url( self::url( 'partners' ) ) . '"><span class="tfp-quick-icon">🤝</span>' . esc_html( self::tt( 'Nuevo partner', 'New partner' ) ) . '</a>';

		self::render_shell(
			self::tt( 'Dashboard', 'Dashboard' ),
			self::nav( 'dashboard' ) . '
			<main class="tfp-main">
				<div class="tfp-title-row">
					<h1>' . esc_html( self::tt( 'Dashboard', 'Dashboard' ) ) . '</h1>
					<span class="tfp-version">TourFlow v' . esc_html( AMIR_VERSION ) . '</span>
				</div>

				<div class="tfp-quick-actions">' . $quick_actions . '</div>

				<div class="tfp-stats">
					<div class="tfp-stat"><span>' . esc_html( self::tt( 'Reservas hoy', 'Bookings today' ) ) . '</span><strong>' . esc_html( $today_data['total_bookings'] ) . '</strong></div>
					<div class="tfp-stat"><span>' . esc_html( self::tt( 'Personas hoy', 'People today' ) ) . '</span><strong>' . esc_html( $today_data['total_pax'] ) . '</strong></div>
					<div class="tfp-stat"><span>' . esc_html( self::tt( 'Reservas mañana', 'Bookings tomorrow' ) ) . '</span><strong>' . esc_html( $tomorrow_data['total_bookings'] ) . '</strong></div>
					<div class="tfp-stat"><span>' . esc_html( self::tt( 'Personas mañana', 'People tomorrow' ) ) . '</span><strong>' . esc_html( $tomorrow_data['total_pax'] ) . '</strong></div>
				</div>

				' . $google_card . '

				<style>' . $day_list_css . '</style>

				<div class="tfp-card">
					<h2>' . esc_html( self::tt( 'Hoy', 'Today' ) ) . '</h2>
					' . self::capture( function () use ( $dashboard, $today_data ) { $dashboard->render_day_tours( $today_data['tours'] ); } ) . '
					' . ( $rooms_enabled ? self::capture( function () use ( $dashboard, $today_rooms ) { $dashboard->render_day_rooms( $today_rooms ); } ) : '' ) . '
				</div>

				<div class="tfp-card">
					<h2>' . esc_html( self::tt( 'Mañana', 'Tomorrow' ) ) . '</h2>
					' . self::capture( function () use ( $dashboard, $tomorrow_data ) { $dashboard->render_day_tours( $tomorrow_data['tours'] ); } ) . '
					' . ( $rooms_enabled ? self::capture( function () use ( $dashboard, $tomorrow_rooms ) { $dashboard->render_day_rooms( $tomorrow_rooms ); } ) : '' ) . '
				</div>
			</main>'
		);
	}

	// ==================== SHELL / NAV ====================

	/**
	 * Los formularios de filtro de las pantallas reusadas de wp-admin
	 * (Reservas, Liquidación de partners, Modo campo...) son `<form method="get">`
	 * sin `action`: enviarían a la URL actual con SOLO sus campos, perdiendo
	 * `tourflow_manager_page`, y WordPress mostraría el blog. Se les agrega la
	 * acción correcta y el campo oculto del panel. Los que ya traen `action`
	 * (Panel rápido) no se tocan.
	 */
	private static function fix_get_forms( string $html ): string {
		$page   = (string) get_query_var( self::QUERY_VAR );
		$action = esc_url( get_site_url( null, '/index.php' ) );
		if ( $page === '' ) {
			return $html;
		}
		return preg_replace_callback(
			'/<form\b([^>]*)>/i',
			function ( $m ) use ( $page, $action ) {
				$attrs = $m[1];
				if ( ! preg_match( '/method\s*=\s*["\']get["\']/i', $attrs ) || preg_match( '/\baction\s*=/i', $attrs ) ) {
					return $m[0];
				}
				return '<form' . $attrs . ' action="' . $action . '"><input type="hidden" name="' . esc_attr( self::QUERY_VAR ) . '" value="' . esc_attr( $page ) . '">';
			},
			$html
		);
	}

	/**
	 * Sin `wp_head()`/`wp_footer()` — HTML propio completo. Carga el CSS de
	 * admin de WordPress (common/forms/buttons/dashicons) + admin.css/
	 * panel.css propios, para poder reusar `.button`/`.notice`/`.wrap`/
	 * `.ab-*` de BookingsPage/CalendarPage sin reescribir un solo estilo de
	 * esas clases — mismo truco ya validado en producción por
	 * Organizer_Panel::render_shell() de EventFlow (`wp_print_styles()`
	 * fuera de wp-admin, reskineado encima con un CSS propio).
	 */
	private static function render_shell( string $title, string $body, bool $with_nav = true, bool $with_media = false ): void {
		wp_enqueue_style( 'common' );
		wp_enqueue_style( 'forms' );
		wp_enqueue_style( 'buttons' );
		wp_enqueue_style( 'dashicons' );
		// Tours (galería/itinerario) usa wp.media — mismo truco que
		// Organizer_Panel::render_shell() de EventFlow: encolar ANTES de
		// imprimir estilos, e imprimir scripts + plantillas de media
		// DESPUÉS del body (wp_print_media_templates() necesita que el
		// DOM del formulario ya exista).
		if ( $with_media ) {
			wp_enqueue_media();
		}
		$company = esc_html( get_option( 'amir_company_name', 'TourFlow' ) );
		?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $title . ' — ' . $company ); ?></title>
<?php // PWA — "Agregar a inicio" (pedido del cliente 2026-11-21). Android/Chrome
      // lee manifest+service worker; iOS/Safari ignora el manifest para el ícono
      // y usa apple-touch-icon + estos meta, sin service worker para instalarse. ?>
<link rel="manifest" href="<?php echo esc_url( self::url( 'pwa-manifest' ) ); ?>">
<meta name="theme-color" content="<?php echo esc_attr( get_option( 'amir_brand_color', '#1D9E75' ) ); ?>">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="<?php echo esc_attr( get_option( 'amir_company_name', 'TourFlow' ) ); ?>">
<link rel="apple-touch-icon" href="<?php echo esc_url( self::pwa_icon_url() ); ?>">
<?php wp_print_styles(); ?>
<link rel="stylesheet" href="<?php echo esc_url( AMIR_PLUGIN_URL . 'assets/css/admin.css?v=' . AMIR_VERSION ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( AMIR_PLUGIN_URL . 'assets/css/panel.css?v=' . AMIR_VERSION ); ?>">
<style><?php echo \AmirBooking\Core\WidgetTheme::render_inline_css(); ?></style>
<script>
/* `ajaxurl`/`amirAdminData` son globales que WordPress y AdminMenu::enqueue_assets()
   solo definen dentro de wp-admin (admin_enqueue_scripts nunca corre acá,
   somos frontend) — varias pantallas reusadas (BookingsPage, FieldPage) los
   dan por puestos en su JS embebido (reprogramar por AJAX/REST, escaneo de
   voucher). Se replican tal cual en vez de tocar esas pantallas. */
var ajaxurl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
var amirAdminData = <?php echo wp_json_encode( [
	'apiUrl'   => rest_url( 'amir/v1/' ),
	'nonce'    => wp_create_nonce( 'wp_rest' ),
	'currency' => get_option( 'amir_currency', 'MXN' ),
	'siteUrl'  => get_site_url(),
	'version'  => AMIR_VERSION,
] ); ?>;
if ( 'serviceWorker' in navigator ) {
	// Registro silencioso — si falla (navegador viejo, sitio sin HTTPS en
	// desarrollo local), el panel sigue funcionando igual, solo sin la
	// opción de "Agregar a inicio" ni notificaciones push. `scope` explícito
	// a `/gestor/` — la URL del script es `index.php?...` (robusta contra
	// reglas de rewrite sin flushear, mismo criterio que url()), así que sin
	// esto el navegador pediría el scope por default de `index.php` (la
	// raíz del sitio), que el header `Service-Worker-Allowed: /gestor/` de
	// render_service_worker() rechazaría en silencio.
	navigator.serviceWorker.register(
		<?php echo wp_json_encode( self::url( 'pwa-sw' ) ); ?>,
		{ scope: <?php echo wp_json_encode( get_site_url( null, '/gestor/' ) ); ?> }
	).catch( function () {} );
}
</script>
<?php
// Punto de extensión para un satélite (ej. notificaciones push) que
// necesite sumar su propio <script>/<link> al panel sin tocar el núcleo —
// mismo criterio aditivo que amir_email_render_html/amir_voucher_render_html,
// pero como action (no hay nada que transformar, solo imprimir).
do_action( 'tourflow_manager_panel_head' );
?>
</head>
<body class="wp-core-ui tfp-body<?php echo $with_nav ? '' : ' tfp-body--login'; ?>">
<?php
echo self::fix_get_forms( $body );
if ( $with_media ) {
	wp_print_scripts();
	wp_print_media_templates();
}
do_action( 'tourflow_manager_panel_footer' );
?>
</body>
</html>
		<?php
	}

	/**
	 * true si el usuario logueado SOLO tiene alguno de los dos roles chicos
	 * del "Panel rápido" (`QuickPanelRole`) — sin `manage_amir_booking` ni
	 * `manage_options`, que dan acceso al panel completo. Se usa para
	 * encerrarlo en esa única sección (`maybe_render()`) y recortar el menú
	 * (`nav()`) — nunca para decidir QUÉ ve adentro de esa sección, eso lo
	 * resuelve QuickSection con sus propias dos capabilities.
	 */
	private static function is_quick_only(): bool {
		return ! current_user_can( 'manage_amir_booking' ) && ! current_user_can( 'manage_options' )
			&& current_user_can( \AmirBooking\Core\QuickPanelRole::CAP_VIEW );
	}

	private static function nav( string $active ): string {
		// Panel rápido: SOLO estas 2 páginas — nunca debe poder navegar a
		// Tours/Disponibilidad/Partners/etc., ni siquiera tecleando la URL
		// (maybe_render() ya lo redirige, esto es además para no mostrarle
		// links a lugares a los que no puede entrar). Hasta v5.13.31 esto
		// usaba un `<nav>` propio, más simple, SIN el mecanismo de drawer
		// (checkbox+hamburguesa+overlay) que el menú completo recibió en
		// v5.11.2 — bug real reportado por el cliente (2026-11-22): en
		// celular, `.tfp-sidebar` igual queda sujeta al mismo media query de
		// `panel.css` (`transform:translateX(-100%)` por debajo de 782px)
		// pero sin el checkbox que la trae de vuelta, así que quedaba
		// literalmente fuera de pantalla sin forma de abrirla. Unificado:
		// ambos casos arman su propio `$items` y comparten el MISMO HTML de
		// abajo (un solo lugar que mantener, un solo mecanismo de drawer).
		if ( self::is_quick_only() ) {
			$items = [
				'rapido'                => [ '🏠', self::tt( 'Dashboard', 'Dashboard' ) ],
				'rapido-reservas'       => [ '📋', self::tt( 'Reservas', 'Bookings' ) ],
				'rapido-calendario'     => [ '📅', self::tt( 'Calendario', 'Calendar' ) ],
				'rapido-disponibilidad' => [ '🗓', self::tt( 'Disponibilidad', 'Availability' ) ],
			];
		} else {
			$items = [
				'dashboard'   => [ '🏠', self::tt( 'Dashboard', 'Dashboard' ) ],
				'tours'       => [ '🏄', self::tt( 'Tours', 'Tours' ) ],
			];
			// Habitaciones — Pro Max únicamente, el CPT flow_room ni se
			// registra en otras ediciones (RoomPostType::register()).
			if ( \AmirBooking\Core\Plugin::rooms_enabled() ) {
				$items['habitaciones'] = [ '🛏', self::tt( 'Habitaciones', 'Rooms' ) ];
			}
			$items += [
				'reservas'    => [ '📋', self::tt( 'Reservas', 'Bookings' ) ],
				'calendario'  => [ '📅', self::tt( 'Calendario', 'Calendar' ) ],
				'modo-campo'  => [ '📱', self::tt( 'Modo campo', 'Field mode' ) ],
				'disponibilidad' => [ '🗓', self::tt( 'Disponibilidad', 'Availability' ) ],
				'partners'    => [ '🤝', self::tt( 'Partners', 'Partners' ) ],
				'liquidacion-partners' => [ '💸', self::tt( 'Liquidación', 'Payouts' ) ],
			];
		}

		$links = '';
		foreach ( $items as $slug => [ $icon, $label ] ) {
			$is_active = $slug === $active ? ' is-active' : '';
			$links .= '<a class="tfp-nav-link' . $is_active . '" href="' . esc_url( self::url( $slug ) ) . '">' . $icon . ' ' . esc_html( $label ) . '</a>';
		}

		$company     = esc_html( get_option( 'amir_company_name', 'TourFlow' ) );
		$active_label = isset( $items[ $active ] ) ? $items[ $active ][1] : self::tt( 'Dashboard', 'Dashboard' );

		// Checkbox oculto + <label for> = drawer mobile sin una línea de JS
		// (mismo truco que el resto del panel usa para no depender de
		// admin-ajax.php fuera de contexto). En desktop (>900px) el checkbox
		// y la topbar quedan ocultos por CSS y el sidebar vuelve a ser fijo,
		// como siempre. Reemplaza al nav horizontal con scroll lateral de
		// v5.11.1 — usable pero no se sentía a la altura de un panel de
		// gestión real (pedido explícito del cliente, 2026-09-12: "100%
		// adaptable a móviles").
		return '<input type="checkbox" id="tfp-nav-toggle" class="tfp-nav-toggle" hidden>
		<header class="tfp-topbar">
			<label for="tfp-nav-toggle" class="tfp-hamburger" aria-label="' . esc_attr( self::tt( 'Abrir menú', 'Open menu' ) ) . '"><span></span><span></span><span></span></label>
			<span class="tfp-topbar-title">' . esc_html( $active_label ) . '</span>
		</header>
		<label for="tfp-nav-toggle" class="tfp-nav-overlay" aria-hidden="true"></label>
		<nav class="tfp-sidebar">
			<div class="tfp-sidebar-brand">' . $company . '</div>
			<div class="tfp-sidebar-links">' . $links . '</div>
			<a class="tfp-nav-link tfp-nav-logout" href="' . esc_url( self::url( 'logout' ) ) . '">🚪 ' . esc_html( self::tt( 'Cerrar sesión', 'Log out' ) ) . '</a>
		</nav>';
	}

	// ==================== HELPERS ====================

	/**
	 * Idioma del panel — sigue el idioma GENERAL del sitio (`get_locale()`),
	 * no el perfil del usuario logueado. Decisión explícita del cliente
	 * (2026-09-12): "el idioma del dashboard debería ser el mismo que el
	 * del sitio WordPress" — a propósito distinto de `get_user_locale()`,
	 * que es lo que siguen usando estas mismas pantallas dentro de
	 * wp-admin (sin cambios ahí). Se lo pasamos a cada pantalla reusada vía
	 * `set_lang()` para que TODO el contenido del panel — no solo el
	 * sidebar/dashboard propios — quede en el idioma del sitio.
	 */
	private static function lang(): string {
		return strpos( get_locale(), 'en' ) === 0 ? 'en' : 'es';
	}

	private static function tt( string $es, string $en ): string {
		return self::lang() === 'en' ? $en : $es;
	}

	/**
	 * Contenido de una pantalla dentro de `.tfp-main`. `body.tfp-body` es
	 * flex en fila (sidebar | contenido): sin este envoltorio cada bloque de
	 * la pantalla queda como una columna suelta al lado de las demás.
	 */
	private static function main( callable $callback ): string {
		return '<main class="tfp-main">' . self::capture( $callback ) . '</main>';
	}

	/** Ejecuta $callback capturando su salida — usado para insertar el HTML `echo`-eado de clases admin reusadas dentro de nuestro propio layout. */
	private static function capture( callable $callback ): string {
		ob_start();
		$callback();
		return ob_get_clean();
	}
}
