<?php
namespace TourFlow\Rooms;

defined( 'ABSPATH' ) || exit;

/**
 * Gestión de disponibilidad por temporada de habitaciones (Pro Max —
 * CONTRIBUTING.md § 16.11, 2026-08-01). Mismo patrón que
 * AmirBooking\Admin\AvailabilityPage (tours), pero sin días de la semana —
 * una reserva de habitación son noches consecutivas, no tiene el mismo
 * sentido bloquear un día suelto. Página propia en vez de extender la de
 * tours para no arriesgar un screen ya probado.
 */
class RoomAvailabilityPage {

	/** Mismo patrón que AmirBooking\Admin\AvailabilityPage — ver esa clase para el porqué (panel de gestión sin wp-admin). */
	private string $base_url = '';

	/** Solo usado por render_readonly() — el resto de esta pantalla (render() completo) sigue en español fijo, como siempre. */
	private string $lang_override = '';

	private function base_url(): string {
		return $this->base_url !== '' ? $this->base_url : admin_url( 'admin.php?page=flow-room-availability' );
	}

	private function lang(): string {
		return $this->lang_override !== '' ? $this->lang_override : 'es';
	}

	private function tt( string $es, string $en ): string {
		return $this->lang() === 'en' ? $en : $es;
	}

	public function render( string $base_url = '' ): void {
		$this->base_url = $base_url;

		// Esta pantalla nunca tuvo su propio chequeo de capability — dependía
		// solo del gate del menú (`manage_options` en class-admin-menu.php).
		// El panel de gestión no pasa por ese menú, así que hace falta acá.
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_amir_booking' ) ) {
			wp_die( 'No tienes permisos suficientes para acceder a esta página.' );
		}

		$this->handle_actions();

		$rooms         = $this->get_rooms();
		$selected_room = (int) ( $_GET['room_id'] ?? ( $rooms[0]->id ?? 0 ) );
		$rules         = $selected_room ? $this->get_rules( $selected_room ) : [];
		$message       = get_transient( 'flow_room_avail_message' );
		if ( $message ) {
			delete_transient( 'flow_room_avail_message' );
		}
		?>
		<div class="wrap ab-admin-wrap">
		<style>
		.ab-admin-wrap { max-width:1200px; }
		.ab-th { font-size:11px;font-weight:700;color:#5a7068;text-transform:uppercase;letter-spacing:.4px;padding:10px 12px;text-align:left; }
		.ab-td { font-size:13px;padding:10px 12px;vertical-align:middle; }
		.ab-form-field { margin-bottom:12px; }
		.ab-form-field label { display:block;font-size:12px;font-weight:700;color:#1a2e24;margin-bottom:5px;text-transform:uppercase;letter-spacing:.3px; }
		</style>

		<h1>🌤 Disponibilidad de habitaciones</h1>

		<?php if ( $message ) echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $message ) . '</p></div>'; ?>

		<div style="display:flex;gap:12px;align-items:center;margin-bottom:24px;flex-wrap:wrap;">
		  <label style="font-weight:600;font-size:13px;">Habitación:</label>
		  <?php foreach ( $rooms as $r ) : ?>
		    <a href="<?php echo $this->base_url().'&room_id='.$r->id; ?>"
		       style="padding:6px 14px;border-radius:20px;font-size:13px;font-weight:600;text-decoration:none;
		              background:<?php echo $selected_room === (int) $r->id ? 'var(--ab-teal, #1D9E75)' : 'var(--ab-teal-light, #f0faf6)'; ?>;
		              color:<?php echo $selected_room === (int) $r->id ? '#fff' : 'var(--ab-teal, #1D9E75)'; ?>;
		              border:1.5px solid <?php echo $selected_room === (int) $r->id ? 'var(--ab-teal, #1D9E75)' : '#c3d9d0'; ?>;">
		      <?php echo esc_html( $r->name_es ); ?>
		    </a>
		  <?php endforeach; ?>
		</div>

		<?php if ( ! $selected_room ) : ?>
		  <p style="color:#5a7068;">No hay habitaciones activas todavía — cargá una en TourFlow → 🛏 Habitaciones.</p>
		<?php else : ?>

		<div style="display:grid;grid-template-columns:1fr 380px;gap:24px;">

		  <!-- Reglas existentes -->
		  <div>
		    <div style="font-size:16px;font-weight:700;color:#1a2e24;margin-bottom:14px;">
		      Reglas de disponibilidad
		      <span style="font-size:12px;font-weight:400;color:#5a7068;margin-left:8px;">Mayor prioridad sobreescribe a menor</span>
		    </div>

		    <?php if ( empty( $rules ) ) : ?>
		      <div style="background:#f8fdfb;border:1px dashed #c3d9d0;border-radius:10px;padding:20px;text-align:center;font-size:13px;color:#5a7068;">
		        Sin reglas configuradas — la habitación está disponible en cualquier fecha (sujeto a reservas ya cargadas).
		      </div>
		    <?php else : ?>
		      <div style="background:#fff;border:1px solid #e1f5ee;border-radius:10px;overflow:hidden;">
		      <table style="width:100%;border-collapse:collapse;">
		        <thead>
		          <tr style="background:#f8fdfb;">
		            <th class="ab-th">Tipo</th>
		            <th class="ab-th">Desde</th>
		            <th class="ab-th">Hasta</th>
		            <th class="ab-th">Prioridad</th>
		            <th class="ab-th">Motivo</th>
		            <th class="ab-th"></th>
		          </tr>
		        </thead>
		        <tbody>
		        <?php foreach ( $rules as $rule ) : ?>
		          <tr style="border-bottom:1px solid #f5f5f5;">
		            <td class="ab-td">
		              <span style="background:<?php echo $rule->rule_type === 'block' ? '#fef2f2' : '#e1f5ee'; ?>;
		                           color:<?php echo $rule->rule_type === 'block' ? '#e24b4a' : 'var(--ab-teal-dark, #0F6E56)'; ?>;
		                           font-size:11px;font-weight:700;padding:3px 8px;border-radius:10px;">
		                <?php echo $rule->rule_type === 'block' ? '🚫 Bloquear' : '✅ Permitir'; ?>
		              </span>
		            </td>
		            <td class="ab-td"><?php echo $rule->date_from ?: '—'; ?></td>
		            <td class="ab-td"><?php echo $rule->date_until ?: '—'; ?></td>
		            <td class="ab-td" style="font-weight:700;"><?php echo $rule->priority; ?></td>
		            <td class="ab-td" style="color:#5a7068;font-size:12px;"><?php echo esc_html( $rule->reason ?: '—' ); ?></td>
		            <td class="ab-td">
		              <form method="post" style="display:inline;">
		                <?php wp_nonce_field( 'flow_room_avail_action' ); ?>
		                <input type="hidden" name="flow_action" value="delete_rule" />
		                <input type="hidden" name="rule_id" value="<?php echo (int) $rule->id; ?>" />
		                <input type="hidden" name="room_id" value="<?php echo (int) $selected_room; ?>" />
		                <button type="submit" style="background:transparent;border:none;color:#e24b4a;cursor:pointer;font-size:18px;padding:0 4px;"
		                        onclick="return confirm('¿Eliminar esta regla?')">✕</button>
		              </form>
		            </td>
		          </tr>
		        <?php endforeach; ?>
		        </tbody>
		      </table>
		      </div>
		    <?php endif; ?>

		    <div style="background:#fff8e7;border:1px solid #fde68a;border-radius:8px;padding:14px 16px;margin-top:16px;">
		      <div style="font-size:12px;font-weight:700;color:#92400e;margin-bottom:6px;">💡 Ejemplo — "solo se ofrece junio-agosto"</div>
		      <p style="font-size:12px;color:#78350f;line-height:1.6;">
		        Agregá una regla <strong>Bloquear</strong> sin fechas (aplica a todo el año, prioridad 10) + una regla <strong>Permitir</strong> del 1 de junio al 31 de agosto (prioridad 20, mayor gana). Resultado: solo se puede reservar en esos meses.
		      </p>
		    </div>
		  </div>

		  <!-- Formulario nueva regla -->
		  <div>
		    <div style="font-size:16px;font-weight:700;color:#1a2e24;margin-bottom:14px;">Nueva regla</div>
		    <form method="post" style="background:#fff;border:1px solid #e1f5ee;border-radius:10px;padding:18px;">
		      <?php wp_nonce_field( 'flow_room_avail_action' ); ?>
		      <input type="hidden" name="flow_action" value="add_rule" />
		      <input type="hidden" name="room_id" value="<?php echo (int) $selected_room; ?>" />

		      <div class="ab-form-field">
		        <label>Tipo de regla</label>
		        <select name="rule_type" style="border:1px solid #c3d9d0;border-radius:6px;padding:7px 10px;font-size:13px;width:100%;">
		          <option value="block">🚫 Bloquear (no disponible)</option>
		          <option value="allow">✅ Permitir (excepción)</option>
		        </select>
		      </div>

		      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
		        <div class="ab-form-field">
		          <label>Fecha desde (opcional)</label>
		          <input type="date" name="date_from" style="border:1px solid #c3d9d0;border-radius:6px;padding:7px 10px;font-size:13px;width:100%;" />
		        </div>
		        <div class="ab-form-field">
		          <label>Fecha hasta (opcional)</label>
		          <input type="date" name="date_until" style="border:1px solid #c3d9d0;border-radius:6px;padding:7px 10px;font-size:13px;width:100%;" />
		        </div>
		      </div>

		      <div class="ab-form-field">
		        <label>Prioridad <span style="font-weight:400;color:#5a7068;">(mayor = sobreescribe)</span></label>
		        <input type="number" name="priority" value="10" min="1" max="100"
		               style="border:1px solid #c3d9d0;border-radius:6px;padding:7px 10px;font-size:13px;width:100%;" />
		      </div>

		      <div class="ab-form-field">
		        <label>Motivo (opcional)</label>
		        <input type="text" name="reason" placeholder="Ej: Solo temporada alta, mantenimiento…"
		               style="border:1px solid #c3d9d0;border-radius:6px;padding:7px 10px;font-size:13px;width:100%;" />
		      </div>

		      <button type="submit" class="button button-primary" style="width:100%;padding:9px;">Agregar regla</button>
		    </form>
		  </div>

		</div><!-- grid -->
		<?php endif; ?>

		</div>
		<?php
	}

	private function handle_actions(): void {
		if ( empty( $_POST['flow_action'] ) || ! wp_verify_nonce( $_POST['_wpnonce'] ?? '', 'flow_room_avail_action' ) ) {
			return;
		}

		global $wpdb;
		$action  = sanitize_key( $_POST['flow_action'] );
		$room_id = (int) ( $_POST['room_id'] ?? 0 );

		if ( $action === 'add_rule' && $room_id ) {
			$wpdb->insert( "{$wpdb->prefix}flow_room_availability_rules", [
				'room_id'    => $room_id,
				'rule_type'  => in_array( $_POST['rule_type'] ?? '', [ 'block', 'allow' ], true ) ? $_POST['rule_type'] : 'block',
				'date_from'  => sanitize_text_field( $_POST['date_from'] ?? '' ) ?: null,
				'date_until' => sanitize_text_field( $_POST['date_until'] ?? '' ) ?: null,
				'priority'   => max( 1, min( 100, (int) ( $_POST['priority'] ?? 10 ) ) ),
				'reason'     => sanitize_text_field( wp_unslash( $_POST['reason'] ?? '' ) ),
			] );
			set_transient( 'flow_room_avail_message', 'Regla agregada correctamente.', 30 );
		}

		if ( $action === 'delete_rule' ) {
			$rule_id = (int) ( $_POST['rule_id'] ?? 0 );
			if ( $rule_id ) {
				$wpdb->delete( "{$wpdb->prefix}flow_room_availability_rules", [ 'id' => $rule_id, 'room_id' => $room_id ] );
				set_transient( 'flow_room_avail_message', 'Regla eliminada.', 30 );
			}
		}

		wp_redirect( $this->base_url().'&room_id='.$room_id );
		exit;
	}

	/**
	 * Vista de solo lectura (selector de habitación + calendario de
	 * disponibilidad real) para un caller que YA validó su propio acceso —
	 * mismo criterio y mismo pedido del cliente que
	 * `AvailabilityPage::render_readonly()` (ver esa clase), adaptado acá
	 * porque esta pantalla nunca tuvo vista previa de calendario (solo
	 * tabla de reglas en abstracto) — hueco real que esto corrige de paso
	 * para el panel completo también, no solo para el Panel rápido.
	 */
	public function render_readonly( string $base_url, string $lang = '' ): void {
		$this->lang_override = $lang;
		$this->base_url       = $base_url;

		$rooms         = $this->get_rooms();
		$selected_room = (int) ( $_GET['room_id'] ?? ( $rooms[0]->id ?? 0 ) );

		if ( empty( $rooms ) ) {
			echo '<p style="color:#5a7068;">' . esc_html( $this->tt( 'No hay habitaciones activas todavía.', 'No active rooms yet.' ) ) . '</p>';
			return;
		}

		$preview_month = max( 1, min( 12, (int) ( $_GET['avail_month'] ?? date( 'n' ) ) ) );
		$preview_year  = max( (int) date( 'Y' ), (int) ( $_GET['avail_year'] ?? date( 'Y' ) ) );
		$preview_days  = self::build_preview( $selected_room, $preview_year, $preview_month );

		$this->render_room_selector( $rooms, $selected_room );
		$this->render_preview_calendar( $selected_room, $preview_year, $preview_month, $preview_days );
	}

	private function render_room_selector( array $rooms, int $selected_room ): void {
		?>
		<div style="display:flex;gap:12px;align-items:center;margin-bottom:24px;flex-wrap:wrap;">
		  <label style="font-weight:600;font-size:13px;"><?php echo esc_html( $this->tt( 'Habitación:', 'Room:' ) ); ?></label>
		  <?php foreach ( $rooms as $r ) : ?>
		    <a href="<?php echo $this->base_url().'&room_id='.$r->id; ?>"
		       style="padding:6px 14px;border-radius:20px;font-size:13px;font-weight:600;text-decoration:none;
		              background:<?php echo $selected_room === (int) $r->id ? 'var(--ab-teal, #1D9E75)' : 'var(--ab-teal-light, #f0faf6)'; ?>;
		              color:<?php echo $selected_room === (int) $r->id ? '#fff' : 'var(--ab-teal, #1D9E75)'; ?>;
		              border:1.5px solid <?php echo $selected_room === (int) $r->id ? 'var(--ab-teal, #1D9E75)' : '#c3d9d0'; ?>;">
		      <?php echo esc_html( $r->name_es ); ?>
		    </a>
		  <?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Corre RoomAvailability::season_allows() noche por noche para un mes —
	 * mismo criterio que AvailabilityPage::build_preview() para tours
	 * (reusa el motor real, no reimplementa). `season_allows($room_id,
	 * $date, $date+1 noche)` evalúa esa única noche.
	 */
	private static function build_preview( int $room_id, int $year, int $month ): array {
		$today         = current_time( 'Y-m-d' );
		$days_in_month = (int) date( 't', mktime( 0, 0, 0, $month, 1, $year ) );
		$result        = [];
		for ( $d = 1; $d <= $days_in_month; $d++ ) {
			$date = sprintf( '%04d-%02d-%02d', $year, $month, $d );
			if ( $date < $today ) {
				$result[ $date ] = 'past';
				continue;
			}
			$next_night      = date( 'Y-m-d', strtotime( $date . ' +1 day' ) );
			$result[ $date ] = RoomAvailability::season_allows( $room_id, $date, $next_night ) ? 'available' : 'blocked';
		}
		return $result;
	}

	private function render_preview_calendar( int $room_id, int $year, int $month, array $days ): void {
		$month_names_es = [ 1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre' ];
		$month_names_en = [ 1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December' ];
		$month_label    = $this->lang() === 'en' ? $month_names_en[ $month ] : $month_names_es[ $month ];

		$prev_m = $month === 1 ? 12 : $month - 1;
		$prev_y = $month === 1 ? $year - 1 : $year;
		$next_m = $month === 12 ? 1 : $month + 1;
		$next_y = $month === 12 ? $year + 1 : $year;
		$prev_disabled = ( $prev_y < (int) date( 'Y' ) ) || ( $prev_y === (int) date( 'Y' ) && $prev_m < (int) date( 'n' ) );

		$base_url  = $this->base_url() . '&room_id=' . $room_id;
		$first_dow = (int) date( 'w', mktime( 0, 0, 0, $month, 1, $year ) );
		$weekday_labels = $this->lang() === 'en' ? [ 'Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa' ] : [ 'Do', 'Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá' ];

		$blocked_count = count( array_filter( $days, fn( $s ) => $s === 'blocked' ) );
		?>
		<div style="background:#fff;border:1px solid #e1f5ee;border-radius:10px;padding:18px 20px;margin-bottom:24px;">
		  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;flex-wrap:wrap;gap:8px;">
		    <div style="font-size:15px;font-weight:700;color:#1a2e24;">
		      👁 <?php echo esc_html( $this->tt( 'Vista previa: así se ve la disponibilidad de esta habitación', "Preview: this room's availability, as customers see it" ) ); ?>
		    </div>
		    <div style="display:flex;align-items:center;gap:10px;font-size:13px;">
		      <?php if ( $prev_disabled ) : ?>
		        <span style="color:#c3d9d0;">‹</span>
		      <?php else : ?>
		        <a href="<?php echo esc_url( $base_url . "&avail_year={$prev_y}&avail_month={$prev_m}" ); ?>" style="text-decoration:none;color:var(--ab-teal, #1D9E75);font-weight:700;">‹</a>
		      <?php endif; ?>
		      <strong style="min-width:120px;text-align:center;display:inline-block;"><?php echo esc_html( "$month_label $year" ); ?></strong>
		      <a href="<?php echo esc_url( $base_url . "&avail_year={$next_y}&avail_month={$next_m}" ); ?>" style="text-decoration:none;color:var(--ab-teal, #1D9E75);font-weight:700;">›</a>
		    </div>
		  </div>
		  <p style="font-size:12px;color:#5a7068;margin:0 0 12px;">
		    <?php echo esc_html( sprintf(
		        $this->tt( 'Resultado real de las reglas de temporada — %d noche(s) bloqueada(s) este mes. No incluye reservas ya cargadas, solo qué fechas habilita la temporada.', "Real result of the season rules — %d night(s) blocked this month. Doesn't include bookings already on the books, just which dates the season allows." ),
		        $blocked_count
		    ) ); ?>
		  </p>
		  <div style="display:grid;grid-template-columns:repeat(7,1fr);gap:4px;max-width:420px;">
		    <?php foreach ( $weekday_labels as $wl ) : ?>
		      <div style="text-align:center;font-size:10px;font-weight:700;color:#5a7068;text-transform:uppercase;padding:2px 0;"><?php echo esc_html( $wl ); ?></div>
		    <?php endforeach; ?>
		    <?php for ( $i = 0; $i < $first_dow; $i++ ) : ?>
		      <div></div>
		    <?php endfor; ?>
		    <?php foreach ( $days as $date => $status ) :
		        $day_num = (int) substr( $date, -2 );
		        $bg = [ 'available' => '#e8f5e9', 'blocked' => '#fef2f2', 'past' => '#f8fdfb' ][ $status ];
		        $fg = [ 'available' => 'var(--ab-teal-dark, #0F6E56)', 'blocked' => '#e24b4a', 'past' => '#c3d9d0' ][ $status ];
		        $title = [
		            'available' => $this->tt( 'Disponible', 'Available' ),
		            'blocked'   => $this->tt( 'Bloqueada por la temporada', 'Blocked by the season' ),
		            'past'      => $this->tt( 'Fecha pasada', 'Past date' ),
		        ][ $status ];
		    ?>
		      <div title="<?php echo esc_attr( $title ); ?>" style="aspect-ratio:1;display:flex;align-items:center;justify-content:center;border-radius:6px;font-size:12px;font-weight:600;background:<?php echo $bg; ?>;color:<?php echo $fg; ?>;">
		        <?php echo $day_num; ?>
		      </div>
		    <?php endforeach; ?>
		  </div>
		  <div style="display:flex;gap:16px;margin-top:10px;font-size:11px;color:#5a7068;">
		    <span>🟩 <?php echo esc_html( $this->tt( 'Disponible', 'Available' ) ); ?></span>
		    <span>🟥 <?php echo esc_html( $this->tt( 'Bloqueada', 'Blocked' ) ); ?></span>
		  </div>
		</div>
		<?php
	}

	private function get_rooms(): array {
		global $wpdb;
		return $wpdb->get_results(
			"SELECT id, name_es FROM {$wpdb->prefix}flow_rooms WHERE status='active' ORDER BY sort_order, name_es"
		) ?: [];
	}

	private function get_rules( int $room_id ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}flow_room_availability_rules WHERE room_id=%d ORDER BY priority DESC, id ASC",
			$room_id
		) ) ?? [];
	}
}
