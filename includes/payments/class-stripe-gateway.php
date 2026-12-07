<?php
namespace AmirBooking\Payments;

defined( 'ABSPATH' ) || exit;

/**
 * Implementación de PaymentGatewayInterface para Stripe.
 * Extraído de class-booking-controller.php sin cambiar el comportamiento
 * existente — mismo endpoint, misma firma de webhook, mismo fail-closed
 * cuando falta la Secret Key.
 */
class StripeGateway implements PaymentGatewayInterface {

    private const STRIPE_VERSION = '2024-06-20';

    public function id(): string {
        return 'stripe';
    }

    public function is_configured(): bool {
        return (bool) $this->secret_key();
    }

    // ── Crear cobro ───────────────────────────────────────────────────────

    public function create_payment( \AmirBooking\Core\BookingResult $booking ): PaymentCreationResult {
        $sk = $this->secret_key();
        if ( empty( $sk ) ) {
            return PaymentCreationResult::error( 'Stripe no configurado' );
        }

        $currency     = strtolower( get_option( 'amir_currency', 'MXN' ) );
        // charge_mxn (default = total_mxn cuando no hay depósito activo, ver
        // BookingResult) es el monto que realmente se cobra AHORA — total_mxn
        // sigue siendo el precio total del tour, sin tocar.
        $amount_cents = (int) round( $booking->charge_mxn * 100 );
        $company      = get_option( 'amir_company_name', 'TourFlow' );

        // Stripe rechaza cobros por debajo de un piso mínimo (~$0.50 USD
        // equivalente, varía por moneda). Validar antes de llamar a la API
        // evita crear una reserva 'pending' condenada a fallar, y da un
        // mensaje que apunta a la causa real: los precios del tour están en
        // una escala que no corresponde a la moneda configurada (típico al
        // cambiar de moneda — ej. a ARS — sin reajustar los precios).
        $usd_equivalent = ( new \AmirBooking\Core\PricingEngine() )->convert_to_usd( $booking->charge_mxn );
        if ( $usd_equivalent > 0 && $usd_equivalent < 0.50 ) {
            return PaymentCreationResult::error( sprintf(
                'El monto (%s %s) es demasiado bajo para procesarse — revisá que los precios de este tour estén en la escala correcta para %s.',
                number_format( $booking->charge_mxn, 2 ),
                strtoupper( $currency ),
                strtoupper( $currency )
            ) );
        }

        // Quién paga y qué: en el panel de Stripe la columna "Descripción" y los
        // metadatos del pago muestran el nombre del cliente, no solo la referencia.
        $who         = $this->payer_context( $booking );
        $description = $company . ' — ' . $booking->booking_ref;
        if ( $who['name'] !== '' ) {
            $description .= ' — ' . $who['name'];
        }
        if ( $who['items'] !== '' ) {
            $description .= ' — ' . $who['items'];
        }
        $metadata = [
            'booking_ref' => $booking->booking_ref,
            'booking_id'  => $booking->booking_id,
        ];
        if ( $who['name'] !== '' ) {
            $metadata['customer_name'] = $who['name'];
        }
        if ( $who['email'] !== '' ) {
            $metadata['customer_email'] = $who['email'];
        }
        if ( $who['items'] !== '' ) {
            $metadata['items'] = $who['items'];
        }

        $response = wp_remote_post( 'https://api.stripe.com/v1/payment_intents', [
            'headers' => [
                'Authorization'  => 'Bearer ' . $sk,
                'Content-Type'   => 'application/x-www-form-urlencoded',
                'Stripe-Version' => self::STRIPE_VERSION,
            ],
            'body' => [
                'amount'      => $amount_cents,
                'currency'    => $currency,
                // Stripe admite hasta 1000 caracteres en la descripción y 500 por valor de metadato.
                'description' => mb_substr( $description, 0, 900 ),
                'metadata'    => $metadata,
                'automatic_payment_methods' => [ 'enabled' => 'true' ],
            ],
            'timeout' => 30,
        ] );

        if ( is_wp_error( $response ) ) {
            return PaymentCreationResult::error( $response->get_error_message() );
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( isset( $body['error'] ) ) {
            return PaymentCreationResult::error( $body['error']['message'] ?? 'Error de Stripe' );
        }

        return PaymentCreationResult::success( $body['id'], [
            'client_secret' => $body['client_secret'],
        ] );
    }

    /**
     * Nombre y correo de quien paga, y qué está pagando (nombres de las experiencias/habitaciones).
     * Para un carrito el BookingResult es sintético (referencia CART-…), pero su booking_id es el de una
     * reserva real: de ahí se toma el cliente y todas las reservas del mismo carrito. Nunca falla el cobro
     * por esto — si no se encuentra nada, el pago sale igual que antes, con solo la referencia.
     *
     * @return array{name:string,email:string,items:string}
     */
    private function payer_context( \AmirBooking\Core\BookingResult $booking ): array {
        $empty = [ 'name' => '', 'email' => '', 'items' => '' ];
        global $wpdb;
        if ( ! $wpdb || empty( $booking->booking_id ) ) {
            return $empty;
        }
        try {
            $b = $wpdb->prefix . 'amir_bookings';
            $row = $wpdb->get_row( $wpdb->prepare(
                "SELECT customer_name, customer_email, cart_group_id FROM {$b} WHERE id = %d",
                (int) $booking->booking_id
            ) );
            if ( ! $row ) {
                return $empty;
            }
            $where = ! empty( $row->cart_group_id ) ? 'b.cart_group_id = %s' : 'b.id = %d';
            $arg   = ! empty( $row->cart_group_id ) ? $row->cart_group_id : (int) $booking->booking_id;
            $names = $wpdb->get_col( $wpdb->prepare(
                "SELECT COALESCE(NULLIF(t.name_en,''), t.name_es, NULLIF(r.name_en,''), r.name_es)
                   FROM {$b} b
              LEFT JOIN {$wpdb->prefix}amir_tours t ON t.id = b.tour_id
              LEFT JOIN {$wpdb->prefix}flow_rooms r ON r.id = b.room_id
                  WHERE {$where}
               ORDER BY b.id ASC",
                $arg
            ) );
            $names = array_values( array_unique( array_filter( array_map( 'trim', (array) $names ) ) ) );
            return [
                'name'  => trim( (string) $row->customer_name ),
                'email' => trim( (string) $row->customer_email ),
                'items' => mb_substr( implode( ' + ', $names ), 0, 450 ),
            ];
        } catch ( \Throwable $e ) {
            return $empty;
        }
    }

    // ── Webhook ───────────────────────────────────────────────────────────

    public function verify_webhook_signature( string $payload, array $headers ): bool {
        $secret     = get_option( 'amir_stripe_webhook_secret', '' );
        $sig_header = $headers['stripe-signature'] ?? '';

        if ( empty( $secret ) || empty( $sig_header ) ) {
            return false;
        }

        $parts = [];
        foreach ( explode( ',', $sig_header ) as $pair ) {
            $kv = explode( '=', $pair, 2 );
            if ( count( $kv ) === 2 ) {
                $parts[ $kv[0] ] = $kv[1];
            }
        }

        $timestamp = (int) ( $parts['t'] ?? 0 );
        $signature = $parts['v1'] ?? '';

        // Rechazar si el timestamp supera 300 s (previene replay attacks)
        if ( $timestamp === 0 || abs( time() - $timestamp ) > 300 ) {
            return false;
        }

        $signed_payload = "{$timestamp}.{$payload}";
        $expected       = hash_hmac( 'sha256', $signed_payload, $secret );

        return hash_equals( $expected, $signature );
    }

    public function parse_webhook_event( string $payload ): ?PaymentEvent {
        $event = json_decode( $payload, true );
        $type  = $event['type'] ?? '';
        $obj   = $event['data']['object'] ?? [];

        switch ( $type ) {
            case 'payment_intent.succeeded':
                return new PaymentEvent(
                    PaymentEvent::SUCCEEDED,
                    $obj['id'] ?? '',
                    $obj['latest_charge'] ?? '',
                    '',
                    $obj
                );

            case 'payment_intent.payment_failed':
                $reason = $obj['last_payment_error']['decline_code']
                    ?? $obj['last_payment_error']['code']
                    ?? $obj['last_payment_error']['message']
                    ?? 'unknown';
                return new PaymentEvent(
                    PaymentEvent::FAILED,
                    $obj['id'] ?? '',
                    '',
                    (string) $reason,
                    $obj
                );

            case 'charge.refunded':
                return new PaymentEvent(
                    PaymentEvent::REFUNDED,
                    $obj['payment_intent'] ?? '',
                    $obj['id'] ?? '',
                    '',
                    $obj
                );

            default:
                return null;
        }
    }

    // ── Verificación directa (confirm-payment desde el cliente) ───────────

    public function fetch_payment_status( string $reference ): ?PaymentStatusResult {
        $sk = $this->secret_key();
        if ( empty( $sk ) ) {
            return null;
        }

        $response = wp_remote_get( "https://api.stripe.com/v1/payment_intents/{$reference}", [
            'headers' => [
                'Authorization'  => 'Bearer ' . $sk,
                'Stripe-Version' => self::STRIPE_VERSION,
            ],
            'timeout' => 10,
        ] );

        if ( is_wp_error( $response ) ) {
            return null;
        }

        $body   = json_decode( wp_remote_retrieve_body( $response ), true );
        $status = $body['status'] ?? '';

        if ( $status === 'succeeded' ) {
            return new PaymentStatusResult( PaymentStatusResult::SUCCEEDED, $body['latest_charge'] ?? '' );
        }
        if ( in_array( $status, [ 'requires_payment_method', 'canceled' ], true ) ) {
            return new PaymentStatusResult( PaymentStatusResult::FAILED );
        }
        return $status ? new PaymentStatusResult( PaymentStatusResult::PENDING ) : null;
    }

    // ── Reembolsos ────────────────────────────────────────────────────────

    public function refund( string $charge_reference, float $amount_mxn ): bool {
        $sk = $this->secret_key();
        if ( empty( $sk ) || empty( $charge_reference ) ) {
            return false;
        }

        $response = wp_remote_post( 'https://api.stripe.com/v1/refunds', [
            'headers' => [
                'Authorization'  => 'Bearer ' . $sk,
                'Content-Type'   => 'application/x-www-form-urlencoded',
                'Stripe-Version' => self::STRIPE_VERSION,
            ],
            'body' => [
                'charge' => $charge_reference,
                'amount' => (int) round( $amount_mxn * 100 ),
            ],
            'timeout' => 30,
        ] );

        if ( is_wp_error( $response ) ) {
            return false;
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        return isset( $body['id'] ) && empty( $body['error'] );
    }

    // ── Helpers ───────────────────────────────────────────────────────────

    private function secret_key(): string {
        $mode = get_option( 'amir_stripe_mode', 'test' );
        return (string) get_option( "amir_stripe_sk_{$mode}", '' );
    }
}
