<?php
namespace AmirBooking\Api;

defined( 'ABSPATH' ) || exit;

/**
 * Endpoints REST de reservas.
 *
 * POST /wp-json/amir/v1/bookings           → Crear reserva pending
 * GET  /wp-json/amir/v1/bookings/{ref}     → Verificar reserva (QR, portal)
 * POST /wp-json/amir/v1/bookings/{ref}/cancel  → Cancelar reserva
 * POST /wp-json/amir/v1/bookings/stripe-webhook → Webhook Stripe (firmado)
 * POST /wp-json/amir/v1/bookings/quote     → Cotizar precio sin crear reserva
 */
class BookingController {

    private const NAMESPACE = 'amir/v1';

    public function register_routes(): void {

        register_rest_route( self::NAMESPACE, '/bookings', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [ $this, 'create_booking' ],
            'permission_callback' => '__return_true',
            'args'                => $this->create_args(),
        ] );

        register_rest_route( self::NAMESPACE, '/bookings/(?P<ref>[A-Z0-9\-]+)', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [ $this, 'get_booking' ],
            'permission_callback' => '__return_true',
        ] );

        register_rest_route( self::NAMESPACE, '/bookings/(?P<ref>[A-Z0-9\-]+)/cancel', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [ $this, 'cancel_booking' ],
            'permission_callback' => '__return_true',
        ] );

        register_rest_route( self::NAMESPACE, '/bookings/(?P<ref>[A-Z0-9\-]+)/request-cancel', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [ $this, 'request_cancellation' ],
            'permission_callback' => '__return_true',
        ] );

        register_rest_route( self::NAMESPACE, '/bookings/by-payment/(?P<pi_id>[a-zA-Z0-9_]+)', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [ $this, 'get_booking_by_payment' ],
            'permission_callback' => '__return_true',
        ] );

        register_rest_route( self::NAMESPACE, '/bookings/quote', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [ $this, 'get_quote' ],
            'permission_callback' => '__return_true',
        ] );

        // Solicitar una fecha distinta a la fija de un tour (amir_tours.fixed_date)
        // — ver BookingManager::create_date_request(). Sin gate de edición:
        // fecha fija es del widget clásico, disponible en cualquier edición.
        register_rest_route( self::NAMESPACE, '/tours/(?P<id>\d+)/request-date', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [ $this, 'request_date' ],
            'permission_callback' => '__return_true',
            'args'                => [
                'id'             => [ 'required' => true, 'type' => 'integer' ],
                'customer_name'  => [ 'required' => true, 'type' => 'string'  ],
                'customer_email' => [ 'required' => true, 'type' => 'string', 'format' => 'email' ],
                'date'           => [ 'required' => true, 'type' => 'string'  ],
            ],
        ] );

        register_rest_route( self::NAMESPACE, '/bookings/stripe-webhook', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [ $this, 'stripe_webhook' ],
            'permission_callback' => '__return_true',
        ] );

        register_rest_route( self::NAMESPACE, '/bookings/mercadopago-webhook', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [ $this, 'mercadopago_webhook' ],
            'permission_callback' => '__return_true',
        ] );

        // Polling desde StepPaymentMP mientras el cliente paga en la pestaña
        // de Mercado Pago — primero mira si el webhook ya confirmó, y si no
        // consulta activamente la API de MP como respaldo (útil en sandbox,
        // donde a veces el webhook no está configurado).
        register_rest_route( self::NAMESPACE, '/bookings/(?P<id>\d+)/confirm-mp', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [ $this, 'confirm_mp' ],
            'permission_callback' => '__return_true',
        ] );

        // Descarga del voucher PDF por referencia de reserva
        // (requiere el access_token del link, o el email del cliente)
        register_rest_route( self::NAMESPACE, '/bookings/(?P<ref>[A-Z0-9\-]+)/pdf', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [ $this, 'download_pdf' ],
            'permission_callback' => '__return_true',
            'args'                => [
                'ref'   => [ 'required' => true,  'type' => 'string' ],
                'token' => [ 'required' => false, 'type' => 'string' ],
                'email' => [ 'required' => false, 'type' => 'string', 'format' => 'email' ],
            ],
        ] );

        // Confirmación desde el cliente después de pago exitoso en Stripe
        register_rest_route( self::NAMESPACE, '/bookings/(?P<id>\d+)/confirm-payment', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [ $this, 'confirm_payment' ],
            'permission_callback' => '__return_true',
            'args'                => [
                'id'                => [ 'required' => true, 'type' => 'integer' ],
                'payment_intent_id' => [ 'required' => true, 'type' => 'string'  ],
            ],
        ] );

        // Iniciar (o reiniciar) el cobro de una reserva ya cargada sin pagar
        // (wishlist -> awaiting_payment, o un link de pago reenviado) — el
        // cliente recién arranca a pagar en este momento, así que acá es
        // donde arranca el cronómetro real de expiración de 'pending'.
        register_rest_route( self::NAMESPACE, '/bookings/(?P<ref>[A-Z0-9\-]+)/init-payment', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [ $this, 'init_payment' ],
            'permission_callback' => '__return_true',
        ] );

        // Cambio de estado manual desde el admin
        register_rest_route( self::NAMESPACE, '/bookings/(?P<id>\d+)/status', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [ $this, 'change_status' ],
            'permission_callback' => fn() => current_user_can( 'manage_options' ),
            'args'                => [
                'id'     => [ 'required' => true, 'type' => 'integer' ],
                'status' => [ 'required' => true, 'type' => 'string'  ],
            ],
        ] );
    }

    // ── POST /bookings ────────────────────────────────────────────────────

    public function create_booking( \WP_REST_Request $request ): \WP_REST_Response {
        if ( \AmirBooking\Core\RateLimiter::too_many_attempts( 'create_booking_' . \AmirBooking\Core\RateLimiter::client_ip() ) ) {
            return new \WP_REST_Response( [ 'error' => 'Demasiados intentos. Intenta de nuevo en unos minutos.' ], 429 );
        }

        $manager = new \AmirBooking\Core\BookingManager();

        $result = $manager->create_pending( [
            'tour_id'          => $request->get_param( 'tour_id' ),
            'schedule_id'      => $request->get_param( 'schedule_id' ),
            'date'             => $request->get_param( 'date' ),
            'adults'           => $request->get_param( 'adults' ),
            'children'         => $request->get_param( 'children' ) ?? 0,
            'babies'           => $request->get_param( 'babies' ) ?? 0,
            'customer_name'    => $request->get_param( 'customer_name' ),
            'customer_email'   => $request->get_param( 'customer_email' ),
            'customer_phone'   => $request->get_param( 'customer_phone' ) ?? '',
            'lang'             => $request->get_param( 'lang' ) ?? 'es',
            'partner_token'    => $request->get_param( 'partner_token' ) ?? '',
            'special_requests' => $request->get_param( 'special_requests' ) ?? '',
            'coupon_code'      => $request->get_param( 'coupon_code' ) ?? '',
            'addons'           => $this->sanitize_addons_param( $request->get_param( 'addons' ) ),
            'policy_accepted'  => (bool) $request->get_param( 'policy_accepted' ),
            'terms_accepted'   => (bool) $request->get_param( 'terms_accepted' ),
            // price_model='fixed_options' (pedido 2026-11-18) — id de la
            // opción elegida; ignorado por BookingManager para cualquier
            // otro modelo de precio.
            'option_id'        => $request->get_param( 'option_id' ) ?? 0,
            'source'           => 'direct',
        ] );

        if ( ! $result->success ) {
            return new \WP_REST_Response(
                [ 'success' => false, 'error' => $result->error ],
                422
            );
        }

        // Tour de proveedor en modo "cobro diferido" (§ 11.0 CONTRIBUTING.md)
        // — la reserva quedó esperando aprobación sin cobrar nada, no hay
        // pago que iniciar todavía. El widget muestra "solicitud enviada" en
        // vez de pasar al paso de pago.
        if ( ! $result->requires_payment ) {
            return new \WP_REST_Response( [
                'success'          => true,
                'booking_ref'      => $result->booking_ref,
                'booking_id'       => $result->booking_id,
                'total_mxn'        => $result->total_mxn,
                'requires_payment' => false,
                // Antes hardcodeado a 'pending_provider_approval' — no era
                // cierto para tours "solo a pedido" (en verdad
                // 'date_requested') ni para el caso nuevo de cupón 100%
                // (ver BookingManager::create_pending()), donde la reserva
                // ya quedó 'confirmed' de una. El frontend usa este campo
                // para decidir qué pantalla mostrar.
                'status'           => $result->status,
            ], 201 );
        }

        // Iniciar el cobro con la pasarela activa. Envuelto en try/catch:
        // un error inesperado acá (credenciales mal cargadas, respuesta rara
        // de la API de la pasarela, etc.) no debe tirar la reserva ya creada
        // a una pantalla blanca de WordPress — mejor un 500 con JSON legible
        // y logueado en Amir Booking → Log de pagos.
        $gateway = \AmirBooking\Payments\PaymentGatewayFactory::default_gateway();
        try {
            $payment = $gateway->create_payment( $result );
        } catch ( \Throwable $e ) {
            $this->cleanup_failed_booking( $result->booking_id );
            \AmirBooking\Payments\PaymentEventLogger::log(
                $result->booking_id, $gateway->id(), 'creation_failed', $e->getMessage()
            );
            error_log( sprintf( 'Amir Booking: excepción al crear el cobro (%s) — %s', $gateway->id(), $e->getMessage() ) );
            return new \WP_REST_Response(
                [ 'success' => false, 'error' => 'Error al inicializar el pago. Intenta de nuevo.' ],
                500
            );
        }

        if ( ! $payment->success ) {
            // Limpiar la reserva pending si la pasarela falla
            $this->cleanup_failed_booking( $result->booking_id );
            \AmirBooking\Payments\PaymentEventLogger::log(
                $result->booking_id, $gateway->id(), 'creation_failed', $payment->error
            );
            return new \WP_REST_Response(
                [ 'success' => false, 'error' => 'Error al inicializar el pago. Intenta de nuevo.' ],
                500
            );
        }

        // Guardar la referencia de pago en la reserva
        global $wpdb;
        $wpdb->update(
            "{$wpdb->prefix}amir_bookings",
            [
                'stripe_payment_intent' => $payment->reference, // compatibilidad hacia atrás
                'payment_gateway'       => $gateway->id(),
                'gateway_reference'     => $payment->reference,
            ],
            [ 'id' => $result->booking_id ],
            [ '%s', '%s', '%s' ],
            [ '%d' ]
        );

        \AmirBooking\Payments\PaymentEventLogger::log(
            $result->booking_id, $gateway->id(), 'created', '', [ 'reference' => $payment->reference ]
        );

        return new \WP_REST_Response( array_merge( [
            'success'     => true,
            'booking_ref' => $result->booking_ref,
            'booking_id'  => $result->booking_id,
            'total_mxn'   => $result->total_mxn,
            'gateway'     => $gateway->id(),
        ], $payment->client_payload ), 201 ); // client_secret (Stripe) u otro campo según la pasarela
    }

    // ── GET /bookings/{ref} ───────────────────────────────────────────────

    public function get_booking( \WP_REST_Request $request ): \WP_REST_Response {
        if ( \AmirBooking\Core\RateLimiter::too_many_attempts( 'get_booking_' . \AmirBooking\Core\RateLimiter::client_ip() ) ) {
            return new \WP_REST_Response( [ 'error' => 'Demasiados intentos. Intenta de nuevo en unos minutos.' ], 429 );
        }

        $ref     = strtoupper( sanitize_text_field( $request->get_param( 'ref' ) ) );
        $manager = new \AmirBooking\Core\BookingManager();
        $booking = $manager->get_booking_by_ref( $ref );

        if ( ! $booking ) {
            return new \WP_REST_Response( [ 'error' => 'Reserva no encontrada' ], 404 );
        }

        // El booking_ref es secuencial (AMIR-2026-00001, -00002…) y por lo
        // tanto adivinable — no alcanza como credencial. Se exige el
        // access_token del link de email/QR, o el email del cliente.
        $token = sanitize_text_field( $request->get_param( 'token' ) ?? '' );
        $email = sanitize_email( $request->get_param( 'email' ) ?? '' );
        if ( ! $manager->authorize_public_access( $booking, $token, $email ) ) {
            return new \WP_REST_Response( [ 'error' => 'Se requiere el token del link o el email de la reserva.' ], 403 );
        }

        return rest_ensure_response( $this->format_booking_public( $booking ) );
    }

    // ── POST /bookings/{ref}/init-payment ─────────────────────────────────
    // Reserva ya cargada (lista de interés convertida, o "cargar reserva +
    // link de pago" desde el admin) sin cobrar todavía. El cliente hace clic
    // en el link del email, llega acá, y RECIÉN ACÁ se genera el cobro real
    // con la pasarela — misma forma de respuesta que POST /bookings, para
    // que el frontend reutilice el mismo paso de pago (Stripe/Mercado Pago).

    public function init_payment( \WP_REST_Request $request ): \WP_REST_Response {
        if ( \AmirBooking\Core\RateLimiter::too_many_attempts( 'init_payment_' . \AmirBooking\Core\RateLimiter::client_ip() ) ) {
            return new \WP_REST_Response( [ 'error' => 'Demasiados intentos. Intenta de nuevo en unos minutos.' ], 429 );
        }

        $ref     = strtoupper( sanitize_text_field( $request->get_param( 'ref' ) ) );
        $manager = new \AmirBooking\Core\BookingManager();
        $booking = $manager->get_booking_by_ref( $ref );

        if ( ! $booking ) {
            return new \WP_REST_Response( [ 'error' => 'Reserva no encontrada' ], 404 );
        }

        $token = sanitize_text_field( $request->get_param( 'token' ) ?? '' );
        $email = sanitize_email( $request->get_param( 'email' ) ?? '' );
        if ( ! $manager->authorize_public_access( $booking, $token, $email ) ) {
            return new \WP_REST_Response( [ 'error' => 'Datos incorrectos' ], 403 );
        }

        // Depósito parcial ("Depósito parcial por tour") — una reserva YA
        // confirmada, con depósito cobrado y saldo pendiente, también puede
        // pasar por acá vía el link de "saldo restante" (distinto del link
        // normal de pago inicial, pero mismo endpoint — evita duplicar toda
        // la lógica de creación de PaymentIntent de más abajo).
        $is_balance_payment = $booking->status === 'confirmed'
            && ( $booking->item_type ?? 'tour' ) === 'tour'
            && (int) ( $booking->deposit_pct ?? 0 ) > 0
            && empty( $booking->balance_paid_at );

        if ( ! $is_balance_payment && ! in_array( $booking->status, [ 'awaiting_payment', 'pending' ], true ) ) {
            return new \WP_REST_Response( [ 'error' => 'Esta reserva no está esperando pago.' ], 422 );
        }

        // El saldo de un depósito es un cobro aparte (BookingCharges), con su
        // propia referencia: la de la reserva identifica el depósito ya cobrado.
        if ( $is_balance_payment ) {
            $charge  = \AmirBooking\Core\BookingCharges::balance_charge( $booking );
            $started = is_object( $charge ) ? \AmirBooking\Core\BookingCharges::start_payment( $charge ) : [ 'success' => false ];
            if ( empty( $started['success'] ) ) {
                return new \WP_REST_Response( [ 'success' => false, 'error' => 'Error al inicializar el pago. Intenta de nuevo.' ], 500 );
            }
            return new \WP_REST_Response( array_merge( [
                'success'         => true,
                'booking_ref'     => $booking->booking_ref,
                'booking_id'      => (int) $booking->id,
                'total_mxn'       => (float) $charge->amount_mxn,
                'balance_payment' => true,
                'gateway'         => $started['gateway'],
            ], $started['payload'] ), 200 );
        }

        // OJO: `payment_gateway` en la fila tiene DEFAULT 'stripe' a nivel de
        // columna (class-installer.php) — para una reserva que todavía NUNCA
        // tuvo un intento de cobro real (manual con "awaiting_payment", o
        // wishlist convertida), ese valor es el default de la tabla, no una
        // elección real de pasarela. Confiar en él ahí haría que el link de
        // pago siempre intente Stripe aunque el sitio tenga Mercado Pago como
        // pasarela activa (bug real: "Error al inicializar el pago" al pagar
        // una reserva manual en una instalación sin Stripe configurado).
        // `gateway_reference` solo se llena cuando ya hubo un intento de
        // cobro de verdad — recién ahí tiene sentido reusar la misma pasarela.
        $gateway = ! empty( $booking->gateway_reference )
            ? ( \AmirBooking\Payments\PaymentGatewayFactory::for_booking( $booking )
                ?? \AmirBooking\Payments\PaymentGatewayFactory::default_gateway() )
            : \AmirBooking\Payments\PaymentGatewayFactory::default_gateway();

        // Monto a cobrar: el saldo restante si es pago de saldo de depósito,
        // el total completo en cualquier otro caso (comportamiento de
        // siempre) — total_mxn de la fila NUNCA se toca, esto solo arma el
        // objeto que se le pasa a la pasarela para ESTE cobro puntual.
        $charge_now = (float) $booking->total_mxn;
        // Reserva con depósito parcial que todavía NO se cobró nada (pending/
        // awaiting_payment): el cobro inicial es solo el % de depósito, igual
        // que en create_pending() — antes este camino cobraba el TOTAL
        // completo (auditoría del flujo de pago rechazado, 2026-09-28: al
        // reintentar un pago fallido desde el link, el cliente terminaba
        // pagando de más que lo pactado).
        if ( ! $is_balance_payment && ( $booking->item_type ?? 'tour' ) === 'tour' && (int) ( $booking->deposit_pct ?? 0 ) > 0 ) {
            $charge_now = round( (float) $booking->total_mxn * (int) $booking->deposit_pct / 100, 2 );
        }
        $booking_result = new \AmirBooking\Core\BookingResult(
            true, (int) $booking->id, $booking->booking_ref, $charge_now
        );
        try {
            $payment = $gateway->create_payment( $booking_result );
        } catch ( \Throwable $e ) {
            \AmirBooking\Payments\PaymentEventLogger::log(
                (int) $booking->id, $gateway->id(), 'creation_failed', $e->getMessage()
            );
            error_log( sprintf( 'Amir Booking: excepción al crear el cobro (%s) — %s', $gateway->id(), $e->getMessage() ) );
            return new \WP_REST_Response(
                [ 'success' => false, 'error' => 'Error al inicializar el pago. Intenta de nuevo.' ],
                500
            );
        }

        if ( ! $payment->success ) {
            \AmirBooking\Payments\PaymentEventLogger::log(
                (int) $booking->id, $gateway->id(), 'creation_failed', $payment->error
            );
            return new \WP_REST_Response(
                [ 'success' => false, 'error' => 'Error al inicializar el pago. Intenta de nuevo.' ],
                500
            );
        }

        global $wpdb;
        $wpdb->update(
            "{$wpdb->prefix}amir_bookings",
            [
                'status'                => 'pending',
                'stripe_payment_intent' => $payment->reference,
                'payment_gateway'       => $gateway->id(),
                'gateway_reference'     => $payment->reference,
                // El cronómetro de expiración de 'pending' se cuenta desde
                // created_at — si no se reinicia acá, una reserva de wishlist
                // vieja quedaría "ya expirada" apenas pasa a pending.
                'created_at'            => current_time( 'mysql' ),
            ],
            [ 'id' => $booking->id ],
            [ '%s', '%s', '%s', '%s', '%s' ],
            [ '%d' ]
        );

        \AmirBooking\Payments\PaymentEventLogger::log(
            (int) $booking->id, $gateway->id(), 'created', '', [ 'reference' => $payment->reference ]
        );

        return new \WP_REST_Response( array_merge( [
            'success'         => true,
            'booking_ref'     => $booking->booking_ref,
            'booking_id'      => (int) $booking->id,
            'total_mxn'       => $charge_now,
            'balance_payment' => false,
            'gateway'         => $gateway->id(),
        ], $payment->client_payload ), 200 );
    }

    // ── POST /bookings/{ref}/request-cancel ───────────────────────────────
    // El cliente solicita cancelación → queda en estado cancellation_requested
    // El admin aprueba manualmente desde el panel

    public function request_cancellation( \WP_REST_Request $request ): \WP_REST_Response {
        if ( \AmirBooking\Core\RateLimiter::too_many_attempts( 'req_cancel_' . \AmirBooking\Core\RateLimiter::client_ip() ) ) {
            return new \WP_REST_Response( [ 'error' => 'Demasiados intentos. Intenta de nuevo en unos minutos.' ], 429 );
        }

        $ref     = strtoupper( sanitize_text_field( $request->get_param( 'ref' ) ) );
        $manager = new \AmirBooking\Core\BookingManager();
        $booking = $manager->get_booking_by_ref( $ref );

        if ( ! $booking ) {
            return new \WP_REST_Response( [ 'error' => 'Reserva no encontrada' ], 404 );
        }

        // Requiere el access_token — hallazgo de auditoría de seguridad,
        // 2026-09-24: esto CAMBIA estado (pide cancelar), a diferencia de
        // GET booking/PDF donde el fallback débil por email sigue siendo
        // aceptable (solo lectura). Un tercero que conozca el email del
        // cliente pero no su token no debería poder disparar esto.
        $token = sanitize_text_field( $request->get_param( 'token' ) ?? '' );
        $email = sanitize_email( $request->get_param( 'email' ) ?? '' );
        if ( ! $manager->authorize_public_access( $booking, $token, $email, require_token: true ) ) {
            return new \WP_REST_Response( [ 'error' => 'Datos incorrectos' ], 403 );
        }

        if ( ! in_array( $booking->status, ['pending','confirmed'], true ) ) {
            return new \WP_REST_Response( [ 'error' => 'Esta reserva no puede cancelarse' ], 422 );
        }

        global $wpdb;
        $wpdb->update(
            "{$wpdb->prefix}amir_bookings",
            // La hora del pedido es la que decide el tramo de reembolso,
            // aunque el operador lo apruebe días después.
            [ 'status' => 'cancellation_requested', 'cancellation_requested_at' => current_time( 'mysql' ) ],
            [ 'id' => (int)$booking->id ],
            [ '%s', '%s' ], [ '%d' ]
        );

        // Notificar al admin
        $wpdb->insert( "{$wpdb->prefix}amir_notifications", [
            'type'    => 'cancellation_request',
            'title'   => 'Solicitud de cancelación',
            'message' => sprintf('%s solicita cancelar la reserva %s (tour del %s)',
                $booking->customer_name, $booking->booking_ref, $booking->tour_date),
            'data'    => json_encode(['booking_id' => $booking->id]),
            'is_read' => 0,
        ], ['%s','%s','%s','%s','%d'] );

        $admin_email = get_option('amir_admin_email', get_option('admin_email'));
        if ($admin_email) {
            wp_mail(
                $admin_email,
                '[TourFlow] Solicitud de cancelación — ' . $booking->booking_ref,
                sprintf(
                    "%s (%s) solicita cancelar la reserva %s del %s.\n\nRevisar: %s",
                    $booking->customer_name, $booking->customer_email,
                    $booking->booking_ref, $booking->tour_date,
                    admin_url('admin.php?page=amir-bookings-list&action=view&id='.$booking->id)
                )
            );
        }

        return rest_ensure_response( [
            'success' => true,
            'message' => 'Tu solicitud de cancelación fue recibida. Te contactaremos en breve.',
        ] );
    }

    // ── POST /tours/{id}/request-date ────────────────────────────────────
    // Solicitar una fecha distinta a la fija de un tour de fecha fija.
    // Ver BookingManager::create_date_request().

    public function request_date( \WP_REST_Request $request ): \WP_REST_Response {
        if ( \AmirBooking\Core\RateLimiter::too_many_attempts( 'req_date_' . \AmirBooking\Core\RateLimiter::client_ip(), 10, 600 ) ) {
            return new \WP_REST_Response( [ 'error' => 'Demasiados intentos. Intenta de nuevo en unos minutos.' ], 429 );
        }

        $tour_id = (int) $request->get_param( 'id' );

        global $wpdb;
        $tour = $wpdb->get_row( $wpdb->prepare(
            "SELECT id, name_es, name_en, fixed_date FROM {$wpdb->prefix}amir_tours WHERE id = %d AND status = 'active'",
            $tour_id
        ) );

        if ( ! $tour ) {
            return new \WP_REST_Response( [ 'error' => 'Tour no encontrado' ], 404 );
        }
        if ( empty( $tour->fixed_date ) ) {
            return new \WP_REST_Response( [ 'error' => 'Este tour no tiene fecha fija — reserva directamente desde el calendario.' ], 422 );
        }

        $lang = \AmirBooking\Core\Languages::is_active( (string) $request->get_param( 'lang' ) )
            ? $request->get_param( 'lang' )
            : \AmirBooking\Core\Languages::default_lang();

        $manager = new \AmirBooking\Core\BookingManager();
        $result  = $manager->create_date_request( [
            'tour_id'          => $tour_id,
            'schedule_id'      => (int) ( $request->get_param( 'schedule_id' ) ?? 0 ),
            'date'             => $request->get_param( 'date' ),
            'adults'           => $request->get_param( 'adults' ) ?? 1,
            'children'         => $request->get_param( 'children' ) ?? 0,
            'babies'           => $request->get_param( 'babies' ) ?? 0,
            'customer_name'    => $request->get_param( 'customer_name' ),
            'customer_email'   => $request->get_param( 'customer_email' ),
            'customer_phone'   => $request->get_param( 'customer_phone' ) ?? '',
            'special_requests' => $request->get_param( 'special_requests' ) ?? '',
            'lang'             => $lang,
        ] );

        if ( ! $result->success ) {
            return new \WP_REST_Response( [ 'error' => $result->error ], 422 );
        }

        // La notificación interna + el email al admin y al cliente ya los
        // dispara create_date_request() vía el hook amir_booking_date_requested
        // (BookingManager, mismo camino que "solo a pedido") — antes acá se
        // armaba a mano solo el registro interno, duplicado con el del hook
        // y sin mandar ningún email. Ver CONTRIBUTING.md § 16.56.

        return rest_ensure_response( [
            'success'     => true,
            'booking_ref' => $result->booking_ref,
            'message'     => $lang === 'en'
                ? 'Your request was received — we\'ll email you a payment link if we can confirm that date.'
                : 'Tu solicitud fue recibida — si podemos confirmar esa fecha, te mandamos el link de pago por email.',
        ] );
    }

    // ── GET /bookings/by-payment/{pi_id} ─────────────────────────────────
    // Usado por el widget post-pago para obtener el booking_ref

    public function get_booking_by_payment( \WP_REST_Request $request ): \WP_REST_Response {
        if ( \AmirBooking\Core\RateLimiter::too_many_attempts( 'by_payment_' . \AmirBooking\Core\RateLimiter::client_ip() ) ) {
            return new \WP_REST_Response( [ 'error' => 'Demasiados intentos. Intenta de nuevo en unos minutos.' ], 429 );
        }

        $pi_id = sanitize_text_field( $request->get_param('pi_id') );

        global $wpdb;
        $booking = $wpdb->get_row( $wpdb->prepare(
            "SELECT booking_ref, status, tour_date FROM {$wpdb->prefix}amir_bookings
             WHERE stripe_payment_intent = %s",
            $pi_id
        ) );

        if ( ! $booking ) {
            return new \WP_REST_Response( [ 'error' => 'Not found' ], 404 );
        }

        return rest_ensure_response( [
            'booking_ref' => $booking->booking_ref,
            'status'      => $booking->status,
            'tour_date'   => $booking->tour_date,
        ] );
    }

    // ── POST /bookings/{ref}/cancel ───────────────────────────────────────

    public function cancel_booking( \WP_REST_Request $request ): \WP_REST_Response {
        if ( \AmirBooking\Core\RateLimiter::too_many_attempts( 'cancel_' . \AmirBooking\Core\RateLimiter::client_ip() ) ) {
            return new \WP_REST_Response( [ 'error' => 'Demasiados intentos. Intenta de nuevo en unos minutos.' ], 429 );
        }

        $ref     = strtoupper( sanitize_text_field( $request->get_param( 'ref' ) ) );
        $manager = new \AmirBooking\Core\BookingManager();
        $booking = $manager->get_booking_by_ref( $ref );

        if ( ! $booking ) {
            return new \WP_REST_Response( [ 'error' => 'Reserva no encontrada' ], 404 );
        }

        // Requiere el access_token (link de email/QR) — hallazgo de auditoría
        // de seguridad, 2026-09-24: cancelar una reserva es un efecto real y
        // no reversible por la víctima sin contactar soporte, y el email del
        // cliente (a diferencia del token de 256 bits) puede ser conocido/
        // adivinado por un tercero sin que pruebe controlar esa casilla — el
        // fallback débil por email queda solo para acciones de lectura (ver
        // reserva, descargar PDF).
        $token = sanitize_text_field( $request->get_param( 'token' ) ?? '' );
        $email = sanitize_email( $request->get_param( 'email' ) ?? '' );
        if ( ! $manager->authorize_public_access( $booking, $token, $email, require_token: true ) ) {
            return new \WP_REST_Response( [ 'error' => 'Datos incorrectos' ], 403 );
        }

        // Con una solicitud en revisión decide el operador (cancel() la
        // aceptaría, pero eso es para el panel).
        if ( $booking->status === 'cancellation_requested' ) {
            return new \WP_REST_Response( [ 'error' => 'Ya hay una solicitud de cancelación en revisión.' ], 422 );
        }

        $result = $manager->cancel( (int) $booking->id, 'client' );

        if ( ! $result->success ) {
            return new \WP_REST_Response( [ 'error' => $result->error ], 422 );
        }

        return rest_ensure_response( [
            'success'     => true,
            'message'     => $result->message,
            'refund_mxn'  => $result->total_mxn,
        ] );
    }

    // ── POST /bookings/quote ──────────────────────────────────────────────

    public function get_quote( \WP_REST_Request $request ): \WP_REST_Response {
        // Límite más alto que el default: el widget recotiza en vivo cada vez
        // que cambia gente/fecha/cupón/extras durante el checkout normal —
        // esto solo tiene que frenar el abuso (probar cupones a fuerza bruta),
        // no el uso interactivo legítimo.
        if ( \AmirBooking\Core\RateLimiter::too_many_attempts( 'get_quote_' . \AmirBooking\Core\RateLimiter::client_ip(), 60, 300 ) ) {
            return new \WP_REST_Response( [ 'error' => 'Demasiados intentos. Intenta de nuevo en unos minutos.' ], 429 );
        }

        $pricing = new \AmirBooking\Core\PricingEngine();

        $quote = $pricing->quote(
            (int) $request->get_param( 'tour_id' ),
            (int) $request->get_param( 'schedule_id' ),
            $request->get_param( 'date' ),
            (int) $request->get_param( 'adults' ),
            (int) ( $request->get_param( 'children' ) ?? 0 ),
            (int) ( $request->get_param( 'babies' ) ?? 0 ),
            sanitize_text_field( $request->get_param( 'coupon_code' ) ?? '' ),
            $this->sanitize_addons_param( $request->get_param( 'addons' ) ),
            sanitize_text_field( $request->get_param( 'lang' ) ?? 'es' ),
            (int) ( $request->get_param( 'option_id' ) ?? 0 )
        );

        if ( ! $quote->is_valid() ) {
            return new \WP_REST_Response( [ 'error' => $quote->error ], 422 );
        }

        return rest_ensure_response( $quote->to_array() );
    }

    // ── POST /bookings/stripe-webhook ─────────────────────────────────────

    // ── GET /bookings/{ref}/pdf ───────────────────────────────────────────

    public function download_pdf( \WP_REST_Request $request ): void {
        global $wpdb;

        if ( \AmirBooking\Core\RateLimiter::too_many_attempts( 'pdf_' . \AmirBooking\Core\RateLimiter::client_ip() ) ) {
            status_header( 429 );
            echo 'Demasiados intentos. Intenta de nuevo en unos minutos.';
            exit;
        }

        $ref = strtoupper( sanitize_text_field( $request->get_param( 'ref' ) ) );

        $booking = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}amir_bookings WHERE booking_ref = %s",
            $ref
        ) );

        if ( ! $booking ) {
            status_header( 404 );
            echo 'Reserva no encontrada.';
            exit;
        }

        // Autorizar por access_token (link de email/QR) o por email del cliente
        $token   = sanitize_text_field( $request->get_param( 'token' ) ?? '' );
        $email   = sanitize_email( $request->get_param( 'email' ) ?? '' );
        $manager = new \AmirBooking\Core\BookingManager();
        if ( ! $manager->authorize_public_access( $booking, $token, $email ) ) {
            status_header( 403 );
            echo 'Acceso no autorizado.';
            exit;
        }

        // Generar o recuperar el PDF/HTML del voucher
        $gen      = new \AmirBooking\Core\VoucherGenerator();
        $filepath = $gen->generate( (int) $booking->id );

        // Limpiar cualquier output previo de WordPress
        if ( ob_get_level() ) {
            ob_end_clean();
        }

        if ( $filepath && file_exists( $filepath ) ) {
            $ext  = pathinfo( $filepath, PATHINFO_EXTENSION );
            $mime = $ext === 'pdf' ? 'application/pdf' : 'text/html; charset=utf-8';
            $disp = $ext === 'pdf' ? 'attachment' : 'inline';

            header( 'Content-Type: ' . $mime );
            header( 'Content-Disposition: ' . $disp . '; filename="voucher-' . sanitize_file_name( $ref ) . '.' . $ext . '"' );
            header( 'Content-Length: ' . filesize( $filepath ) );
            header( 'Cache-Control: no-store' );
            readfile( $filepath );
        } else {
            // Último recurso: stream HTML inline directamente
            $html = $gen->get_voucher_html( (int) $booking->id );
            header( 'Content-Type: text/html; charset=utf-8' );
            header( 'Content-Disposition: inline; filename="voucher-' . sanitize_file_name( $ref ) . '.html"' );
            echo $html;
        }

        exit;
    }

    // ── POST /bookings/{id}/confirm-payment ───────────────────────────────
    // Llamado por el cliente después de pago exitoso en Stripe.
    // Verifica el PaymentIntent directamente con Stripe y confirma la reserva.

    public function confirm_payment( \WP_REST_Request $request ): \WP_REST_Response {
        if ( \AmirBooking\Core\RateLimiter::too_many_attempts( 'confirm_payment_' . \AmirBooking\Core\RateLimiter::client_ip() ) ) {
            return new \WP_REST_Response( [ 'error' => 'Demasiados intentos. Intenta de nuevo en unos minutos.' ], 429 );
        }

        global $wpdb;

        $booking_id = (int) $request->get_param( 'id' );
        $pi_id      = sanitize_text_field( $request->get_param( 'payment_intent_id' ) );

        if ( ! $pi_id ) {
            return new \WP_REST_Response( [ 'error' => 'payment_intent_id requerido' ], 400 );
        }

        // Buscar la reserva
        $booking = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}amir_bookings WHERE id = %d",
            $booking_id
        ) );

        if ( ! $booking ) {
            return new \WP_REST_Response( [ 'error' => 'Reserva no encontrada' ], 404 );
        }

        // ¿Es el pago de un cobro adicional (ej. el saldo) de esta reserva?
        $charge = \AmirBooking\Core\BookingCharges::by_reference( (string) $pi_id );
        if ( $charge && (int) $charge->booking_id === $booking_id ) {
            $state = \AmirBooking\Core\BookingCharges::verify( $charge );
            if ( $state !== 'paid' ) {
                return new \WP_REST_Response( [ 'error' => $state === 'unverifiable'
                    ? 'No se pudo verificar el pago. La confirmación llegará por email en breve.'
                    : 'Pago no completado' ], $state === 'unverifiable' ? 503 : 402 );
            }
            return new \WP_REST_Response( [ 'confirmed' => true, 'booking_ref' => $booking->booking_ref ], 200 );
        }

        // Si ya está confirmada, devolver el ref sin hacer nada
        if ( $booking->status === 'confirmed' ) {
            return new \WP_REST_Response( [
                'confirmed'   => true,
                'booking_ref' => $booking->booking_ref,
            ], 200 );
        }

        // El payment_intent_id debe ser el que se generó para ESTA reserva.
        // Sin este chequeo, un payment_intent legítimo y exitoso de OTRA
        // reserva (barata) podría reutilizarse para confirmar cualquier
        // reserva ajena sin pagarla — fetch_payment_status() solo confirma
        // que el pago existe y tuvo éxito, no de quién es. Fail-closed: si
        // la reserva todavía no tiene una referencia de pago guardada, no
        // hay forma de verificar que corresponde a esta reserva — no se
        // confirma (el webhook es la ruta autoritativa en ese caso).
        $known_reference = $booking->gateway_reference ?: $booking->stripe_payment_intent;
        if ( empty( $known_reference ) || ! hash_equals( $known_reference, $pi_id ) ) {
            // Registrado explícito: puede ser un bug del cliente (reintento
            // con datos viejos) o un intento real de confirmar una reserva
            // ajena con el payment_intent de otra — cualquiera de los dos
            // vale la pena poder auditar después (pedido del cliente
            // 2026-08-09: "el pago debe ser auditado minuciosamente").
            \AmirBooking\Payments\PaymentEventLogger::log(
                $booking_id, $booking->payment_gateway ?: 'stripe', 'confirm_check_reference_mismatch', $pi_id
            );
            return new \WP_REST_Response( [ 'error' => 'payment_intent_id no corresponde a esta reserva' ], 403 );
        }

        // Verificar el pago directamente contra la pasarela — nunca
        // confiar en que el cliente diga "ya pagué".
        $gateway = \AmirBooking\Payments\PaymentGatewayFactory::for_booking( $booking );

        if ( $gateway && $gateway->is_configured() ) {
            $status = $gateway->fetch_payment_status( $pi_id );

            if ( $status === null ) {
                // No se puede verificar — no confirmar; el webhook es la ruta
                // autoritativa. Registrado explícito: sin esto, un intento
                // real del cliente (que sí pagó, Stripe se lo confirmó a él)
                // no dejaba ningún rastro acá si la verificación fallaba —
                // el operador no tenía forma de saber que esto pasó sin
                // mirar el log crudo del servidor.
                \AmirBooking\Payments\PaymentEventLogger::log(
                    $booking_id, $gateway->id(), 'confirm_check_unverifiable', $pi_id
                );
                return new \WP_REST_Response( [
                    'error' => 'No se pudo verificar el pago. La confirmación llegará por email en breve.',
                ], 503 );
            }

            if ( $status->status !== \AmirBooking\Payments\PaymentStatusResult::SUCCEEDED ) {
                \AmirBooking\Payments\PaymentEventLogger::log( $booking_id, $gateway->id(), 'confirm_check_not_succeeded', $status->status );
                return new \WP_REST_Response( [ 'error' => 'Pago no completado' ], 402 );
            }

            $charge_id = $status->charge_reference;
        } else {
            // Sin credenciales configuradas: nunca confirmar el pago sin
            // verificarlo contra la pasarela. Un olvido de configuración en
            // producción no debe convertirse en "cualquiera confirma
            // cualquier reserva llamando este endpoint con datos inventados".
            // Solo se permite omitir la verificación con un override
            // explícito para desarrollo local, nunca por ausencia de config.
            $dev_override = defined( 'WP_DEBUG' ) && WP_DEBUG
                         && defined( 'AMIR_ALLOW_UNVERIFIED_PAYMENTS' ) && AMIR_ALLOW_UNVERIFIED_PAYMENTS;

            if ( ! $dev_override ) {
                \AmirBooking\Payments\PaymentEventLogger::log(
                    $booking_id, $booking->payment_gateway ?: 'stripe', 'confirm_check_gateway_unconfigured', $pi_id
                );
                return new \WP_REST_Response( [
                    'error' => 'La pasarela de pago no está configurada. No se puede confirmar el pago.',
                ], 503 );
            }

            $charge_id = $pi_id;
        }

        // Confirmar la reserva. El resultado de confirm() ya NO se ignora
        // (auditoría del flujo de pago rechazado, 2026-09-28): antes, si la
        // reserva no estaba en un estado confirmable (vencida, cancelada por
        // un intento fallido previo) igual se respondía "confirmed: true" y
        // el cliente veía "¡Reservado!" con el dinero ya cobrado y la reserva
        // cancelada. Se relee el estado real y se responde en consecuencia.
        $manager = new \AmirBooking\Core\BookingManager();
        $manager->confirm( $booking_id, $charge_id );

        $fresh = $manager->get_booking( $booking_id );
        if ( ! $fresh || ! in_array( $fresh->status, [ 'confirmed', 'pending_provider_approval' ], true ) ) {
            $refunded = $fresh && $fresh->status === 'cancelled_client' && (float) ( $fresh->refund_amount_mxn ?? 0 ) > 0;
            $en       = ( $booking->lang ?? 'es' ) === 'en';
            \AmirBooking\Payments\PaymentEventLogger::log(
                $booking_id, $gateway ? $gateway->id() : ( $booking->payment_gateway ?: 'stripe' ),
                'confirm_after_payment_failed', $fresh->status ?? 'missing'
            );
            if ( $refunded ) {
                return new \WP_REST_Response( [
                    'code'  => 'payment_expired_refunded',
                    'error' => $en
                        ? 'Your reservation expired before the payment was completed and the spot is no longer available. We have refunded your payment.'
                        : 'Tu reserva venció antes de completarse el pago y ya no hay cupo disponible. Te reembolsamos el pago.',
                ], 409 );
            }
            return new \WP_REST_Response( [
                'code'  => 'confirm_failed',
                'error' => $en
                    ? 'We received your payment but could not confirm the booking yet. Please contact us and we will sort it out.'
                    : 'Recibimos tu pago pero todavía no pudimos confirmar la reserva. Contactanos y lo resolvemos enseguida.',
            ], 409 );
        }

        \AmirBooking\Payments\PaymentEventLogger::log(
            $booking_id, $gateway ? $gateway->id() : ( $booking->payment_gateway ?: 'stripe' ), 'succeeded', '', [ 'charge_reference' => $charge_id ]
        );

        // Actualizar la referencia de pago si no estaba guardada
        if ( empty( $booking->stripe_payment_intent ) ) {
            $wpdb->update(
                "{$wpdb->prefix}amir_bookings",
                [ 'stripe_payment_intent' => $pi_id, 'gateway_reference' => $pi_id, 'gateway_charge_id' => $charge_id ],
                [ 'id' => $booking_id ]
            );
        }

        $updated = $wpdb->get_row( $wpdb->prepare(
            "SELECT booking_ref FROM {$wpdb->prefix}amir_bookings WHERE id = %d",
            $booking_id
        ) );

        return new \WP_REST_Response( [
            'confirmed'   => true,
            'booking_ref' => $updated->booking_ref ?? $booking->booking_ref,
        ], 200 );
    }

    // ── POST /bookings/{id}/status ────────────────────────────────────────
    // Cambio de estado manual desde el admin.

    public function change_status( \WP_REST_Request $request ): \WP_REST_Response {
        global $wpdb;

        $booking_id = (int) $request->get_param( 'id' );
        $new_status = sanitize_key( $request->get_param( 'status' ) );

        $allowed = [ 'confirmed', 'pending', 'cancelled_client', 'cancelled_weather',
                     'cancelled_min_pax', 'rescheduled', 'completed' ];

        if ( ! in_array( $new_status, $allowed, true ) ) {
            return new \WP_REST_Response( [ 'error' => 'Estado no válido' ], 400 );
        }

        $booking = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}amir_bookings WHERE id = %d",
            $booking_id
        ) );

        if ( ! $booking ) {
            return new \WP_REST_Response( [ 'error' => 'Reserva no encontrada' ], 404 );
        }

        // Si se confirma manualmente, usar el flujo completo (PDF + email)
        if ( $new_status === 'confirmed' && $booking->status === 'pending' ) {
            $manager = new \AmirBooking\Core\BookingManager();
            $manager->confirm( $booking_id, $booking->gateway_charge_id ?: ( $booking->stripe_charge_id ?? '' ) );
        } else {
            $wpdb->update(
                "{$wpdb->prefix}amir_bookings",
                [ 'status' => $new_status, 'updated_at' => current_time( 'mysql' ) ],
                [ 'id' => $booking_id ],
                [ '%s', '%s' ],
                [ '%d' ]
            );
        }

        return new \WP_REST_Response( [ 'updated' => true, 'status' => $new_status ], 200 );
    }

    public function stripe_webhook( \WP_REST_Request $request ): \WP_REST_Response {
        return $this->handle_gateway_webhook( new \AmirBooking\Payments\StripeGateway(), $request );
    }

    public function mercadopago_webhook( \WP_REST_Request $request ): \WP_REST_Response {
        return $this->handle_gateway_webhook( new \AmirBooking\Payments\MercadoPagoGateway(), $request );
    }

    // ── POST /bookings/{id}/confirm-mp ────────────────────────────────────

    public function confirm_mp( \WP_REST_Request $request ): \WP_REST_Response {
        if ( \AmirBooking\Core\RateLimiter::too_many_attempts( 'confirm_mp_' . \AmirBooking\Core\RateLimiter::client_ip(), 40, 300 ) ) {
            return new \WP_REST_Response( [ 'error' => 'Demasiados intentos. Intenta de nuevo en unos minutos.' ], 429 );
        }

        $booking_id = (int) $request->get_param( 'id' );
        $email      = sanitize_email( (string) $request->get_param( 'email' ) );
        $manager    = new \AmirBooking\Core\BookingManager();
        $booking    = $manager->get_booking( $booking_id );

        // El id es secuencial y adivinable — exigir el email del cliente
        // (ya lo tiene el widget en este paso) para no permitir enumerar
        // booking_ref/estado de reservas ajenas iterando ids al azar.
        if ( ! $booking || ! $manager->authorize_public_access( $booking, '', $email ) ) {
            return new \WP_REST_Response( [ 'error' => 'Reserva no encontrada' ], 404 );
        }

        if ( $booking->status === 'confirmed' ) {
            // Saldo de depósito pagado por Mercado Pago y todavía sin registrar.
            foreach ( \AmirBooking\Core\BookingCharges::for_booking( $booking_id ) as $charge ) {
                if ( $charge->status === 'pending' && $charge->payment_gateway === 'mercadopago' ) {
                    \AmirBooking\Core\BookingCharges::verify( $charge );
                }
            }
            return rest_ensure_response( [ 'confirmed' => true, 'booking_ref' => $booking->booking_ref ] );
        }

        if ( ! in_array( $booking->status, [ 'pending', 'payment_expired' ], true ) ) {
            return rest_ensure_response( [ 'confirmed' => false ] );
        }

        // El webhook todavía no llegó (o no está configurado, típico en
        // sandbox) — consultar directo contra la API de MP como respaldo.
        $gateway = \AmirBooking\Payments\PaymentGatewayFactory::for_booking( $booking );
        if ( $gateway && $gateway->is_configured() ) {
            $status = $gateway->fetch_payment_status( $booking->booking_ref );
            if ( $status && $status->status === \AmirBooking\Payments\PaymentStatusResult::SUCCEEDED ) {
                $manager->confirm( $booking_id, $status->charge_reference );
                // No asumir éxito: confirm() puede haber recuperado la reserva
                // vencida, o reembolsado el pago si ya no había cupo.
                $fresh = $manager->get_booking( $booking_id );
                $ok    = $fresh && in_array( $fresh->status, [ 'confirmed', 'pending_provider_approval' ], true );
                return rest_ensure_response( [
                    'confirmed'   => $ok,
                    'booking_ref' => $booking->booking_ref,
                    'refunded'    => $fresh && $fresh->status === 'cancelled_client' && (float) ( $fresh->refund_amount_mxn ?? 0 ) > 0,
                ] );
            }
        }

        return rest_ensure_response( [ 'confirmed' => false ] );
    }

    /**
     * Maneja el webhook de cualquier pasarela que implemente
     * PaymentGatewayInterface. Cada pasarela tiene su propia ruta REST
     * (ver register_routes()) pero comparten esta lógica: verificar firma,
     * traducir a PaymentEvent, y actuar según el tipo — el controlador no
     * conoce el formato específico de Stripe ni de Mercado Pago.
     */
    private function handle_gateway_webhook( \AmirBooking\Payments\PaymentGatewayInterface $gateway, \WP_REST_Request $request ): \WP_REST_Response {
        $payload = $request->get_body();

        // Se lee directo de $_SERVER (no de $request->get_headers()) para no
        // depender de cómo WP_REST_Request normaliza los nombres de header.
        $headers = [
            'stripe-signature' => $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '',
            'x-signature'      => $_SERVER['HTTP_X_SIGNATURE']      ?? '', // Mercado Pago
            'x-request-id'     => $_SERVER['HTTP_X_REQUEST_ID']     ?? '', // Mercado Pago
        ];

        if ( ! $gateway->verify_webhook_signature( $payload, $headers ) ) {
            return new \WP_REST_Response( [ 'error' => 'Invalid signature' ], 400 );
        }

        $event = $gateway->parse_webhook_event( $payload );
        if ( ! $event ) {
            return new \WP_REST_Response( [ 'received' => true ], 200 ); // tipo de evento que no nos interesa
        }

        // Cobros adicionales: tienen su propia referencia.
        $charge = \AmirBooking\Core\BookingCharges::by_reference( (string) $event->gateway_reference );
        if ( $charge ) {
            \AmirBooking\Payments\PaymentEventLogger::log(
                (int) $charge->booking_id, $gateway->id(), 'webhook_' . $event->type, $event->reason, $event->raw
            );
            if ( $event->type === \AmirBooking\Payments\PaymentEvent::SUCCEEDED ) {
                \AmirBooking\Core\BookingCharges::mark_paid( (int) $charge->id, (string) $event->charge_reference, $gateway->id() );
            }
            return new \WP_REST_Response( [ 'received' => true ], 200 );
        }

        global $wpdb;
        $booking = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}amir_bookings WHERE gateway_reference = %s OR stripe_payment_intent = %s",
            $event->gateway_reference, $event->gateway_reference
        ) );

        if ( ! $booking ) {
            return new \WP_REST_Response( [ 'received' => true ], 200 );
        }

        \AmirBooking\Payments\PaymentEventLogger::log(
            (int) $booking->id, $gateway->id(), 'webhook_' . $event->type, $event->reason, $event->raw
        );

        switch ( $event->type ) {
            case \AmirBooking\Payments\PaymentEvent::SUCCEEDED:
                // Carrito multi-ítem (solo Pro Max): TODAS sus reservas pagables
                // comparten esta referencia de pago, pero la consulta de arriba
                // devuelve una sola — confirmar solo esa dejaba el resto del
                // carrito cobrado y sin confirmar si el cliente cerraba la
                // pestaña antes de que su navegador llamara a /confirm-payment.
                if ( ! empty( $booking->cart_group_id ) && class_exists( '\TourFlow\Cart\CartController' ) ) {
                    \TourFlow\Cart\CartController::confirm_group( (string) $booking->cart_group_id, (string) $event->charge_reference );
                    break;
                }

                // 'payment_expired': pago que llega después de vencer la
                // reserva — confirm() lo recupera o lo reembolsa.
                if ( in_array( $booking->status, [ 'pending', 'payment_expired' ], true ) ) {
                    ( new \AmirBooking\Core\BookingManager() )->confirm( (int) $booking->id, $event->charge_reference );
                }
                break;

            case \AmirBooking\Payments\PaymentEvent::FAILED:
                // Un intento fallido (tarjeta rechazada, datos mal puestos)
                // NO cancela la reserva — auditoría del flujo de pago
                // rechazado, 2026-09-28. El PaymentIntent de Stripe sigue
                // siendo válido y el cliente reintenta con otra tarjeta en el
                // mismo formulario (Mercado Pago igual, dentro de la misma
                // preferencia); antes este webhook llegaba entre el intento
                // fallido y el reintento, marcaba la reserva 'cancelled_client',
                // y el pago exitoso posterior quedaba cobrado SIN reserva
                // (confirm() solo acepta pending/awaiting_payment). Si el
                // cliente abandona, el vencimiento normal (PendingExpiry)
                // libera el cupo — el intento fallido queda anotado y en el
                // Log de pagos con su motivo. record_payment_failure() abre
                // además el plazo de gracia y avisa al cliente por email.
                ( new \AmirBooking\Core\BookingManager() )->record_payment_failure( (int) $booking->id, (string) $event->reason );
                break;

            case \AmirBooking\Payments\PaymentEvent::REFUNDED:
                // Bug real de nombre encontrado 2026-08-18: este handler es
                // compartido por Stripe Y Mercado Pago (ver
                // stripe_webhook()/mercadopago_webhook() más abajo, los dos
                // llaman a handle_gateway_webhook()) pero el hook se llamaba
                // "amir_stripe_refund_completed" sin importar de cuál vino —
                // nombre engañoso para cualquier plugin satélite que quisiera
                // escucharlo. Hook nuevo, gateway-agnóstico, con el id de la
                // pasarela real como parámetro — el viejo se sigue disparando
                // también por compatibilidad (nadie lo escuchaba adentro del
                // plugin, pero un satélite externo ya instalado podría).
                do_action( 'amir_gateway_refund_completed', $gateway->id(), $event->raw, (int) $booking->id );
                do_action( 'amir_stripe_refund_completed', $event->raw );
                break;
        }

        return new \WP_REST_Response( [ 'received' => true ], 200 );
    }

    // ── Helpers ───────────────────────────────────────────────────────────

    private function format_booking_public( object $booking ): array {
        return [
            'booking_ref'   => $booking->booking_ref,
            'status'        => $booking->status,
            'tour_date'     => $booking->tour_date,
            'customer_name' => $booking->customer_name,
            'adults'        => (int) $booking->adults,
            'children'      => (int) $booking->children,
            'babies'        => (int) $booking->babies,
            'total_mxn'     => (float) $booking->total_mxn,
        ];
    }

    private function cleanup_failed_booking( int $booking_id ): void {
        global $wpdb;
        $wpdb->delete( "{$wpdb->prefix}amir_bookings", [ 'id' => $booking_id ], [ '%d' ] );
    }

    /**
     * Normaliza el parámetro `addons` (array de {id, qty} que manda el
     * cliente) a algo seguro para pasarle a PricingEngine::quote() — nunca
     * confía en precio/nombre del request, solo en id+qty; PricingEngine
     * revalida todo contra amir_addons antes de cobrar un centavo.
     */
    private function sanitize_addons_param( $raw ): array {
        if ( ! is_array( $raw ) ) {
            return [];
        }
        $out = [];
        foreach ( $raw as $item ) {
            if ( ! is_array( $item ) || empty( $item['id'] ) ) {
                continue;
            }
            $out[] = [
                'id'  => (int) $item['id'],
                'qty' => max( 0, (int) ( $item['qty'] ?? 0 ) ),
            ];
        }
        return $out;
    }

    private function create_args(): array {
        return [
            'tour_id'          => [ 'required' => true,  'type' => 'integer', 'minimum' => 1 ],
            'schedule_id'      => [ 'required' => false, 'type' => 'integer', 'minimum' => 0 ],
            'date'             => [ 'required' => true,  'type' => 'string',  'format' => 'date' ],
            'adults'           => [ 'required' => true,  'type' => 'integer', 'minimum' => 1, 'maximum' => 20 ],
            'children'         => [ 'required' => false, 'type' => 'integer', 'minimum' => 0, 'maximum' => 20 ],
            'babies'           => [ 'required' => false, 'type' => 'integer', 'minimum' => 0, 'maximum' => 10 ],
            'customer_name'    => [ 'required' => true,  'type' => 'string',  'minLength' => 2 ],
            'customer_email'   => [ 'required' => true,  'type' => 'string',  'format' => 'email' ],
            'customer_phone'   => [ 'required' => false, 'type' => 'string' ],
            'lang'             => [ 'required' => false, 'type' => 'string',  'enum' => \AmirBooking\Core\Languages::active() ],
            'partner_token'    => [ 'required' => false, 'type' => 'string' ],
            'special_requests' => [ 'required' => false, 'type' => 'string' ],
            'coupon_code'      => [ 'required' => false, 'type' => 'string' ],
            'policy_accepted'  => [ 'required' => false, 'type' => 'boolean' ],
            'terms_accepted'   => [ 'required' => false, 'type' => 'boolean' ],
            'addons'           => [ 'required' => false, 'type' => 'array' ],
            'option_id'        => [ 'required' => false, 'type' => 'integer', 'minimum' => 0 ],
        ];
    }
}
