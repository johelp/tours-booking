<?php
namespace TourFlowPush;

defined( 'ABSPATH' ) || exit;

/**
 * Los 3 eventos confirmados con el cliente (2026-11-21): nueva reserva
 * confirmada, cancelación, solicitud que necesita acción del operador
 * (fecha pedida / proveedor pendiente de aprobar).
 *
 * MISMO cuidado que el aviso al admin consolidado por carrito (núcleo,
 * v5.13.25/26, § CONTRIBUTING.md): un carrito de N ítems (tour+habitación+
 * extras) NO debe mandar N pushes — se cuelga de `flow_cart_confirmed`
 * (dispara una sola vez por carrito, con el "único ganador" atómico de
 * `CartController::claim_cart_email()`) para el caso de carrito, y los
 * hooks por-ítem (`amir_booking_confirmed`/`flow_room_booking_confirmed`)
 * se saltan a propósito cuando la reserva tiene `cart_group_id` — exactamente
 * la misma guardia, por la misma razón, que ya tenía ese bug real.
 */
final class Hooks {

	public static function register(): void {
		add_action( 'amir_booking_confirmed', [ __CLASS__, 'on_tour_confirmed' ], 20, 1 );
		if ( class_exists( '\TourFlow\Rooms\RoomBookingManager' ) ) {
			add_action( 'flow_room_booking_confirmed', [ __CLASS__, 'on_room_confirmed' ], 20, 1 );
		}
		if ( class_exists( '\TourFlow\Cart\CartController' ) ) {
			add_action( 'flow_cart_confirmed', [ __CLASS__, 'on_cart_confirmed' ], 20, 1 );
		}
		add_action( 'amir_booking_cancelled', [ __CLASS__, 'on_cancelled' ], 20, 1 );
		add_action( 'amir_booking_date_requested', [ __CLASS__, 'on_date_requested' ], 20, 1 );
		add_action( 'amir_booking_pending_provider_approval', [ __CLASS__, 'on_provider_pending' ], 20, 1 );
	}

	private static function get_booking( int $booking_id ): ?object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}amir_bookings WHERE id = %d", $booking_id
		) );
	}

	public static function on_tour_confirmed( int $booking_id ): void {
		$b = self::get_booking( $booking_id );
		if ( ! $b || ! empty( $b->cart_group_id ) ) {
			return; // va en el aviso del carrito (on_cart_confirmed), no doble.
		}
		self::push_new_booking( $b );
	}

	public static function on_room_confirmed( int $booking_id ): void {
		$b = self::get_booking( $booking_id );
		if ( ! $b || ! empty( $b->cart_group_id ) ) {
			return;
		}
		self::push_new_booking( $b );
	}

	public static function on_cart_confirmed( string $cart_group_id ): void {
		global $wpdb;
		$bookings = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}amir_bookings WHERE cart_group_id = %s AND status IN ('confirmed','pending_provider_approval')",
			$cart_group_id
		) );
		if ( empty( $bookings ) ) {
			return;
		}
		$primary = $bookings[0];
		$count   = count( $bookings );
		$title   = $count > 1
			? sprintf( '🎉 Nueva reserva (%d ítems)', $count )
			: '🎉 Nueva reserva';
		$body = sprintf( '%s — %s', $primary->booking_ref, $primary->customer_name );
		Sender::send_to_all( $title, $body, self::panel_url( 'reservas' ) );
	}

	private static function push_new_booking( object $b ): void {
		Sender::send_to_all(
			'🎉 Nueva reserva',
			sprintf( '%s — %s', $b->booking_ref, $b->customer_name ),
			self::panel_url( 'reservas' )
		);
	}

	public static function on_cancelled( int $booking_id ): void {
		$b = self::get_booking( $booking_id );
		if ( ! $b ) {
			return;
		}
		Sender::send_to_all(
			'❌ Reserva cancelada',
			sprintf( '%s — %s', $b->booking_ref, $b->customer_name ),
			self::panel_url( 'reservas' )
		);
	}

	public static function on_date_requested( int $booking_id ): void {
		$b = self::get_booking( $booking_id );
		if ( ! $b ) {
			return;
		}
		Sender::send_to_all(
			'📅 Solicitud de fecha pendiente',
			sprintf( '%s — %s', $b->booking_ref, $b->customer_name ),
			self::panel_url( 'reservas' )
		);
	}

	public static function on_provider_pending( int $booking_id ): void {
		$b = self::get_booking( $booking_id );
		if ( ! $b ) {
			return;
		}
		Sender::send_to_all(
			'🤝 Proveedor pendiente de aprobar',
			sprintf( '%s — %s', $b->booking_ref, $b->customer_name ),
			self::panel_url( 'reservas' )
		);
	}

	/** index.php?… — mismo criterio que ManagerPanel::url() (nunca la raíz "/", ver ese comentario). */
	private static function panel_url( string $page ): string {
		return class_exists( '\TourFlow\Panel\ManagerPanel' ) ? \TourFlow\Panel\ManagerPanel::url( $page ) : '';
	}
}
