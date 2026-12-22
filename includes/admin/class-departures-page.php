<?php
namespace AmirBooking\Admin;

use AmirBooking\Core\AvailabilityEngine;
use AmirBooking\Core\BookingCharges;
use AmirBooking\Core\BookingManager;
use AmirBooking\Core\Currency;
use AmirBooking\Core\Departures;

defined( 'ABSPATH' ) || exit;

/**
 * TourFlow → 🚌 Salidas. Una salida = un tour en una fecha, sumando todos sus
 * horarios. Lista con ocupación contra mínimo/máximo y, por salida, tres
 * acciones en lote: avisar a los pasajeros, cancelar la salida entera con
 * reembolso completo y anular un extra con reembolso.
 *
 * Se usa en wp-admin y dentro del panel de gestión (set_lang() + $base_url,
 * mismo patrón que BookingsPage).
 */
class DeparturesPage {

    /** Reservas que ocupan o piden lugar y que cancel() sabe cancelar. */
    private const CANCELLABLE = [ 'confirmed', 'pending', 'awaiting_payment', 'pending_provider_approval', 'cancellation_requested' ];

    private const MAX_RANGE_DAYS = 400;

    private ?string $lang_override = null;
    private string $base_url = '';

    public function set_lang( string $lang ): void {
        $this->lang_override = $lang;
    }

    private function lang(): string {
        return $this->lang_override ?? ( strpos( get_user_locale(), 'en' ) === 0 ? 'en' : 'es' );
    }

    private function tt( string $es, string $en ): string {
        return $this->lang() === 'en' ? $en : $es;
    }

    private function url( array $args = [] ): string {
        return add_query_arg( $args, $this->base_url );
    }

    private function bookings_url( int $booking_id ): string {
        $base = $this->lang_override !== null
            ? remove_query_arg( [ 'tour_id', 'date' ], str_replace( 'salidas', 'reservas', $this->base_url ) )
            : admin_url( 'admin.php?page=amir-bookings-list' );
        return add_query_arg( [ 'action' => 'view', 'id' => $booking_id ], $base );
    }

    public function render( string $base_url = '' ): void {
        $this->base_url = $base_url ?: admin_url( 'admin.php?page=amir-departures' );

        $tour_id = absint( $_GET['tour_id'] ?? 0 );
        $date    = sanitize_text_field( wp_unslash( $_GET['date'] ?? '' ) );

        echo '<div class="wrap ab-admin-wrap amir-departures">';
        $this->styles();
        if ( $tour_id && $this->is_date( $date ) ) {
            $this->render_detail( $tour_id, $date );
        } else {
            $this->render_list();
        }
        echo '</div>';
    }

    private function is_date( string $date ): bool {
        $d = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date );
        return $d && $d->format( 'Y-m-d' ) === $date;
    }

    // ── Lista ────────────────────────────────────────────────────────────

    private function render_list(): void {
        global $wpdb;

        $today  = current_time( 'Y-m-d' );
        $from   = sanitize_text_field( wp_unslash( $_GET['from'] ?? '' ) );
        $to     = sanitize_text_field( wp_unslash( $_GET['to'] ?? '' ) );
        $from   = $this->is_date( $from ) ? $from : $today;
        $to     = $this->is_date( $to ) && $to >= $from ? $to : date( 'Y-m-d', strtotime( $from . ' +250 days' ) );
        $to     = min( $to, date( 'Y-m-d', strtotime( $from . ' +' . self::MAX_RANGE_DAYS . ' days' ) ) );
        $filter = absint( $_GET['filter_tour'] ?? 0 );

        $rows = $this->departures( $from, $to, $filter );
        $all  = $wpdb->get_results( "SELECT id, name_es, name_en FROM {$wpdb->prefix}amir_tours WHERE status <> 'archived' ORDER BY sort_order, id" ) ?: [];

        echo '<h1>🚌 ' . esc_html( $this->tt( 'Salidas', 'Departures' ) ) . '</h1>';

        // Formulario GET: conserva los parámetros propios de la pantalla (page / tourflow_manager_page).
        echo '<form method="get" action="' . esc_url( strtok( $this->base_url, '?' ) ) . '" class="amir-dep-filters">';
        wp_parse_str( (string) wp_parse_url( $this->base_url, PHP_URL_QUERY ), $keep );
        foreach ( $keep as $k => $v ) {
            echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
        }
        echo '<select name="filter_tour"><option value="0">' . esc_html( $this->tt( 'Todos los tours', 'All tours' ) ) . '</option>';
        foreach ( $all as $t ) {
            echo '<option value="' . (int) $t->id . '" ' . selected( $filter, (int) $t->id, false ) . '>' . esc_html( $this->tour_name( $t ) ) . '</option>';
        }
        echo '</select> <input type="date" name="from" value="' . esc_attr( $from ) . '"> – <input type="date" name="to" value="' . esc_attr( $to ) . '"> '
            . '<button type="submit" class="button">' . esc_html( $this->tt( 'Filtrar', 'Filter' ) ) . '</button></form>';

        if ( ! $rows ) {
            echo '<p>' . esc_html( $this->tt( 'No hay salidas con reservas ni fechas abiertas con mínimo o cupo por salida en este período.', 'No departures with bookings, or open dates with a per-departure minimum or capacity, in this period.' ) ) . '</p>';
            return;
        }

        echo '<div style="overflow-x:auto;"><table class="widefat striped"><thead><tr>';
        foreach ( [
            $this->tt( 'Fecha', 'Date' ), $this->tt( 'Tour', 'Tour' ), $this->tt( 'Confirmados por horario', 'Confirmed by schedule' ),
            $this->tt( 'Total', 'Total' ), $this->tt( 'Mín. / Máx.', 'Min / Max' ), $this->tt( 'Pendientes', 'Pending' ), $this->tt( 'Estado', 'Status' ), '',
        ] as $head ) {
            echo '<th>' . esc_html( $head ) . '</th>';
        }
        echo '</tr></thead><tbody>';

        foreach ( $rows as $r ) {
            $by_schedule = [];
            foreach ( $r['schedules'] as $label => $pax ) {
                $by_schedule[] = esc_html( $label ) . ': <strong>' . (int) $pax . '</strong>';
            }
            $link = $this->url( [ 'tour_id' => $r['tour_id'], 'date' => $r['date'] ] );
            echo '<tr>'
                . '<td><a href="' . esc_url( $link ) . '"><strong>' . esc_html( mysql2date( 'D d/m/Y', $r['date'] ) ) . '</strong></a></td>'
                . '<td>' . esc_html( $r['tour_name'] ) . '</td>'
                . '<td>' . ( $by_schedule ? implode( '<br>', $by_schedule ) : '—' ) . '</td>'
                . '<td><strong>' . (int) $r['confirmed'] . '</strong></td>'
                . '<td>' . ( $r['min'] ?: '—' ) . ' / ' . ( $r['max'] ?: '—' ) . '</td>'
                . '<td>' . ( $r['pending'] ?: '—' ) . '</td>'
                . '<td>' . $this->status_badge( $r ) . '</td>'
                . '<td><a class="button button-small" href="' . esc_url( $link ) . '">' . esc_html( $this->tt( 'Ver', 'View' ) ) . '</a></td>'
                . '</tr>';
        }
        echo '</tbody></table></div>';
    }

    /**
     * Salidas entre dos fechas: las que tienen reservas activas, más las
     * fechas abiertas (aún sin reservas) de los tours con mínimo o cupo por
     * salida.
     */
    public function departures( string $from, string $to, int $tour_filter = 0 ): array {
        global $wpdb;

        $statuses = "'confirmed','pending','awaiting_payment','pending_provider_approval','cancellation_requested','completed'";
        $bookings = $wpdb->get_results( $wpdb->prepare(
            "SELECT tour_id, tour_date, schedule_id, status, SUM(adults + children + babies) AS pax
             FROM {$wpdb->prefix}amir_bookings
             WHERE item_type = 'tour' AND tour_id IS NOT NULL
               AND tour_date BETWEEN %s AND %s
               AND status IN ($statuses)
             GROUP BY tour_id, tour_date, schedule_id, status",
            $from, $to
        ) ) ?: [];

        $tours = [];
        foreach ( $wpdb->get_results( "SELECT id, name_es, name_en, status, price_model, custom_quote, fixed_date, departure_min_pax, departure_max_pax FROM {$wpdb->prefix}amir_tours" ) ?: [] as $t ) {
            $tours[ (int) $t->id ] = $t;
        }
        $labels = [];
        foreach ( $wpdb->get_results( "SELECT id, time_start, label_es, label_en FROM {$wpdb->prefix}amir_tour_schedules" ) ?: [] as $s ) {
            $label = $this->lang() === 'en' ? ( $s->label_en ?: $s->label_es ) : ( $s->label_es ?: $s->label_en );
            $labels[ (int) $s->id ] = trim( substr( (string) $s->time_start, 0, 5 ) . ' ' . $label );
        }

        $out = [];
        $add = function ( int $tour_id, string $date ) use ( &$out, $tours ): string {
            $key = $date . '_' . str_pad( (string) $tour_id, 8, '0', STR_PAD_LEFT );
            if ( ! isset( $out[ $key ] ) ) {
                $t           = $tours[ $tour_id ];
                $out[ $key ] = [
                    'tour_id' => $tour_id, 'date' => $date, 'tour_name' => $this->tour_name( $t ),
                    'min' => (int) $t->departure_min_pax, 'max' => (int) $t->departure_max_pax,
                    'confirmed' => 0, 'pending' => 0, 'schedules' => [],
                ];
            }
            return $key;
        };

        foreach ( $bookings as $b ) {
            $tour_id = (int) $b->tour_id;
            if ( ! isset( $tours[ $tour_id ] ) || ( $tour_filter && $tour_filter !== $tour_id ) || $tours[ $tour_id ]->custom_quote ) {
                continue;
            }
            $key = $add( $tour_id, $b->tour_date );
            if ( in_array( $b->status, [ 'confirmed', 'completed' ], true ) ) {
                $label = $labels[ (int) $b->schedule_id ] ?? $this->tt( 'Sin horario', 'No schedule' );
                $out[ $key ]['confirmed']           += (int) $b->pax;
                $out[ $key ]['schedules'][ $label ] = ( $out[ $key ]['schedules'][ $label ] ?? 0 ) + (int) $b->pax;
            } else {
                $out[ $key ]['pending'] += (int) $b->pax;
            }
        }

        $engine = new AvailabilityEngine();
        $start  = max( $from, current_time( 'Y-m-d' ) );
        foreach ( $tours as $tour_id => $t ) {
            if ( $t->status !== 'active' || ( ! $t->departure_min_pax && ! $t->departure_max_pax ) || ( $tour_filter && $tour_filter !== $tour_id ) ) {
                continue;
            }
            for ( $date = $start; $date <= $to; $date = date( 'Y-m-d', strtotime( $date . ' +1 day' ) ) ) {
                if ( $t->fixed_date ? $t->fixed_date === $date : $engine->evaluate_rules( $tour_id, $date ) ) {
                    $add( $tour_id, $date );
                }
            }
        }

        ksort( $out );
        return array_values( $out );
    }

    private function status_badge( array $r ): string {
        if ( $r['date'] < current_time( 'Y-m-d' ) ) {
            $text  = $this->tt( 'Realizada', 'Past' );
            $color = '#5a7068';
        } elseif ( $r['max'] && $r['confirmed'] >= $r['max'] ) {
            $text  = $this->tt( 'Completa', 'Full' );
            $color = '#1a6fa8';
        } elseif ( $r['min'] && $r['confirmed'] < $r['min'] ) {
            $text  = sprintf( $this->tt( 'Faltan %d', '%d short' ), $r['min'] - $r['confirmed'] );
            $color = '#b45309';
        } elseif ( $r['min'] ) {
            $text  = $this->tt( 'Mínimo alcanzado', 'Minimum reached' );
            $color = '#0F6E56';
        } else {
            return '—';
        }
        return '<span style="font-weight:700;color:' . $color . ';">' . esc_html( $text ) . '</span>';
    }

    private function tour_name( object $t ): string {
        return (string) ( $this->lang() === 'en' ? ( $t->name_en ?: $t->name_es ) : $t->name_es );
    }

    // ── Detalle ──────────────────────────────────────────────────────────

    private function render_detail( int $tour_id, string $date ): void {
        global $wpdb;

        $tour = $wpdb->get_row( $wpdb->prepare(
            "SELECT id, name_es, name_en, fixed_date, departure_min_pax, departure_max_pax FROM {$wpdb->prefix}amir_tours WHERE id = %d", $tour_id
        ) );
        if ( ! $tour ) {
            echo '<p>' . esc_html( $this->tt( 'Tour no encontrado.', 'Tour not found.' ) ) . '</p>';
            return;
        }

        $message = $this->handle_action( $tour, $date );

        $bookings = $this->departure_bookings( $tour_id, $date );
        $pax      = Departures::pax( $tour_id, $date );

        echo '<p><a href="' . esc_url( $this->url() ) . '">← ' . esc_html( $this->tt( 'Salidas', 'Departures' ) ) . '</a></p>';
        echo '<h1>' . esc_html( $this->tour_name( $tour ) . ' — ' . mysql2date( 'l d/m/Y', $date ) ) . '</h1>';
        echo $message; // ya escapado al armarlo

        echo '<p style="font-size:15px;">'
            . '<strong>' . (int) $pax['confirmed'] . '</strong> ' . esc_html( $this->tt( 'confirmados', 'confirmed' ) )
            . ( $tour->departure_min_pax ? ' · ' . esc_html( sprintf( $this->tt( 'mínimo %d', 'minimum %d' ), $tour->departure_min_pax ) ) : '' )
            . ( $tour->departure_max_pax ? ' · ' . esc_html( sprintf( $this->tt( 'máximo %d', 'maximum %d' ), $tour->departure_max_pax ) ) : '' )
            . ' · ' . (int) $pax['pending'] . ' ' . esc_html( $this->tt( 'pendientes', 'pending' ) )
            . ' · ' . (int) $pax['cancel_requested'] . ' ' . esc_html( $this->tt( 'con cancelación solicitada', 'asking to cancel' ) )
            . '</p>';

        $this->render_passengers( $bookings );

        $today = current_time( 'Y-m-d' );
        $this->render_message_form( $tour_id, $date, $bookings );
        if ( $date >= $today ) {
            $this->render_cancel_form( $tour, $date, $bookings );
        }
        $this->render_extra_form( $tour_id, $date, $bookings );
    }

    /** Reservas de la salida (todas menos las de pago vencido y solicitudes rechazadas). */
    private function departure_bookings( int $tour_id, string $date ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT b.*, s.time_start, s.label_es, s.label_en
             FROM {$wpdb->prefix}amir_bookings b
             LEFT JOIN {$wpdb->prefix}amir_tour_schedules s ON s.id = b.schedule_id
             WHERE b.tour_id = %d AND b.tour_date = %s
               AND b.status NOT IN ('payment_expired','date_request_rejected')
             ORDER BY (b.status LIKE 'cancelled%%') ASC, s.time_start ASC, b.customer_name ASC",
            $tour_id, $date
        ) ) ?: [];
    }

    private function render_passengers( array $bookings ): void {
        if ( ! $bookings ) {
            echo '<p>' . esc_html( $this->tt( 'Todavía no hay reservas para esta salida.', 'No bookings for this departure yet.' ) ) . '</p>';
            return;
        }
        $statuses = [
            'confirmed' => $this->tt( 'Confirmada', 'Confirmed' ), 'pending' => $this->tt( 'Pendiente', 'Pending' ),
            'awaiting_payment' => $this->tt( 'Esperando pago', 'Awaiting payment' ), 'completed' => $this->tt( 'Completada', 'Completed' ),
            'pending_provider_approval' => $this->tt( 'Esperando proveedor', 'Awaiting provider' ),
            'cancellation_requested' => $this->tt( 'Pide cancelar', 'Asking to cancel' ),
            'date_requested' => $this->tt( 'Solicitud', 'Request' ), 'wishlist' => $this->tt( 'Lista de interés', 'Waitlist' ),
            'cancelled_client' => $this->tt( 'Cancelada (cliente)', 'Cancelled (customer)' ),
            'cancelled_weather' => $this->tt( 'Cancelada (clima)', 'Cancelled (weather)' ),
            'cancelled_min_pax' => $this->tt( 'Cancelada (mínimo)', 'Cancelled (minimum)' ),
            'cancelled_provider' => $this->tt( 'Cancelada (proveedor)', 'Cancelled (provider)' ),
        ];

        echo '<div style="overflow-x:auto;"><table class="widefat striped"><thead><tr>';
        foreach ( [
            $this->tt( 'Reserva', 'Booking' ), $this->tt( 'Cliente', 'Customer' ), $this->tt( 'Horario', 'Schedule' ),
            $this->tt( 'Personas', 'People' ), $this->tt( 'Total', 'Total' ), $this->tt( 'Estado', 'Status' ), $this->tt( 'Reembolso', 'Refund' ),
        ] as $head ) {
            echo '<th>' . esc_html( $head ) . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ( $bookings as $b ) {
            $label = $this->lang() === 'en' ? ( $b->label_en ?: $b->label_es ) : ( $b->label_es ?: $b->label_en );
            echo '<tr>'
                . '<td><a href="' . esc_url( $this->bookings_url( (int) $b->id ) ) . '">' . esc_html( $b->booking_ref ) . '</a></td>'
                . '<td>' . esc_html( $b->customer_name ) . '<br><small>' . esc_html( trim( $b->customer_email . ' ' . $b->customer_phone ) ) . '</small></td>'
                . '<td>' . esc_html( trim( substr( (string) $b->time_start, 0, 5 ) . ' ' . $label ) ?: '—' ) . '</td>'
                . '<td>' . (int) ( $b->adults + $b->children + $b->babies ) . '</td>'
                . '<td>' . esc_html( wp_strip_all_tags( Currency::format( (float) $b->total_mxn ) ) ) . '</td>'
                . '<td>' . esc_html( $statuses[ $b->status ] ?? $b->status ) . '</td>'
                . '<td>' . $this->refund_state( $b ) . '</td>'
                . '</tr>';
        }
        echo '</tbody></table></div>';
    }

    /** Lo que había que devolver contra lo que la pasarela confirmó haber devuelto. */
    private function refund_state( object $b ): string {
        $due = (float) ( $b->partial_refunded_mxn ?? 0 )
            + ( strpos( $b->status, 'cancelled' ) === 0 ? (float) $b->refund_amount_mxn : 0.0 );
        foreach ( BookingCharges::for_booking( (int) $b->id ) as $c ) {
            $due += (int) $c->refunded_alone ? (float) $c->refunded_mxn : 0.0;
        }
        if ( $due <= 0 ) {
            return '—';
        }
        global $wpdb;
        $sent = 0.0;
        foreach ( $wpdb->get_col( $wpdb->prepare(
            "SELECT raw_payload FROM {$wpdb->prefix}amir_payment_events WHERE booking_id = %d AND event_type = 'refund_succeeded'", (int) $b->id
        ) ) as $raw ) {
            $sent += (float) ( json_decode( (string) $raw, true )['amount_mxn'] ?? 0 );
        }
        $amount = esc_html( wp_strip_all_tags( Currency::format( $due ) ) );
        return $sent + 0.01 >= $due
            ? '<span style="color:#0F6E56;">' . $amount . ' ✓</span>'
            : '<strong style="color:#a3282c;">' . $amount . ' — ' . esc_html( $this->tt( 'revisar / devolver a mano', 'check / return manually' ) ) . '</strong>';
    }

    // ── Formularios ──────────────────────────────────────────────────────

    private function form_open( int $tour_id, string $date, string $action, string $confirm ): void {
        echo '<form method="post" onsubmit="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ');">';
        wp_nonce_field( "amir_departure_{$tour_id}_{$date}" );
        echo '<input type="hidden" name="amir_departure_action" value="' . esc_attr( $action ) . '">';
    }

    private function render_message_form( int $tour_id, string $date, array $bookings ): void {
        $main    = $this->with_status( $bookings, [ 'confirmed', 'completed', 'cancellation_requested' ] );
        $pending = $this->with_status( $bookings, [ 'pending', 'awaiting_payment', 'pending_provider_approval', 'date_requested' ] );
        if ( ! $main && ! $pending ) {
            return;
        }
        echo '<details class="amir-dep-box"><summary>💬 ' . esc_html( $this->tt( 'Enviar un mensaje a los pasajeros', 'Message the passengers' ) ) . '</summary>';
        $this->form_open( $tour_id, $date, 'message', $this->tt( '¿Enviar este mensaje?', 'Send this message?' ) );
        echo '<p><textarea name="message_text" rows="6" required style="width:100%;" placeholder="' . esc_attr( $this->tt( 'Ej: No alcanzamos el mínimo para el 12/06. Podemos ofrecerte otra fecha o una experiencia privada con suplemento. Si no aceptás, te devolvemos el total.', 'E.g.: We have not reached the minimum for June 12. We can offer another date or a private experience with a supplement. If you do not accept, we refund you in full.' ) ) . '"></textarea></p>'
            . '<p>' . esc_html( sprintf( $this->tt( 'Se envía a %d reservas confirmadas, un email por reserva. Escribilo en el idioma de tus pasajeros: el texto se manda tal cual.', 'Sent to %d confirmed bookings, one email per booking. Write it in your passengers\' language: the text is sent as is.' ), count( $main ) ) ) . '</p>';
        if ( $pending ) {
            echo '<p><label><input type="checkbox" name="include_pending" value="1"> ' . esc_html( sprintf( $this->tt( 'Incluir también %d pendientes o solicitudes', 'Also include %d pending bookings or requests' ), count( $pending ) ) ) . '</label></p>';
        }
        echo '<button type="submit" class="button button-primary">' . esc_html( $this->tt( 'Enviar', 'Send' ) ) . '</button></form></details>';
    }

    private function render_cancel_form( object $tour, string $date, array $bookings ): void {
        $targets = $this->with_status( $bookings, self::CANCELLABLE );
        $others  = $this->with_status( $bookings, [ 'date_requested', 'wishlist' ] );
        $manager = new BookingManager();
        if ( ! $targets && ! $others ) {
            return;
        }

        echo '<details class="amir-dep-box amir-dep-danger"><summary>⛔ ' . esc_html( $this->tt( 'Cancelar la salida completa (reembolso 100%)', 'Cancel the whole departure (100% refund)' ) ) . '</summary>';

        $total  = 0.0;
        $manual = 0;
        echo '<ul>';
        foreach ( $targets as $b ) {
            $preview = $manager->preview_refund( $b, 'min_pax' );
            $amount  = $manager->was_never_paid( $b ) ? 0.0 : (float) $preview['refund_mxn'];
            $total  += $amount;
            $by_hand = $amount > 0 ? $manager->manual_part( $b, $amount, 100 ) : 0.0;
            $manual += $by_hand > 0 ? 1 : 0;
            echo '<li>' . esc_html( $b->booking_ref . ' — ' . $b->customer_name . ': ' . wp_strip_all_tags( Currency::format( $amount ) ) )
                . ( $by_hand > 0 ? ' <strong>' . esc_html( sprintf( $this->tt( '(devolver a mano %s: sin cargo en la pasarela)', '(return %s manually: no gateway charge)' ), wp_strip_all_tags( Currency::format( $by_hand ) ) ) ) . '</strong>' : '' ) . '</li>';
        }
        echo '</ul>';

        if ( $others ) {
            echo '<p>⚠️ ' . esc_html( sprintf( $this->tt( 'Hay %d solicitudes o anotados sin cobro que no se cancelan desde acá: resolvelos en Reservas.', '%d uncharged requests or waitlist entries are not cancelled here: handle them in Bookings.' ), count( $others ) ) ) . '</p>';
        }
        if ( $tour->fixed_date ) {
            echo '<p>⚠️ ' . esc_html( $this->tt( 'Es un tour de fecha fija: para dejar de venderlo, pasalo a borrador o cambiá la fecha en su editor.', 'This is a fixed-date tour: to stop selling it, set it to draft or change the date in its editor.' ) ) . '</p>';
        }

        $summary = sprintf(
            $this->tt( '¿Cancelar %1$d reservas y reembolsar %2$s? No se puede deshacer.', 'Cancel %1$d bookings and refund %2$s? This cannot be undone.' ),
            count( $targets ), wp_strip_all_tags( Currency::format( $total ) )
        );
        $this->form_open( (int) $tour->id, $date, 'cancel_departure', $summary );
        echo '<p><select name="cancel_reason"><option value="min_pax">' . esc_html( $this->tt( 'Mínimo de pasajeros no alcanzado', 'Minimum passengers not reached' ) ) . '</option>'
            . '<option value="weather">' . esc_html( $this->tt( 'Condiciones climáticas / seguridad', 'Weather / safety' ) ) . '</option></select></p>';
        if ( ! $tour->fixed_date ) {
            echo '<p><label><input type="checkbox" name="close_date" value="1" checked> ' . esc_html( $this->tt( 'Cerrar esta fecha a nuevas reservas', 'Close this date to new bookings' ) ) . '</label></p>';
        }
        echo '<p><label><input type="checkbox" name="confirm_cancel" value="1" required> <strong>'
            . esc_html( sprintf( $this->tt( 'Cancelar %1$d reservas · reembolso total %2$s', 'Cancel %1$d bookings · total refund %2$s' ), count( $targets ), wp_strip_all_tags( Currency::format( $total ) ) ) )
            . '</strong></label></p>';
        if ( $manual ) {
            echo '<p>' . esc_html( sprintf( $this->tt( '%d de ellas hay que devolverlas a mano.', '%d of them must be refunded manually.' ), $manual ) ) . '</p>';
        }
        echo '<button type="submit" class="button" style="background:#e24b4a;color:#fff;border-color:#e24b4a;">' . esc_html( $this->tt( 'Cancelar salida', 'Cancel departure' ) ) . '</button></form></details>';
    }

    /**
     * Extras cobrados y sin devolver de las reservas de la salida, agrupados
     * por extra: los comprados al reservar y los cobrados después como
     * adicional.
     */
    private function refundable_extras( array $bookings ): array {
        global $wpdb;
        $manager = new BookingManager();
        $by_id   = [];
        foreach ( $bookings as $b ) {
            $by_id[ (int) $b->id ] = $b;
        }
        if ( ! $by_id ) {
            return [];
        }
        $marks = implode( ',', array_fill( 0, count( $by_id ), '%d' ) );
        $rows  = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}amir_booking_addons WHERE booking_id IN ($marks) AND refunded_at IS NULL ORDER BY id",
            array_keys( $by_id )
        ) ) ?: [];

        $groups = [];
        $add    = function ( int $addon_id, string $name, array $item ) use ( &$groups ): void {
            $groups[ $addon_id ]['name']  ??= $name;
            $groups[ $addon_id ]['items'][] = $item;
            $groups[ $addon_id ]['total']   = ( $groups[ $addon_id ]['total'] ?? 0 ) + $item['amount'];
        };
        foreach ( $rows as $row ) {
            $booking = $by_id[ (int) $row->booking_id ];
            if ( ! $manager->addon_refund_blocker( $booking, $row ) ) {
                $add( (int) $row->addon_id, $row->name_snapshot, [ 'type' => 'addon', 'id' => (int) $row->id, 'booking_id' => (int) $row->booking_id, 'amount' => $manager->addon_refund_amount( $booking, $row ) ] );
            }
        }
        foreach ( $by_id as $booking_id => $booking ) {
            // Solo reservas activas: en una cancelada, lo no devuelto es lo
            // que la política permite retener.
            if ( ! in_array( $booking->status, [ 'confirmed', 'completed', 'cancellation_requested' ], true ) ) {
                continue;
            }
            foreach ( BookingCharges::for_booking( $booking_id ) as $c ) {
                if ( $c->status === 'paid' && (int) $c->addon_id > 0 ) {
                    $add( (int) $c->addon_id, $c->concept, [ 'type' => 'charge', 'id' => (int) $c->id, 'booking_id' => $booking_id, 'amount' => (float) $c->amount_mxn - (float) $c->refunded_mxn ] );
                }
            }
        }
        return $groups;
    }

    private function render_extra_form( int $tour_id, string $date, array $bookings ): void {
        $groups = $this->refundable_extras( $bookings );
        if ( ! $groups ) {
            return;
        }
        echo '<details class="amir-dep-box"><summary>↩️ ' . esc_html( $this->tt( 'Anular un extra en toda la salida y reembolsarlo', 'Cancel an extra for the whole departure and refund it' ) ) . '</summary>';
        $this->form_open( $tour_id, $date, 'refund_extra', $this->tt( '¿Anular este extra en todas las reservas listadas y reembolsarlo? No se puede deshacer.', 'Cancel this extra on all listed bookings and refund it? This cannot be undone.' ) );
        foreach ( $groups as $addon_id => $g ) {
            echo '<p><label><input type="radio" name="addon_id" value="' . (int) $addon_id . '" required> <strong>' . esc_html( $g['name'] ) . '</strong> — '
                . esc_html( sprintf( $this->tt( '%1$d cobros, %2$s', '%1$d payments, %2$s' ), count( $g['items'] ), wp_strip_all_tags( Currency::format( $g['total'] ) ) ) )
                . '</label></p>';
        }
        echo '<p>' . esc_html( $this->tt( 'Cada cliente recibe un email. El resto de la reserva sigue confirmado.', 'Each customer gets an email. The rest of the booking stays confirmed.' ) ) . '</p>'
            . '<button type="submit" class="button button-primary">' . esc_html( $this->tt( 'Anular y reembolsar', 'Cancel and refund' ) ) . '</button></form></details>';
    }

    private function with_status( array $bookings, array $statuses ): array {
        return array_values( array_filter( $bookings, fn( $b ) => in_array( $b->status, $statuses, true ) ) );
    }

    // ── Acciones ─────────────────────────────────────────────────────────

    private function handle_action( object $tour, string $date ): string {
        $action = sanitize_key( $_POST['amir_departure_action'] ?? '' );
        if ( ! $action ) {
            return '';
        }
        $tour_id = (int) $tour->id;
        if ( ! wp_verify_nonce( $_POST['_wpnonce'] ?? '', "amir_departure_{$tour_id}_{$date}" ) ) {
            return $this->notice( 'error', $this->tt( 'Sesión expirada, intentá de nuevo.', 'Session expired, try again.' ) );
        }
        // Muchas reservas = muchas llamadas a la pasarela y muchos emails.
        if ( function_exists( 'set_time_limit' ) ) {
            @set_time_limit( 0 );
        }
        ignore_user_abort( true );

        $bookings = $this->departure_bookings( $tour_id, $date );

        switch ( $action ) {
            case 'message':
                return $this->do_message( $bookings );
            case 'cancel_departure':
                return $this->do_cancel( $tour, $date, $bookings );
            case 'refund_extra':
                return $this->do_refund_extra( absint( $_POST['addon_id'] ?? 0 ), $bookings );
        }
        return '';
    }

    private function do_message( array $bookings ): string {
        $text = trim( sanitize_textarea_field( wp_unslash( $_POST['message_text'] ?? '' ) ) );
        if ( $text === '' ) {
            return $this->notice( 'error', $this->tt( 'Escribí un mensaje antes de enviar.', 'Write a message before sending.' ) );
        }
        $statuses = [ 'confirmed', 'completed', 'cancellation_requested' ];
        if ( ! empty( $_POST['include_pending'] ) ) {
            $statuses = array_merge( $statuses, [ 'pending', 'awaiting_payment', 'pending_provider_approval', 'date_requested' ] );
        }
        $sent   = 0;
        $failed = [];
        foreach ( $this->with_status( $bookings, $statuses ) as $b ) {
            if ( $b->customer_email && ( new \AmirBooking\Emails\CustomerMessageEmail( $b, $text ) )->send() ) {
                $sent++;
            } else {
                $failed[] = $b->booking_ref;
            }
        }
        $out = $this->notice( 'success', sprintf( $this->tt( 'Mensaje enviado a %d reservas.', 'Message sent to %d bookings.' ), $sent ) );
        if ( $failed ) {
            $out .= $this->notice( 'error', $this->tt( 'No se pudo enviar a: ', 'Could not send to: ' ) . implode( ', ', $failed ) );
        }
        return $out;
    }

    private function do_cancel( object $tour, string $date, array $bookings ): string {
        global $wpdb;
        $reason = ( $_POST['cancel_reason'] ?? '' ) === 'weather' ? 'weather' : 'min_pax';
        if ( empty( $_POST['confirm_cancel'] ) || $date < current_time( 'Y-m-d' ) ) {
            return $this->notice( 'error', $this->tt( 'Falta confirmar la cancelación.', 'The cancellation was not confirmed.' ) );
        }

        // Primero se cierra la fecha, para que no entren reservas nuevas
        // mientras se cancelan las existentes.
        $closed = false;
        if ( ! empty( $_POST['close_date'] ) && ! $tour->fixed_date ) {
            $closed = (bool) $wpdb->insert( "{$wpdb->prefix}amir_availability_rules", [
                'tour_id' => (int) $tour->id, 'rule_type' => 'block', 'weekdays' => '[]',
                'date_from' => $date, 'date_until' => $date, 'priority' => 100,
                'reason' => $reason === 'weather' ? 'Salida cancelada (clima)' : 'Salida cancelada (mínimo)',
            ], [ '%d', '%s', '%s', '%s', '%s', '%d', '%s' ] );
            // Releer: pudo entrar una reserva entre la carga de la página y el cierre.
            $bookings = $this->departure_bookings( (int) $tour->id, $date );
        }

        $manager = new BookingManager();
        $done    = 0;
        $total   = 0.0;
        $manual  = [];
        $errors  = [];
        foreach ( $this->with_status( $bookings, self::CANCELLABLE ) as $b ) {
            $result = $manager->cancel( (int) $b->id, $reason, 'Salida completa cancelada por ' . wp_get_current_user()->display_name . '.' );
            if ( ! $result->success ) {
                $errors[] = $b->booking_ref . ': ' . $result->error;
                continue;
            }
            $done++;
            $total += (float) $result->total_mxn - (float) $result->manual_refund_mxn;
            if ( $result->manual_refund_mxn > 0 ) {
                $manual[] = $b->booking_ref . ' (' . wp_strip_all_tags( Currency::format( (float) $result->manual_refund_mxn ) ) . ')';
            }
        }

        $out = $this->notice( 'success', sprintf(
            $this->tt( '%1$d reservas canceladas. Enviado a la pasarela: %2$s.', '%1$d bookings cancelled. Sent to the gateway: %2$s.' ),
            $done, wp_strip_all_tags( Currency::format( $total ) )
        ) . ( $closed ? ' ' . $this->tt( 'La fecha quedó cerrada (se reabre en Disponibilidad).', 'The date is now closed (reopen it in Availability).' ) : '' ) );
        if ( $manual ) {
            $out .= $this->notice( 'error', '⚠️ ' . $this->tt( 'DEVOLVER A MANO (no salió por la pasarela): ', 'RETURN MANUALLY (not sent through the gateway): ' ) . implode( ', ', $manual ) );
        }
        if ( $errors ) {
            $out .= $this->notice( 'error', $this->tt( 'No se pudieron cancelar: ', 'Could not cancel: ' ) . implode( ' · ', $errors ) );
        }
        return $out;
    }

    private function do_refund_extra( int $addon_id, array $bookings ): string {
        $groups = $this->refundable_extras( $bookings );
        if ( empty( $groups[ $addon_id ] ) ) {
            return $this->notice( 'error', $this->tt( 'No hay nada que anular para ese extra.', 'Nothing to cancel for that extra.' ) );
        }
        $manager = new BookingManager();
        $done    = 0;
        $total   = 0.0;
        $manual  = [];
        $errors  = [];
        foreach ( $groups[ $addon_id ]['items'] as $item ) {
            $result = $item['type'] === 'charge'
                ? BookingCharges::refund( $item['id'] )
                : $manager->refund_addon( $item['id'], 'Salida completa, por ' . wp_get_current_user()->display_name . '.' );
            if ( ! $result->success ) {
                $errors[] = '#' . $item['booking_id'] . ': ' . $result->error;
                continue;
            }
            $done++;
            $total += (float) $result->total_mxn - (float) $result->manual_refund_mxn;
            if ( $result->manual_refund_mxn > 0 ) {
                $manual[] = $result->booking_ref . ' (' . wp_strip_all_tags( Currency::format( (float) $result->manual_refund_mxn ) ) . ')';
            }
        }
        $out = $this->notice( 'success', sprintf(
            $this->tt( 'Extra anulado en %1$d cobros. Enviado a la pasarela: %2$s.', 'Extra cancelled on %1$d payments. Sent to the gateway: %2$s.' ),
            $done, wp_strip_all_tags( Currency::format( $total ) )
        ) );
        if ( $manual ) {
            $out .= $this->notice( 'error', '⚠️ ' . $this->tt( 'DEVOLVER A MANO: ', 'RETURN MANUALLY: ' ) . implode( ', ', $manual ) );
        }
        if ( $errors ) {
            $out .= $this->notice( 'error', implode( ' · ', $errors ) );
        }
        return $out;
    }

    private function notice( string $type, string $text ): string {
        return '<div class="notice notice-' . esc_attr( $type ) . '"><p>' . esc_html( $text ) . '</p></div>';
    }

    private function styles(): void {
        echo '<style>
        .tfp-main .amir-departures { padding:0 12px 24px; }
        .amir-dep-filters { margin:12px 0 16px; display:flex; gap:8px; flex-wrap:wrap; align-items:center; }
        .amir-dep-box { background:#fff; border:1px solid #e1f5ee; border-radius:10px; padding:12px 16px; margin:14px 0; max-width:720px; }
        .amir-dep-box summary { cursor:pointer; font-weight:700; }
        .amir-dep-danger { border-color:#fecaca; }
        .amir-dep-box ul { max-height:220px; overflow:auto; list-style:disc; padding-left:20px; }
        </style>';
    }
}
