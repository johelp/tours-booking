<?php
namespace TourFlowPush;

defined( 'ABSPATH' ) || exit;

/**
 * 3 rutas bajo `tfpn/v1`. Auth propia (`ManagerAuth::current_user_id()`,
 * la cookie SameSite=Strict del panel — nunca la de wp-admin) en vez de la
 * cookie real de WordPress, mismo criterio de `request_needs_panel_auth()`
 * del núcleo: esta cookie solo debe contar para los casos que de verdad la
 * necesitan, y este es uno nuevo, no cubierto por ese filtro — por eso NO
 * se depende de `is_user_logged_in()`/`current_user_can()` acá, se valida
 * directo contra el token del panel.
 */
final class Rest {

	public static function register(): void {
		add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );
	}

	public static function register_routes(): void {
		register_rest_route( 'tfpn/v1', '/public-key', [
			'methods'             => 'GET',
			'callback'            => [ __CLASS__, 'public_key' ],
			'permission_callback' => '__return_true',
		] );

		register_rest_route( 'tfpn/v1', '/subscribe', [
			'methods'             => 'POST',
			'callback'            => [ __CLASS__, 'subscribe' ],
			'permission_callback' => [ __CLASS__, 'require_panel_user' ],
			'args'                => [
				'endpoint' => [ 'required' => true, 'type' => 'string' ],
				'keys'     => [ 'required' => true, 'type' => 'object' ],
			],
		] );

		register_rest_route( 'tfpn/v1', '/unsubscribe', [
			'methods'             => 'POST',
			'callback'            => [ __CLASS__, 'unsubscribe' ],
			'permission_callback' => [ __CLASS__, 'require_panel_user' ],
			'args'                => [
				'endpoint' => [ 'required' => true, 'type' => 'string' ],
			],
		] );
	}

	public static function require_panel_user(): bool {
		return \TourFlow\Panel\ManagerAuth::current_user_id() !== null;
	}

	public static function public_key(): \WP_REST_Response {
		return new \WP_REST_Response( [
			'configured' => Settings::is_configured(),
			'publicKey'  => Settings::public_key(),
		], 200 );
	}

	public static function subscribe( \WP_REST_Request $request ): \WP_REST_Response {
		$user_id  = \TourFlow\Panel\ManagerAuth::current_user_id();
		$endpoint = sanitize_text_field( (string) $request->get_param( 'endpoint' ) );
		$keys     = (array) $request->get_param( 'keys' );
		$p256dh   = sanitize_text_field( (string) ( $keys['p256dh'] ?? '' ) );
		$auth_key = sanitize_text_field( (string) ( $keys['auth'] ?? '' ) );

		if ( $endpoint === '' || $p256dh === '' || $auth_key === '' ) {
			return new \WP_REST_Response( [ 'error' => 'invalid_subscription' ], 400 );
		}

		Subscriptions::save( (int) $user_id, $endpoint, $p256dh, $auth_key );
		return new \WP_REST_Response( [ 'success' => true ], 200 );
	}

	public static function unsubscribe( \WP_REST_Request $request ): \WP_REST_Response {
		$endpoint = sanitize_text_field( (string) $request->get_param( 'endpoint' ) );
		if ( $endpoint !== '' ) {
			Subscriptions::delete( $endpoint );
		}
		return new \WP_REST_Response( [ 'success' => true ], 200 );
	}
}
