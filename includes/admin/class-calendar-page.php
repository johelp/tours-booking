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
        $this->base_url          = $base_url;
        $this->bookings_base_url = $bookings_base_url;

        // Hallazgo de auditoría de seguridad, 2026-09-24: esta pantalla no
        // tenía NINGÚN chequeo de capability propio — dependía solo del gate
        // del menú de quien la invoca (AdminMenu/ManagerPanel). Mismo guard
        // que ya usan todas las demás pantallas del admin.
        if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_amir_booking' ) ) {
            wp_die( esc_html( $this->tt( 'No tienes permisos suficientes para acceder a esta página.', 'You do not have sufficient permissions to access this page.' ) ) );
        }

        $today = current_time( 'Y-m-d' );
        $month_param = sanitize_text_field( $_GET['month'] ?? '' );
        $day = sanitize_text_field( $_GET['plan_date'] ?? $_GET['day'] ?? '' );
        if ( ! preg_match( '/^[1-9]\d{3}-(0[1-9]|1[0-2])$/D', $month_param ) ) {
            $month_param = substr( $today, 0, 7 );
        }
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $day ) || substr( $day, 0, 7 ) !== $month_param ||
            ! checkdate( (int) substr($day,5,2), (int) substr($day,8), (int) substr($day,0,4) ) ) {
            $day = substr( $today, 0, 7 ) === $month_param ? $today : $month_param . '-01';
        }
        $month_ts = strtotime( $month_param . '-01' );
        $year = (int) date( 'Y', $month_ts );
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
        .amir-cal-detail { margin-top: 28px; border-top: 1px solid #e1f5ee; padding-top: 20px; }
        .amir-cal-detail-title { font-size: 16px; font-weight: 700; color: #1a2e24; margin-bottom: 14px; text-transform: capitalize; }
        <?php \AmirBooking\Admin\DashboardPage::day_list_styles(); ?>
        </style>

        <h1>📅 <?php echo esc_html( $this->tt('Calendario y planificación','Calendar and planning') ); ?></h1>

        <div class="amir-cal-header">
          <div class="amir-cal-title"><?php echo esc_html( date_i18n( 'F Y', $month_ts ) ); ?></div>
          <div class="amir-cal-nav">
            <a href="<?php echo esc_url( $this->month_url( $year, $month - 1 ) ); ?>">← <?php _e('Anterior', 'amir-booking'); ?></a>
            <a href="<?php echo esc_url( $this->base_url() ); ?>"><?php _e('Hoy', 'amir-booking'); ?></a>
            <a href="<?php echo esc_url( $this->month_url( $year, $month + 1 ) ); ?>"><?php _e('Siguiente →', 'amir-booking'); ?></a>
          </div>
        </div>

        <p><?php echo esc_html( $this->tt('Las cifras incluyen reservas confirmadas y con cancelación solicitada.', 'Counts include confirmed bookings and cancellation requests.') ); ?></p>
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
              $count    = $counts[ $date_str ]['bookings_count'] ?? 0;
              $classes  = [ 'amir-cal-cell' ];
              if ( $count > 0 )        $classes[] = 'has-bookings';
              if ( $date_str === $today ) $classes[] = 'today';
              if ( $date_str === $day )   $classes[] = 'is-selected';
              ?>
              <a aria-label="<?php echo esc_attr( $date_str . ' · ' . $count . $this->tt(' reservas',' bookings') ); ?>" <?php if ( $date_str === $day ) echo 'aria-current="date"'; ?> class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>"
                 href="<?php echo esc_url( $this->day_link( $date_str ) ); ?>">
                <div class="amir-cal-daynum"><?php echo $d; ?></div>
                <?php if ( $count > 0 ) : ?>
                  <span class="amir-cal-badge"><?php echo (int) $count; ?></span>
                <?php endif; ?>
              </a>
              <?php
          }
          ?>
        </div>

        <?php if ( $day ) : ?>
          <div class="amir-cal-detail" id="tf-planning">
            <div class="amir-cal-detail-title"><?php echo esc_html( date_i18n( _x( 'l j \d\e F', 'formato de fecha largo con día de semana', 'amir-booking' ), strtotime( $day ) ) ); ?></div>
            <?php
            $this->planning( $day );
            $dashboard = new \AmirBooking\Admin\DashboardPage();
            $dashboard->set_bookings_base_url( $this->bookings_base_url );
            $dashboard->render_day_tours( $dashboard->get_day_summary( $day )['tours'] );
            // Habitaciones (Pro Max, § 16 CONTRIBUTING.md) — check-ins/outs de este día.
            if ( AMIR_EDITION === 'pro_max' ) {
                $dashboard->render_day_rooms( $dashboard->get_room_day_summary( $day ) );
            }
            ?>
          </div>
        <?php endif; ?>

        </div>
        <?php
    }

    /**
     * Conteo de reservas por día del mes en UNA sola query — evita el N+1
     * que tendría llamar get_day_summary() día por día para armar la grilla.
     * Mismo filtro de estado que get_day_summary() (class-dashboard-page.php)
     * para que el número acá coincida con lo que se ve al entrar al día.
     */
    private function get_month_counts( int $year, int $month ): array {
        global $wpdb;

        $from = sprintf( '%04d-%02d-01', $year, $month );
        $to   = date( 'Y-m-t', strtotime( $from ) );

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT tour_date, COUNT(*) AS bookings_count, SUM(adults+children+babies) AS pax_count
             FROM {$wpdb->prefix}amir_bookings
             WHERE status IN ('confirmed','cancellation_requested')
               AND tour_date BETWEEN %s AND %s
             GROUP BY tour_date",
            $from, $to
        ) ) ?? [];

        $map = [];
        foreach ( $rows as $r ) {
            $map[ $r->tour_date ] = [
                'bookings_count' => (int) $r->bookings_count,
                'pax_count'      => (int) $r->pax_count,
            ];
        }
        return $map;
    }

    private function tt( string $es, string $en ): string {
        return $this->lang() === 'en' ? $en : $es;
    }

    private function day_link( string $date ): string {
        return $this->month_url( (int) substr( $date, 0, 4 ), (int) substr( $date, 5, 2 ), $date ) . '#tf-planning';
    }

    private function filters(): array {
        $out = [];
        foreach (['plan_monitor'=>'/^(none|[a-f0-9-]{36})$/D','plan_tour'=>'/^\d{1,10}$/D', 'plan_source'=>'/^[a-z0-9_-]{1,40}$/D',
                  'plan_time'=>'/^(am|pm|night)$/D','plan_stock'=>'/^(linked|alert)$/D'] as $name=>$pattern) {
            $value = $_GET[$name] ?? '';
            if (is_string($value) && preg_match($pattern, $value)) $out[$name] = $value;
        }
        return $out;
    }

    private function planning( string $day ): void {
        global $wpdb;
        $cursor = new \DateTimeImmutable( $day );
        $bookings = $this->bookings_base_url ?: admin_url( 'admin.php?page=amir-bookings-list' );
        $params = [ 'date_from' => $day, 'date_until' => $day ];
        $engine = new \AmirBooking\Core\AvailabilityEngine();
        $filters = $this->filters();
        $page = max(1, (int)($_GET['plan_page'] ?? 1));
        $all = $wpdb->get_results($wpdb->prepare(
            "SELECT s.id, s.time_start, s.time_end, t.id AS tour_id, t.name_es, t.name_en
             FROM {$wpdb->prefix}amir_tour_schedules s
             JOIN {$wpdb->prefix}amir_tours t ON t.id=s.tour_id
             WHERE s.active=1 AND t.status='active' AND (t.fixed_date IS NULL OR t.fixed_date=%s)
             ORDER BY s.time_start,t.name_es,s.id", $day
        )) ?? [];
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT tour_id,schedule_id,booking_source,status,COUNT(*) AS n
             FROM {$wpdb->prefix}amir_bookings
             WHERE item_type='tour' AND tour_date=%s AND status IN ('pending','awaiting_payment','confirmed','cancellation_requested')
             GROUP BY tour_id,schedule_id,booking_source,status", $day
        ) ) ?? [];
        $sources = [];
        foreach ( $rows as $row ) {
            $key = $row->tour_id . ':' . $row->schedule_id;
            $sources[$key][] = $row;
        }
        $names = [ 'direct' => $this->tt('Directo','Direct'), 'manual' => 'Manual', 'partner' => 'Partner',
            'tripadvisor' => 'Tripadvisor', 'getyourguide' => 'GetYourGuide', 'viator' => 'Viator', 'octo' => 'OCTO' ];
        $statuses = [ 'awaiting_payment'=>$this->tt('esperando pago','awaiting payment'), 'pending' => $this->tt('pendiente','pending'), 'confirmed' => $this->tt('confirmada','confirmed'),
            'cancellation_requested' => $this->tt('cancelación solicitada','cancellation requested') ];
        $tours = [];
        $origins = [];
        foreach ($rows as $row) $origins[$row->booking_source] = $names[$row->booking_source] ?? $row->booking_source;
        $matches = [];
        $stock = [];
        $catalog = \AmirBooking\Core\Equipment::catalog();
        $team = class_exists(\TourFlow\Panel\TeamSection::class) ? \TourFlow\Panel\TeamSection::roster() : [];
        $assigned = [];
        $usage = [];
        foreach ($all as $slot) {
            $tours[$slot->tour_id] = $this->lang()==='en' && $slot->name_en ? $slot->name_en : $slot->name_es;
            if (isset($filters['plan_tour']) && (int)$filters['plan_tour'] !== (int)$slot->tour_id) continue;
            $hour = (int)substr($slot->time_start,0,2);
            $period = $hour < 12 ? 'am' : ($hour < 18 ? 'pm' : 'night');
            if (isset($filters['plan_time']) && $period !== $filters['plan_time']) continue;
            $booked = $sources[$slot->tour_id . ':' . $slot->id] ?? [];
            if (isset($filters['plan_source']) && !in_array($filters['plan_source'],array_column($booked,'booking_source'),true)) continue;
            $assigned[$slot->id]=$team ? \TourFlow\Panel\TeamSection::assigned($team,$slot,$day) : [];
            if (isset($filters['plan_monitor'])) {
                $who=$filters['plan_monitor'];
                if ($who==='none' ? !empty($assigned[$slot->id]) : !isset($assigned[$slot->id][$who])) continue;
            }
            $alert = false;
            foreach ($catalog as $key=>$item) {
                if (!in_array((int)$slot->tour_id,$item['tours'],true)) continue;
                if (!array_key_exists($key,$usage)) $usage[$key] = \AmirBooking\Core\Equipment::usage($item,$day);
                $state = \AmirBooking\Core\Equipment::balance($item,$day,$slot,$usage[$key]);
                $stock[$slot->id][] = [$item['name'],$state];
                if ($state === null || $state <= 0) $alert = true;
            }
            if (isset($filters['plan_stock']) && (empty($stock[$slot->id]) || ($filters['plan_stock']==='alert' && !$alert))) continue;
            $matches[] = $slot;
        }
        $page = max(1,min($page,(int)ceil(count($matches)/24)));
        $slots = array_slice($matches,($page-1)*24,25);
        $checks = [];
        foreach (array_slice($slots,0,24) as $slot) {
            $checks[$slot->id] = $engine->check((int)$slot->tour_id,$day,(int)$slot->id);
        }
        $controls = [
            'plan_tour'=>[$this->tt('Actividad','Activity'),$tours],
            'plan_time'=>[$this->tt('Hora de inicio','Start time'),['am'=>'00:00 – 11:59','pm'=>'12:00 – 17:59','night'=>'18:00 – 23:59']],
            'plan_source'=>[$this->tt('Origen de reservas','Booking source'),$origins],
            'plan_stock'=>[$this->tt('Material','Equipment'),['linked'=>$this->tt('Con material','Linked equipment'),'alert'=>$this->tt('Agotado o por revisar','Full or needs review')]],
        ];
        if ($team) $controls['plan_monitor']=[$this->tt('Monitor','Guide'),['none'=>$this->tt('Sin asignar','Unassigned')]+array_map(static fn($p)=>$p['name'],$team)];
        $base = $this->base_url();
        parse_str(parse_url($base,PHP_URL_QUERY) ?: '',$hidden);
        $hidden['month'] = substr($day,0,7);
        $hidden['plan_date'] = $day;
        require __DIR__.'/planning-filters.php';
        ?>
        <nav class="tf-plan-nav">
          <a href="<?php echo esc_url( $this->day_link( $cursor->modify('-1 day')->format('Y-m-d') ) ); ?>"><?php echo esc_html( $this->tt('← Día anterior','← Previous day') ); ?></a>
          <a href="<?php echo esc_url( add_query_arg( $params, $bookings ) ); ?>"><?php echo esc_html( $this->tt('Reservas','Bookings') ); ?></a>
          <a href="<?php echo esc_url( $this->day_link( $cursor->modify('+1 day')->format('Y-m-d') ) ); ?>"><?php echo esc_html( $this->tt('Día siguiente →','Next day →') ); ?></a>
        </nav>
        <p><?php echo esc_html( $this->tt('Horarios activos y cupo local. Toca un origen para ver las reservas de esa actividad y estado del día. El cupo incluye el material vinculado. El origen no acredita sincronización.', 'Active schedules and local capacity. Tap a source for the day’s matching bookings. Capacity includes linked equipment. Source does not verify sync.') ); ?></p>
        <div class="tf-plan">
        <?php foreach ( array_slice( $slots, 0, 24 ) as $slot ) :
            $check = $checks[$slot->id];
            $group = $engine->capacity_unit( (int) $slot->tour_id ) === 'group';
            $label = $group ? $this->tt('Salida privada libre','Private slot open') :
                ( $check->slots_remaining === PHP_INT_MAX ? $this->tt('Sin límite','Unlimited') :
                sprintf( $this->tt('%d plazas libres','%d spots left'), $check->slots_remaining ) );
            $name = $this->lang() === 'en' && $slot->name_en ? $slot->name_en : $slot->name_es;
            // Adapters provide cached, operator-readable labels. No remote calls during render.
            $channel_status = apply_filters( 'tourflow_planning_channel_status', [], (int) $slot->tour_id, (int) $slot->id, $day );
            $channel_status = array_filter( (array) $channel_status, 'is_string' );
            ?>
            <article>
              <strong><?php echo esc_html( substr( $slot->time_start, 0, 5 ) . ' – ' . substr( (string) $slot->time_end, 0, 5 ) ); ?></strong>
              <h3><?php echo esc_html( $name ); ?></h3>
              <span class="<?php echo $check->available ? 'tf-open' : 'tf-closed'; ?>"><?php echo esc_html( $check->available ? $label : ( $check->reason ?: $this->tt('No disponible','Unavailable') ) ); ?></span>
              <?php if (class_exists(\TourFlow\Panel\TeamSection::class) && ($ratio=\TourFlow\Panel\TeamSection::ratio((int)$slot->tour_id))):
                  $left=\TourFlow\Panel\TeamSection::remaining((int)$slot->tour_id,$day,(int)$slot->id); ?>
                  <small class="<?php echo $left<=0?'tf-issue':''; ?>"><?php echo esc_html('1 monitor / '.$ratio.' · '.($left<0?'Sin cobertura para '.(-$left).' personas':'Margen '.$left.' plazas')); ?></small>
              <?php endif; ?>
              <?php if ($team && \TourFlow\Panel\ManagerModules::enabled('tf-team')): ?>
                <a class="tf-plan-source" href="<?php echo esc_url(\TourFlow\Panel\ManagerPanel::url('tf-team',['day'=>$day,'slot'=>$slot->id])); ?>"><?php echo esc_html($assigned[$slot->id] ? implode(' · ',$assigned[$slot->id]) : $this->tt('Sin monitor · Asignar','No guide · Assign')); ?></a>
              <?php endif; ?>
              <?php foreach ($stock[$slot->id] ?? [] as [$label,$free]):
                  $text = match(true) {
                      $free === null => $this->tt('Revisar horario o vigencia','Check times or dates'),
                      $free < 0 => sprintf($this->tt('Faltan %d','Short by %d'),-$free),
                      $free === 0 => $this->tt('Sin unidades libres','No units left'),
                      $free === 1 => $this->tt('1 libre','1 free'),
                      default => sprintf($this->tt('%d libres','%d free'),$free)
                  }; ?>
                  <small class="<?php echo $free > 0 ? '' : 'tf-issue'; ?>"><?php echo esc_html($label.' · '.$text); ?></small>
              <?php endforeach; ?>
              <?php if (!empty($stock[$slot->id]) && \TourFlow\Panel\ManagerModules::enabled('tf-equipment')):
                  $equipment_url = \TourFlow\Panel\ManagerPanel::url('tf-equipment',['day'=>$day,'activity'=>$slot->tour_id]); ?>
                <a class="tf-plan-source" href="<?php echo esc_url($equipment_url); ?>"><?php echo esc_html($this->tt('Ver material','View equipment')); ?> →</a>
              <?php endif; ?>
              <?php foreach ( $sources[$slot->tour_id . ':' . $slot->id] ?? [] as $row ) : ?>
                <a class="tf-plan-source" href="<?php echo esc_url( add_query_arg( $params + [ 'tour_id' => $slot->tour_id, 'source' => $row->booking_source, 'status' => $row->status ], $bookings ) ); ?>"><?php echo esc_html( $row->n . ' × ' . ( $names[$row->booking_source] ?? $row->booking_source ) . ' · ' . $statuses[$row->status] ); ?></a>
              <?php endforeach; ?>
              <small><?php echo esc_html( $this->tt('Canales','Channels') . ' · ' . ( $channel_status ? implode( ' · ', $channel_status ) : $this->tt('sin datos de sincronización','sync status unknown') ) ); ?></small>
            </article>
        <?php endforeach; ?>
        </div>
        <?php if ( ! $slots ) echo '<p>' . esc_html( $this->tt('Sin horarios activos en esta página.', 'No active schedules on this page.') ) . '</p>'; ?>
        <nav class="tf-plan-nav">
        <?php foreach ( [ -1, 1 ] as $step ) :
            if ( $page + $step < 1 || ( $step === 1 && count($slots) <= 24 ) ) continue; ?>
            <a href="<?php echo esc_url( add_query_arg( 'plan_page', $page + $step, $this->day_link($day) ) ); ?>"><?php echo esc_html( $step < 0 ? $this->tt('← Anteriores','← Previous') : $this->tt('Más horarios →','More schedules →') ); ?></a>
        <?php endforeach; ?>
        </nav>
        <h2><?php echo esc_html( $this->tt('Todas las reservas del día','All bookings for the day') ); ?></h2>
        <?php
    }

    private function month_url( int $year, int $month, string $day = '' ): string {
        // Normalizar mes fuera de 1-12 (navegación a mes anterior/siguiente)
        $ts = mktime( 0, 0, 0, $month, 1, $year );
        $args = [ 'month' => date( 'Y-m', $ts ) ];
        if ( $day ) {
            $args['plan_date'] = $day;
        }
        return add_query_arg( $args + $this->filters(), $this->base_url() );
    }
}
