<?php
namespace AmirBooking\Core;

defined( 'ABSPATH' ) || exit;

/**
 * "Salida" = un tour en una fecha, sumando todos sus horarios (ej. un bus con
 * dos puntos de encuentro). Aquí vive el control del mínimo de participantes
 * por salida (amir_tours.departure_min_pax) — distinto de
 * amir_tours.min_passengers, que es el mínimo POR RESERVA.
 *
 * Este control solo avisa: nunca bloquea reservas ni cancela nada.
 */
class Departures {

    /** Prefijo de la marca "ya se avisó de esta salida" en wp_options (valor = fecha de la salida). */
    private const ALERT_OPTION = 'amir_dep_alert_';

    /**
     * ¿El tour opera en esa fecha? Fecha fija, o una fecha que las reglas de
     * disponibilidad dejan abierta, o una que ya tiene reservas confirmadas
     * (por ejemplo cargadas a mano, o de una fecha que después se cerró).
     */
    public static function operates_on( object $tour, string $date, AvailabilityEngine $engine ): bool {
        if ( ! empty( $tour->fixed_date ) ) {
            if ( $tour->fixed_date === $date ) {
                return true;
            }
        } elseif ( $engine->evaluate_rules( (int) $tour->id, $date ) ) {
            return true;
        }
        return self::pax( (int) $tour->id, $date )['confirmed'] > 0;
    }

    /**
     * Personas de una salida por estado.
     *
     * @return array{confirmed:int,pending:int,cancel_requested:int}
     */
    public static function pax( int $tour_id, string $date ): array {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT status, SUM(adults + children + babies) AS pax
             FROM {$wpdb->prefix}amir_bookings
             WHERE tour_id = %d AND tour_date = %s
               AND status IN ('confirmed','pending','awaiting_payment','pending_provider_approval','cancellation_requested')
             GROUP BY status",
            $tour_id, $date
        ) ) ?: [];

        $out = [ 'confirmed' => 0, 'pending' => 0, 'cancel_requested' => 0 ];
        foreach ( $rows as $row ) {
            $bucket = $row->status === 'confirmed' ? 'confirmed'
                : ( $row->status === 'cancellation_requested' ? 'cancel_requested' : 'pending' );
            $out[ $bucket ] += (int) $row->pax;
        }
        return $out;
    }

    /**
     * Tarea diaria: avisa al administrador de las salidas que, dentro del plazo
     * configurado en cada tour, todavía no llegan al mínimo. Mira todo el
     * tramo entre mañana y hoy+N (no solo el día N) para no perder una salida
     * si WP-Cron salta un día o la fecha se abre tarde. Un aviso por salida.
     *
     * @return int avisos enviados
     */
    public static function check_minimums(): int {
        global $wpdb;

        $tours = $wpdb->get_results(
            "SELECT id, name_es, name_en, fixed_date, departure_min_pax, departure_alert_days
             FROM {$wpdb->prefix}amir_tours
             WHERE status = 'active' AND departure_min_pax > 0"
        ) ?: [];

        $today  = new \DateTimeImmutable( current_time( 'Y-m-d' ) );
        $engine = new AvailabilityEngine();
        $sent   = 0;

        foreach ( $tours as $tour ) {
            $min  = (int) $tour->departure_min_pax;
            $days = max( 1, (int) $tour->departure_alert_days );

            for ( $i = 1; $i <= $days; $i++ ) {
                $date = $today->modify( "+{$i} days" )->format( 'Y-m-d' );
                $key  = self::ALERT_OPTION . (int) $tour->id . '_' . $date;
                if ( get_option( $key ) || ! self::operates_on( $tour, $date, $engine ) ) {
                    continue;
                }
                $pax = self::pax( (int) $tour->id, $date );
                if ( $pax['confirmed'] >= $min ) {
                    continue;
                }
                // add_option() falla si ya existe: dos ejecuciones simultáneas
                // del cron no mandan el aviso dos veces.
                if ( ! add_option( $key, $date, '', false ) ) {
                    continue;
                }
                self::notify_below_minimum( $tour, $date, $i, $pax );
                $sent++;
            }
        }

        return $sent;
    }

    private static function notify_below_minimum( object $tour, string $date, int $days_left, array $pax ): void {
        global $wpdb;
        $min     = (int) $tour->departure_min_pax;
        $summary = sprintf( '%s el %s — %d/%d participantes confirmados', $tour->name_es, $date, $pax['confirmed'], $min );

        $wpdb->insert(
            "{$wpdb->prefix}amir_notifications",
            [
                'type'    => 'departure_min_alert',
                'title'   => 'Salida sin el mínimo',
                'message' => $summary,
                'data'    => wp_json_encode( [ 'tour_id' => (int) $tour->id, 'date' => $date ] ),
                'is_read' => 0,
            ],
            [ '%s', '%s', '%s', '%s', '%d' ]
        );

        $to = get_option( 'amir_admin_email' ) ?: get_option( 'admin_email' );
        if ( ! $to ) {
            return;
        }
        wp_mail(
            $to,
            sprintf( '[TourFlow] Salida sin el mínimo: %s el %s (%d/%d)', $tour->name_es, $date, $pax['confirmed'], $min ),
            sprintf(
                "La salida de '%s' del %s tiene %d de los %d participantes mínimos.\n"
                . "Faltan %d. Días hasta la salida: %d.\n\n"
                . "Además (no cuentan para el mínimo):\n- Reservas pendientes de pago o aprobación: %d personas\n- Con cancelación solicitada: %d personas\n\n"
                . "No se bloqueó ni canceló nada. Para ver la salida, avisar a los pasajeros o cancelarla:\n%s",
                $tour->name_es, $date, $pax['confirmed'], $min,
                $min - $pax['confirmed'], $days_left,
                $pax['pending'], $pax['cancel_requested'],
                self::admin_link( (int) $tour->id, $date )
            )
        );
    }

    /** Dónde mirar una salida en el panel. */
    public static function admin_link( int $tour_id, string $date ): string {
        return admin_url( 'admin.php?page=amir-departures&' . http_build_query( [ 'tour_id' => $tour_id, 'date' => $date ] ) );
    }

    /** Borra las marcas de salidas que ya pasaron. */
    public static function purge_old_alert_marks(): void {
        global $wpdb;
        $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %s",
            $wpdb->esc_like( self::ALERT_OPTION ) . '%',
            current_time( 'Y-m-d' )
        ) );
    }
}
