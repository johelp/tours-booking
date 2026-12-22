<?php
namespace AmirBooking\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Calendario mensual — pantalla normal del admin, con el chrome de WP
 * visible como cualquier otra (el cliente pidió explícitamente que no
 * quedara distinta al resto — antes era fullscreen sin menú lateral,
 * ver AdminMenu::FULLSCREEN_PAGES, que ya no la incluye).
 *
 * El detalle de un día reusa DashboardPage::get_day_summary()/render_day_tours()
 * tal cual — esos métodos ya funcionan para cualquier fecha, no solo hoy/mañana.
 */
class CalendarPage {

    /** Idioma de esta pantalla — ver el mismo helper en SettingsPage/BookingsPage. */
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

    /**
     * Igual patrón que BookingsPage::$base_url — el panel de gestión sin
     * wp-admin pasa la suya propia a render() para que "Hoy"/navegación de
     * mes queden dentro del panel, y para que el DashboardPage reusado acá
     * abajo (render_day_tours/render_day_rooms) linkee "ver reserva" al
     * panel también en vez de a wp-admin.
     */
    private string $base_url = '';
    private string $bookings_base_url = '';

    private function base_url(): string {
        return $this->base_url !== '' ? $this->base_url : admin_url( 'admin.php?page=amir-calendar' );
    }

    /**
     * $bookings_base_url es la URL de "Reservas" en el mismo contexto
     * (wp-admin o el panel de gestión) — necesaria porque el detalle del
     * día reusa DashboardPage::render_day_tours()/render_day_rooms(), que
     * linkean a una reserva puntual, no a este calendario.
     */
    public function render( string $base_url = '', string $bookings_base_url = '' ): void {
        // Hallazgo de auditoría de seguridad, 2026-09-24: esta pantalla no
        // tenía NINGÚN chequeo de capability propio — dependía solo del gate
        // del menú de quien la invoca (AdminMenu/ManagerPanel). Mismo guard
        // que ya usan todas las demás pantallas del admin.
        if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_amir_booking' ) ) {
            // Bug real encontrado en vivo (2026-11-29, book.caliafarm.com):
            // esta clase nunca tuvo un helper tt() — solo lang() — a
            // diferencia de QuickSection/ManagerPanel. La llamada de acá
            // abajo quedaba sin ejercitar (quien llega a render() ya pasó
            // el gate del menú), pero sí crasheaba de verdad más abajo en
            // el grid mensual (ver el fix de las 2 llamadas nuevas en el
            // bucle de días).
            wp_die( esc_html( $this->lang() === 'en'
                ? 'You do not have sufficient permissions to access this page.'
                : 'No tienes permisos suficientes para acceder a esta página.' ) );
        }
        $this->render_body( $base_url, $bookings_base_url );
    }

    /**
     * Pensado para el Panel rápido (ver QuickSection::render_calendario(),
     * pedido explícito del cliente 2026-11-29: "una vista de calendario que
     * permita ver día a día la cantidad de personas para cada experiencia y
     * si hay checkins y checkouts") — mismo patrón que
     * AvailabilityPage::render_readonly()/RoomAvailabilityPage::render_readonly():
     * el llamador ya hizo su propio chequeo de capability
     * (QuickSection::check_access()) antes de llegar acá, así que esta
     * entrada se salta el guard de arriba. Seguro para los dos roles del
     * Panel rápido sin distinción: ni render_day_tours() ni
     * render_day_rooms() (el detalle de cada día) muestran montos en ningún
     * caso, a diferencia de BookingsPage — no hace falta gating por
     * $can_payments acá.
     */
    public function render_readonly( string $base_url, string $bookings_base_url = '', string $lang = '' ): void {
        if ( $lang !== '' ) {
            $this->set_lang( $lang );
        }
        $this->render_body( $base_url, $bookings_base_url );
    }

    private function render_body( string $base_url, string $bookings_base_url ): void {
        $this->base_url          = $base_url;
        $this->bookings_base_url = $bookings_base_url;

        $month_param = sanitize_text_field( $_GET['month'] ?? '' );
        $month_ts    = $month_param && preg_match( '/^\d{4}-\d{2}$/', $month_param )
            ? strtotime( $month_param . '-01' )
            : strtotime( 'first day of this month' );

        $day_param = sanitize_text_field( $_GET['day'] ?? '' );
        $day       = $day_param && strtotime( $day_param ) ? $day_param : '';

        $year  = (int) date( 'Y', $month_ts );
        $month = (int) date( 'n', $month_ts );

        $counts = $this->get_month_counts( $year, $month );

        ?>
        <div class="wrap ab-admin-wrap">
        <style>
        .amir-cal-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 22px; }
        .amir-cal-title { font-size: 22px; font-weight: 700; color: #1a2e24; text-transform: capitalize; }
        .amir-cal-nav a { display: inline-block; padding: 8px 16px; border: 1px solid #d1e8df; border-radius: 8px; color: var(--ab-teal, #1D9E75); text-decoration: none; font-weight: 600; font-size: 13px; margin-left: 8px; }
        .amir-cal-nav a:hover { background: var(--ab-teal-light, #f0faf6); }
        .amir-cal-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 6px; }
        .amir-cal-dow { text-align: center; font-size: 11px; font-weight: 700; color: #5a7068; text-transform: uppercase; letter-spacing: .4px; padding-bottom: 6px; }
        .amir-cal-cell { min-height: 76px; border-radius: 10px; padding: 8px 10px; text-decoration: none; display: block; border: 1px solid #e1f5ee; background: #fff; }
        .amir-cal-cell.empty { border: none; background: transparent; }
        .amir-cal-cell.has-bookings { background: var(--ab-teal-light, #f0faf6); border-color: var(--ab-teal, #1D9E75); }
        .amir-cal-cell.is-selected { outline: 2px solid var(--ab-teal, #1D9E75); outline-offset: -2px; }
        .amir-cal-daynum { font-size: 13px; font-weight: 700; color: #1a2e24; }
        .amir-cal-cell.today .amir-cal-daynum { color: var(--ab-teal, #1D9E75); }
        .amir-cal-badge { margin-top: 6px; display: inline-block; font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 12px; background: var(--ab-teal, #1D9E75); color: #fff; }
        .amir-cal-badge + .amir-cal-badge { margin-left: 4px; }
        .amir-cal-badge-checkout { background: #BA7517; }
        .amir-cal-detail { margin-top: 28px; border-top: 1px solid #e1f5ee; padding-top: 20px; }
        .amir-cal-detail-title { font-size: 16px; font-weight: 700; color: #1a2e24; margin-bottom: 14px; text-transform: capitalize; }
        <?php \AmirBooking\Admin\DashboardPage::day_list_styles(); ?>
        </style>

        <h1>📅 <?php _e('Calendario', 'amir-booking'); ?></h1>

        <div class="amir-cal-header">
          <div class="amir-cal-title"><?php echo esc_html( date_i18n( 'F Y', $month_ts ) ); ?></div>
          <div class="amir-cal-nav">
            <a href="<?php echo esc_url( $this->month_url( $year, $month - 1 ) ); ?>">← <?php _e('Anterior', 'amir-booking'); ?></a>
            <a href="<?php echo esc_url( $this->base_url() ); ?>"><?php _e('Hoy', 'amir-booking'); ?></a>
            <a href="<?php echo esc_url( $this->month_url( $year, $month + 1 ) ); ?>"><?php _e('Siguiente →', 'amir-booking'); ?></a>
          </div>
        </div>

        <div class="amir-cal-grid">
          <?php
          $dow_labels = $this->lang() === 'en'
              ? [ 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun' ]
              : [ 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom' ];
          foreach ( $dow_labels as $dow ) : ?>
            <div class="amir-cal-dow"><?php echo esc_html( $dow ); ?></div>
          <?php endforeach; ?>

          <?php
          $first_dow    = (int) date( 'N', $month_ts ); // 1 (lunes) .. 7 (domingo)
          $days_in_month = (int) date( 't', $month_ts );
          $today        = current_time( 'Y-m-d' );

          for ( $i = 1; $i < $first_dow; $i++ ) {
              echo '<div class="amir-cal-cell empty"></div>';
          }

          for ( $d = 1; $d <= $days_in_month; $d++ ) {
              $date_str = sprintf( '%04d-%02d-%02d', $year, $month, $d );
              // Badge principal = personas (no cantidad de reservas) — pedido
              // explícito del cliente (2026-11-29): "ver día a día la
              // cantidad de personas para cada experiencia", para organizar
              // al equipo. $checkout_pax solo existe en Pro Max (get_month_counts()).
              $pax      = $counts[ $date_str ]['pax_count'] ?? 0;
              $checkout = $counts[ $date_str ]['checkout_pax'] ?? 0;
              $classes  = [ 'amir-cal-cell' ];
              if ( $pax > 0 || $checkout > 0 ) $classes[] = 'has-bookings';
              if ( $date_str === $today ) $classes[] = 'today';
              if ( $date_str === $day )   $classes[] = 'is-selected';
              ?>
              <a class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>"
                 href="<?php echo esc_url( $this->month_url( $year, $month, $date_str ) ); ?>">
                <div class="amir-cal-daynum"><?php echo $d; ?></div>
                <?php if ( $pax > 0 ) : ?>
                  <span class="amir-cal-badge" title="<?php echo esc_attr( $this->lang() === 'en' ? 'People' : 'Personas' ); ?>">👥 <?php echo (int) $pax; ?></span>
                <?php endif; ?>
                <?php if ( $checkout > 0 ) : ?>
                  <span class="amir-cal-badge amir-cal-badge-checkout" title="Check-outs">↘ <?php echo (int) $checkout; ?></span>
                <?php endif; ?>
              </a>
              <?php
          }
          ?>
        </div>

        <?php if ( $day ) : ?>
          <div class="amir-cal-detail">
            <div class="amir-cal-detail-title"><?php echo esc_html( date_i18n( _x( 'l j \d\e F', 'formato de fecha largo con día de semana', 'amir-booking' ), strtotime( $day ) ) ); ?></div>
            <?php
            $dashboard = new \AmirBooking\Admin\DashboardPage();
            $dashboard->set_bookings_base_url( $this->bookings_base_url );
            $dashboard->render_day_tours( $dashboard->get_day_summary( $day )['tours'] );
            // Habitaciones (Pro Max, § 16 CONTRIBUTING.md) — check-ins/outs de este día.
            if ( \TourFlow\Core\Modules::promax() ) {
                $dashboard->render_day_rooms( $dashboard->get_room_day_summary( $day ) );
            }
            ?>
          </div>
        <?php endif; ?>

        </div>
        <?php
    }

    /**
     * Conteo de reservas por día del mes en UNA sola query (más el armado en
     * PHP de abajo) — evita el N+1 que tendría llamar get_day_summary() día
     * por día para armar la grilla. Mismo filtro de estado que
     * get_day_summary() (class-dashboard-page.php) para que el número acá
     * coincida con lo que se ve al entrar al día.
     *
     * `pax_count` ya NO es un simple `SUM()` por fecha (bug real corregido
     * 2026-12-03, ver el comentario dentro del método) — se agrupa por
     * `cart_group_id` en PHP para no duplicar a las mismas personas cuando
     * reservaron una experiencia + una habitación juntas.
     *
     * `checkout_pax` (2026-11-29, pedido explícito del cliente: "si hay
     * checkins y checkouts" visible mes a mes) necesita una SEGUNDA query —
     * el check-out de una habitación cae en `check_out_date`, una columna
     * distinta de `tour_date` (que para una reserva de habitación es el
     * check-in), así que no se puede sumar al GROUP BY de arriba sin
     * duplicar filas. Gateada a Pro Max — en Lite/Pro nunca hay reservas
     * `item_type='room'`, la query devolvería siempre vacío.
     */
    private function get_month_counts( int $year, int $month ): array {
        global $wpdb;

        $from = sprintf( '%04d-%02d-01', $year, $month );
        $to   = date( 'Y-m-t', strtotime( $from ) );

        // Bug real reportado por el cliente (2026-12-03): sumar
        // adults+children+babies de CADA reserva del día (como hacía el
        // SUM() de antes) cuenta dos veces a las MISMAS personas cuando
        // reservaron una experiencia + una habitación en el mismo carrito
        // para el mismo día — 2 personas en cada ítem mostraban "4" en la
        // celda del calendario. Mismo criterio ya usado en
        // CartConfirmationEmail::cart_template_vars() ("las MISMAS personas
        // suelen estar en cada ítem... se toma el mayor grupo entre los
        // ítems en vez de sumarlos"): dentro de un mismo cart_group_id se
        // toma el pax MÁS GRANDE entre sus ítems, nunca se suman entre sí;
        // reservas sin cart_group_id (o de carritos distintos) sí se siguen
        // sumando entre ellas, son personas distintas de verdad.
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, tour_date, cart_group_id, (adults+children+babies) AS pax
             FROM {$wpdb->prefix}amir_bookings
             WHERE status IN ('confirmed','cancellation_requested')
               AND tour_date BETWEEN %s AND %s",
            $from, $to
        ) ) ?? [];

        $bookings_count = [];
        $groups         = []; // [fecha][clave de grupo] => mayor pax visto en ese grupo
        foreach ( $rows as $r ) {
            $date = $r->tour_date;
            $bookings_count[ $date ] = ( $bookings_count[ $date ] ?? 0 ) + 1;
            $group_key = ! empty( $r->cart_group_id ) ? $r->cart_group_id : 'single_' . $r->id;
            $groups[ $date ][ $group_key ] = max( $groups[ $date ][ $group_key ] ?? 0, (int) $r->pax );
        }

        $map = [];
        foreach ( $bookings_count as $date => $count ) {
            $map[ $date ] = [
                'bookings_count' => $count,
                'pax_count'      => array_sum( $groups[ $date ] ?? [] ),
                'checkout_pax'   => 0,
            ];
        }

        if ( \TourFlow\Core\Modules::promax() ) {
            $checkouts = $wpdb->get_results( $wpdb->prepare(
                "SELECT check_out_date, SUM(adults+children+babies) AS pax_count
                 FROM {$wpdb->prefix}amir_bookings
                 WHERE item_type = 'room' AND status IN ('confirmed','cancellation_requested')
                   AND check_out_date BETWEEN %s AND %s
                 GROUP BY check_out_date",
                $from, $to
            ) ) ?? [];
            foreach ( $checkouts as $r ) {
                if ( ! isset( $map[ $r->check_out_date ] ) ) {
                    $map[ $r->check_out_date ] = [ 'bookings_count' => 0, 'pax_count' => 0, 'checkout_pax' => 0 ];
                }
                $map[ $r->check_out_date ]['checkout_pax'] = (int) $r->pax_count;
            }
        }

        return $map;
    }

    private function month_url( int $year, int $month, string $day = '' ): string {
        // Normalizar mes fuera de 1-12 (navegación a mes anterior/siguiente)
        $ts = mktime( 0, 0, 0, $month, 1, $year );
        $args = [ 'month' => date( 'Y-m', $ts ) ];
        if ( $day ) {
            $args['day'] = $day;
        }
        return add_query_arg( $args, $this->base_url() );
    }
}
