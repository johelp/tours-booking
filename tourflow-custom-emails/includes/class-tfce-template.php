<?php
namespace TourFlowCustomEmails;

defined( 'ABSPATH' ) || exit;

/**
 * Se engancha al único punto de extensión que necesita (amir_email_render_html,
 * agregado al núcleo el 2026-11-16 específicamente para este satélite — ver
 * BaseEmail::send() en includes/emails/class-email-dispatcher.php). Si no
 * hay plantilla propia cargada para ese tipo de email, devuelve el HTML
 * original sin tocar — un sitio sin configurar acá no nota la diferencia.
 */
final class Template {

	public static function register(): void {
		add_filter( 'amir_email_render_html', [ __CLASS__, 'maybe_render' ], 10, 4 );
	}

	/**
	 * @param string $html    HTML que el núcleo ya armó (el default si no reemplazamos nada).
	 * @param object $booking Fila de amir_bookings (+ columnas de tour/horario ya unidas).
	 * @param string $type    'confirmation', 'reminder', etc. — ver Types::all() para los que tienen UI.
	 * @param object $email   Instancia de la clase de email en curso (BaseEmail).
	 */
	public static function maybe_render( string $html, object $booking, string $type, object $email ): string {
		$template = self::template_for( $type, (string) ( $booking->lang ?? '' ) );
		if ( $template === '' ) {
			return $html;
		}

		$vars = Vars::build( $booking, $email );
		return Renderer::render( $template, $vars );
	}

	/**
	 * Plantilla efectiva de un tipo. Carrito de varios ítems sin plantilla
	 * propia: usa la de "Confirmación" (con las variables de la compra
	 * completa) en vez de caer al diseño por defecto — el operador pidió que
	 * una reserva combinada también llegue personalizada sin cargar una segunda
	 * plantilla. Compartido con el envío de prueba para que probar y enviar
	 * de verdad usen exactamente la misma regla.
	 */
	public static function template_for( string $type, string $lang ): string {
		$template = Settings::template_for( $type, $lang );
		if ( $template === '' && $type === 'cart_confirmation' ) {
			$template = Settings::template_for( 'confirmation', $lang );
		}
		return $template;
	}
}
