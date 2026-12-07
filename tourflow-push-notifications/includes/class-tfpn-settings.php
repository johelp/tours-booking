<?php
namespace TourFlowPush;

defined( 'ABSPATH' ) || exit;

/**
 * Claves VAPID (identifican a ESTE sitio frente a los servicios de push de
 * cada navegador — Chrome/FCM, Firefox, Safari) + un contacto (`subject`,
 * mailto: o https:, exigido por la especificación Web Push). Se generan una
 * sola vez por instalación y se guardan en `wp_options` — mismo nivel de
 * confianza que cualquier otro secreto de este plugin (ej. las credenciales
 * de Stripe/MercadoPago, también en `wp_options`).
 */
final class Settings {

	public const OPT_PUBLIC_KEY  = 'tfpn_vapid_public_key';
	public const OPT_PRIVATE_KEY = 'tfpn_vapid_private_key';
	public const OPT_SUBJECT     = 'tfpn_vapid_subject';
	public const MENU_SLUG       = 'tourflow-push-notifications';

	public static function register(): void {
		add_action( 'admin_menu', [ __CLASS__, 'add_menu' ] );
	}

	public static function public_key(): string {
		return (string) get_option( self::OPT_PUBLIC_KEY, '' );
	}

	public static function private_key(): string {
		return (string) get_option( self::OPT_PRIVATE_KEY, '' );
	}

	public static function subject(): string {
		$configured = trim( (string) get_option( self::OPT_SUBJECT, '' ) );
		return $configured !== '' ? $configured : 'mailto:' . get_option( 'admin_email' );
	}

	public static function is_configured(): bool {
		return self::public_key() !== '' && self::private_key() !== '';
	}

	public static function add_menu(): void {
		add_menu_page(
			'Push Notifications (TourFlow)',
			'🔔 ' . self::tt( 'Notificaciones push', 'Push notifications' ),
			'manage_options',
			self::MENU_SLUG,
			[ __CLASS__, 'render_page' ],
			'dashicons-bell',
			64
		);
	}

	private static function tt( string $es, string $en ): string {
		return strpos( get_user_locale(), 'en' ) === 0 ? $en : $es;
	}

	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tenés permiso para ver esta página.', 'tourflow-push-notifications' ) );
		}

		$notice = '';
		if ( isset( $_POST['tfpn_action'], $_POST['tfpn_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tfpn_nonce'] ) ), 'tfpn_admin' ) ) {
			$action = sanitize_key( wp_unslash( $_POST['tfpn_action'] ) );
			if ( $action === 'generate' ) {
				self::generate_keys();
				$notice = self::tt( '✅ Claves generadas. Ya se puede activar notificaciones desde el panel.', '✅ Keys generated. Notifications can now be enabled from the panel.' );
			} elseif ( $action === 'save_subject' ) {
				update_option( self::OPT_SUBJECT, sanitize_text_field( wp_unslash( $_POST['subject'] ?? '' ) ) );
				$notice = self::tt( '✅ Contacto guardado.', '✅ Contact saved.' );
			}
		}

		$en = strpos( get_user_locale(), 'en' ) === 0;
		?>
		<div class="wrap">
			<h1>🔔 <?php echo esc_html( self::tt( 'Notificaciones push — TourFlow', 'Push notifications — TourFlow' ) ); ?></h1>
			<p style="max-width:900px;"><?php echo esc_html( self::tt(
				'Avisa al celular de cualquiera que use el Panel de gestión (/gestor/) cuando llega una reserva nueva, se cancela una, o queda algo pendiente de aprobar — cada persona activa las notificaciones en SU propio dispositivo, desde el panel.',
				'Notifies the phone of anyone using the Management panel (/gestor/) when a new booking arrives, one is cancelled, or something is pending approval — each person turns notifications on on THEIR OWN device, from the panel.'
			) ); ?></p>

			<?php if ( $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
			<?php endif; ?>

			<div class="card" style="max-width:700px;padding:16px 20px;">
				<h2><?php echo esc_html( self::tt( 'Estado', 'Status' ) ); ?></h2>
				<?php if ( self::is_configured() ) : ?>
					<p>✅ <?php echo esc_html( self::tt( 'Claves VAPID configuradas.', 'VAPID keys configured.' ) ); ?></p>
					<p><?php echo esc_html( sprintf(
						self::tt( 'Dispositivos suscriptos actualmente: %d', 'Currently subscribed devices: %d' ),
						Subscriptions::count()
					) ); ?></p>
				<?php else : ?>
					<p>⚠ <?php echo esc_html( self::tt( 'Todavía no se generaron las claves — nadie puede activar notificaciones hasta hacerlo.', 'Keys haven\'t been generated yet — nobody can enable notifications until this is done.' ) ); ?></p>
					<form method="post">
						<?php wp_nonce_field( 'tfpn_admin', 'tfpn_nonce' ); ?>
						<input type="hidden" name="tfpn_action" value="generate">
						<?php submit_button( self::tt( 'Generar claves ahora', 'Generate keys now' ), 'primary', 'submit', false ); ?>
					</form>
				<?php endif; ?>
			</div>

			<div class="card" style="max-width:700px;padding:16px 20px;margin-top:16px;">
				<h2><?php echo esc_html( self::tt( 'Contacto (requerido por la especificación)', 'Contact (required by the spec)' ) ); ?></h2>
				<p style="color:#5a7068;font-size:13px;"><?php echo esc_html( self::tt(
					'Un email o URL que los servicios de push (Google, Mozilla, Apple) pueden usar para contactarte si algo anda mal con el envío. Nunca lo ve el cliente final.',
					'An email or URL push services (Google, Mozilla, Apple) can use to contact you if something goes wrong with delivery. The end customer never sees this.'
				) ); ?></p>
				<form method="post">
					<?php wp_nonce_field( 'tfpn_admin', 'tfpn_nonce' ); ?>
					<input type="hidden" name="tfpn_action" value="save_subject">
					<input type="text" name="subject" value="<?php echo esc_attr( self::subject() ); ?>" style="width:100%;max-width:400px;" placeholder="mailto:tu@email.com">
					<?php submit_button( self::tt( 'Guardar', 'Save' ), 'secondary', 'submit', false ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	private static function generate_keys(): void {
		if ( ! class_exists( '\Minishlink\WebPush\VAPID' ) ) {
			return;
		}
		$keys = \Minishlink\WebPush\VAPID::createVapidKeys();
		update_option( self::OPT_PUBLIC_KEY, $keys['publicKey'], false );
		update_option( self::OPT_PRIVATE_KEY, $keys['privateKey'], false );
	}
}
