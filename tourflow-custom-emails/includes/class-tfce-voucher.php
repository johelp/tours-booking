<?php
namespace TourFlowCustomEmails;

defined( 'ABSPATH' ) || exit;

/**
 * Plantilla del voucher PDF (pedido del cliente 2026-11-19: "¿se puede editar
 * con HTML al igual que los emails?") — usa el filtro `amir_voucher_render_html`
 * agregado al núcleo en VoucherGenerator::render_pdf_html() y
 * CartVoucherGenerator::build_cart_document() ese mismo día, mismo patrón
 * aditivo que Template (emails): sin plantilla guardada, el HTML por defecto
 * de TourFlow sigue intacto.
 *
 * Dos tipos, pantalla separada de Template/Settings (los emails) porque el
 * set de variables es distinto (items_html/qr_img/logo_img ya vienen armados
 * como HTML, no hay botones ni {{pay_url}}) y porque, a diferencia de un
 * email, no hay "enviar prueba" real — el botón de prueba de acá abre el HTML
 * renderizado en una pestaña del navegador (una aproximación: ver el aviso
 * en pantalla sobre las diferencias reales con el PDF final).
 *
 * Motor de PDF (2026-12-01, pedido del cliente: la personalización "es algo
 * limitada ya que es con fpdf o algo así"): el núcleo usa TCPDF para el
 * voucher DEFAULT de TourFlow (sin tocar, cero riesgo para sitios sin esta
 * personalización) pero, en cuanto HAY una plantilla propia guardada acá
 * (justo lo que detecta VoucherGenerator::$last_render_customized comparando
 * el HTML antes/después de este filtro), renderiza con Dompdf en vez de
 * TCPDF — mucho más CSS real (background-color en cualquier elemento,
 * border-radius, box-shadow, gradientes) sin tener que tocar nada acá.
 *
 * IMPORTANTE (documentado también en pantalla): en Pro Max el checkout de
 * carrito es el único camino incluso para un solo tour — la plantilla que de
 * verdad se usa casi siempre ahí es la de "Carrito" (tipo 'cart'), no la
 * "Individual" (tipo 'single', que solo se ve en instalaciones Lite/Pro con
 * el widget clásico, sin carrito). Mismo bug real que ya pasó una vez con el
 * email de confirmación (v5.13.18) por no cubrir el camino de carrito.
 */
final class Voucher {

	public const OPT_TEMPLATES = 'tfce_voucher_templates';
	public const MENU_SLUG     = 'tourflow-custom-voucher';

	public static function register(): void {
		add_filter( 'amir_voucher_render_html', [ __CLASS__, 'maybe_render' ], 10, 5 );
		add_action( 'admin_menu', [ __CLASS__, 'add_menu' ] );
	}

	// ── Filtro: reemplazo real en el PDF ───────────────────────────────────

	/**
	 * @param string $html HTML que el núcleo ya armó (el default si no reemplazamos nada).
	 * @param object $booking Fila de amir_bookings (reserva individual, o la primera del carrito).
	 * @param array<string,string> $vars Variables ya resueltas por el núcleo (ver VoucherGenerator).
	 * @param object $generator Instancia de VoucherGenerator/CartVoucherGenerator en curso.
	 * @param string $voucher_type 'single' o 'cart'.
	 */
	public static function maybe_render( string $html, object $booking, array $vars, object $generator, string $voucher_type ): string {
		$lang     = (string) ( $booking->lang ?? '' );
		$template = self::template_for( $voucher_type, $lang );
		if ( $template === '' ) {
			return $html;
		}
		return Renderer::render_generic( $template, $vars );
	}

	// ── Catálogo ────────────────────────────────────────────────────────────

	/** @return array<string,array{label:array{es:string,en:string},when:array{es:string,en:string},vars:string[]}> */
	public static function types(): array {
		return [
			'single' => [
				'label' => [ 'es' => 'Voucher individual', 'en' => 'Individual voucher' ],
				'when'  => [ 'es' => 'Voucher de UNA sola reserva (widget clásico, sin carrito). En Pro Max casi nunca se usa — ahí el checkout de carrito es el único camino, ver "Voucher de carrito".', 'en' => 'Voucher for a SINGLE booking (classic widget, no cart). Almost never used on Pro Max — there, cart checkout is the only path, see "Cart voucher".' ],
				'vars'  => [ 'booking_ref', 'customer_name', 'customer_email', 'customer_phone', 'tour_name', 'tour_date', 'time', 'people', 'total', 'meeting_point', 'maps_url', 'company_name', 'wa_phone', 'site_url', 'logo_img', 'qr_img', 'booked_on', 'brand_color' ],
			],
			'cart' => [
				'label' => [ 'es' => 'Voucher de carrito', 'en' => 'Cart voucher' ],
				'when'  => [ 'es' => 'Voucher general de una compra (Pro Max): 1 o más ítems (tours, habitaciones, extras) en un solo checkout. Es el que recibe CUALQUIER reserva en Pro Max, incluso de un solo ítem.', 'en' => 'General voucher for a purchase (Pro Max): 1 or more items (tours, rooms, extras) in a single checkout. This is the one ANY booking gets on Pro Max, even a single item.' ],
				'vars'  => [ 'booking_ref', 'customer_name', 'customer_email', 'customer_phone', 'items_html', 'items_count', 'pending_count', 'addons_html', 'total', 'company_name', 'wa_phone', 'site_url', 'logo_img', 'qr_img', 'brand_color' ],
			],
		];
	}

	public static function exists( string $type ): bool {
		return isset( self::types()[ $type ] );
	}

	public static function label( string $type, bool $en ): string {
		$t = self::types()[ $type ]['label'] ?? null;
		return $t ? $t[ $en ? 'en' : 'es' ] : $type;
	}

	/**
	 * CSS @font-face con una fuente script ("Dancing Script", SIL Open Font
	 * License — ver assets/fonts/OFL.txt) embebida como TTF en base64 —
	 * pedido del cliente 2026-12-01 ("el voucher pueda tener más estilo",
	 * con una carta de bienvenida de Calia Farm como referencia visual: papel
	 * color crema, títulos en letra cursiva/caligráfica).
	 *
	 * Probado explícitamente antes de usarse: Dompdf con @font-face en
	 * formato WOFF (vía data URI) NO cargaba la fuente y caía en silencio a
	 * un serif por defecto — con el mismo archivo en TTF sí funciona. Por
	 * eso se bundlea el .ttf, no un .woff (aunque sea más liviano).
	 *
	 * No se usa para las dos plantillas base (serían ilegibles con montos y
	 * fechas en letra cursiva) — solo en la plantilla "Clásica", para el
	 * título/saludo, nunca para datos (referencia, fechas, montos).
	 */
	private static function script_font_css(): string {
		static $cache = null;
		if ( $cache !== null ) {
			return $cache;
		}
		$path = __DIR__ . '/../assets/fonts/DancingScript-Variable.ttf';
		if ( ! file_exists( $path ) ) {
			return $cache = '';
		}
		$b64   = base64_encode( (string) file_get_contents( $path ) );
		$cache = '<style>@font-face{font-family:"TFCE Script";font-weight:normal;font-style:normal;'
			. 'src:url(data:font/ttf;base64,' . $b64 . ') format("truetype");}</style>';
		return $cache;
	}

	/**
	 * Plantilla base lista para pegar — pensada para Dompdf (motor real
	 * desde 2026-12-01 en cuanto hay una plantilla propia guardada, ver
	 * VoucherGenerator::render_filtered_html_with_dompdf()): bordes
	 * redondeados y color de fondo directo en <div>/<table> ya funcionan,
	 * algo que con TCPDF no era confiable. Sigue sin ser un navegador —
	 * nada de flexbox/grid, y las tablas siguen siendo el layout más seguro
	 * para columnas (ver aviso en pantalla).
	 *
	 * @param string $style 'modern' (default, la original) o 'classic'
	 *   (papel color crema + título en letra script, pedido explícito del
	 *   cliente con una referencia visual de Calia Farm).
	 * @param string $lang 'es' para español, cualquier otro valor (incluido
	 *   '', "todos los idiomas") usa inglés — pedido explícito del cliente
	 *   2026-12-01 ("tODO EN INGLES EL VOUCHER"), mismo criterio que
	 *   Types::starter() para los emails.
	 */
	public static function starter( string $type, string $style = 'modern', string $lang = '' ): string {
		if ( $style === 'classic' ) {
			return self::starter_classic( $type, $lang );
		}
		$es        = ( $lang === 'es' );
		$l_ref     = $es ? 'Referencia' : 'Reference';
		$l_total   = $es ? 'Total pagado' : 'Total paid';
		$l_tour    = $es ? 'Tour' : 'Tour';
		$l_date    = $es ? 'Fecha' : 'Date';
		$l_time    = $es ? 'Hora' : 'Time';
		$l_guests  = $es ? 'Personas' : 'Guests';
		$l_pending = $es ? 'ítem(s) todavía en confirmación.' : 'item(s) still pending confirmation.';
		if ( $type === 'cart' ) {
			return <<<HTML
<html><head><meta charset="UTF-8"></head>
<body style="font-family:'DejaVu Sans',sans-serif;color:#1a2e24;font-size:10pt;background:#f5f9f7;margin:0;padding:18px;">
  <div style="background:#ffffff;border-radius:10px;padding:22px 26px;box-shadow:0 1px 4px rgba(0,0,0,0.08);">
    <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:16px;">
      <tr><td width="65%" valign="middle">{{logo_img}}</td>
      <td width="35%" align="right" valign="top">{{qr_img}}</td></tr>
    </table>
    <div style="background-color:{{brand_color}};border-radius:8px;padding:14px 18px;margin-bottom:18px;">
      <table width="100%" cellpadding="0" cellspacing="0">
        <tr>
          <td valign="middle">
            <div style="font-size:7.5pt;font-weight:bold;color:#fff;text-transform:uppercase;letter-spacing:0.5px;">{$l_ref}</div>
            <div style="font-size:19pt;font-weight:bold;color:#fff;">{{booking_ref}}</div>
          </td>
          <td align="right" valign="middle">
            <div style="font-size:8pt;color:#fff;">{$l_total}</div>
            <div style="font-size:15pt;font-weight:bold;color:#fff;">{{total}}</div>
          </td>
        </tr>
      </table>
    </div>
    <div style="font-size:10pt;margin-bottom:16px;">{{customer_name}} — {{customer_email}}</div>
    <div style="border-radius:8px;overflow:hidden;border:1px solid #e1f5ee;margin-bottom:12px;">
      {{items_html}}
    </div>
    {{addons_html}}
    {{#if pending_count}}<div style="background:#fffbeb;border-radius:8px;border-left:4px solid #BA7517;padding:12px 16px;margin-top:12px;font-size:9pt;color:#78350f;">{{pending_count}} {$l_pending}</div>{{/if}}
    <div style="border-top:2px solid {{brand_color}};padding-top:10px;margin-top:20px;">
      <b style="font-size:9.5pt;">{{company_name}}</b><br/>
      <span style="font-size:8pt;color:#5a7068;">{{site_url}}</span>
    </div>
  </div>
</body></html>
HTML;
		}

		return <<<HTML
<html><head><meta charset="UTF-8"></head>
<body style="font-family:'DejaVu Sans',sans-serif;color:#1a2e24;font-size:10pt;background:#f5f9f7;margin:0;padding:18px;">
  <div style="background:#ffffff;border-radius:10px;padding:22px 26px;box-shadow:0 1px 4px rgba(0,0,0,0.08);">
    <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:16px;">
      <tr><td width="65%" valign="middle">{{logo_img}}</td>
      <td width="35%" align="right" valign="top">{{qr_img}}</td></tr>
    </table>
    <div style="background-color:{{brand_color}};border-radius:8px;padding:14px 18px;margin-bottom:18px;">
      <table width="100%" cellpadding="0" cellspacing="0">
        <tr>
          <td valign="middle">
            <div style="font-size:7.5pt;font-weight:bold;color:#fff;text-transform:uppercase;letter-spacing:0.5px;">{$l_ref}</div>
            <div style="font-size:19pt;font-weight:bold;color:#fff;">{{booking_ref}}</div>
          </td>
          <td align="right" valign="middle">
            <div style="font-size:8pt;color:#fff;">{$l_total}</div>
            <div style="font-size:15pt;font-weight:bold;color:#fff;">{{total}}</div>
          </td>
        </tr>
      </table>
    </div>
    <div style="border-radius:8px;border:1px solid #e1f5ee;margin-bottom:14px;overflow:hidden;">
      <table width="100%" cellpadding="0" cellspacing="0">
        <tr><td style="padding:8px 12px;color:#5a7068;font-size:9pt;">{$l_tour}</td><td style="padding:8px 12px;font-weight:bold;font-size:9pt;text-align:right;">{{tour_name}}</td></tr>
        <tr style="background:#f5f9f7;"><td style="padding:8px 12px;color:#5a7068;font-size:9pt;">{$l_date}</td><td style="padding:8px 12px;font-weight:bold;font-size:9pt;text-align:right;">{{tour_date}}</td></tr>
        <tr><td style="padding:8px 12px;color:#5a7068;font-size:9pt;">{$l_time}</td><td style="padding:8px 12px;font-weight:bold;font-size:9pt;text-align:right;">{{time}}</td></tr>
        <tr style="background:#f5f9f7;"><td style="padding:8px 12px;color:#5a7068;font-size:9pt;">{$l_guests}</td><td style="padding:8px 12px;font-weight:bold;font-size:9pt;text-align:right;">{{people}}</td></tr>
      </table>
    </div>
    <div style="font-size:10pt;margin-bottom:4px;">{{customer_name}} — {{customer_email}}</div>
    <div style="font-size:9pt;color:#5a7068;margin-bottom:18px;">{{meeting_point}}</div>
    <div style="border-top:2px solid {{brand_color}};padding-top:10px;">
      <b style="font-size:9.5pt;">{{company_name}}</b><br/>
      <span style="font-size:8pt;color:#5a7068;">{{site_url}}</span>
    </div>
  </div>
</body></html>
HTML;
	}

	/**
	 * Variante "Clásica" — papel color crema, marco con borde doble, y el
	 * saludo en letra script (ver script_font_css()). El resto de los datos
	 * (referencia, fechas, montos, ítems) se mantiene en una fuente legible
	 * normal a propósito — una fuente cursiva ahí sería difícil de leer.
	 */
	private static function starter_classic( string $type, string $lang = '' ): string {
		$font      = self::script_font_css();
		$es        = ( $lang === 'es' );
		$l_ref     = $es ? 'Referencia' : 'Reference';
		$l_total   = $es ? 'Total pagado' : 'Total paid';
		$l_tour    = $es ? 'Tour' : 'Tour';
		$l_date    = $es ? 'Fecha' : 'Date';
		$l_time    = $es ? 'Hora' : 'Time';
		$l_guests  = $es ? 'Personas' : 'Guests';
		$l_pending = $es ? 'ítem(s) todavía en confirmación.' : 'item(s) still pending confirmation.';
		$l_title   = $es ? '¡Reserva confirmada!' : 'Booking confirmed!';
		$l_sub     = $es ? 'Gracias por elegirnos — ya casi es el día.' : 'Thank you for choosing us — see you soon.';
		if ( $type === 'cart' ) {
			return <<<HTML
<html><head><meta charset="UTF-8">{$font}</head>
<body style="font-family:'DejaVu Sans',sans-serif;color:#3a2a1a;font-size:10pt;background:#f6ead0;margin:0;padding:18px;">
  <div style="background:#fdf6e6;border:2px solid #c89b6a;padding:26px 30px;">
    <div style="border:1px solid #c89b6a;padding:18px 22px;">
      <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:10px;">
        <tr><td width="65%" valign="middle">{{logo_img}}</td>
        <td width="35%" align="right" valign="top">{{qr_img}}</td></tr>
      </table>
      <div style="text-align:center;border-top:1px solid #c89b6a;border-bottom:1px solid #c89b6a;padding:6px 0;margin-bottom:16px;">
        <span style="font-size:8pt;letter-spacing:2px;color:#8a6a3f;">{{company_name}}</span>
      </div>
      <h1 style="font-family:'TFCE Script',cursive;font-weight:normal;font-size:30pt;color:{{brand_color}};text-align:center;margin:0 0 4px;">{$l_title}</h1>
      <p style="font-family:'TFCE Script',cursive;font-weight:normal;font-size:15pt;color:#5a4328;text-align:center;margin:0 0 20px;">{$l_sub}</p>
      <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:14px;">
        <tr><td style="text-align:center;">
          <div style="font-size:8pt;text-transform:uppercase;letter-spacing:1px;color:#8a6a3f;">{$l_ref}</div>
          <div style="font-size:16pt;font-weight:bold;color:#3a2a1a;">{{booking_ref}}</div>
        </td><td style="text-align:center;">
          <div style="font-size:8pt;text-transform:uppercase;letter-spacing:1px;color:#8a6a3f;">{$l_total}</div>
          <div style="font-size:16pt;font-weight:bold;color:#3a2a1a;">{{total}}</div>
        </td></tr>
      </table>
      <div style="font-size:10pt;margin-bottom:12px;">{{customer_name}} — {{customer_email}}</div>
      <div style="border:1px solid #c89b6a;margin-bottom:12px;">
        {{items_html}}
      </div>
      {{addons_html}}
      {{#if pending_count}}<div style="background:#fbf0d6;border-left:4px solid #8a6a3f;padding:10px 16px;margin-top:10px;font-size:9pt;color:#5a4328;">{{pending_count}} {$l_pending}</div>{{/if}}
      <div style="text-align:center;border-top:1px solid #c89b6a;padding-top:10px;margin-top:20px;font-size:8pt;color:#8a6a3f;">
        {{site_url}}
      </div>
    </div>
  </div>
</body></html>
HTML;
		}

		return <<<HTML
<html><head><meta charset="UTF-8">{$font}</head>
<body style="font-family:'DejaVu Sans',sans-serif;color:#3a2a1a;font-size:10pt;background:#f6ead0;margin:0;padding:18px;">
  <div style="background:#fdf6e6;border:2px solid #c89b6a;padding:26px 30px;">
    <div style="border:1px solid #c89b6a;padding:18px 22px;">
      <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:10px;">
        <tr><td width="65%" valign="middle">{{logo_img}}</td>
        <td width="35%" align="right" valign="top">{{qr_img}}</td></tr>
      </table>
      <div style="text-align:center;border-top:1px solid #c89b6a;border-bottom:1px solid #c89b6a;padding:6px 0;margin-bottom:16px;">
        <span style="font-size:8pt;letter-spacing:2px;color:#8a6a3f;">{{company_name}}</span>
      </div>
      <h1 style="font-family:'TFCE Script',cursive;font-weight:normal;font-size:30pt;color:{{brand_color}};text-align:center;margin:0 0 4px;">{$l_title}</h1>
      <p style="font-family:'TFCE Script',cursive;font-weight:normal;font-size:15pt;color:#5a4328;text-align:center;margin:0 0 20px;">{$l_sub}</p>
      <table width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #c89b6a;margin-bottom:14px;">
        <tr><td style="padding:8px 14px;color:#8a6a3f;font-size:9pt;">{$l_tour}</td><td style="padding:8px 14px;font-weight:bold;font-size:9pt;text-align:right;">{{tour_name}}</td></tr>
        <tr><td style="padding:8px 14px;color:#8a6a3f;font-size:9pt;">{$l_date}</td><td style="padding:8px 14px;font-weight:bold;font-size:9pt;text-align:right;">{{tour_date}}</td></tr>
        <tr><td style="padding:8px 14px;color:#8a6a3f;font-size:9pt;">{$l_time}</td><td style="padding:8px 14px;font-weight:bold;font-size:9pt;text-align:right;">{{time}}</td></tr>
        <tr><td style="padding:8px 14px;color:#8a6a3f;font-size:9pt;">{$l_guests}</td><td style="padding:8px 14px;font-weight:bold;font-size:9pt;text-align:right;">{{people}}</td></tr>
        <tr><td style="padding:8px 14px;color:#8a6a3f;font-size:9pt;">{$l_total}</td><td style="padding:8px 14px;font-weight:bold;font-size:9pt;text-align:right;">{{total}}</td></tr>
      </table>
      <div style="font-size:10pt;margin-bottom:4px;">{{customer_name}} — {{customer_email}}</div>
      <div style="font-size:9pt;color:#8a6a3f;margin-bottom:18px;">{{meeting_point}}</div>
      <div style="text-align:center;border-top:1px solid #c89b6a;padding-top:10px;font-size:8pt;color:#8a6a3f;">
        {{site_url}}
      </div>
    </div>
  </div>
</body></html>
HTML;
	}

	/** Datos ficticios para la vista previa (sin pegar ningún PDF real). */
	private static function sample_vars( string $type ): array {
		$common = [
			'booking_ref'    => 'TF-2026-00042',
			'customer_name'  => 'Jane Smith',
			'customer_email' => 'jane@example.com',
			'customer_phone' => '+52 998 000 0000',
			'company_name'   => get_option( 'amir_company_name', 'TourFlow' ),
			'wa_phone'       => get_option( 'amir_wa_phone', '' ),
			'site_url'       => home_url( '/' ),
			'logo_img'       => '',
			'qr_img'         => '',
			'brand_color'    => get_option( 'amir_brand_color', '#1D9E75' ),
		];
		if ( $type === 'cart' ) {
			return array_merge( $common, [
				'items_html'    => '<table width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e1f5ee;margin-bottom:10px;"><tr><td style="padding:6px 8px;font-size:9pt;">🏄 <b>Catamaran Tour</b> — 2026-12-20</td></tr><tr style="background:#f5f9f7;"><td style="padding:6px 8px;font-size:9pt;">🛏 <b>Ocean View Room</b> — 2026-12-20 → 2026-12-23</td></tr></table>',
				'items_count'   => '2',
				'pending_count' => '0',
				'addons_html'   => '',
				'total'         => '$250.00',
			] );
		}
		return array_merge( $common, [
			'tour_name'     => 'Catamaran Tour',
			'tour_date'     => '20 Diciembre 2026',
			'time'          => '10:00 AM',
			'people'        => '2 adultos',
			'total'         => '$120.00',
			'meeting_point' => 'Marina Dock 3',
			'maps_url'      => 'https://maps.google.com/',
			'booked_on'     => date( 'd/m/Y' ),
		] );
	}

	// ── Almacenamiento ───────────────────────────────────────────────────────

	/** @return array<string,string> */
	private static function templates(): array {
		$list = get_option( self::OPT_TEMPLATES, [] );
		return is_array( $list ) ? $list : [];
	}

	private static function key( string $type, string $lang ): string {
		return $lang === '' ? $type : $type . ':' . $lang;
	}

	public static function template_for( string $type, string $lang = '' ): string {
		$all  = self::templates();
		$lang = strtolower( $lang );
		if ( $lang !== '' && trim( (string) ( $all[ self::key( $type, $lang ) ] ?? '' ) ) !== '' ) {
			return trim( (string) $all[ self::key( $type, $lang ) ] );
		}
		return trim( (string) ( $all[ $type ] ?? '' ) );
	}

	private static function stored( string $type, string $lang ): string {
		return (string) ( self::templates()[ self::key( $type, $lang ) ] ?? '' );
	}

	private static function save_template( string $type, string $lang, string $html ): void {
		$list = self::templates();
		$key  = self::key( $type, $lang );
		if ( trim( $html ) === '' ) {
			unset( $list[ $key ] );
		} else {
			$list[ $key ] = $html;
		}
		update_option( self::OPT_TEMPLATES, $list, false );
	}

	private static function languages(): array {
		$codes = class_exists( '\AmirBooking\Core\Languages' ) ? \AmirBooking\Core\Languages::active() : [ 'es', 'en' ];
		return array_values( array_unique( $codes ) );
	}

	private static function lang_name( string $code ): string {
		$names = [ 'es' => 'Español', 'en' => 'English', 'it' => 'Italiano', 'fr' => 'Français', 'pt' => 'Português', 'de' => 'Deutsch' ];
		return $names[ $code ] ?? strtoupper( $code );
	}

	private static function tt( string $es, string $en ): string {
		return strpos( get_user_locale(), 'en' ) === 0 ? $en : $es;
	}

	// ── Pantalla admin ───────────────────────────────────────────────────────

	public static function add_menu(): void {
		add_menu_page(
			'Voucher PDF (TourFlow)',
			'🎫 ' . self::tt( 'Voucher PDF', 'PDF voucher' ),
			'manage_options',
			self::MENU_SLUG,
			[ __CLASS__, 'render_page' ],
			'dashicons-media-document',
			63
		);
	}

	private static function url( string $type, string $lang = '' ): string {
		return add_query_arg(
			array_filter( [ 'page' => self::MENU_SLUG, 'tfcv_type' => $type, 'tfcv_lang' => $lang ] ),
			admin_url( 'admin.php' )
		);
	}

	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tenés permiso para ver esta página.', 'tourflow-custom-emails' ) );
		}

		$notice = '';
		$posted = isset( $_POST['tfcv_action'], $_POST['tfcv_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tfcv_nonce'] ) ), 'tfcv_admin' );

		$src  = $posted ? $_POST : $_GET; // phpcs:ignore WordPress.Security.NonceVerification -- solo selecciona qué se muestra; lo que escribe pasa por el nonce de arriba.
		$type = sanitize_key( wp_unslash( $src['tfcv_type'] ?? 'cart' ) );
		$type = self::exists( $type ) ? $type : 'cart';
		$lang = sanitize_key( wp_unslash( $src['tfcv_lang'] ?? '' ) );
		$lang = in_array( $lang, self::languages(), true ) ? $lang : '';

		if ( $posted ) {
			$action = sanitize_key( wp_unslash( $_POST['tfcv_action'] ) );
			if ( $action === 'save' || $action === 'reset' ) {
				// wp_kses_post() no alcanza acá a propósito, mismo criterio que
				// Settings::render_page() para los emails: necesita <table>/
				// estilos inline sin recorte, es contenido que escribe el
				// propio operador (admin-only).
				$html = $action === 'reset' ? '' : (string) wp_unslash( $_POST['tfcv_html'] ?? '' );
				self::save_template( $type, $lang, $html );
				$notice = $action === 'reset'
					? self::tt( '✅ Listo: este voucher vuelve al diseño por defecto de TourFlow.', '✅ Done: this voucher is back to TourFlow\'s default design.' )
					: self::tt( '✅ Plantilla guardada.', '✅ Template saved.' );
			} elseif ( $action === 'preview' ) {
				self::stream_preview( $type, $lang );
				return; // stream_preview() ya hizo echo + exit.
			}
		}

		self::render_html( $type, $lang, $notice );
	}

	/** Abre el HTML renderizado con datos ficticios en una pestaña nueva — no es el PDF real (ver aviso en pantalla). */
	private static function stream_preview( string $type, string $lang ): void {
		$template = self::template_for( $type, $lang );
		$html     = $template !== '' ? Renderer::render_generic( $template, self::sample_vars( $type ) ) : self::starter( $type, 'modern', $lang );
		header( 'Content-Type: text/html; charset=utf-8' );
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- HTML completo del operador, mismo criterio que Settings::send_test().
		exit;
	}

	private static function render_html( string $type, string $lang, string $notice ): void {
		$en        = strpos( get_user_locale(), 'en' ) === 0;
		$current   = self::stored( $type, $lang );
		$all_types = self::types();
		$stored    = self::templates();
		$starter   = self::starter( $type, 'modern', $lang );
		$starter_classic = self::starter( $type, 'classic', $lang );
		?>
		<div class="wrap">
			<h1>🎫 <?php echo esc_html( self::tt( 'Voucher PDF personalizado — TourFlow', 'Custom PDF voucher — TourFlow' ) ); ?></h1>
			<p style="max-width:900px;"><?php echo esc_html( self::tt(
				'Reemplazá el diseño COMPLETO del voucher PDF que recibe el cliente por tu propio HTML. Si lo dejás vacío se usa el diseño por defecto de TourFlow.',
				'Replace the COMPLETE design of the PDF voucher your customer receives with your own HTML. If left empty, TourFlow\'s default design is used.'
			) ); ?></p>
			<div class="notice notice-info" style="max-width:900px;"><p>
				<?php echo esc_html( self::tt(
					'ℹ En cuanto guardás una plantilla acá, el PDF se genera con Dompdf en vez del motor por defecto — soporta mucho más CSS (color de fondo en cualquier elemento, bordes redondeados, sombras, degradados), pero sigue sin ser un navegador real: nada de flexbox ni grid, las tablas siguen siendo lo más confiable para armar columnas, y los emojis/íconos pictográficos (🛏 🏄 📍 etc.) se ven como un cuadrado vacío — usá texto o los íconos de WordPress (dashicons no sirven acá, son otra fuente) en su lugar. Una vista previa que se ve bien en el botón "Ver vista previa" de abajo puede no verse 100% igual al PDF real (la vista previa es el mismo HTML en el navegador, no pasa por Dompdf) — probá siempre con una reserva real antes de confiar en el diseño.',
					'ℹ As soon as you save a template here, the PDF is generated with Dompdf instead of the default engine — it supports a lot more CSS (background color on any element, rounded corners, shadows, gradients), but it is still not a real browser: no flexbox or grid, tables remain the most reliable way to lay out columns, and emoji/pictographic icons (🛏 🏄 📍 etc.) show up as an empty box — use plain text instead. A preview that looks right in the "Preview" button below may not look 100% like the real PDF (the preview is the same HTML rendered by your browser, it never goes through Dompdf) — always test with a real booking before trusting the design.'
				) ); ?>
			</p></div>

			<?php if ( $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
			<?php endif; ?>

			<h2 class="nav-tab-wrapper" style="margin-bottom:14px;">
				<?php foreach ( $all_types as $key => $def ) :
					$has = false;
					foreach ( $stored as $k => $v ) {
						if ( ( $k === $key || strpos( $k, $key . ':' ) === 0 ) && trim( (string) $v ) !== '' ) { $has = true; break; }
					}
					?>
					<a class="nav-tab <?php echo $key === $type ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( self::url( $key ) ); ?>">
						<?php echo esc_html( self::label( $key, $en ) ); ?><?php echo $has ? ' <span style="color:#1d9e75;">●</span>' : ''; ?>
					</a>
				<?php endforeach; ?>
			</h2>

			<p style="max-width:900px;color:#5a7068;">
				<strong><?php echo esc_html( self::tt( 'Cuándo se usa:', 'When it is used:' ) ); ?></strong>
				<?php echo esc_html( $all_types[ $type ]['when'][ $en ? 'en' : 'es' ] ); ?>
			</p>

			<p>
				<strong><?php echo esc_html( self::tt( 'Idioma de la plantilla:', 'Template language:' ) ); ?></strong>
				<a class="button <?php echo $lang === '' ? 'button-primary' : ''; ?>" href="<?php echo esc_url( self::url( $type ) ); ?>">
					<?php echo esc_html( self::tt( 'Todos los idiomas', 'All languages' ) ); ?><?php echo trim( (string) ( $stored[ $type ] ?? '' ) ) !== '' ? ' ✓' : ''; ?>
				</a>
				<?php foreach ( self::languages() as $code ) : ?>
					<a class="button <?php echo $lang === $code ? 'button-primary' : ''; ?>" href="<?php echo esc_url( self::url( $type, $code ) ); ?>">
						<?php echo esc_html( self::lang_name( $code ) ); ?><?php echo trim( (string) ( $stored[ $type . ':' . $code ] ?? '' ) ) !== '' ? ' ✓' : ''; ?>
					</a>
				<?php endforeach; ?>
			</p>

			<form method="post">
				<?php wp_nonce_field( 'tfcv_admin', 'tfcv_nonce' ); ?>
				<input type="hidden" name="tfcv_action" value="save">
				<input type="hidden" name="tfcv_type" value="<?php echo esc_attr( $type ); ?>">
				<input type="hidden" name="tfcv_lang" value="<?php echo esc_attr( $lang ); ?>">
				<textarea id="tfcv-html" name="tfcv_html" rows="22" style="width:100%;max-width:900px;font-family:Consolas,Monaco,monospace;font-size:13px;" placeholder="<html>&#10;  ...&#10;</html>" data-starter="<?php echo esc_attr( $starter ); ?>" data-starter-classic="<?php echo esc_attr( $starter_classic ); ?>"><?php echo esc_textarea( $current ); ?></textarea>
				<p>
					<?php submit_button( self::tt( 'Guardar plantilla', 'Save template' ), 'primary', 'submit', false ); ?>
					<button type="button" class="button" id="tfcv-load-starter"><?php echo esc_html( self::tt( '📄 Cargar plantilla base (moderna)', '📄 Load starter template (modern)' ) ); ?></button>
					<button type="button" class="button" id="tfcv-load-starter-classic"><?php echo esc_html( self::tt( '📜 Cargar plantilla base (clásica)', '📜 Load starter template (classic)' ) ); ?></button>
				</p>
				<p style="color:#5a7068;max-width:900px;">
					<?php echo esc_html( self::tt(
						'La plantilla "clásica" usa papel color crema y el título en letra caligráfica (fuente Dancing Script, embebida) — pensada para una estética más cálida/artesanal, pedida con una carta de bienvenida de Calia Farm como referencia. El resto de los datos (referencia, fechas, montos) se mantiene en letra normal a propósito, para que siga siendo legible.',
						'The "classic" template uses cream-colored paper and a calligraphic title (embedded Dancing Script font) — meant for a warmer, more artisanal look, requested with a Calia Farm welcome letter as a visual reference. The rest of the data (reference, dates, amounts) stays in a plain font on purpose, so it remains legible.'
					) ); ?>
				</p>
			</form>

			<div style="display:flex;gap:16px;flex-wrap:wrap;margin-top:8px;">
				<form method="post" target="_blank">
					<?php wp_nonce_field( 'tfcv_admin', 'tfcv_nonce' ); ?>
					<input type="hidden" name="tfcv_action" value="preview">
					<input type="hidden" name="tfcv_type" value="<?php echo esc_attr( $type ); ?>">
					<input type="hidden" name="tfcv_lang" value="<?php echo esc_attr( $lang ); ?>">
					<?php submit_button( self::tt( '👁 Ver vista previa (datos ficticios)', '👁 Preview (sample data)' ), 'secondary', 'submit', false ); ?>
					<span style="margin-left:8px;color:#5a7068;"><?php echo esc_html( self::tt(
						'Abre en una pestaña nueva. Usa la plantilla ya GUARDADA — guardala primero.',
						'Opens in a new tab. Uses the already SAVED template — save it first.'
					) ); ?></span>
				</form>
				<?php if ( $current !== '' ) : ?>
					<form method="post" onsubmit="return confirm('<?php echo esc_js( self::tt( '¿Borrar esta plantilla y volver al diseño por defecto?', 'Delete this template and go back to the default design?' ) ); ?>');">
						<?php wp_nonce_field( 'tfcv_admin', 'tfcv_nonce' ); ?>
						<input type="hidden" name="tfcv_action" value="reset">
						<input type="hidden" name="tfcv_type" value="<?php echo esc_attr( $type ); ?>">
						<input type="hidden" name="tfcv_lang" value="<?php echo esc_attr( $lang ); ?>">
						<?php submit_button( self::tt( 'Volver al diseño por defecto', 'Back to default design' ), 'delete', 'submit', false ); ?>
					</form>
				<?php endif; ?>
			</div>

			<h2 style="margin-top:32px;"><?php echo esc_html( self::tt( 'Variables disponibles', 'Available variables' ) ); ?></h2>
			<table class="wp-list-table widefat fixed striped" style="max-width:900px;">
				<thead><tr>
					<th style="width:220px;"><?php echo esc_html( self::tt( 'Variable', 'Variable' ) ); ?></th>
					<th><?php echo esc_html( self::tt( 'Qué muestra', 'What it shows' ) ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( self::variable_descriptions( $en, $type ) as $key => $desc ) : ?>
					<tr>
						<td><code>{{<?php echo esc_html( $key ); ?>}}</code></td>
						<td><?php echo esc_html( $desc ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p style="color:#5a7068;max-width:900px;">
				<?php echo esc_html( self::tt(
					'{{logo_img}} y {{qr_img}} ya vienen como <img> completo (con src en base64) — no uses src="{{logo_img}}", pegá la variable directo donde quieras la imagen. {{items_html}}/{{addons_html}} (solo voucher de carrito) ya son tablas HTML armadas. Para mostrar algo solo si una variable tiene valor: {{#if pending_count}} … {{/if}}.',
					'{{logo_img}} and {{qr_img}} already come as a full <img> tag (base64 src) — don\'t use src="{{logo_img}}", paste the variable directly where you want the image. {{items_html}}/{{addons_html}} (cart voucher only) are already built HTML tables. To show something only when a variable has a value: {{#if pending_count}} … {{/if}}.'
				) ); ?>
			</p>
		</div>
		<script>
		(function () {
			var ta = document.getElementById('tfcv-html');
			if (!ta) { return; }
			var confirmMsg = <?php echo wp_json_encode( self::tt( 'El editor ya tiene contenido. ¿Reemplazarlo por la plantilla base?', 'The editor already has content. Replace it with the starter template?' ) ); ?>;
			var wire = function (id, attr) {
				var btn = document.getElementById(id);
				if (!btn) { return; }
				btn.addEventListener('click', function () {
					if (ta.value.trim() !== '' && !window.confirm(confirmMsg)) { return; }
					ta.value = ta.getAttribute(attr);
					ta.focus();
				});
			};
			wire('tfcv-load-starter', 'data-starter');
			wire('tfcv-load-starter-classic', 'data-starter-classic');
		})();
		</script>
		<?php
	}

	/** @return array<string,string> */
	private static function variable_descriptions( bool $en, string $type ): array {
		$all = $en ? [
			'booking_ref'    => 'Booking reference (or group reference for a cart)',
			'customer_name'  => 'Customer\'s full name',
			'customer_email' => 'Customer\'s email',
			'customer_phone' => 'Customer\'s phone',
			'tour_name'      => 'Tour name (single voucher only)',
			'tour_date'      => 'Tour date, formatted (single voucher only)',
			'time'           => 'Departure time (single voucher only)',
			'people'         => 'People breakdown, e.g. "2 adults" (single voucher only)',
			'meeting_point'  => 'Meeting point (single voucher only)',
			'maps_url'       => 'Google Maps link to the meeting point (single voucher only)',
			'booked_on'      => 'Date the booking was made (single voucher only)',
			'items_html'     => '[HTML] Ready-made table with every item in the purchase (cart voucher only)',
			'items_count'    => 'Number of confirmed items (cart voucher only)',
			'pending_count'  => 'Items still pending provider confirmation (cart voucher only)',
			'addons_html'    => '[HTML] Extra services table, empty if none (cart voucher only)',
			'total'          => 'Amount actually paid, formatted with currency',
			'company_name'   => 'Operator\'s company name',
			'wa_phone'       => 'Configured WhatsApp number (digits only, empty if none)',
			'site_url'       => 'Site home URL',
			'logo_img'       => '[HTML] Ready-made <img> tag with the brand logo (empty if none configured)',
			'qr_img'         => '[HTML] Ready-made <img> tag with the verification QR',
			'brand_color'    => 'Configured brand color (hex)',
		] : [
			'booking_ref'    => 'Referencia de la reserva (o de grupo, en un carrito)',
			'customer_name'  => 'Nombre completo del cliente',
			'customer_email' => 'Email del cliente',
			'customer_phone' => 'Teléfono del cliente',
			'tour_name'      => 'Nombre del tour (solo voucher individual)',
			'tour_date'      => 'Fecha del tour, formateada (solo voucher individual)',
			'time'           => 'Hora de salida (solo voucher individual)',
			'people'         => 'Desglose de personas, ej. "2 adultos" (solo voucher individual)',
			'meeting_point'  => 'Punto de encuentro (solo voucher individual)',
			'maps_url'       => 'Link a Google Maps del punto de encuentro (solo voucher individual)',
			'booked_on'      => 'Fecha en que se hizo la reserva (solo voucher individual)',
			'items_html'     => '[HTML] Tabla ya armada con todos los ítems de la compra (solo voucher de carrito)',
			'items_count'    => 'Cantidad de ítems confirmados (solo voucher de carrito)',
			'pending_count'  => 'Ítems todavía pendientes de confirmar por un proveedor (solo voucher de carrito)',
			'addons_html'    => '[HTML] Tabla de servicios extra, vacía si no hay (solo voucher de carrito)',
			'total'          => 'Monto realmente pagado, formateado con moneda',
			'company_name'   => 'Nombre de la empresa configurado',
			'wa_phone'       => 'Número de WhatsApp configurado (solo dígitos, vacío si no hay)',
			'site_url'       => 'URL de inicio del sitio',
			'logo_img'       => '[HTML] Etiqueta <img> ya armada con el logo de marca (vacío si no hay configurado)',
			'qr_img'         => '[HTML] Etiqueta <img> ya armada con el QR de verificación',
			'brand_color'    => 'Color de marca configurado (hex)',
		];

		$own = array_intersect_key( $all, array_flip( self::types()[ $type ]['vars'] ) );
		return $own ?: $all;
	}
}
