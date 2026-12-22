<?php
namespace TourFlow\Cart;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/../emails/class-email-dispatcher.php';
require_once __DIR__ . '/../emails/class-email-texts.php';

/**
 * Email con el "voucher general" del carrito (§ 16.15 CONTRIBUTING.md) —
 * complementa (no reemplaza) los emails individuales que cada ítem ya manda
 * vía amir_booking_confirmed/flow_room_booking_confirmed. Extiende BaseEmail
 * (branding/wrapper ya resueltos ahí) en vez de duplicarlo.
 */
final class CartConfirmationEmail extends \AmirBooking\Emails\BaseEmail {

	public static function send_for( string $cart_group_id ): void {
		global $wpdb;
		// Un carrito mixto (tour propio + tour o habitación de un proveedor
		// externo en el mismo checkout) termina con ítems en estados
		// distintos — lo propio 'confirmed', lo del proveedor
		// 'pending_provider_approval' hasta que responda (ver
		// BookingManager::confirm() y CartController::confirm_group()).
		// Antes este email listaba solo lo confirmado y el ítem pendiente no
		// aparecía en ningún lado (ni su nombre ni su precio): el cliente
		// pagaba el total y el email mostraba menos, con apenas un aviso
		// suelto sin detalle. Ahora se listan los dos estados y cada ítem
		// pendiente se marca como tal — el cliente recibe la compra completa
		// en un solo mensaje, y después la confirmación (o el rechazo) de
		// cada pendiente por separado.
		$bookings = $wpdb->get_results( $wpdb->prepare(
			"SELECT b.*, t.name_es AS tour_name_es, t.name_en AS tour_name_en,
			        t.meeting_point_es, t.meeting_point_en, t.meeting_lat, t.meeting_lng,
			        s.time_start, s.time_end,
			        r.name_es AS room_name_es, r.name_en AS room_name_en
			 FROM {$wpdb->prefix}amir_bookings b
			 LEFT JOIN {$wpdb->prefix}amir_tours t ON t.id = b.tour_id
			 LEFT JOIN {$wpdb->prefix}amir_tour_schedules s ON s.id = b.schedule_id
			 LEFT JOIN {$wpdb->prefix}flow_rooms r ON r.id = b.room_id
			 WHERE b.cart_group_id = %s AND b.status IN ('confirmed','pending_provider_approval')
			 ORDER BY b.item_type ASC, b.tour_date ASC",
			$cart_group_id
		) );
		if ( empty( $bookings ) ) {
			return;
		}

		// Nombre del ítem en el idioma de la reserva, con la misma clave
		// `tour_name` que usan get_booking_with_tour() y, por lo tanto, los
		// satélites que reemplazan la plantilla (tourflow-custom-emails). Sin
		// esto, una compra de un solo ítem con plantilla personalizada salía
		// con el nombre de la experiencia en blanco.
		foreach ( $bookings as $row ) {
			$en = ( $row->lang ?? 'es' ) !== 'es';
			$row->tour_name = $row->item_type === 'room'
				? ( ( $en ? $row->room_name_en : $row->room_name_es ) ?: $row->room_name_es ?: $row->room_name_en )
				: ( ( $en ? $row->tour_name_en : $row->tour_name_es ) ?: $row->tour_name_es ?: $row->tour_name_en );
			$row->tour_name = (string) $row->tour_name;
		}

		$primary = $bookings[0];
		$mailer  = new self( $primary );
		$mailer->cart_group_id = $cart_group_id;
		$mailer->items         = $bookings;
		$mailer->send();
	}

	private string $cart_group_id = '';
	/** @var object[] */
	private array $items = [];

	// Carrito 100% de productos (sin ningún tour/habitación) — venta suelta
	// (§ 16.9x CONTRIBUTING.md), "reserva" no es la palabra correcta acá.
	private function is_product_only(): bool {
		foreach ( $this->items as $b ) {
			if ( $b->item_type !== 'product' ) {
				return false;
			}
		}
		return ! empty( $this->items );
	}

	private function is_pending( object $b ): bool {
		return $b->status === 'pending_provider_approval';
	}

	// Un ítem pendiente "cobrado" (modo inmediato) ya tiene cargo; uno en
	// modo "al aprobar" todavía no se cobró nada — no entra al total pagado.
	private function is_charged( object $b ): bool {
		return ! empty( $b->gateway_charge_id ) || ! empty( $b->stripe_charge_id );
	}

	private function pending_count(): int {
		return count( array_filter( $this->items, fn( $b ) => $this->is_pending( $b ) ) );
	}

	/**
	 * Bug real reportado por el cliente (2026-11-16, book.caliafarm.com en
	 * vivo): "el mail personalizado está activado pero no reemplaza al
	 * anterior, al reservar recibí el del tourflow normal". Causa: esta
	 * clase nunca sobrescribía type_key() — se quedaba en el default de
	 * BaseEmail (string vacío), así que `tourflow-custom-emails` (que busca
	 * la plantilla guardada bajo la clave 'confirmation') nunca la
	 * encontraba para este email — y CUALQUIER reserva en Pro Max pasa por
	 * ACÁ, no por ConfirmationEmail, incluso una reserva individual (el
	 * checkout de carrito es el único camino en Discovery/Explore/Rooms).
	 *
	 * Solo se mapea a 'confirmation' cuando el carrito es funcionalmente
	 * IDÉNTICO a una reserva individual (un solo ítem, sin nada pendiente de
	 * proveedor, no un producto digital suelto) — la plantilla del operador
	 * está pensada para un tour/habitación de una reserva, no para listar
	 * N ítems de compra ni el estado parcial de un proveedor externo; en
	 * esos casos este email sigue usando su propio diseño multi-ítem, que ya
	 * cubre esos detalles.
	 */
	protected function type_key(): string {
		if ( $this->is_product_only() ) {
			return '';
		}
		if ( count( $this->items ) === 1 && $this->pending_count() === 0 ) {
			return 'confirmation';
		}
		// Carrito de varios ítems (ej. habitación + experiencia) o con algo
		// pendiente de un proveedor: tiene su propio tipo para que el operador
		// pueda personalizarlo con `tourflow-custom-emails` (reporte del
		// cliente 2026-11-18: un carrito combinado llegaba con el diseño
		// normal). Las variables del carrito las da cart_template_vars().
		return 'cart_confirmation';
	}

	/**
	 * Variables propias del carrito para plantillas externas (satélite
	 * `tourflow-custom-emails`): sobrescriben las de una reserva individual,
	 * que solo describirían el primer ítem. `items_html` es la misma tabla
	 * de ítems que arma el diseño por defecto (con la marca de "pendiente").
	 *
	 * @return array<string,string> valores ya listos para insertar (los *_html y *_url vienen escapados).
	 */
	public function cart_template_vars(): array {
		$is_en = $this->lang === 'en';
		[ $table, $total ] = $this->items_block( $is_en );

		$names   = [];
		$dated   = [];
		$summary = [];
		$pax     = 0;
		foreach ( $this->items as $b ) {
			if ( $b->item_type === 'product' ) {
				continue;
			}
			$names[] = (string) $b->tour_name;
			$dated[] = $b;
			$summary[] = (string) $b->tour_name . ' (' . \AmirBooking\Core\DateFormat::display( (string) $b->tour_date, $is_en ? 'en' : 'es' )
				. ( $b->item_type === 'room' ? ' → ' . \AmirBooking\Core\DateFormat::display( (string) $b->check_out_date, $is_en ? 'en' : 'es' ) : '' ) . ')';
			// Las MISMAS personas suelen estar en cada ítem (3 en la experiencia
			// y 3 alojadas son 3 personas, no 6): se toma el mayor grupo entre
			// los ítems en vez de sumarlos (reporte del cliente, 2026-11-21).
			$pax     = max( $pax, (int) ( $b->adults ?? 0 ) + (int) ( $b->children ?? 0 ) + (int) ( $b->babies ?? 0 ) );
		}

		// Fecha combinada del carrito — bug real reportado por el cliente
		// (2026-12-01, book.caliafarm.com): con un tour en abril y una
		// habitación en agosto en el mismo carrito, esto juntaba el tour_date
		// de TODOS los ítems (incluido el check-in de la habitación, nunca su
		// check-out) en una sola lista, ordenaba, y mostraba "16 abril → 11
		// agosto" como si fuera una sola estadía continua — son dos compras
		// sin relación, ese rango no significa nada. Ahora solo se arma un
		// from/to con sentido cuando hay un ÚNICO ítem con fecha (su propio
		// check-in→check-out si es habitación, o su fecha sola si es tour);
		// con 2+ ítems se deja vacío a propósito — cada uno ya se ve por
		// separado, con su propia fecha, en items_html.
		$date_from = '';
		$date_to   = '';
		if ( count( $dated ) === 1 ) {
			$only      = $dated[0];
			$date_from = (string) $only->tour_date;
			$date_to   = $only->item_type === 'room' ? (string) $only->check_out_date : '';
		}

		return [
			'items_html'        => $table,
			'items_count'       => (string) count( $this->items ),
			// Las dos siguientes son internas, solo para que Vars::build()
			// (satélite tourflow-custom-emails) decida el valor de
			// {{tour_date}} — nunca documentadas como variables propias de
			// plantilla, se eliminan del array antes de llegar al operador.
			'dated_items_count'   => (string) count( $dated ),
			// Bug real reportado 2026-12-01: el fallback anterior ("ver el
			// detalle de cada ítem más abajo") asumía que la plantilla en uso
			// tiene {{items_html}} — pero un operador sin plantilla propia de
			// "Confirmación de compra combinada" cae a la de "Confirmación"
			// normal (Template::template_for()), que NUNCA tiene
			// {{items_html}} — el mail prometía un detalle que no existía en
			// ningún lado. Ahora el propio {{tour_date}} YA ES el detalle
			// (nombre + fecha de cada ítem), así que funciona sin importar
			// qué plantilla termine usándose.
			'dated_items_summary' => implode( ', ', $summary ),
			'tour_name'     => implode( ' + ', array_filter( $names ) ),
			'tour_date_raw' => $date_from,
			'tour_date_end' => $date_to,
			'people_count'  => (string) $pax,
			'total'         => \AmirBooking\Core\Currency::format( $total ),
			'pending_count' => (string) $this->pending_count(),
			'addons_html'   => $this->addons_block( $is_en ),
			'pdf_url'       => rest_url( 'flow/v1/cart/' . rawurlencode( $this->cart_group_id ) . '/pdf' )
				. '?token=' . rawurlencode( $this->booking->access_token ?? '' ),
		];
	}

	protected function get_subject(): string {
		$ref     = 'CART-' . strtoupper( substr( $this->cart_group_id, 0, 8 ) );
		// Un carrito de un solo ítem usa la plantilla de "Confirmación": el
		// operador también puede haber editado su asunto (Emails → Editar
		// textos). Sin override guardado, queda el asunto de siempre.
		if ( $this->type_key() === 'confirmation' ) {
			$override = \AmirBooking\Emails\EmailTexts::get_override( 'confirmation', 'subject', $this->lang );
			if ( $override !== null ) {
				return str_replace( '{ref}', $this->booking->booking_ref, $override );
			}
		}
		$pending = $this->pending_count();
		if ( $pending > 0 ) {
			return $this->lang === 'es'
				? '⏳ Recibimos tu reserva — falta confirmar ' . $pending . ( $pending > 1 ? ' ítems' : ' ítem' ) . ' — ' . $ref
				: '⏳ We received your booking — ' . $pending . ' item' . ( $pending > 1 ? 's' : '' ) . ' awaiting confirmation — ' . $ref;
		}
		if ( $this->is_product_only() ) {
			return ( $this->lang === 'es' ? '✅ Tu compra está confirmada — ' : '✅ Your purchase is confirmed — ' ) . $ref;
		}
		return ( $this->lang === 'es' ? '✅ Tu reserva está confirmada — ' : '✅ Your booking is confirmed — ' ) . $ref;
	}

	protected function get_body_content(): string {
		$is_en        = $this->lang === 'en';
		$product_only = $this->is_product_only();
		$has_pending  = $this->pending_count() > 0;
		if ( $has_pending ) {
			$intro = '<h1>' . ( $is_en ? 'We received your booking! 🎉' : '¡Recibimos tu reserva! 🎉' ) . '</h1>'
				. '<p>' . ( $is_en
					? 'Hello <strong>' . esc_html( $this->booking->customer_name ) . '</strong>,<br>Here is the full detail of your booking. Items marked <strong>⏳ Pending confirmation</strong> are being confirmed with the local operator — we\'ll email you as soon as each one is confirmed. If one can\'t be confirmed, you won\'t be charged for it (or you\'ll get a 100% refund if it was already charged); the rest of your booking stays as it is.'
					: 'Hola <strong>' . esc_html( $this->booking->customer_name ) . '</strong>,<br>Este es el detalle completo de tu reserva. Los ítems marcados con <strong>⏳ Pendiente de confirmación</strong> los estamos confirmando con el operador local — te escribimos apenas se confirme cada uno. Si alguno no pudiera confirmarse, no se te cobra ese ítem (o te lo reembolsamos al 100% si ya estaba cobrado); el resto de tu reserva no cambia.'
				) . '</p>';
		} elseif ( $product_only ) {
			$intro = '<h1>' . ( $is_en ? 'Thanks for your purchase! 🎉' : '¡Gracias por tu compra! 🎉' ) . '</h1>'
				. '<p>' . ( $is_en
					? 'Hello <strong>' . esc_html( $this->booking->customer_name ) . '</strong>,<br>Here\'s your order — the download link is below:'
					: 'Hola <strong>' . esc_html( $this->booking->customer_name ) . '</strong>,<br>Este es tu pedido — el link de descarga está más abajo:'
				) . '</p>';
		} else {
			$intro = '<h1>' . ( $is_en ? 'Your booking is confirmed! 🎉' : '¡Tu reserva está confirmada! 🎉' ) . '</h1>'
				. '<p>' . ( $is_en
					? 'Hello <strong>' . esc_html( $this->booking->customer_name ) . '</strong>,<br>Here\'s a summary of all the items in your booking:'
					: 'Hola <strong>' . esc_html( $this->booking->customer_name ) . '</strong>,<br>Te confirmamos todos los ítems de tu reserva:'
				) . '</p>';
		}

		[ $table, $total ] = $this->items_block( $is_en );

		$addons_block = $this->addons_block( $is_en );

		$pdf_url = rest_url( 'flow/v1/cart/' . rawurlencode( $this->cart_group_id ) . '/pdf' )
			. '?token=' . rawurlencode( $this->booking->access_token ?? '' );

		// Toggle en Configuración → General (pedido explícito del cliente,
		// 2026-12-01: "poder desactivar el envío del voucher y solo mantener
		// el email") — mismo criterio que ConfirmationEmail (widget clásico).
		$voucher_enabled = get_option( 'amir_voucher_pdf_enabled', '1' ) === '1';

		// El PDF general solo lista lo confirmado — si todo sigue pendiente no
		// habría nada que mostrarle, así que en ese caso va solo el link de estado.
		$actions = '';
		if ( $voucher_enabled && $this->pending_count() < count( $this->items ) ) {
			$actions .= '<p style="text-align:center;margin-top:24px;">
		  <a href="' . esc_url( $pdf_url ) . '" class="btn">' . ( $is_en ? 'Download general voucher (PDF)' : 'Descargar voucher general (PDF)' ) . '</a>
		</p>';
		}
		if ( $has_pending ) {
			$actions .= '<p style="text-align:center;font-size:13px;margin-top:12px;">'
				. '<a href="' . esc_url( $this->verify_url() ) . '" style="color:#5a7068;">' . esc_html( $this->t( 'view_status' ) ) . '</a></p>';
		}

		return $intro . $table . $addons_block . $actions;
	}

	/**
	 * Tabla de ítems + total realmente cobrado (lo confirmado más lo
	 * pendiente que ya se cobró; lo pendiente en modo "al aprobar" no se cobró
	 * todavía). Compartido por el cuerpo por defecto y por cart_template_vars().
	 *
	 * @return array{0:string,1:float} [ html de la tabla + total, total numérico ]
	 */
	private function items_block( bool $is_en ): array {
		$total = array_sum( array_map(
			fn( $b ) => ( $this->is_pending( $b ) && ! $this->is_charged( $b ) ) ? 0.0 : (float) $b->total_mxn,
			$this->items
		) );

		global $wpdb;
		$rows = '';
		foreach ( $this->items as $b ) {
			if ( $b->item_type === 'room' ) {
				$name  = $is_en ? ( $b->room_name_en ?: $b->room_name_es ) : ( $b->room_name_es ?: $b->room_name_en );
				$detail = esc_html( \AmirBooking\Core\DateFormat::display( $b->tour_date, $is_en ? 'en' : 'es' ) ) . ' → ' . esc_html( \AmirBooking\Core\DateFormat::display( $b->check_out_date, $is_en ? 'en' : 'es' ) );
				$icon  = '🛏';
			} elseif ( $b->item_type === 'product' ) {
				// Venta suelta de un producto digital (§ 16.9x CONTRIBUTING.md)
				// — sin tour_id/room_id, name_snapshot (guardado al comprar,
				// amir_booking_addons) es la única fuente de nombre acá. El
				// link de descarga en sí lo agrega addons_block() más abajo
				// (misma query, no duplicar) — esta fila es solo el resumen.
				$name   = (string) $wpdb->get_var( $wpdb->prepare(
					"SELECT name_snapshot FROM {$wpdb->prefix}amir_booking_addons WHERE booking_id = %d LIMIT 1",
					$b->id
				) );
				$detail = $is_en ? 'Digital product' : 'Producto digital';
				$icon   = '📄';
			} else {
				$name  = $is_en ? ( $b->tour_name_en ?: $b->tour_name_es ) : ( $b->tour_name_es ?: $b->tour_name_en );
				$detail = esc_html( \AmirBooking\Core\DateFormat::display( $b->tour_date, $is_en ? 'en' : 'es' ) );
				$icon  = '🏄';
			}
			$badge = '';
			if ( $this->is_pending( $b ) ) {
				$badge = '<br><span style="display:inline-block;margin-top:4px;padding:2px 8px;border-radius:10px;background:#fff4d6;color:#8a5a00;font-size:12px;font-weight:700;">⏳ '
					. ( $is_en ? 'Pending confirmation' : 'Pendiente de confirmación' ) . '</span>'
					. ( $this->is_charged( $b ) ? '' : '<span style="font-size:12px;color:#5a7068;"> '
						. ( $is_en ? '— not charged until confirmed' : '— no se cobra hasta que se confirme' ) . '</span>' );
			}
			$rows .= '<tr><td style="padding:8px 0;border-bottom:1px solid ' . esc_attr( $this->lighten_color( $this->brand_color() ) ) . ';">'
				. $icon . ' <strong>' . esc_html( $name ) . '</strong><br>'
				. '<span style="font-size:12px;color:#5a7068;">' . $detail . ' — ' . esc_html( $b->booking_ref ) . '</span>'
				. $badge
				. '</td></tr>';
		}

		// 'ab-price-total' era una clase del CSS del widget React
		// (react-src/src/styles/widget.css) que nunca se carga en el
		// contexto de un email — copiado por error, el total se veía como
		// texto plano sin ningún resalte (auditoría de UI 2026-08-05,
		// mismo bug de fondo que el var(--teal-light) de arriba: estilos
		// del widget colados en el HTML de emails, que solo tiene el
		// <style> inline de BaseEmail::wrap_template()).
		$table = '<table class="info-table" style="width:100%;">' . $rows . '</table>'
			. '<p style="margin-top:12px;font-size:16px;font-weight:800;color:' . esc_attr( $this->brand_color() ) . ';">' . $this->t( 'total' ) . ': ' . \AmirBooking\Core\Currency::format( $total ) . '</p>';

		return [ $table, (float) $total ];
	}

	/**
	 * Extras del carrito (§ 16.23 CONTRIBUTING.md) — un addon queda colgado
	 * de CUALQUIERA de las reservas de $this->items (CartController los
	 * adjunta a la primera pagable, que no necesariamente es $this->booking
	 * — ese es solo el primero por item_type/fecha, un orden distinto). Por
	 * eso el link de descarga usa el access_token de SU PROPIA reserva
	 * dueña (b.access_token del JOIN), no el de $this->booking — si no,
	 * el link tokenizado no matchea y el endpoint lo rechaza con 403.
	 */
	private function addons_block( bool $is_en ): string {
		if ( empty( $this->items ) ) {
			return '';
		}
		global $wpdb;
		$ids          = wp_list_pluck( $this->items, 'id' );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$addons = $wpdb->get_results( $wpdb->prepare(
			"SELECT ba.id, ba.name_snapshot, ba.qty, ba.total_mxn, a.pricing_type, a.digital_file_url, b.access_token, b.status AS booking_status
			 FROM {$wpdb->prefix}amir_booking_addons ba
			 LEFT JOIN {$wpdb->prefix}amir_addons a   ON a.id = ba.addon_id
			 JOIN      {$wpdb->prefix}amir_bookings b ON b.id = ba.booking_id
			 WHERE ba.booking_id IN ({$placeholders}) ORDER BY ba.id",
			$ids
		) ) ?? [];
		if ( empty( $addons ) ) {
			return '';
		}

		$lines = array_map( function ( $a ) use ( $is_en ) {
			$label = esc_html( $a->name_snapshot ) . ( $a->qty > 1 ? ' × ' . (int) $a->qty : '' );
			$line  = $label . ' — ' . \AmirBooking\Core\Currency::format( (float) $a->total_mxn );
			if ( $a->booking_status === 'confirmed' && $a->pricing_type === 'digital' && ! empty( $a->digital_file_url ) && ! empty( $a->access_token ) ) {
				$download_url = add_query_arg( [ 'token' => $a->access_token ], rest_url( 'flow/v1/addons/download/' . (int) $a->id ) );
				$line .= ' — <a href="' . esc_url( $download_url ) . '">' . ( $is_en ? 'Download file' : 'Descargar archivo' ) . '</a>';
			}
			return '<div style="font-size:14px;margin:4px 0;">' . $line . '</div>';
		}, $addons );

		return '<p style="margin:16px 0 4px;"><strong>' . ( $is_en ? 'Extra services' : 'Servicios extra' ) . '</strong></p>' . implode( '', $lines );
	}
}
