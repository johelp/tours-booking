<?php
namespace TourFlowPush;

defined( 'ABSPATH' ) || exit;

/**
 * Envoltura de `minishlink/web-push` — manda el MISMO mensaje a TODAS las
 * suscripciones guardadas (cualquier rol del panel que haya activado
 * notificaciones en su dispositivo). Una suscripción vencida (404/410, el
 * usuario desinstaló la app o borró los datos del sitio) se borra sola —
 * nadie tiene que "limpiar" nada a mano.
 */
final class Sender {

	/**
	 * @param string $title Título de la notificación.
	 * @param string $body  Texto corto (una línea).
	 * @param string $url   A dónde navega el service worker al tocarla (ver PanelUI::service_worker_js()).
	 */
	public static function send_to_all( string $title, string $body, string $url ): void {
		if ( ! Settings::is_configured() || ! class_exists( '\Minishlink\WebPush\WebPush' ) ) {
			return;
		}
		$subs = Subscriptions::all();
		if ( empty( $subs ) ) {
			return;
		}

		try {
			$web_push = new \Minishlink\WebPush\WebPush( [
				'VAPID' => [
					'subject'    => Settings::subject(),
					'publicKey'  => Settings::public_key(),
					'privateKey' => Settings::private_key(),
				],
			] );
		} catch ( \Throwable $e ) {
			error_log( 'TourFlow Push: no se pudo inicializar WebPush — ' . $e->getMessage() );
			return;
		}

		$payload = wp_json_encode( [ 'title' => $title, 'body' => $body, 'url' => $url ] );

		foreach ( $subs as $sub ) {
			try {
				$subscription = \Minishlink\WebPush\Subscription::create( [
					'endpoint'        => $sub->endpoint,
					'publicKey'       => $sub->p256dh,
					'authToken'       => $sub->auth_key,
					'contentEncoding' => 'aesgcm',
				] );
				$web_push->queueNotification( $subscription, $payload );
			} catch ( \Throwable $e ) {
				continue; // una suscripción corrupta no debe frenar al resto.
			}
		}

		foreach ( $web_push->flush() as $report ) {
			// `isSubscriptionExpired()` (404/410 — el navegador/SO ya no
			// reconoce esta suscripción: desinstaló la app, borró datos del
			// sitio, etc.) se borra sola, para no seguir intentando en vano
			// en cada evento futuro.
			if ( ! $report->isSuccess() && $report->isSubscriptionExpired() ) {
				Subscriptions::delete_by_endpoint_hash( hash( 'sha256', $report->getEndpoint() ) );
			}
		}
	}
}
