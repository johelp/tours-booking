<?php
namespace AmirBooking\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Consultas de contacto/grupos del frontend público (`ContactController`,
 * v5.10.4), registradas en `amir_notifications` como `contact_inquiry`/
 * `groups_inquiry`. Pantalla nueva (2026-12-10), pedido explícito del
 * cliente tras el bug real de v5.13.64: el Dashboard mezclaba estas
 * consultas con alertas de reservas, mostraba solo un resumen truncado, y
 * no daba forma de verlas todas, marcarlas como atendidas, ni responder
 * sin salir del admin. Esos dos endpoints son públicos y sin protección
 * anti-spam — gran parte de lo que entra acá es spam que pega directo a
 * la API, por eso el filtro "Sin atender"/"Todas" y el aviso de ojo.
 */
class InquiriesPage {

	private const TYPES = [ 'contact_inquiry', 'groups_inquiry' ];

	private string $lang_override = '';

	public function set_lang( string $lang ): void {
		$this->lang_override = $lang;
	}

	private function lang(): string {
		if ( $this->lang_override !== '' ) {
			return $this->lang_override;
		}
		return strpos( get_user_locale(), 'en' ) === 0 ? 'en' : 'es';
	}

	/** Traducción es/en para esta pantalla — ver lang(). */
	private function tt( string $es, string $en ): string {
		return $this->lang() === 'en' ? $en : $es;
	}

	/** Mismo patrón que PartnersPage/BookingsPage — permite reusar esta pantalla desde /gestor/ sin pasar por wp-admin. */
	private string $base_url = '';

	public function render( string $base_url = '' ): void {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_amir_booking' ) ) {
			wp_die( esc_html( $this->tt( 'No tienes permisos suficientes para acceder a esta página.', 'You do not have sufficient permissions to access this page.' ) ) );
		}
		$this->base_url = $base_url;

		$this->handle_actions();

		global $wpdb;
		$filter       = ( $_GET['filter'] ?? 'pending' ) === 'all' ? 'all' : 'pending';
		$placeholders = implode( ',', array_fill( 0, count( self::TYPES ), '%s' ) );
		$sql          = "SELECT * FROM {$wpdb->prefix}amir_notifications WHERE type IN ($placeholders)"
			. ( $filter === 'pending' ? ' AND is_read = 0' : '' )
			. ' ORDER BY created_at DESC LIMIT 200';
		$rows         = $wpdb->get_results( $wpdb->prepare( $sql, ...self::TYPES ) ) ?? [];

		?>
		<div class="wrap ab-admin-wrap" style="max-width:900px;">
		<?php $this->styles(); ?>
		<h1>📨 <?php echo esc_html( $this->tt( 'Consultas', 'Inquiries' ) ); ?></h1>
		<p class="description">
			<?php echo esc_html( $this->tt(
				'Mensajes de los formularios de Contacto y Grupos del sitio público. Esos dos endpoints son públicos — revisá el remitente antes de responder, buena parte suele ser spam automático.',
				'Messages from the site\'s public Contact and Groups forms. Both endpoints are public — check the sender before replying, a good share of this is automated spam.'
			) ); ?>
		</p>

		<div class="ab-inquiry-tabs">
			<a href="<?php echo esc_url( add_query_arg( 'filter', 'pending' ) ); ?>" class="<?php echo $filter === 'pending' ? 'active' : ''; ?>">
				<?php echo esc_html( $this->tt( 'Sin atender', 'Pending' ) ); ?>
			</a>
			<a href="<?php echo esc_url( add_query_arg( 'filter', 'all' ) ); ?>" class="<?php echo $filter === 'all' ? 'active' : ''; ?>">
				<?php echo esc_html( $this->tt( 'Todas', 'All' ) ); ?>
			</a>
		</div>

		<?php if ( empty( $rows ) ) : ?>
			<p class="ab-inquiry-empty"><?php echo esc_html( $filter === 'pending'
				? $this->tt( 'No hay consultas sin atender.', 'No pending inquiries.' )
				: $this->tt( 'Todavía no llegó ninguna consulta.', 'No inquiries yet.' ) ); ?></p>
		<?php else : foreach ( $rows as $n ) : $this->render_item( $n ); endforeach; endif; ?>
		</div>
		<?php
	}

	private function handle_actions(): void {
		if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST' || ! isset( $_POST['amir_inquiry_action'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( $_POST['_wpnonce'] ?? '', 'amir_inquiry_action' ) ) {
			return;
		}
		$id = (int) ( $_POST['id'] ?? 0 );
		if ( ! $id ) {
			return;
		}
		global $wpdb;
		$wpdb->update(
			"{$wpdb->prefix}amir_notifications",
			[ 'is_read' => $_POST['amir_inquiry_action'] === 'mark_read' ? 1 : 0 ],
			[ 'id' => $id ],
			[ '%d' ],
			[ '%d' ]
		);
	}

	private function render_item( object $n ): void {
		$data    = json_decode( $n->data ?: '{}', true ) ?: [];
		$is_group = $n->type === 'groups_inquiry';
		$name    = $data['name'] ?? '';
		$email   = $data['email'] ?? '';
		$phone   = preg_replace( '/[^0-9]/', '', $data['phone'] ?? '' );
		?>
		<div class="ab-inquiry-card <?php echo $n->is_read ? 'is-read' : 'is-unread'; ?>">
			<div class="ab-inquiry-head">
				<span class="ab-inquiry-type"><?php echo $is_group ? '👨‍👩‍👧‍👦' : '✉️'; ?> <?php echo esc_html( $n->title ); ?></span>
				<span class="ab-inquiry-date"><?php echo esc_html( mysql2date( 'd/m/Y H:i', $n->created_at ) ); ?></span>
			</div>
			<div class="ab-inquiry-body">
				<?php if ( $name || $email ) : ?>
					<div class="ab-inquiry-who">
						<strong><?php echo esc_html( $name ); ?></strong>
						<?php if ( $email ) : ?> — <a href="<?php echo esc_attr( 'mailto:' . $email ); ?>"><?php echo esc_html( $email ); ?></a><?php endif; ?>
						<?php if ( $data['phone'] ?? '' ) : ?> · <?php echo esc_html( $data['phone'] ); ?><?php endif; ?>
					</div>
				<?php endif; ?>
				<?php if ( $is_group ) : ?>
					<p>
						<?php echo esc_html( sprintf(
							/* translators: 1: group size, 2: preferred date, 3: alternative date suffix */
							$this->tt( '%1$s personas · fecha preferida %2$s%3$s', '%1$s people · preferred date %2$s%3$s' ),
							$data['group_size'] ?? '—',
							$data['preferred_date'] ?? '—',
							! empty( $data['alternative_date'] ) ? ' (' . $this->tt( 'alternativa', 'alt.' ) . ' ' . $data['alternative_date'] . ')' : ''
						) ); ?>
					</p>
					<?php if ( ! empty( $data['notes'] ) ) : ?>
						<p class="ab-inquiry-text"><?php echo nl2br( esc_html( $data['notes'] ) ); ?></p>
					<?php endif; ?>
				<?php elseif ( ! empty( $data['message'] ) ) : ?>
					<p class="ab-inquiry-text"><?php echo nl2br( esc_html( $data['message'] ) ); ?></p>
				<?php endif; ?>
				<?php if ( isset( $data['email_sent'] ) && ! $data['email_sent'] ) : ?>
					<p class="ab-inquiry-warn">⚠ <?php echo esc_html( $this->tt( 'El email de aviso no se pudo enviar — esta notificación es el único registro.', 'The notice email failed to send — this notification is the only record.' ) ); ?></p>
				<?php endif; ?>
			</div>
			<div class="ab-inquiry-actions">
				<?php if ( $email ) : ?>
					<a class="button" href="<?php echo esc_attr( 'mailto:' . $email ); ?>">✉️ <?php echo esc_html( $this->tt( 'Responder por email', 'Reply by email' ) ); ?></a>
				<?php endif; ?>
				<?php if ( $phone ) : ?>
					<a class="button ab-wa-btn" target="_blank" href="<?php echo esc_url( 'https://wa.me/' . $phone ); ?>">💬 WhatsApp</a>
				<?php endif; ?>
				<form method="post" style="display:inline;">
					<?php wp_nonce_field( 'amir_inquiry_action' ); ?>
					<input type="hidden" name="id" value="<?php echo (int) $n->id; ?>" />
					<input type="hidden" name="amir_inquiry_action" value="<?php echo $n->is_read ? 'mark_unread' : 'mark_read'; ?>" />
					<button type="submit" class="button">
						<?php echo $n->is_read
							? esc_html( $this->tt( '↩ Reabrir', '↩ Reopen' ) )
							: esc_html( $this->tt( '✓ Marcar atendida', '✓ Mark handled' ) ); ?>
					</button>
				</form>
			</div>
		</div>
		<?php
	}

	private function styles(): void {
		?>
		<style>
		.ab-inquiry-tabs { display:flex; gap:8px; margin:16px 0; }
		.ab-inquiry-tabs a { padding:7px 14px; border-radius:8px; border:1px solid #e1f5ee; color:#1a2e24; text-decoration:none; font-size:13px; font-weight:600; background:#fff; }
		.ab-inquiry-tabs a.active { background:var(--ab-teal, #1D9E75); border-color:var(--ab-teal, #1D9E75); color:#fff; }
		.ab-inquiry-empty { color:#5a7068; font-size:13px; }
		.ab-inquiry-card { background:#fff; border:1px solid #e1f5ee; border-radius:10px; padding:14px 16px; margin-bottom:12px; }
		.ab-inquiry-card.is-read { opacity:.6; }
		.ab-inquiry-head { display:flex; align-items:baseline; justify-content:space-between; gap:10px; margin-bottom:6px; flex-wrap:wrap; }
		.ab-inquiry-type { font-weight:700; color:#1a2e24; font-size:14px; }
		.ab-inquiry-date { font-size:12px; color:#5a7068; }
		.ab-inquiry-who { font-size:13px; color:#1a2e24; margin-bottom:6px; }
		.ab-inquiry-text { font-size:13px; color:#374151; white-space:pre-wrap; margin:6px 0; }
		.ab-inquiry-warn { font-size:12px; color:#b42318; }
		.ab-inquiry-actions { display:flex; gap:8px; flex-wrap:wrap; margin-top:10px; }
		</style>
		<?php
	}
}
