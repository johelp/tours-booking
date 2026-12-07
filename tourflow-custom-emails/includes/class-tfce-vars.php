<?php
namespace TourFlowCustomEmails;

defined( 'ABSPATH' ) || exit;

/**
 * Arma el diccionario {{variable}} => valor a partir de una reserva — tanto
 * para el render real (desde Template::maybe_render(), con un $booking real
 * de amir_bookings ya traído con el JOIN de tour/horario por
 * EmailDispatcher::get_booking_with_tour()) como para el envío de prueba
 * (Settings::handle_send_test(), con un objeto ficticio con la misma forma).
 *
 * Dos grupos, documentados también en la pantalla de admin:
 * - "texto" (TEXT_KEYS): se insertan con esc_html() — nunca HTML crudo.
 * - "url" (URL_KEYS): ya vienen por esc_url(), pensadas para ir dentro de
 *   href="{{...}}" — insertarlas con esc_html() las rompería (el operador
 *   las usa directo en el HTML que pega).
 */
final class Vars {

	public const TEXT_KEYS = [
		'customer_name', 'customer_email', 'customer_phone', 'booking_ref',
		'tour_name', 'tour_date', 'tour_time', 'meeting_point', 'total',
		'people_count', 'special_requests', 'company_name', 'brand_color',
		// Propias de algunos tipos (ver Types::all()) — vacías en el resto.
		'balance_amount', 'payment_deadline', 'refund_amount', 'cancellation_reason', 'custom_note', 'total_booking',
		// Solo del carrito de varios ítems (cart_confirmation).
		'items_count', 'tour_date_end', 'pending_count',
	];

	/** HTML ya armado y escapado por el núcleo (carrito de varios ítems) — se inserta sin esc_html(). */
	public const HTML_KEYS = [ 'items_html', 'addons_html' ];

	public const URL_KEYS = [
		'pdf_url', 'verify_url', 'calendar_url', 'maps_url', 'whatsapp_url', 'logo_url',
		'pay_url', 'browse_url', 'review_google_url', 'review_tripadvisor_url',
	];

	/**
	 * @param object               $booking Fila de amir_bookings + columnas de tour/horario ya unidas.
	 * @param \AmirBooking\Emails\BaseEmail|null $email Instancia real del email en curso — null en el envío de prueba,
	 *        donde no hay BaseEmail (no hay booking real que construirlo). Provee verify_url()/calendar_url()/maps_url(),
	 *        las 3 ensanchadas a public el 2026-11-16 específicamente para este satélite.
	 */
	public static function build( object $booking, ?object $email = null ): array {
		$company = get_option( 'amir_company_name', 'TourFlow' );
		$wa      = get_option( 'amir_wa_phone', '' );

		$pax = (int) ( $booking->adults ?? 0 ) + (int) ( $booking->children ?? 0 ) + (int) ( $booking->babies ?? 0 );

		$pdf_url = rest_url( 'amir/v1/bookings/' . rawurlencode( (string) $booking->booking_ref ) . '/pdf' )
			. '?token=' . rawurlencode( (string) ( $booking->access_token ?? '' ) );

		$lang  = (string) ( $booking->lang ?? 'es' );
		$total = (float) ( $booking->total_mxn ?? 0 );
		$pct   = (int) ( $booking->deposit_pct ?? 0 );

		// Saldo de un depósito parcial — misma cuenta que BalancePaymentLinkEmail::balance_mxn().
		$balance = $pct > 0 ? round( $total - round( $total * $pct / 100, 2 ), 2 ) : 0.0;

		// Fin del plazo de gracia tras un pago rechazado — mismo formato que PaymentFailedEmail::deadline_label().
		$deadline = '';
		if ( ! empty( $booking->created_at ) && class_exists( '\AmirBooking\Core\PendingExpiry' ) ) {
			$ts       = \AmirBooking\Core\PendingExpiry::hold_deadline( $booking );
			$deadline = $lang === 'es' ? gmdate( 'd/m/Y H:i', $ts ) . ' h' : gmdate( 'M j, Y g:i A', $ts );
		}

		$refund = (float) ( $booking->refund_amount_mxn ?? 0 );
		$verify = $email ? $email->verify_url() : '#';

		$vars = [
			'balance_amount'      => $balance > 0 ? \AmirBooking\Core\Currency::format( $balance ) : '',
			'payment_deadline'    => $deadline,
			'refund_amount'       => $refund > 0 ? \AmirBooking\Core\Currency::format( $refund ) : '',
			'cancellation_reason' => (string) ( $booking->provider_reject_reason ?? '' ),
			'custom_note'         => (string) ( $booking->custom_email_note ?? '' ),
			'total_booking'       => $total > 0 ? \AmirBooking\Core\Currency::format( $total ) : '',
			'pay_url'             => esc_url( $verify ),
			'browse_url'          => esc_url( class_exists( '\AmirBooking\Core\FrontendUrl' ) ? \AmirBooking\Core\FrontendUrl::base() : home_url( '/' ) ),
			'review_google_url'   => esc_url( (string) get_option( 'amir_google_review_url', '' ) ),
			'review_tripadvisor_url' => esc_url( (string) get_option( 'amir_tripadvisor_review_url', '' ) ),
			'customer_name'     => (string) ( $booking->customer_name ?? '' ),
			'customer_email'    => (string) ( $booking->customer_email ?? '' ),
			'customer_phone'    => (string) ( $booking->customer_phone ?? '' ),
			'booking_ref'       => (string) ( $booking->booking_ref ?? '' ),
			'tour_name'         => (string) ( $booking->tour_name ?? '' ),
			'tour_date'         => ! empty( $booking->tour_date )
				? date_i18n( get_option( 'date_format', 'j \\d\\e F \\d\\e Y' ), strtotime( $booking->tour_date ) )
				: '',
			'tour_time'         => (string) ( $booking->time_start ?? '' ),
			'meeting_point'     => (string) ( $booking->meeting_point_es ?? $booking->meeting_point_en ?? '' ),
			'total'             => \AmirBooking\Core\Currency::format( (float) ( $booking->charge_mxn ?? $booking->total_mxn ?? 0 ) ),
			'people_count'      => (string) $pax,
			'special_requests'  => (string) ( $booking->special_requests ?? '' ),
			'company_name'      => (string) $company,
			'brand_color'       => (string) get_option( 'amir_brand_color', '#1D9E75' ),
			'pdf_url'           => esc_url( $pdf_url ),
			'verify_url'        => esc_url( $verify ),
			'calendar_url'      => esc_url( $email ? $email->calendar_url() : '#' ),
			'maps_url'          => esc_url( $email ? $email->maps_url() : '#' ),
			'whatsapp_url'      => $wa ? esc_url( 'https://wa.me/' . preg_replace( '/\D/', '', $wa ) ) : '',
			'logo_url'          => esc_url( get_option( 'amir_brand_logo_url', '' ) ),
		];

		// Carrito de varios ítems (ej. habitación + experiencia): el núcleo da
		// las variables que describen la compra completa y pisan las de una
		// reserva individual (que solo hablarían del primer ítem).
		if ( $email && method_exists( $email, 'cart_template_vars' ) ) {
			$cart = $email->cart_template_vars();
			if ( ! empty( $cart['tour_date_raw'] ) ) {
				$fmt  = static fn( string $d ): string => date_i18n( get_option( 'date_format', 'j \\d\\e F \\d\\e Y' ), strtotime( $d ) );
				$from = $fmt( $cart['tour_date_raw'] );
				$to   = ! empty( $cart['tour_date_end'] ) ? $fmt( $cart['tour_date_end'] ) : '';
				$cart['tour_date']     = ( $to !== '' && $to !== $from ) ? $from . ' → ' . $to : $from;
				$cart['tour_date_end'] = $to;
			} elseif ( (int) ( $cart['dated_items_count'] ?? 0 ) > 1 ) {
				// Carrito con 2+ ítems con fecha propia (reporte real del
				// cliente, 2026-12-01: un tour en abril + una habitación en
				// agosto mostraban "16 abril → 11 agosto" como si fuera una
				// sola estadía) — nunca mostrar la fecha de uno solo de los
				// ítems como si fuera "la" fecha de toda la compra.
				//
				// Bug real de seguimiento, mismo día: el fallback anterior
				// ("ver el detalle de cada ítem más abajo") prometía un
				// detalle que no aparecía si la plantilla en uso no tenía
				// {{items_html}} — exactamente lo que pasa cuando el operador
				// no cargó una plantilla propia de "Confirmación de compra
				// combinada" y cae a la de "Confirmación" normal
				// (Template::template_for()). Ahora {{tour_date}} usa
				// directamente dated_items_summary (nombre + fecha de cada
				// ítem, armado en el núcleo) — funciona sin importar qué
				// plantilla termine usándose.
				$cart['tour_date'] = (string) ( $cart['dated_items_summary'] ?? '' );
			}
			unset( $cart['tour_date_raw'], $cart['dated_items_count'], $cart['dated_items_summary'] );
			if ( isset( $cart['pdf_url'] ) ) {
				$cart['pdf_url'] = esc_url( $cart['pdf_url'] );
			}
			$vars = array_merge( $vars, $cart );
		}

		return $vars;
	}

	/** Reserva ficticia para el botón "Enviar email de prueba" — misma forma que get_booking_with_tour(), sin tocar la DB. */
	public static function sample_booking( string $lang = 'es' ): object {
		return (object) [
			'customer_name'    => 'Juana Pérez',
			'customer_email'   => 'juana@example.com',
			'customer_phone'   => '+52 998 123 4567',
			'booking_ref'      => 'TF-2026-00042',
			'access_token'     => 'sample-token-para-la-prueba',
			'tour_name'        => 'Snorkel en la Laguna',
			'tour_date'        => gmdate( 'Y-m-d', strtotime( '+5 days' ) ),
			'time_start'       => '09:00',
			'meeting_point_es' => 'Muelle principal, Bacalar',
			'meeting_point_en' => 'Main pier, Bacalar',
			'charge_mxn'       => 1500.00,
			'total_mxn'        => 1500.00,
			'adults'           => 2,
			'children'         => 1,
			'babies'           => 0,
			'special_requests' => 'Uno de los adultos no sabe nadar.',
			'custom_email_note'  => 'Ejemplo de mensaje personal del equipo.',
			'deposit_pct'        => 20,
			'refund_amount_mxn'  => 750.00,
			'created_at'         => gmdate( 'Y-m-d H:i:s' ),
			'provider_reject_reason' => '',
			'lang'             => $lang,
		];
	}

	/** Variables ficticias de un carrito (habitación + experiencia) para el envío de prueba. */
	public static function sample_cart_vars( string $lang = 'es' ): array {
		$es   = $lang === 'es';
		$row  = static fn( string $icon, string $name, string $detail ): string =>
			'<tr><td style="padding:8px 0;border-bottom:1px solid #e4ece8;">' . $icon . ' <strong>' . esc_html( $name ) . '</strong><br>'
			. '<span style="font-size:12px;color:#5a7068;">' . esc_html( $detail ) . '</span></td></tr>';
		$from = gmdate( 'Y-m-d', strtotime( '+10 days' ) );
		$to   = gmdate( 'Y-m-d', strtotime( '+12 days' ) );
		return [
			'items_html'    => '<table style="width:100%;">'
				. $row( '🛏', $es ? 'Suite Ulivo' : 'Ulivo Suite', $from . ' → ' . $to . ' — TF-2026-00042' )
				. $row( '🏄', $es ? 'Cena y cocina siciliana' : 'Sicilian cooking and dinner', $from . ' — TF-2026-00043' )
				. '</table>',
			'items_count'   => '2',
			'tour_name'     => ( $es ? 'Suite Ulivo' : 'Ulivo Suite' ) . ' + ' . ( $es ? 'Cena y cocina siciliana' : 'Sicilian cooking and dinner' ),
			// Con 2+ ítems con fecha, {{tour_date}} nunca combina un rango
			// (bug real corregido 2026-12-01, ver CartConfirmationEmail) y
			// usa directo el resumen de cada ítem — la prueba tiene que
			// mostrar lo mismo que ve un cliente real, con o sin {{items_html}}.
			'tour_date'     => ( $es ? 'Suite Ulivo' : 'Ulivo Suite' ) . ' (' . $from . ' → ' . $to . '), '
				. ( $es ? 'Cena y cocina siciliana' : 'Sicilian cooking and dinner' ) . ' (' . $from . ')',
			'tour_date_end' => '',
			'people_count'  => '4',
			'total'         => \AmirBooking\Core\Currency::format( 780.0 ),
			'pending_count' => '0',
			'addons_html'   => '',
		];
	}
}
