<?php
namespace AmirBooking\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Cobros adicionales de una reserva ("pago de plus"): un extra comprado
 * después de reservar, un suplemento, una diferencia por cambio de fecha, o el
 * saldo de un depósito. Cada cobro tiene su propio link de pago y su propia
 * referencia en la pasarela, separada de la del cobro original.
 *
 * Estados: pending → paid → refunded, o pending → void (anulado sin cobrar).
 * Un pago que llega sobre un cobro ya anulado se devuelve solo.
 *
 * Todos los cambios de estado son UPDATE condicionados al estado anterior: el
 * webhook, el navegador del cliente y el panel pueden llegar a la vez.
 */
class BookingCharges {

    public const KIND_EXTRA   = 'extra';
    public const KIND_BALANCE = 'balance';

    /** Estados de reserva a los que se les puede agregar o cobrar un adicional. */
    public const CHARGEABLE_STATUSES = [ 'confirmed', 'completed' ];

    private static function table(): string {
        global $wpdb;
        return "{$wpdb->prefix}amir_booking_charges";
    }

    // ── Consultas ─────────────────────────────────────────────────────────

    public static function get( int $id ): ?object {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ) ) ?: null;
    }

    public static function by_token( string $token ): ?object {
        if ( ! preg_match( '/^[a-f0-9]{64}$/', $token ) ) {
            return null;
        }
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE token = %s', $token ) ) ?: null;
    }

    public static function by_reference( string $reference ): ?object {
        if ( $reference === '' ) {
            return null;
        }
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE gateway_reference = %s', $reference ) ) ?: null;
    }

    public static function for_booking( int $booking_id ): array {
        if ( $booking_id <= 0 ) {
            return [];
        }
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            'SELECT * FROM ' . self::table() . ' WHERE booking_id = %d ORDER BY id', $booking_id
        ) ) ?: [];
    }

    /** Link que se le manda al cliente. Filtrable para frontends que quieran su propia página de pago. */
    public static function pay_url( object $charge ): string {
        return (string) apply_filters(
            'amir_charge_pay_url',
            rest_url( 'amir/v1/charges/' . $charge->token . '/pay' ),
            $charge
        );
    }

    // ── Alta y anulación ──────────────────────────────────────────────────

    /** @return object|string El cobro creado, o el mensaje de error. */
    public static function create( object $booking, string $concept, float $amount, string $kind = self::KIND_EXTRA, int $addon_id = 0, string $created_by = '' ) {
        global $wpdb;
        $concept = trim( $concept );
        $amount  = round( $amount, 2 );

        if ( ! in_array( $booking->status, self::CHARGEABLE_STATUSES, true ) ) {
            return 'Solo se pueden agregar cobros a una reserva confirmada.';
        }
        if ( $concept === '' || $amount <= 0 || $amount > 99999999 ) {
            return 'Indicá un concepto y un importe mayor que cero.';
        }

        $ok = $wpdb->insert( self::table(), [
            'booking_id' => (int) $booking->id,
            'kind'       => $kind === self::KIND_BALANCE ? self::KIND_BALANCE : self::KIND_EXTRA,
            'addon_id'   => $addon_id,
            'concept'    => function_exists( 'mb_substr' ) ? mb_substr( $concept, 0, 255 ) : substr( $concept, 0, 255 ),
            'amount_mxn' => $amount,
            'status'     => 'pending',
            'token'      => bin2hex( random_bytes( 32 ) ),
            'created_by' => $created_by,
            'created_at' => current_time( 'mysql' ),
        ], [ '%d', '%s', '%d', '%s', '%f', '%s', '%s', '%s', '%s' ] );

        return $ok ? self::get( (int) $wpdb->insert_id ) : 'No se pudo guardar el cobro.';
    }

    /** El cobro del saldo de un depósito: reusa el pendiente si ya existe. */
    public static function balance_charge( object $booking ) {
        $balance = self::balance_owed( $booking );
        if ( $balance <= 0 ) {
            return 'Esta reserva no tiene un saldo pendiente.';
        }
        foreach ( self::for_booking( (int) $booking->id ) as $charge ) {
            if ( $charge->kind === self::KIND_BALANCE && $charge->status === 'pending' ) {
                return $charge;
            }
        }
        $label = ( $booking->lang ?? 'es' ) === 'es' ? 'Saldo de la reserva ' : 'Booking balance ';
        return self::create( $booking, $label . $booking->booking_ref, $balance, self::KIND_BALANCE );
    }

    /** Saldo de un depósito todavía sin cobrar (0 si no hay). */
    public static function balance_owed( object $booking ): float {
        $pct = (int) ( $booking->deposit_pct ?? 0 );
        if ( $pct <= 0 || ! empty( $booking->balance_paid_at ) ) {
            return 0.0;
        }
        return round( (float) $booking->total_mxn - round( (float) $booking->total_mxn * $pct / 100, 2 ), 2 );
    }

    public static function void( int $id ): bool {
        global $wpdb;
        return (bool) $wpdb->query( $wpdb->prepare(
            'UPDATE ' . self::table() . " SET status = 'void' WHERE id = %d AND status = 'pending'", $id
        ) );
    }

    /** Anula todo lo pendiente de una reserva (al cancelarla, o al cobrar el saldo en persona). */
    public static function void_pending( int $booking_id, string $kind = '' ): void {
        if ( $booking_id <= 0 ) {
            return;
        }
        global $wpdb;
        $sql = $wpdb->prepare( 'UPDATE ' . self::table() . " SET status = 'void' WHERE booking_id = %d AND status = 'pending'", $booking_id );
        if ( $kind !== '' ) {
            $sql .= $wpdb->prepare( ' AND kind = %s', $kind );
        }
        $wpdb->query( $sql );
    }

    // ── Pago ──────────────────────────────────────────────────────────────

    /**
     * Inicia (o retoma) el pago de un cobro pendiente. Siempre devuelve el
     * mismo intento: crear uno nuevo en cada visita dejaría intentos viejos
     * que se podrían pagar sin quedar registrados.
     *
     * @return array{success:bool,error?:string,gateway?:string,reference?:string,payload?:array}
     */
    public static function start_payment( object $charge ): array {
        global $wpdb;

        $manager = new BookingManager();
        $booking = $manager->get_booking( (int) $charge->booking_id );
        if ( $charge->status !== 'pending' || ! $booking || ! in_array( $booking->status, self::CHARGEABLE_STATUSES, true ) ) {
            return [ 'success' => false, 'error' => 'Este cobro ya no está disponible.' ];
        }

        $stored = json_decode( (string) ( $charge->client_payload ?? '' ), true );
        if ( ! empty( $charge->gateway_reference ) && is_array( $stored ) ) {
            return [ 'success' => true, 'gateway' => $charge->payment_gateway, 'reference' => $charge->gateway_reference, 'payload' => $stored ];
        }

        $gateway = \AmirBooking\Payments\PaymentGatewayFactory::default_gateway();
        // Referencia propia del cobro: Mercado Pago identifica el pago por
        // este texto, y no puede confundirse con el de la reserva.
        $request = new BookingResult( true, (int) $booking->id, $booking->booking_ref . '-C' . (int) $charge->id, (float) $charge->amount_mxn );
        try {
            $payment = $gateway->create_payment( $request );
        } catch ( \Throwable $e ) {
            $payment = null;
            error_log( 'Amir Booking: excepción al crear un cobro adicional — ' . $e->getMessage() );
        }
        if ( ! $payment || ! $payment->success ) {
            \AmirBooking\Payments\PaymentEventLogger::log( (int) $booking->id, $gateway->id(), 'creation_failed', $payment->error ?? 'excepción' );
            return [ 'success' => false, 'error' => 'No se pudo iniciar el pago. Intentá de nuevo.' ];
        }

        // Solo el primero que llega guarda su intento; si otro ya lo hizo, se usa aquel.
        $claimed = $wpdb->query( $wpdb->prepare(
            'UPDATE ' . self::table() . " SET payment_gateway = %s, gateway_reference = %s, client_payload = %s
             WHERE id = %d AND status = 'pending' AND ( gateway_reference IS NULL OR gateway_reference = '' )",
            $gateway->id(), $payment->reference, wp_json_encode( $payment->client_payload ), (int) $charge->id
        ) );
        if ( ! $claimed ) {
            $fresh  = self::get( (int) $charge->id );
            $stored = json_decode( (string) ( $fresh->client_payload ?? '' ), true );
            if ( $fresh && $fresh->status === 'pending' && is_array( $stored ) ) {
                return [ 'success' => true, 'gateway' => $fresh->payment_gateway, 'reference' => $fresh->gateway_reference, 'payload' => $stored ];
            }
            return [ 'success' => false, 'error' => 'Este cobro ya no está disponible.' ];
        }

        \AmirBooking\Payments\PaymentEventLogger::log( (int) $booking->id, $gateway->id(), 'created', "Cobro adicional #{$charge->id}", [ 'reference' => $payment->reference ] );

        return [ 'success' => true, 'gateway' => $gateway->id(), 'reference' => $payment->reference, 'payload' => $payment->client_payload ];
    }

    /**
     * Olvida un intento rechazado para que el próximo start_payment() cree uno
     * nuevo. Solo para pasarelas que no dejan reusar la referencia después de un
     * rechazo (Redsys): en Stripe y Mercado Pago el mismo intento se reintenta.
     * La pasarela que lo use tiene que reconocer por otro medio un pago tardío
     * de la referencia descartada.
     */
    public static function discard_attempt( int $id, string $reference ): void {
        global $wpdb;
        $wpdb->query( $wpdb->prepare(
            'UPDATE ' . self::table() . " SET gateway_reference = NULL, client_payload = NULL
             WHERE id = %d AND status = 'pending' AND gateway_reference = %s",
            $id, $reference
        ) );
    }

    /**
     * Verifica contra la pasarela y registra el pago. Nunca confía en lo que
     * diga el navegador.
     *
     * @return string 'paid' | 'not_paid' | 'unverifiable'
     */
    public static function verify( object $charge ): string {
        if ( $charge->status === 'paid' ) {
            return 'paid';
        }
        $gateway = \AmirBooking\Payments\PaymentGatewayFactory::make( (string) ( $charge->payment_gateway ?: 'stripe' ) );
        if ( ! $gateway || ! $gateway->is_configured() || empty( $charge->gateway_reference ) ) {
            return 'unverifiable';
        }
        $status = $gateway->fetch_payment_status( $charge->gateway_reference );
        if ( $status === null ) {
            return 'unverifiable';
        }
        if ( $status->status !== \AmirBooking\Payments\PaymentStatusResult::SUCCEEDED ) {
            return 'not_paid';
        }
        self::mark_paid( (int) $charge->id, $status->charge_reference, $gateway->id() );
        $fresh = self::get( (int) $charge->id );
        return $fresh && $fresh->status === 'paid' ? 'paid' : 'not_paid';
    }

    /**
     * Registra un cobro como pagado. $gateway = 'manual' para efectivo o
     * transferencia cargados por el operador.
     */
    public static function mark_paid( int $id, string $charge_reference, string $gateway ): void {
        global $wpdb;

        $claimed = $wpdb->query( $wpdb->prepare(
            'UPDATE ' . self::table() . " SET status = 'paid', paid_at = %s, gateway_charge_id = %s, payment_gateway = %s
             WHERE id = %d AND status = 'pending'",
            current_time( 'mysql' ), $charge_reference, $gateway, $id
        ) );

        $charge = self::get( $id );
        if ( ! $charge ) {
            return;
        }

        if ( ! $claimed ) {
            // Pagaron un cobro anulado (reserva cancelada, o anulado desde el
            // panel con el formulario de pago abierto): se devuelve entero.
            if ( $charge->status === 'void' && $gateway !== 'manual' ) {
                self::refund_late( $charge, $charge_reference, $gateway );
            }
            return;
        }

        \AmirBooking\Payments\PaymentEventLogger::log(
            (int) $charge->booking_id, $gateway, 'succeeded', "Cobro adicional #{$id}",
            [ 'amount_mxn' => (float) $charge->amount_mxn, 'charge_reference' => $charge_reference ]
        );

        if ( $charge->kind === self::KIND_BALANCE ) {
            $updated = $wpdb->query( $wpdb->prepare(
                "UPDATE {$wpdb->prefix}amir_bookings SET balance_paid_at = %s WHERE id = %d AND balance_paid_at IS NULL",
                current_time( 'mysql' ), (int) $charge->booking_id
            ) );
            if ( $updated && $gateway !== 'manual' ) {
                do_action( 'amir_booking_balance_paid', (int) $charge->booking_id );
            }
            return;
        }

        do_action( 'amir_charge_paid', $id );
    }

    private static function refund_late( object $charge, string $charge_reference, string $gateway ): void {
        global $wpdb;
        $claimed = $wpdb->query( $wpdb->prepare(
            'UPDATE ' . self::table() . " SET status = 'refunded', paid_at = %s, refunded_at = %s, refunded_mxn = amount_mxn,
                    refunded_alone = 1, gateway_charge_id = %s, payment_gateway = %s
             WHERE id = %d AND status = 'void'",
            current_time( 'mysql' ), current_time( 'mysql' ), $charge_reference, $gateway, (int) $charge->id
        ) );
        if ( ! $claimed ) {
            return;
        }
        $manager = new BookingManager();
        $booking = $manager->get_booking( (int) $charge->booking_id );
        if ( $booking ) {
            $manager->send_gateway_refund( $booking, (float) $charge->amount_mxn, self::get( (int) $charge->id ) );
        }
        $wpdb->insert( "{$wpdb->prefix}amir_notifications", [
            'type'    => 'late_payment_refunded',
            'title'   => 'Pago sobre un cobro anulado',
            'message' => sprintf( 'Se pagó el cobro anulado "%s" y se reembolsó. Revisá el Log de pagos.', $charge->concept ),
            'data'    => wp_json_encode( [ 'booking_id' => (int) $charge->booking_id ] ),
            'is_read' => 0,
        ], [ '%s', '%s', '%s', '%s', '%d' ] );
    }

    // ── Devolución de un cobro suelto ─────────────────────────────────────

    /** Devuelve entero un cobro adicional pagado, sin cancelar la reserva. */
    public static function refund( int $id ): BookingResult {
        global $wpdb;
        $charge  = self::get( $id );
        $manager = new BookingManager();
        $booking = $charge ? $manager->get_booking( (int) $charge->booking_id ) : null;
        if ( ! $booking ) {
            return BookingResult::error( 'Cobro no encontrado.' );
        }
        if ( $charge->kind === self::KIND_BALANCE ) {
            return BookingResult::error( 'El saldo de un depósito se devuelve cancelando la reserva.' );
        }
        $amount  = round( (float) $charge->amount_mxn - (float) $charge->refunded_mxn, 2 );
        $claimed = $charge->status === 'paid' && $wpdb->query( $wpdb->prepare(
            'UPDATE ' . self::table() . " SET status = 'refunded', refunded_at = %s, refunded_mxn = amount_mxn, refunded_alone = 1
             WHERE id = %d AND status = 'paid'",
            current_time( 'mysql' ), $id
        ) );
        if ( ! $claimed ) {
            return BookingResult::error( 'Solo se puede devolver un cobro pagado y no devuelto.' );
        }

        $outcome = $manager->send_gateway_refund( $booking, $amount, $charge );
        do_action( 'amir_charge_refunded', (int) $booking->id, $id, $amount );

        $result                    = new BookingResult( true, (int) $booking->id, $booking->booking_ref, $amount );
        $result->refund_outcome    = $outcome;
        $result->manual_refund_mxn = $outcome === 'manual' ? $amount : 0.0;
        return $result;
    }

    /** Anota en un cobro pagado lo devuelto al cancelar la reserva. */
    public static function register_refund( int $id, float $amount ): void {
        global $wpdb;
        $wpdb->query( $wpdb->prepare(
            'UPDATE ' . self::table() . " SET refunded_mxn = refunded_mxn + %f, refunded_at = %s,
                    status = IF( refunded_mxn >= amount_mxn - 0.005, 'refunded', status )
             WHERE id = %d AND status = 'paid'",
            $amount, current_time( 'mysql' ), $id
        ) );
    }
}
