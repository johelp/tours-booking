<?php
namespace RedsysForTourFlow;

defined( 'ABSPATH' ) || exit;

use AmirBooking\Payments\PaymentEvent;
use AmirBooking\Payments\PaymentEventLogger;

/**
 * Ruta REST que recibe la notificación server-to-server de Redsys.
 * Equivalente al webhook de Stripe/MP — mismo patrón de
 * BookingController::handle_gateway_webhook() (ver GUIA-PLUGINS-SATELITE-
 * TOURFLOW.md § 3.3, ese método no es reusable directo porque asume headers
 * de Stripe/MP, así que este plugin replica la misma lógica de negocio).
 */
class Rest {

	public static function register_routes(): void {
		add_action( 'rest_api_init', [ __CLASS__, 'routes' ] );
	}

	public static function routes(): void {
		register_rest_route( 'redsys-for-tourflow/v1', '/notify', [
			'methods'             => 'POST',
			'callback'            => [ __CLASS__, 'handle_notification' ],
			'permission_callback' => '__return_true', // la autenticación real es la firma HMAC, no un nonce de WP
		] );
	}

	public static function handle_notification( \WP_REST_Request $request ): \WP_REST_Response {
		$gateway = new Gateway();
		$payload = $request->get_body();

		if ( ! $gateway->verify_webhook_signature( $payload, [] ) ) {
			return new \WP_REST_Response( [ 'error' => 'Invalid signature' ], 400 );
		}

		$event = $gateway->parse_webhook_event( $payload );
		if ( ! $event ) {
			return new \WP_REST_Response( [ 'received' => true ], 200 ); // notificación que no nos interesa procesar
		}

		// Cobros adicionales (núcleo 5.13.50+): tienen su propia referencia.
		$charge = self::find_charge( $event );
		if ( $charge ) {
			self::handle_charge_event( $gateway, $charge, $event );
			return new \WP_REST_Response( [ 'received' => true ], 200 );
		}

		global $wpdb;
		$booking = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}amir_bookings WHERE gateway_reference = %s",
			$event->gateway_reference
		) );

		if ( ! $booking ) {
			return new \WP_REST_Response( [ 'received' => true ], 200 );
		}

		PaymentEventLogger::log(
			(int) $booking->id, $gateway->id(), 'webhook_' . $event->type, $event->reason, $event->raw
		);

		switch ( $event->type ) {
			case PaymentEvent::SUCCEEDED:
				// Compra de carrito (varios ítems, un solo cobro): se confirma
				// el grupo entero, no solo la reserva que lleva el
				// gateway_reference — mismo criterio que el webhook del
				// núcleo (CartController::confirm_group(), v5.13.7+). Sin
				// esto los demás ítems quedaban 'pending' hasta vencer.
				if ( ! empty( $booking->cart_group_id ) && class_exists( '\TourFlow\Cart\CartController' ) ) {
					\TourFlow\Cart\CartController::confirm_group( (string) $booking->cart_group_id, (string) $event->charge_reference );
					break;
				}
				// 'payment_expired': pago que llega después de vencer la
				// reserva — confirm() la recupera o la reembolsa (núcleo).
				if ( in_array( $booking->status, [ 'pending', 'payment_expired' ], true ) ) {
					( new \AmirBooking\Core\BookingManager() )->confirm( (int) $booking->id, $event->charge_reference );
				}
				break;

			case PaymentEvent::FAILED:
				// Un intento fallido NO cancela la reserva (auditoría del
				// flujo de pago rechazado del núcleo, 2026-09-28): el cliente
				// puede reintentar, y un pago exitoso posterior sobre una
				// reserva ya cancelada quedaba cobrado sin reserva. Si
				// abandona, el vencimiento normal (PendingExpiry) libera el
				// cupo. El motivo queda en el Log de pagos y en las notas.
				( new \AmirBooking\Core\BookingManager() )->record_payment_failure( (int) $booking->id, (string) $event->reason );
				break;

			case PaymentEvent::REFUNDED:
				do_action( 'amir_gateway_refund_completed', $gateway->id(), $event->raw, (int) $booking->id );
				break;
		}

		return new \WP_REST_Response( [ 'received' => true ], 200 );
	}

	/**
	 * El cobro adicional al que corresponde la notificación, o null. Si el
	 * pedido ya no está guardado (un intento anterior, descartado tras un
	 * rechazo) se reconoce por Ds_MerchantData, que viaja dentro de los
	 * parámetros firmados.
	 */
	private static function find_charge( PaymentEvent $event ): ?object {
		if ( ! class_exists( '\AmirBooking\Core\BookingCharges' ) ) {
			return null; // núcleo anterior a los cobros adicionales
		}
		$charge = \AmirBooking\Core\BookingCharges::by_reference( (string) $event->gateway_reference );
		if ( $charge ) {
			return $charge;
		}

		$raw  = (string) ( $event->raw['DS_MERCHANTDATA'] ?? '' );
		$data = json_decode( $raw, true )
			?: json_decode( html_entity_decode( rawurldecode( $raw ), ENT_QUOTES ), true );
		$ref  = is_array( $data ) ? (string) ( $data['booking_ref'] ?? '' ) : '';
		$id   = Gateway::charge_id_from_ref( $ref );
		if ( ! $id ) {
			return null;
		}

		$charge  = \AmirBooking\Core\BookingCharges::get( $id );
		$booking = $charge ? ( new \AmirBooking\Core\BookingManager() )->get_booking( (int) $charge->booking_id ) : null;
		// La referencia completa tiene que coincidir, no solo el número de cobro.
		return $booking && $ref === $booking->booking_ref . '-C' . $id ? $charge : null;
	}

	private static function handle_charge_event( Gateway $gateway, object $charge, PaymentEvent $event ): void {
		PaymentEventLogger::log(
			(int) $charge->booking_id, $gateway->id(), 'webhook_' . $event->type, $event->reason, $event->raw
		);

		if ( $event->type === PaymentEvent::FAILED ) {
			// Redsys no deja repetir un número de pedido: el próximo intento
			// del cliente necesita uno nuevo.
			if ( method_exists( '\AmirBooking\Core\BookingCharges', 'discard_attempt' ) ) {
				\AmirBooking\Core\BookingCharges::discard_attempt( (int) $charge->id, (string) $event->gateway_reference );
			}
			return;
		}

		if ( $event->type !== PaymentEvent::SUCCEEDED ) {
			return;
		}

		// Un segundo pedido aprobado del mismo cobro es plata cobrada dos veces:
		// no se devuelve solo, se deja avisado.
		if ( in_array( $charge->status, [ 'paid', 'refunded' ], true ) ) {
			if ( (string) $charge->gateway_charge_id !== (string) $event->charge_reference ) {
				self::flag_duplicate_payment( $gateway, $charge, (string) $event->charge_reference );
			}
			return;
		}

		\AmirBooking\Core\BookingCharges::mark_paid( (int) $charge->id, (string) $event->charge_reference, $gateway->id() );
	}

	private static function flag_duplicate_payment( Gateway $gateway, object $charge, string $order ): void {
		global $wpdb;
		$message = sprintf( 'El cobro "%s" recibió un segundo pago (pedido Redsys %s). Devolvelo desde el portal de Redsys.', $charge->concept, $order );

		// Redsys reintenta las notificaciones: un solo aviso por pedido.
		$seen = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}amir_payment_events
			 WHERE booking_id = %d AND event_type = 'duplicate_charge_payment' AND message = %s",
			(int) $charge->booking_id, $message
		) );
		if ( $seen > 0 ) {
			return;
		}

		PaymentEventLogger::log( (int) $charge->booking_id, $gateway->id(), 'duplicate_charge_payment', $message );
		$wpdb->insert( "{$wpdb->prefix}amir_notifications", [
			'type'    => 'duplicate_charge_payment',
			'title'   => 'Cobro adicional pagado dos veces',
			'message' => $message,
			'data'    => wp_json_encode( [ 'booking_id' => (int) $charge->booking_id ] ),
			'is_read' => 0,
		], [ '%s', '%s', '%s', '%s', '%d' ] );
	}
}
