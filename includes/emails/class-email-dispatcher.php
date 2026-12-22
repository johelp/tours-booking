<?php
namespace AmirBooking\Emails;

defined( 'ABSPATH' ) || exit;

/**
 * Despachador de emails.
 * Escucha los WP actions del plugin y despacha el email correcto.
 */
class EmailDispatcher {

    public function register(): void {
        add_action( 'amir_booking_confirmed',   [ $this, 'send_confirmation'   ], 10, 1 );
        add_action( 'amir_send_reminder_email', [ $this, 'send_reminder'       ], 10, 1 );
        add_action( 'amir_send_review_email',   [ $this, 'send_review_request' ], 10, 1 );
        add_action( 'amir_booking_cancelled',   [ $this, 'send_cancellation'   ], 10, 2 );
        add_action( 'amir_booking_extra_refunded', [ $this, 'send_extra_refunded' ], 10, 3 );
        add_action( 'amir_charge_paid',     [ $this, 'send_charge_paid'     ] );
        add_action( 'amir_charge_refunded', [ $this, 'send_charge_refunded' ], 10, 3 );
        add_action( 'amir_booking_rescheduled', [ $this, 'send_reschedule_notice' ], 10, 1 );

        // ── Marketplace de proveedores (§ 11 CONTRIBUTING.md) ──────────────
        // Al entrar a pending_provider_approval, dos emails: al proveedor
        // (con los links de aprobar/rechazar) y al cliente (aviso interino,
        // sin nombrar al proveedor — su pago ya se procesó).
        add_action( 'amir_booking_pending_provider_approval', [ $this, 'send_provider_notice' ], 10, 1 );
        add_action( 'amir_booking_pending_provider_approval', [ $this, 'send_provider_pending_notice' ], 10, 1 );
        add_action( 'amir_booking_pending_provider_approval', [ $this, 'notify_admin_provider_pending' ], 10, 1 );
        add_action( 'amir_send_provider_reminder_email', [ $this, 'send_provider_reminder' ], 10, 1 );

        // Tours "solo a pedido" (amir_tours.request_only) — solo aviso al
        // admin, sin email al cliente todavía (mismo criterio que
        // "solicitar fecha" en tours de fecha fija: no hay nada urgente que
        // decirle hasta que el operador apruebe y mande el link de pago).
        add_action( 'amir_booking_date_requested', [ $this, 'notify_admin_date_requested' ], 10, 1 );
        // Bug real reportado por el cliente (2026-08-14): el widget le
        // promete al cliente "te avisamos por email en cuanto la
        // revisemos", pero nada disparaba ese email — solo se notificaba
        // al admin. Mismo patrón que send_provider_pending_notice() para
        // el flujo de proveedores externos.
        add_action( 'amir_booking_date_requested', [ $this, 'notify_client_date_requested' ], 10, 1 );

        // Cobro diferido (§ 11.0 CONTRIBUTING.md): el proveedor aprobó una
        // reserva que todavía no se cobró — recién acá se manda el link de
        // pago real al cliente.
        add_action( 'amir_provider_awaiting_payment', [ $this, 'send_provider_awaiting_payment_link' ], 10, 1 );

        // "¿Cuándo ve el proveedor los datos del cliente?" = 'approval'
        // (2026-10, GUIA-CIRCUITO-PROVEEDORES-EXTERNOS.md) — el email inicial
        // (send_provider_notice) ya los ocultó; recién ahora, con la reserva
        // confirmada de verdad, se los mandamos aparte. Mismo hook que usa el
        // ledger de liquidación (class-plugin.php) — dispara exactamente
        // cuando el proveedor aprueba, en cualquiera de los dos modos de
        // cobro.
        add_action( 'amir_provider_booking_approved', [ $this, 'send_provider_client_details_reveal' ], 10, 1 );

        // Depósito parcial ("Depósito parcial por tour") — el cliente pagó
        // el saldo restante (link enviado aparte por el operador). Recibo
        // corto, no la confirmación completa (la reserva ya estaba confirmada).
        add_action( 'amir_booking_balance_paid', [ $this, 'notify_client_balance_paid' ], 10, 1 );

        // Pago rechazado (tarjeta mal cargada, fondos, rechazo del banco): la
        // reserva sigue reteniendo el cupo durante un plazo de gracia y el
        // cliente recibe un link para actualizar los datos y pagar — ver
        // BookingManager::record_payment_failure().
        add_action( 'amir_booking_payment_failed', [ $this, 'send_payment_failed_notice' ], 10, 1 );
    }

    public function notify_client_balance_paid( int $booking_id ): void {
        // get_booking_with_provider_context() en vez de get_booking_with_tour()
        // (bug real corregido 2026-10, mismo patrón que send_cancellation() más
        // abajo): el depósito parcial ya se soporta en habitaciones
        // (GUIA-CIRCUITO-PROVEEDORES-EXTERNOS.md) — con el JOIN interno
        // anterior, marcar el saldo cobrado de una habitación nunca avisaba
        // al cliente, sin ningún error visible.
        $booking = $this->get_booking_with_provider_context( $booking_id );
        if ( ! $booking ) {
            return;
        }
        ( new BalancePaidEmail( $booking ) )->send();
    }

    /**
     * Reserva de una reserva CONFIRMADA con depósito activo — el operador
     * quiere que el cliente pague el saldo restante online en vez de en
     * persona. Reusa el mismo mecanismo de link de pago (init_payment()
     * acepta este caso, ver class-booking-controller.php) y el mismo email
     * base que "link de pago" para reservas manuales, solo con otro texto.
     *
     * @return array{success:bool,error:string}
     */
    public function send_balance_payment_link_notice( object $booking ): array {
        // El link lleva a la página de pago del cobro del saldo, que funciona
        // también cuando el sitio público es un frontend externo.
        $charge = \AmirBooking\Core\BookingCharges::balance_charge( $booking );
        if ( is_object( $charge ) ) {
            $booking->charge_pay_url = \AmirBooking\Core\BookingCharges::pay_url( $charge );
        }
        $mailer  = new BalancePaymentLinkEmail( $booking );
        $success = $mailer->send();
        return [ 'success' => $success, 'error' => $success ? '' : $mailer->get_last_error() ];
    }

    /**
     * Aviso al cliente de que su pago fue rechazado, con el link para
     * actualizar los datos y el plazo hasta el que se le guarda el lugar.
     * Tours (JOIN con amir_tours) y también habitaciones/productos — esos
     * no tienen tour, así que se arma el nombre desde flow_rooms / la propia
     * reserva.
     */
    public function send_payment_failed_notice( int $booking_id ): void {
        global $wpdb;

        $booking = $this->get_booking_with_tour( $booking_id );
        if ( ! $booking ) {
            $booking = $wpdb->get_row( $wpdb->prepare(
                "SELECT b.*, r.name_es AS room_name_es, r.name_en AS room_name_en
                 FROM {$wpdb->prefix}amir_bookings b
                 LEFT JOIN {$wpdb->prefix}flow_rooms r ON r.id = b.room_id
                 WHERE b.id = %d",
                $booking_id
            ) );
            if ( ! $booking ) {
                return;
            }
            $en   = ( $booking->lang ?? 'es' ) === 'en';
            $name = $en
                ? ( $booking->room_name_en ?: $booking->room_name_es )
                : ( $booking->room_name_es ?: $booking->room_name_en );
            $booking->tour_name = $name ?: $booking->booking_ref;
        }

        ( new PaymentFailedEmail( $booking ) )->send();
    }

    public function send_provider_awaiting_payment_link( int $booking_id ): void {
        $booking = $this->get_booking_with_tour( $booking_id );
        if ( ! $booking ) {
            return;
        }
        $this->send_payment_link_notice( $booking );
    }

    // ── Marketplace de proveedores ─────────────────────────────────────────

    /**
     * @return array{success:bool,error:string}
     */
    public function send_provider_notice( int $booking_id ): array {
        $booking = $this->get_booking_with_provider_context( $booking_id );
        if ( ! $booking || empty( $booking->provider_email ) ) {
            return [ 'success' => false, 'error' => 'El proveedor no tiene email configurado.' ];
        }
        $mailer  = new ProviderNoticeEmail( $booking, $booking->provider_email );
        $success = $mailer->send();
        return [ 'success' => $success, 'error' => $success ? '' : $mailer->get_last_error() ];
    }

    /** Recordatorio a las 24h (cron) — mismo email, mismo token sin regenerar. */
    public function send_provider_reminder( int $booking_id ): void {
        $this->send_provider_notice( $booking_id );
    }

    /**
     * Revela los datos de contacto del cliente al proveedor recién cuando
     * confirma — solo corre si `amir_provider_reveal_client_at` = 'approval'
     * (2026-10, GUIA-CIRCUITO-PROVEEDORES-EXTERNOS.md). Con la opción
     * default ('request') el email inicial ya los mostró, así que mandar
     * esto de nuevo sería ruido — no hace nada en ese caso.
     */
    public function send_provider_client_details_reveal( int $booking_id ): void {
        if ( get_option( 'amir_provider_reveal_client_at', 'request' ) !== 'approval' ) {
            return;
        }
        $booking = $this->get_booking_with_provider_context( $booking_id );
        if ( ! $booking || empty( $booking->provider_email ) ) {
            return;
        }
        ( new ProviderClientDetailsEmail( $booking, $booking->provider_email ) )->send();
    }

    /** Aviso al cliente de que su pago ya se procesó y se está confirmando disponibilidad — sin nombrar al proveedor. */
    public function send_provider_pending_notice( int $booking_id ): void {
        $booking = $this->get_booking_with_provider_context( $booking_id );
        if ( ! $booking ) {
            return;
        }
        // Reserva de un carrito ya pagado (modo "inmediato"): el email del
        // carrito (CartConfirmationEmail, lo dispara CartController::confirm_group()
        // justo después) ya lista este ítem marcado como pendiente, con su
        // nombre, fecha y precio — mandar además este aviso genérico sería un
        // segundo mensaje sin más detalle. En modo "al aprobar" el hook corre al
        // CREAR la reserva, cuando cart_group_id todavía no está asignado, así
        // que ese caso sigue avisando acá como siempre.
        if ( ! empty( $booking->cart_group_id ) ) {
            return;
        }
        ( new ProviderPendingNoticeEmail( $booking ) )->send();
    }

    // ── Solicitud de fecha (tour "solo a pedido" o "solicitar otra fecha"
    // en tour de fecha fija) — aviso al CLIENTE de que se recibió, sin
    // cobrar todavía. notify_admin_date_requested() (arriba) ya avisaba al
    // operador; esto era lo que faltaba del otro lado. ───────────────────

    public function notify_client_date_requested( int $booking_id ): void {
        $booking = $this->get_booking_with_tour( $booking_id );
        if ( ! $booking ) {
            return;
        }
        ( new DateRequestedEmail( $booking ) )->send();
    }

    /**
     * Aviso al cliente cuando el operador rechaza su solicitud de fecha —
     * bug real reportado por el cliente (2026-08-14): rechazar no avisaba
     * nunca, el cliente se quedaba esperando sin saber que no iba a pasar
     * nada. Llamado directo desde BookingsPage::handle_detail_action()
     * (mismo criterio que send_payment_link_notice() para la aprobación),
     * no por hook — es una acción puntual del operador, no un evento del
     * ciclo de vida de la reserva. $booking->custom_email_note ya trae el
     * mensaje opcional que el operador escribió en el formulario de
     * rechazo (BookingsPage lo guarda ahí antes de llamar acá).
     *
     * @return array{success:bool,error:string}
     */
    public function send_date_request_rejected_notice( object $booking ): array {
        $mailer  = new DateRequestRejectedEmail( $booking );
        $success = $mailer->send();
        return [ 'success' => $success, 'error' => $success ? '' : $mailer->get_last_error() ];
    }

    // ── Lista de interés: link de pago real ───────────────────────────────
    // Se llama desde el admin (Lista de interés → "Publicar y notificar")
    // para cada reserva 'wishlist' de ese tour, una vez que pasa a
    // 'awaiting_payment'. $booking ya es una reserva real (booking_ref,
    // access_token, etc.) — el link de pago reutiliza verify_url() de
    // BaseEmail tal cual, sin armar nada a mano.

    /**
     * @return array{success:bool,error:string}
     */
    public function send_tour_opened_notice( object $booking ): array {
        $mailer  = new TourOpenedEmail( $booking );
        $success = $mailer->send();
        return [ 'success' => $success, 'error' => $success ? '' : $mailer->get_last_error() ];
    }

    /**
     * Reserva manual cargada por el operador sin cobrar todavía (Amir
     * Booking → Reservas → Nueva reserva manual → "El cliente todavía no
     * pagó") — mismo mecanismo de link de pago que wishlist, pero el
     * booking ya viene armado por BookingManager::create_manual() (con
     * tour_name resuelto vía get_booking_with_tour()), así que se recibe
     * el objeto directo en vez de un booking_id + action hook.
     */
    public function send_payment_link_notice( object $booking ): array {
        $mailer  = new PaymentLinkEmail( $booking );
        $success = $mailer->send();
        return [ 'success' => $success, 'error' => $success ? '' : $mailer->get_last_error() ];
    }

    // ── Reprogramación ────────────────────────────────────────────────────
    // Bug real encontrado probando en vivo: BookingManager::reschedule()
    // ya disparaba amir_booking_rescheduled, pero nada estaba enganchado a
    // ese hook — la reserva se reprogramaba en la base sin avisarle nunca
    // al cliente. Mismo patrón que send_confirmation()/send_cancellation().

    public function send_reschedule_notice( int $booking_id ): void {
        $booking = $this->get_booking_with_tour( $booking_id );
        if ( ! $booking ) {
            return;
        }
        $mailer = new RescheduleEmail( $booking );
        $mailer->send();
    }

    // ── Confirmación ──────────────────────────────────────────────────────

    public function send_confirmation( int $booking_id ): void {
        $booking = $this->get_booking_with_tour( $booking_id );
        if ( ! $booking ) {
            return;
        }

        // Reserva de un carrito multi-ítem (cart_group_id, § 16 CONTRIBUTING.md):
        // el cliente ya recibe el "voucher general" único con TODOS los ítems
        // del carrito (CartConfirmationEmail, disparado por flow_cart_confirmed)
        // — mandarle además esta confirmación individual por cada tour
        // duplicaba avisos para una sola compra (pedido del cliente 2026-08-04:
        // "si reservan varios tours o productos llegan varios email separados,
        // hacer que llegue la reserva toda junta").
        //
        // EXCEPCIÓN (bug real corregido 2026-10, GUIA-CIRCUITO-PROVEEDORES-
        // EXTERNOS.md § "carrito mixto"): un ítem que nació pending_provider_
        // approval SÍ tiene cart_group_id desde el carrito, pero se confirma
        // MÁS TARDE que el resto — cuando el proveedor aprueba, horas o días
        // después del checkout. El voucher general ya se mandó ANTES, sin
        // incluirlo (todavía estaba pendiente), así que suprimir también este
        // email dejaba al cliente sin NINGÚN aviso de que su reserva quedó
        // confirmada. `provider_responded_at` distingue los dos casos: si
        // está seteado, esta confirmación vino de provider_approve() (o del
        // pago tardío de un cobro diferido), no del checkout original del
        // carrito, y el cliente necesita enterarse igual.
        if ( empty( $booking->cart_group_id ) || ! empty( $booking->provider_responded_at ) ) {
            $mailer = new ConfirmationEmail( $booking );
            $mailer->send();
        }

        // Notificar también al admin — misma excepción que el email al
        // cliente de arriba: un carrito multi-ítem se avisa UNA sola vez,
        // consolidado, vía notify_admin_cart_confirmed() (enganchado a
        // flow_cart_confirmed, § CONTRIBUTING.md). Sin este guard, un
        // carrito de N ítems (tour+habitación+extra) mandaba N emails
        // "[Nueva reserva]" idénticos salvo por el ítem — pedido del
        // cliente 2026-11-19 tras notar el mismo ruido que ya se había
        // corregido del lado del cliente en v5.13.21.
        if ( empty( $booking->cart_group_id ) || ! empty( $booking->provider_responded_at ) ) {
            $this->notify_admin_new_booking( $booking );
        }
    }

    /**
     * Aviso único al admin por TODO un carrito confirmado (§ arriba) —
     * mismo criterio y misma consulta que
     * TourFlow\Cart\CartConfirmationEmail::send_for() (resuelve nombre de
     * tour/habitación por idioma), pero en texto plano, sin pasar por
     * BaseEmail/type_key() — este aviso es interno, nunca debe verse
     * afectado por una plantilla personalizada del operador
     * (tourflow-custom-emails). Colgado de flow_cart_confirmed, que ya
     * dispara una única vez por carrito vía el "único ganador" atómico de
     * CartController::claim_cart_email() — cero riesgo de duplicarse con
     * el email al cliente.
     */
    public function notify_admin_cart_confirmed( string $cart_group_id ): void {
        $admin_email = get_option( 'amir_admin_email', get_option( 'admin_email' ) );
        if ( ! $admin_email ) {
            return;
        }

        global $wpdb;
        $bookings = $wpdb->get_results( $wpdb->prepare(
            "SELECT b.*, t.name_es AS tour_name_es, t.name_en AS tour_name_en,
                    s.time_start, s.time_end,
                    r.name_es AS room_name_es, r.name_en AS room_name_en
             FROM {$wpdb->prefix}amir_bookings b
             LEFT JOIN {$wpdb->prefix}amir_tours t ON t.id = b.tour_id
             LEFT JOIN {$wpdb->prefix}amir_tour_schedules s ON s.id = b.schedule_id
             LEFT JOIN {$wpdb->prefix}flow_rooms r ON r.id = b.room_id
             WHERE b.cart_group_id = %s AND b.status IN ('confirmed','pending_provider_approval')
             ORDER BY b.item_type ASC, b.tour_date ASC",
            $cart_group_id
        ) );
        if ( empty( $bookings ) ) {
            return;
        }

        $primary = $bookings[0];
        $lines   = [];
        $total   = 0.0;
        foreach ( $bookings as $i => $b ) {
            if ( $b->item_type === 'room' ) {
                $name = $b->room_name_es ?: $b->room_name_en;
                $date = $b->tour_date . ' → ' . ( $b->check_out_date ?? '' );
            } elseif ( $b->item_type === 'product' ) {
                $name = (string) $wpdb->get_var( $wpdb->prepare(
                    "SELECT name_snapshot FROM {$wpdb->prefix}amir_booking_addons WHERE booking_id = %d LIMIT 1",
                    $b->id
                ) );
                $date = '—';
            } else {
                $name = $b->tour_name_es ?: $b->tour_name_en;
                $date = $b->tour_date . ( $b->time_start ? ' ' . $b->time_start : '' );
            }
            $pending = $b->status === 'pending_provider_approval' ? ' [PENDIENTE DE PROVEEDOR]' : '';
            $lines[] = sprintf(
                "%d. %s — %s — %s (%d pax) — %s%s",
                $i + 1,
                $name,
                $date,
                $b->booking_ref,
                (int) $b->adults + (int) $b->children + (int) $b->babies,
                \AmirBooking\Core\Currency::format( (float) $b->total_mxn ),
                $pending
            );
            $total += (float) $b->total_mxn;
        }

        $subject = sprintf(
            '[Nueva reserva] CARRITO %s — %s (%d ítems)',
            strtoupper( substr( $cart_group_id, 0, 8 ) ),
            $primary->customer_name,
            count( $bookings )
        );

        $body = sprintf(
            "Nueva reserva de carrito recibida (%d ítems):\n\n" .
            "Cliente: %s (%s)\n" .
            "Teléfono: %s\n\n" .
            "%s\n\n" .
            "Total: %s\n" .
            "Origen: %s\n\n" .
            "Ver en el panel: %s",
            count( $bookings ),
            $primary->customer_name,
            $primary->customer_email,
            $primary->customer_phone,
            implode( "\n", $lines ),
            \AmirBooking\Core\Currency::format( $total ),
            $primary->booking_source,
            admin_url( 'admin.php?page=amir-bookings-list' )
        );

        wp_mail( $admin_email, $subject, $body );
    }

    // ── Recordatorio pre-tour ─────────────────────────────────────────────

    public function send_reminder( object $booking ): void {
        $mailer = new ReminderEmail( $booking );
        $mailer->send();
    }

    // ── Solicitud de reseña ───────────────────────────────────────────────

    public function send_review_request( object $booking ): void {
        $mailer = new ReviewEmail( $booking );
        $mailer->send();
    }

    // ── Cancelación ───────────────────────────────────────────────────────

    /** Aviso al cliente: se anuló un extra y se le devuelve su importe. */
    public function send_extra_refunded( int $booking_id, int $booking_addon_id, float $amount ): void {
        if ( $amount <= 0 ) {
            return;
        }
        global $wpdb;
        $booking = $this->get_booking_with_provider_context( $booking_id );
        $extra   = $wpdb->get_var( $wpdb->prepare(
            "SELECT name_snapshot FROM {$wpdb->prefix}amir_booking_addons WHERE id = %d", $booking_addon_id
        ) );
        if ( $booking && $extra ) {
            ( new ExtraRefundedEmail( $booking, (string) $extra, $amount ) )->send();
        }
    }

    /** Link para pagar un cobro adicional. */
    public function send_charge_link( object $charge ): array {
        $booking = $this->get_booking_with_provider_context( (int) $charge->booking_id );
        if ( ! $booking ) {
            return [ 'success' => false, 'error' => 'Reserva no encontrada' ];
        }
        $mailer  = new ChargeLinkEmail( $booking, $charge );
        $success = $mailer->send();
        return [ 'success' => $success, 'error' => $success ? '' : $mailer->get_last_error() ];
    }

    /** Recibo al cliente y aviso al operador cuando se paga un cobro adicional. */
    public function send_charge_paid( int $charge_id ): void {
        global $wpdb;
        $charge  = \AmirBooking\Core\BookingCharges::get( $charge_id );
        $booking = $charge ? $this->get_booking_with_provider_context( (int) $charge->booking_id ) : null;
        if ( ! $booking ) {
            return;
        }
        ( new ChargePaidEmail( $booking, $charge ) )->send();

        $summary = sprintf( '%s pagó "%s" (%s)', $booking->booking_ref, $charge->concept, wp_strip_all_tags( \AmirBooking\Core\Currency::format( (float) $charge->amount_mxn ) ) );
        $wpdb->insert( "{$wpdb->prefix}amir_notifications", [
            'type' => 'charge_paid', 'title' => 'Cobro adicional pagado', 'message' => $summary,
            'data' => wp_json_encode( [ 'booking_id' => (int) $booking->id ] ), 'is_read' => 0,
        ], [ '%s', '%s', '%s', '%s', '%d' ] );
        $admin = get_option( 'amir_admin_email' );
        if ( $admin ) {
            wp_mail( $admin, '[TourFlow] Cobro adicional pagado — ' . $booking->booking_ref, $summary );
        }
    }

    public function send_charge_refunded( int $booking_id, int $charge_id, float $amount ): void {
        $charge  = \AmirBooking\Core\BookingCharges::get( $charge_id );
        $booking = $this->get_booking_with_provider_context( $booking_id );
        if ( $booking && $charge && $amount > 0 ) {
            ( new ExtraRefundedEmail( $booking, (string) $charge->concept, $amount ) )->send();
        }
    }

    public function send_cancellation( int $booking_id, string $reason_type ): void {
        // get_booking_with_provider_context() en vez de get_booking_with_tour()
        // — bug real corregido 2026-10 (GUIA-CIRCUITO-PROVEEDORES-EXTERNOS.md,
        // revisión pedida por el cliente sobre el carrito mixto). cancel()
        // dispara amir_booking_cancelled para CUALQUIER tipo de reserva —
        // tours, habitaciones y productos. Con el JOIN interno anterior, el
        // cliente nunca se enteraba de que su habitación de proveedor externo
        // fue rechazada/venció y se reembolsó: este listener simplemente no
        // encontraba la fila (tour_id es NULL en una reserva de habitación) y
        // salía sin avisar, sin ningún error visible. CancellationEmail no usa
        // ningún campo específico de tour (solo booking_ref/customer_name/
        // cancellation_policy_pct/provider_reject_reason, todos columnas
        // planas de amir_bookings), así que el fix es solo de resolución.
        $booking = $this->get_booking_with_provider_context( $booking_id );
        if ( ! $booking ) {
            return;
        }
        $mailer = new CancellationEmail( $booking, $reason_type );
        $mailer->send();
    }

    // ── Admin: nueva reserva ──────────────────────────────────────────────

    private function notify_admin_new_booking( object $booking ): void {
        $admin_email = get_option( 'amir_admin_email', get_option('admin_email') );
        if ( ! $admin_email ) {
            return;
        }

        $subject = sprintf( '[Nueva reserva] %s — %s el %s',
            $booking->booking_ref,
            $booking->customer_name,
            $booking->tour_date
        );

        $body = sprintf(
            "Nueva reserva recibida:\n\n" .
            "Referencia: %s\n" .
            "Tour: %s\n" .
            "Fecha: %s\n" .
            "Hora: %s\n" .
            "Cliente: %s (%s)\n" .
            "Teléfono: %s\n" .
            "Adultos: %d | Niños: %d | Bebés: %d\n" .
            "Total: %s\n" .
            "Origen: %s\n\n" .
            "Ver en el panel: %s",
            $booking->booking_ref,
            $booking->tour_name,
            $booking->tour_date,
            $booking->time_start ?? '',
            $booking->customer_name,
            $booking->customer_email,
            $booking->customer_phone,
            $booking->adults,
            $booking->children,
            $booking->babies,
            \AmirBooking\Core\Currency::format( (float) $booking->total_mxn ),
            $booking->booking_source,
            admin_url( 'admin.php?page=amir-bookings-list' )
        );

        wp_mail( $admin_email, $subject, $body );
    }

    /**
     * Aviso al admin de que salió un pedido de aprobación a un proveedor
     * externo (marketplace, § 11 CONTRIBUTING.md) — pedido del cliente
     * 2026-07-30: hasta ahora solo se enteraba de estas ventas cuando el
     * proveedor terminaba de aprobar (recién ahí dispara send_confirmation()
     * → notify_admin_new_booking() de arriba). Con esto se entera apenas se
     * generó la venta, no 24-48h después.
     */
    public function notify_admin_provider_pending( int $booking_id ): void {
        $admin_email = get_option( 'amir_admin_email', get_option( 'admin_email' ) );
        if ( ! $admin_email ) {
            return;
        }

        $booking = $this->get_booking_with_provider_context( $booking_id );
        if ( ! $booking ) {
            return;
        }

        $subject = sprintf(
            '[Proveedor: esperando aprobación] %s — %s el %s',
            $booking->booking_ref,
            $booking->customer_name,
            $booking->tour_date
        );

        $body = sprintf(
            "Nueva venta de un tour de proveedor externo — ya se cobró, esperando que %s apruebe o rechace:\n\n" .
            "Referencia: %s\n" .
            "Tour: %s\n" .
            "Proveedor: %s (%s)\n" .
            "Fecha: %s\n" .
            "Cliente: %s (%s)\n" .
            "Adultos: %d | Niños: %d | Bebés: %d\n" .
            "Total cobrado al cliente: %s\n\n" .
            "El proveedor tiene %d horas para responder antes de la cancelación automática con reembolso — ver el detalle y el estado en el panel: %s",
            $booking->provider_business_name ?: 'proveedor sin nombre cargado',
            $booking->booking_ref,
            $booking->tour_name,
            $booking->provider_business_name ?: '—',
            $booking->provider_email ?: 'sin email cargado',
            $booking->tour_date,
            $booking->customer_name,
            $booking->customer_email,
            $booking->adults,
            $booking->children,
            $booking->babies,
            \AmirBooking\Core\Currency::format( (float) $booking->total_mxn ),
            (int) get_option( 'amir_provider_response_hours', 48 ),
            admin_url( 'admin.php?page=amir-bookings-list&action=view&id=' . $booking_id )
        );

        wp_mail( $admin_email, $subject, $body );
    }

    /**
     * Tours "solo a pedido" (amir_tours.request_only) — aviso al admin de
     * que hay una solicitud nueva para revisar en Reservas. Notificación
     * en campana + email, mismo criterio que
     * WishlistController::maybe_notify_threshold_reached().
     */
    public function notify_admin_date_requested( int $booking_id ): void {
        $booking = $this->get_booking_with_tour( $booking_id );
        if ( ! $booking ) {
            return;
        }

        global $wpdb;
        $wpdb->insert( "{$wpdb->prefix}amir_notifications", [
            'type'    => 'date_request',
            'title'   => 'Solicitud de fecha',
            'message' => sprintf(
                '%s solicitó "%s" para el %s. Revisa Reservas para aprobar o rechazar.',
                $booking->customer_name, $booking->tour_name, $booking->tour_date
            ),
            'data'    => json_encode( [ 'booking_id' => $booking_id ] ),
            'is_read' => 0,
        ], [ '%s', '%s', '%s', '%s', '%d' ] );

        $admin_email = get_option( 'amir_admin_email', get_option( 'admin_email' ) );
        if ( ! $admin_email ) {
            return;
        }

        wp_mail(
            $admin_email,
            '[TourFlow] Solicitud de fecha — ' . $booking->booking_ref,
            sprintf(
                "%s (%s) solicitó \"%s\" para el %s — sin cobrar todavía.\n\n" .
                "Adultos: %d | Niños: %d | Bebés: %d\nTotal a cobrar si aprobás: %s\n\n" .
                "Revisar y aprobar/rechazar: %s",
                $booking->customer_name, $booking->customer_email, $booking->tour_name, $booking->tour_date,
                $booking->adults, $booking->children, $booking->babies,
                \AmirBooking\Core\Currency::format( (float) $booking->total_mxn ),
                admin_url( 'admin.php?page=amir-bookings-list&action=view&id=' . $booking_id )
            )
        );
    }

    // ── Helper ────────────────────────────────────────────────────────────

    /** Público porque BookingManager::create_manual() también lo necesita
     * para armar el email de link de pago con el nombre del tour ya resuelto. */
    public function get_booking_with_tour( int $booking_id ): ?object {
        global $wpdb;
        // LEFT JOIN para que reservas sin schedule_id (=0) también se incluyan
        $booking = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT b.*,
                        t.name_es, t.name_en,
                        t.meeting_point_es, t.meeting_point_en,
                        t.meeting_lat, t.meeting_lng,
                        t.gallery_images,
                        t.provider_id,
                        p.business_name AS provider_business_name,
                        p.contact_name  AS provider_contact_name,
                        p.email         AS provider_email,
                        s.time_start, s.time_end, s.label_es, s.label_en
                 FROM {$wpdb->prefix}amir_bookings b
                 JOIN {$wpdb->prefix}amir_tours t ON t.id = b.tour_id
                 LEFT JOIN {$wpdb->prefix}amir_providers p ON p.id = t.provider_id
                 LEFT JOIN {$wpdb->prefix}amir_tour_schedules s ON s.id = b.schedule_id
                 WHERE b.id = %d",
                $booking_id
            )
        );

        if ( $booking ) {
            // El nombre del tour en el idioma de la reserva — antes se
            // resolvía en SQL con un CASE WHEN que solo conocía es/en.
            $booking->tour_name = \AmirBooking\Core\Languages::tour_field( $booking, 'name', $booking->lang ?? 'es' );
        }

        return $booking;
    }

    /**
     * Mismo propósito que get_booking_with_tour() pero para los 3 emails del
     * circuito de aprobación de proveedor (send_provider_notice/
     * send_provider_pending_notice/send_provider_reminder) — esos SÍ tienen
     * que funcionar para una reserva de habitación. get_booking_with_tour()
     * usa un INNER JOIN contra amir_tours: para una reserva con tour_id NULL
     * (item_type='room') esa query no devuelve NADA, así que esos 3 métodos
     * fallaban en silencio — el proveedor de una habitación nunca recibía el
     * aviso, sin ningún error visible en ningún lado (2026-10,
     * GUIA-CIRCUITO-PROVEEDORES-EXTERNOS.md).
     */
    public function get_booking_with_provider_context( int $booking_id ): ?object {
        global $wpdb;

        $item_type = $wpdb->get_var( $wpdb->prepare(
            "SELECT item_type FROM {$wpdb->prefix}amir_bookings WHERE id = %d", $booking_id
        ) );

        if ( $item_type !== 'room' ) {
            $booking = $this->get_booking_with_tour( $booking_id );
            if ( $booking ) {
                return $booking;
            }
            // Ni tour_id ni room_id resuelven (item_type='product', o
            // cualquier tipo futuro sin su propio JOIN acá) — se usó
            // send_cancellation() como motivo real para agregar esto: un
            // producto digital también puede cancelarse, y antes de este
            // fallback el cliente no recibía ningún aviso. Sin tour_name real
            // (no hay de dónde sacarlo), pero la reserva existe y los emails
            // que no dependen de ese campo (CancellationEmail) funcionan igual.
            $booking = $wpdb->get_row( $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}amir_bookings WHERE id = %d", $booking_id
            ) );
            if ( $booking ) {
                $booking->tour_name = $booking->booking_ref;
            }
            return $booking;
        }

        $booking = $wpdb->get_row( $wpdb->prepare(
            "SELECT b.*,
                    r.name_es, r.name_en, r.content_i18n,
                    r.provider_id,
                    p.business_name AS provider_business_name,
                    p.contact_name  AS provider_contact_name,
                    p.email         AS provider_email
             FROM {$wpdb->prefix}amir_bookings b
             JOIN {$wpdb->prefix}flow_rooms r ON r.id = b.room_id
             LEFT JOIN {$wpdb->prefix}amir_providers p ON p.id = r.provider_id
             WHERE b.id = %d",
            $booking_id
        ) );

        if ( $booking ) {
            // Mismo nombre de propiedad que usa get_booking_with_tour() —
            // ProviderNoticeEmail/ProviderPendingNoticeEmail leen $b->tour_name
            // sin importar si la reserva es de tour o de habitación.
            $booking->tour_name = \AmirBooking\Core\Languages::tour_field( $booking, 'name', $booking->lang ?? 'es' );
        }

        return $booking;
    }
}

// ── Base Email ────────────────────────────────────────────────────────────────

abstract class BaseEmail {

    protected object $booking;
    protected string $lang;
    /** Destinatario alternativo al cliente (ej. el proveedor externo del marketplace) — null = customer_email de siempre. */
    protected ?string $to_override = null;
    private string $last_error = '';

    public function __construct( object $booking, ?string $to_override = null ) {
        $this->booking     = $booking;
        $this->lang        = $booking->lang ?? 'es';
        $this->to_override = $to_override;
    }

    abstract protected function get_subject(): string;
    abstract protected function get_body_content(): string;

    public function send(): bool {
        add_filter( 'wp_mail_content_type', [ $this, 'set_html' ] );

        $to = $this->to_override ?? $this->booking->customer_email;

        // Todo el contenido se arma dentro de run_in(): __()/_e() traducen
        // al idioma de LA RESERVA (no al locale del sitio) mientras dure el callback.
        $result = \AmirBooking\Core\Languages::run_in( $this->lang, function() use ( $to ) {
            // Punto de extensión único para plugins satélite que necesiten
            // reemplazar la plantilla COMPLETA de un tipo de email (no solo
            // el bloque HTML de marca que ya ofrece custom_html_block) —
            // pedido del cliente 2026-11-16. Aditivo y agnóstico de tipo: el
            // default es el HTML que ya se arma siempre, así que ningún
            // sitio sin satélite nota la diferencia. Vive acá (BaseEmail),
            // no en ConfirmationEmail, para que cubra los ~15 tipos de
            // email sin otro cambio de núcleo si el satélite suma soporte
            // para más adelante.
            $html = apply_filters(
                'amir_email_render_html',
                $this->wrap_template( $this->get_body_content() ),
                $this->booking,
                static::type_key(),
                $this
            );

            return wp_mail( $to, $this->get_subject(), $html );
        } );

        remove_filter( 'wp_mail_content_type', [ $this, 'set_html' ] );

        // Log si falla
        if ( ! $result ) {
            $this->last_error = '';
            if ( isset( $GLOBALS['phpmailer'] ) && $GLOBALS['phpmailer']->ErrorInfo ) {
                $this->last_error = $GLOBALS['phpmailer']->ErrorInfo;
            }
            error_log( sprintf(
                'Amir Booking: wp_mail falló para %s — Asunto: %s — Error: %s',
                $to,
                $this->get_subject(),
                $this->last_error
            ) );
        }

        return $result;
    }

    /** Detalle del error si send() devolvió false — vacío si nunca falló. */
    public function get_last_error(): string {
        return $this->last_error;
    }

    public function set_html(): string {
        return 'text/html';
    }

    // ── Textos editables (TourFlow → ✉️ Emails → Editar textos) ────────────
    // Reemplaza la dependencia de __()/.mo para el contenido de cada email:
    // 'en' nunca tuvo amir-booking-en_US.mo compilado, así que todo lo que
    // pasaba por __() con msgid en español se mostraba en español incluso
    // en mails con lang='en' — bug real reportado por el cliente. Ahora cada
    // texto tiene un default es/en hardcodeado en la propia clase (sin
    // depender de gettext) y puede overridearse desde el admin, guardado por
    // EmailTexts en wp_options.

    /** Clave de tipo para EmailTexts — cada subclase la redefine. */
    protected function type_key(): string {
        return '';
    }

    /**
     * Traduce el 'label' de un campo de text_fields() según el idioma de
     * ADMIN del usuario logueado (no el de la reserva/email en sí — eso lo
     * gobierna $this->lang, algo completamente aparte). Solo afecta el
     * nombre del campo que ve el operador en TourFlow → ✉️ Emails → Editar
     * textos, nunca el contenido real que recibe el cliente.
     */
    protected static function field_label( string $es, string $en ): string {
        return strpos( get_user_locale(), 'en' ) === 0 ? $en : $es;
    }

    /**
     * Catálogo de textos editables de esta clase: clave => ['label'=>..,
     * 'es'=>default, 'en'=>default]. Lo usan tanto text() (fallback) como la
     * pantalla de edición de TourFlow → ✉️ Emails.
     */
    public static function text_fields(): array {
        return [];
    }

    /**
     * Texto editable — busca un override guardado para $this->lang; si no
     * hay, usa el default de text_fields() en español o inglés (nunca cae al
     * español para un idioma que no sea 'es'). $vars reemplaza {placeholder}
     * en el resultado, sin volver a escapar — el caller ya debe pasar
     * valores dinámicos escapados si van dentro de HTML.
     */
    protected function text( string $key, array $vars = [] ): string {
        $fields = static::text_fields();
        $def_es = $fields[ $key ]['es'] ?? '';
        $def_en = $fields[ $key ]['en'] ?? $def_es;

        $override = static::type_key() !== ''
            ? EmailTexts::get_override( static::type_key(), $key, $this->lang )
            : null;
        $tpl = $override ?? ( $this->lang === 'es' ? $def_es : $def_en );

        foreach ( $vars as $k => $v ) {
            $tpl = str_replace( '{' . $k . '}', (string) $v, $tpl );
        }
        return $tpl;
    }

    // ── HTML wrapper ──────────────────────────────────────────────────────

    protected function wrap_template( string $content ): string {
        $logo_url     = get_option( 'amir_brand_logo_url', '' );
        $logo         = $logo_url ?: ( AMIR_PLUGIN_URL . 'assets/images/logo-email.png' );
        $color        = get_option( 'amir_brand_color', '#1D9E75' );
        $color_dark   = $this->darken_color( $color );
        $color_light  = $this->lighten_color( $color );
        $company_name = get_option( 'amir_company_name', 'TourFlow' );
        $wa           = get_option( 'amir_wa_phone', '' );
        $year         = date( 'Y' );
        // Eslogan configurable (Personalización → Eslogan) en vez de la
        // ubicación hardcodeada de Amir Adventours que había acá antes —
        // aparecía en el footer de TODOS los emails de CUALQUIER
        // instalación, sin importar dónde opere el cliente (bug real
        // reportado 2026-08-05). Sin tagline configurado, el footer no
        // inventa una ubicación — solo muestra el nombre de la empresa.
        $tagline_opt  = get_option( $this->lang === 'en' ? 'amir_company_tagline_en' : 'amir_company_tagline_es', '' );
        $footer_tag   = $tagline_opt ? ' &nbsp;·&nbsp; ' . esc_html( $tagline_opt ) : '';

        // Bug real reportado por el cliente (2026-08-14): el link "Tours" del
        // footer, en cualquier idioma que no fuera el base, apuntaba solo a
        // "/{lang}/" (ej. "/en") en vez de "/{lang}/tours/" — asumía que
        // Polylang/WPML sirven cada idioma bajo ese prefijo, lo cual no es
        // necesariamente cierto para todas las instalaciones (no todas usan
        // Polylang/WPML), y ni siquiera agregaba "tours/" al final. En vez de
        // adivinar la URL correcta por instalación, se quita el link — el
        // footer se queda solo con WhatsApp (si está configurado).
        // Sin número configurado (instalación nueva sin amir_wa_phone cargado
        // en Configuración), no mostrar un link roto — antes esto caía en un
        // número de WhatsApp real hardcodeado (el de Amir Adventours), lo que
        // filtraba mensajes de clientes de OTRAS instalaciones a ese número.
        $footer_links = $wa ? '<a href="https://wa.me/' . esc_attr( $wa ) . '">WhatsApp</a>' : '';

        return '<!DOCTYPE html><html lang="' . $this->lang . '">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>' . esc_html( $this->get_subject() ) . '</title>
  <style>
    body { margin:0; padding:0; background:#f0f9f5; font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif; color:#1a2e24; }
    .wrap { max-width:560px; margin:0 auto; }
    .header { background:' . esc_attr($color) . '; padding:24px 32px; text-align:center; }
    .header img { height:48px; }
    .body { background:#ffffff; padding:32px 32px 24px; }
    .footer { background:' . esc_attr($color_light) . '; padding:20px 32px; text-align:center; font-size:12px; color:#5a7068; }
    .footer a { color:' . esc_attr($color_dark) . '; text-decoration:none; }
    h1 { font-size:22px; font-weight:800; margin:0 0 8px; }
    p  { font-size:15px; line-height:1.6; color:#3d3d3a; margin:0 0 14px; }
    .ref-box { background:' . esc_attr($color_light) . '; border-radius:10px; padding:16px 20px; text-align:center; margin:20px 0; }
    .ref-label { font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.5px; color:' . esc_attr($color_dark) . '; }
    .ref-value { font-size:28px; font-weight:800; color:' . esc_attr($color_dark) . '; letter-spacing:2px; margin-top:4px; }
    .info-table { width:100%; border-collapse:collapse; margin:16px 0; }
    .info-table td { padding:10px 0; border-bottom:1px solid ' . esc_attr($color_light) . '; font-size:14px; vertical-align:top; }
    .info-table td:first-child { color:#5a7068; width:40%; padding-right:12px; }
    .info-table td:last-child { font-weight:600; }
    .btn { display:inline-block; padding:13px 28px; background:' . esc_attr($color) . '; color:#ffffff !important; border-radius:8px; text-decoration:none; font-size:15px; font-weight:700; margin:16px 0 8px; }
    .btn-outline { background:transparent; color:' . esc_attr($color) . ' !important; border:2px solid ' . esc_attr($color) . '; }
    .policy-box { background:#fffbeb; border-left:4px solid #BA7517; padding:12px 16px; border-radius:0 8px 8px 0; margin:16px 0; }
    .policy-box p { font-size:13px; color:#78350f; margin:3px 0; }
    .divider { border:none; border-top:1px solid ' . esc_attr($color_light) . '; margin:20px 0; }
    @media (max-width:600px) {
      .body { padding:24px 20px 20px; }
      h1 { font-size:20px; }
    }
  </style>
</head>
<body>
<div class="wrap">
  <div class="header">
    <img src="' . esc_url($logo) . '" alt="' . esc_attr($company_name) . '" style="height:48px;max-width:200px;" />
  </div>
  <div class="body">' . $content . '</div>
  <div class="footer">
    ' . $footer_links . '<br><br>
    &copy; ' . $year . ' ' . esc_html($company_name) . $footer_tag . '
  </div>
</div>
</body></html>';
    }

    /**
     * URL de la página pública de verificación de reserva, con el
     * access_token de la reserva para que el link autorice la lectura
     * sin pedirle el email de nuevo al cliente.
     */
    /**
     * Pública (no solo protected) desde 2026-11-16 — la usa un plugin
     * satélite de plantillas de email 100% personalizables vía el filtro
     * `amir_email_render_html` (ver send() más arriba), que recibe esta
     * instancia como 4º argumento. Ensancharla evita que ese satélite
     * duplique la lógica de verify_page_id/amir_public_site_url acá.
     */
    public function verify_url(): string {
        $page_id = (int) get_option( 'amir_verify_page_id', 0 );
        $base    = $page_id ? get_permalink( $page_id ) : false;
        // Headless (v5.13.12): un frontend externo configurado gana sobre la
        // página de WordPress del backend (ver Voucher::verify_page_url()).
        if ( trim( (string) get_option( 'amir_public_site_url', '' ) ) !== '' ) {
            $base = false;
        }
        $base    = $base ?: ( \AmirBooking\Core\FrontendUrl::base() . '/verificar-reserva/' );

        return add_query_arg(
            [ 'ref' => $this->booking->booking_ref, 'token' => $this->booking->access_token ?? '' ],
            $base
        );
    }

    /**
     * Color de marca configurable — mismo default/opción que usa
     * wrap_template() para el header y los botones. Varias subclases tenían
     * el teal `#1D9E75` hardcodeado en vez de llamar a esto (link "Ver en
     * mapa", ayuda de WhatsApp, nota del operador) — con un color de marca
     * distinto configurado (ej. Caliafarm, azul), esos elementos puntuales
     * se quedaban en teal mientras el resto del email sí cambiaba (auditoría
     * de UI 2026-08-05, mismo patrón ya encontrado y corregido en el voucher
     * combinado del carrito).
     */
    protected function brand_color(): string {
        return get_option( 'amir_brand_color', '#1D9E75' );
    }

    /**
     * Oscurece un color hex ~20% para textos sobre fondos claros.
     */
    protected function darken_color( string $hex, float $factor = 0.7 ): string {
        $hex = ltrim( $hex, '#' );
        if ( strlen($hex) !== 6 ) return $hex;
        $r = (int) ( hexdec( substr($hex,0,2) ) * $factor );
        $g = (int) ( hexdec( substr($hex,2,2) ) * $factor );
        $b = (int) ( hexdec( substr($hex,4,2) ) * $factor );
        return sprintf( '#%02x%02x%02x', max(0,$r), max(0,$g), max(0,$b) );
    }

    /**
     * Aclara un color hex para fondos (~90% blanco).
     */
    protected function lighten_color( string $hex, float $factor = 0.15 ): string {
        $hex = ltrim( $hex, '#' );
        if ( strlen($hex) !== 6 ) return '#e1f5ee';
        $r = hexdec( substr($hex,0,2) );
        $g = hexdec( substr($hex,2,2) );
        $b = hexdec( substr($hex,4,2) );
        $r = (int) ( $r + ( 255 - $r ) * ( 1 - $factor ) );
        $g = (int) ( $g + ( 255 - $g ) * ( 1 - $factor ) );
        $b = (int) ( $b + ( 255 - $b ) * ( 1 - $factor ) );
        return sprintf( '#%02x%02x%02x', min(255,$r), min(255,$g), min(255,$b) );
    }

    // ── Recomendaciones desde opciones ───────────────────────────────────

    /**
     * Devuelve el bloque HTML de recomendaciones leído desde las opciones del plugin.
     * Si la opción está vacía usa el array de $defaults.
     */
    protected function recs_html( string $option_es, string $option_en, array $defaults_es, array $defaults_en ): string {
        // Las recomendaciones las escribe el operador a mano por idioma
        // (opción separada, no un string fijo del código) — solo existen
        // para es/en hoy. Bug real corregido (auditoría pre-empaquetado
        // v5.7.14, CONTRIBUTING.md § 5.5/16.91): esto comparaba contra
        // 'en' en vez de 'es' como único caso especial — un idioma 3+
        // (it/fr/pt) caía al listado en ESPAÑOL en vez de en inglés,
        // inconsistente con BaseEmail::text() (línea ~533 de este archivo),
        // que sí trata 'es' como el único idioma que no cae a EN.
        $is_es = $this->lang === 'es';
        $raw   = get_option( $is_es ? $option_es : $option_en, '' );
        $items = $raw
            ? array_filter( array_map( 'trim', explode( "\n", $raw ) ) )
            : ( $is_es ? $defaults_es : $defaults_en );

        $style = 'font-size:14px;color:#3d3d3a;line-height:1.8;padding-left:20px;';
        $title = '📋 ' . ( $is_es ? 'Recomendaciones' : 'Recommendations' );
        $lis   = '';
        foreach ( $items as $item ) {
            $lis .= '<li>' . esc_html( $item ) . '</li>';
        }
        return '<hr class="divider"><p><strong>' . $title . '</strong></p>'
             . '<ul style="' . $style . '">' . $lis . '</ul>';
    }

    // ── Helpers compartidos ───────────────────────────────────────────────

    /**
     * Diccionario corto de UI para emails/voucher — bilingüe hardcodeado
     * (no __()/.mo, ver nota arriba de text()). No es editable desde el
     * admin a propósito: son etiquetas cortas de estructura (nombres de
     * columna, botones), no el "mensaje" del email — la superficie editable
     * vive en text_fields() de cada clase.
     */
    protected function t( string $key ): string {
        static $dict = [
            'booking_ref'     => [ 'es' => 'Número de reserva',                        'en' => 'Booking reference' ],
            'tour'            => [ 'es' => 'Tour',                                     'en' => 'Tour' ],
            'date'            => [ 'es' => 'Fecha',                                    'en' => 'Date' ],
            'time'            => [ 'es' => 'Hora de salida',                           'en' => 'Departure time' ],
            // price_model='fixed_options' (pedido 2026-11-18) — ej. "Ulivo".
            'option'          => [ 'es' => 'Opción elegida',                           'en' => 'Chosen option' ],
            'meeting'         => [ 'es' => 'Punto de encuentro',                       'en' => 'Meeting point' ],
            'people'          => [ 'es' => 'Personas',                                 'en' => 'People' ],
            'total'           => [ 'es' => 'Total pagado',                             'en' => 'Total paid' ],
            'adults'          => [ 'es' => 'adultos',                                  'en' => 'adults' ],
            'children'        => [ 'es' => 'niños',                                    'en' => 'children' ],
            'babies'          => [ 'es' => 'bebés',                                    'en' => 'infants' ],
            'maps_link'       => [ 'es' => 'Ver en mapa',                              'en' => 'View on map' ],
            'download_pdf'    => [ 'es' => 'Descargar mi voucher PDF',                 'en' => 'Download my PDF voucher' ],
            'add_cal'         => [ 'es' => 'Agregar al calendario',                    'en' => 'Add to calendar' ],
            'wa_help'         => [ 'es' => '¿Necesitas ayuda? Escríbenos por WhatsApp', 'en' => 'Need help? Message us on WhatsApp' ],
            'view_status'     => [ 'es' => 'Ver estado de mi reserva',                 'en' => 'View my booking status' ],
            'operator_note'   => [ 'es' => 'Nota del operador:',                       'en' => 'Note from the operator:' ],
            'extra_services'  => [ 'es' => 'Servicios extra',                          'en' => 'Extra services' ],
            'download_file'   => [ 'es' => 'Descargar archivo',                        'en' => 'Download file' ],
            'pay_now'         => [ 'es' => 'Pagar ahora',                              'en' => 'Pay now' ],
            'special_requests'=> [ 'es' => 'Pedidos especiales',                       'en' => 'Special requests' ],
            'reference'       => [ 'es' => 'Referencia',                               'en' => 'Reference' ],
            'client'          => [ 'es' => 'Cliente',                                  'en' => 'Client' ],
            'contact'         => [ 'es' => 'Contacto',                                 'en' => 'Contact' ],
            'approve'         => [ 'es' => 'Aprobar',                                  'en' => 'Approve' ],
            'reject'          => [ 'es' => 'Rechazar',                                 'en' => 'Reject' ],
            'check_in'        => [ 'es' => 'Check-in',                                 'en' => 'Check-in' ],
            'check_out'       => [ 'es' => 'Check-out',                                'en' => 'Check-out' ],
            'guests'          => [ 'es' => 'Huéspedes',                                'en' => 'Guests' ],
        ];
        $entry = $dict[ $key ] ?? null;
        if ( ! $entry ) {
            return $key;
        }
        return $this->lang === 'es' ? $entry['es'] : $entry['en'];
    }

    protected function pax_summary(): string {
        $b    = $this->booking;
        $parts = [];
        if ( (int)$b->adults   > 0 ) $parts[] = $b->adults   . ' ' . $this->t('adults');
        if ( (int)$b->children > 0 ) $parts[] = $b->children . ' ' . $this->t('children');
        if ( (int)$b->babies   > 0 ) $parts[] = $b->babies   . ' ' . $this->t('babies');
        return implode( ', ', $parts );
    }

    /**
     * Fila extra en la tabla de la reserva con los servicios extra elegidos
     * (si hubo). Se busca acá y no en el JOIN de get_booking_with_tour()
     * porque es una relación 1-N — un JOIN duplicaría filas de la reserva.
     */
    protected function addons_row(): string {
        $booking_id = (int) ( $this->booking->id ?? 0 );
        if ( ! $booking_id ) {
            return '';
        }
        global $wpdb;
        // JOIN a amir_addons (no solo amir_booking_addons) para saber cuáles
        // son productos digitales — el link de descarga tokenizado (§ 16.23
        // CONTRIBUTING.md) va directo en esta misma línea, no en una pantalla
        // aparte: es lo único que distingue "entrega física" de "acá está tu
        // archivo" para el cliente.
        $addons = $wpdb->get_results( $wpdb->prepare(
            "SELECT ba.id, ba.name_snapshot, ba.qty, ba.total_mxn, a.pricing_type, a.digital_file_url
             FROM {$wpdb->prefix}amir_booking_addons ba
             LEFT JOIN {$wpdb->prefix}amir_addons a ON a.id = ba.addon_id
             WHERE ba.booking_id = %d ORDER BY ba.id",
            $booking_id
        ) ) ?? [];
        if ( empty( $addons ) ) {
            return '';
        }

        $access_token = $this->booking->access_token ?? '';
        $lines = array_map( function ( $a ) use ( $access_token ) {
            $label = esc_html( $a->name_snapshot ) . ( $a->qty > 1 ? ' × ' . (int) $a->qty : '' );
            $line  = $label . ' — ' . \AmirBooking\Core\Currency::format( (float) $a->total_mxn );
            if ( $a->pricing_type === 'digital' && ! empty( $a->digital_file_url ) && $access_token ) {
                $download_url = add_query_arg( [ 'token' => $access_token ], rest_url( 'flow/v1/addons/download/' . (int) $a->id ) );
                $line .= ' — <a href="' . esc_url( $download_url ) . '">' . esc_html( $this->t( 'download_file' ) ) . '</a>';
            }
            return $line;
        }, $addons );

        return '
          <tr>
            <td>' . $this->t( 'extra_services' ) . '</td>
            <td>' . implode( '<br>', $lines ) . '</td>
          </tr>';
    }

    protected function fmt_date( string $date ): string {
        static $months_es = [ 'Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre' ];
        static $months_en = [ 'January','February','March','April','May','June','July','August','September','October','November','December' ];
        $months = $this->lang === 'es' ? $months_es : $months_en;
        [ $y, $m, $d ] = explode( '-', $date );
        // Español: "14 Abril 2027". Resto de idiomas: formato americano, "April 14, 2027".
        if ( $this->lang !== 'es' ) {
            return $months[ (int)$m - 1 ] . ' ' . (int)$d . ', ' . $y;
        }
        return (int)$d . ' ' . $months[ (int)$m - 1 ] . ' ' . $y;
    }

    /** Nullable a propósito — mismo fix defensivo que DashboardPage/BookingsPage::fmt_time() (bug real en producción, caliafarm.com 2026-08-04): una reserva sin horario (schedule_id sin fila correspondiente) no debe fatalear el email. */
    protected function fmt_time( ?string $time ): string {
        if ( ! $time ) {
            return '—';
        }
        [ $h, $m ] = explode( ':', $time );
        $hnum = (int) $h;
        $ampm = $hnum >= 12 ? 'PM' : 'AM';
        $h12  = $hnum > 12 ? $hnum - 12 : ( $hnum ?: 12 );
        return "{$h12}:{$m} {$ampm}";
    }

    /**
     * Sin lat/lng cargados en el tour, buscar el nombre de la empresa en vez
     * de un punto fijo de Bacalar — antes cualquier instalación sin
     * coordenadas mandaba el link "Ver en mapa" a Quintana Roo sin importar
     * dónde opere el negocio (bug real reportado 2026-08-05).
     * Pública desde 2026-11-16 — mismo motivo que verify_url()/calendar_url().
     */
    public function maps_url(): string {
        $b = $this->booking;
        if ( $b->meeting_lat && $b->meeting_lng ) {
            return "https://maps.google.com/?q={$b->meeting_lat},{$b->meeting_lng}";
        }
        return 'https://maps.google.com/?q=' . rawurlencode( get_option( 'amir_company_name', 'TourFlow' ) );
    }

    /** Pública por el mismo motivo que verify_url() — ver su comentario. */
    public function calendar_url(): string {
        $b     = $this->booking;
        $start = str_replace('-','',$b->tour_date) . 'T' . str_replace(':','',$b->time_start??'') . '00';
        $company = get_option( 'amir_company_name', 'TourFlow' );
        $title = rawurlencode( $b->tour_name . ' — ' . $company );
        $loc   = rawurlencode( $b->meeting_point_es ?? $company );
        return "https://calendar.google.com/calendar/render?action=TEMPLATE&text={$title}&dates={$start}/{$start}&location={$loc}";
    }

    /**
     * price_model='fixed_options' (pedido del cliente 2026-11-18) — fila
     * extra en la tabla de confirmación con la opción elegida (ej. "Ulivo"),
     * leída del snapshot en la reserva (price_option_label_es/en), no de
     * amir_prices — sigue mostrando lo que el cliente vio y pagó aunque el
     * operador edite/borre la opción después. Vacía para cualquier reserva
     * sin opción elegida (el resto de los modelos de precio).
     */
    protected function price_option_row(): string {
        $b = $this->booking;
        if ( empty( $b->price_option_label_es ) && empty( $b->price_option_label_en ) ) {
            return '';
        }
        $label = $this->lang === 'en'
            ? ( $b->price_option_label_en ?: $b->price_option_label_es )
            : ( $b->price_option_label_es ?: $b->price_option_label_en );
        return '
          <tr>
            <td>' . $this->t('option') . '</td>
            <td>' . esc_html( $label ) . '</td>
          </tr>';
    }

    protected function booking_info_table(): string {
        $b   = $this->booking;
        $mp  = \AmirBooking\Core\Languages::tour_field( $b, 'meeting_point', $this->lang );

        return '
        <table class="info-table">
          <tr>
            <td>' . $this->t('booking_ref') . '</td>
            <td><strong>' . esc_html( $b->booking_ref ) . '</strong></td>
          </tr>
          <tr>
            <td>' . $this->t('tour') . '</td>
            <td>' . esc_html( $b->tour_name ) . '</td>
          </tr>
          <tr>
            <td>' . $this->t('date') . '</td>
            <td>' . $this->fmt_date( $b->tour_date ) . '</td>
          </tr>
          <tr>
            <td>' . $this->t('time') . '</td>
            <td>' . $this->fmt_time( $b->time_start ?? '00:00' ) . '</td>
          </tr>' . $this->price_option_row() . '
          <tr>
            <td>' . $this->t('people') . '</td>
            <td>' . $this->pax_summary() . '</td>
          </tr>
          <tr>
            <td>' . $this->t('total') . '</td>
            <td>' . \AmirBooking\Core\Currency::format( (float) $b->total_mxn ) . '</td>
          </tr>' . $this->addons_row() . '
          <tr>
            <td>' . $this->t('meeting') . '</td>
            <td>' . esc_html( $mp ?? '' ) . '<br>
              <a href="' . $this->maps_url() . '" style="color:' . esc_attr( $this->brand_color() ) . ';font-size:13px;">' . $this->t('maps_link') . ' ↗</a>
            </td>
          </tr>
        </table>';
    }
}

// ── Email de confirmación ─────────────────────────────────────────────────────

class ConfirmationEmail extends BaseEmail {

    protected function type_key(): string {
        return 'confirmation';
    }

    /**
     * Con la política estándar, los textos editables de siempre. Si la reserva
     * tiene una política propia, las líneas salen de ella (los textos
     * editables dirían plazos que no son los que se aplican).
     */
    private function policy_lines_html(): string {
        $policy = \AmirBooking\Core\CancellationPolicy::from_json( $this->booking->cancellation_policy ?? null );
        if ( $policy->is_standard() ) {
            return '<p>✓ ' . $this->text( 'policy_full' ) . '</p>'
                 . '<p>▸ ' . $this->text( 'policy_partial' ) . '</p>'
                 . '<p>✕ ' . $this->text( 'policy_none' ) . '</p>';
        }
        $icons = [ 'full' => '✓', 'partial' => '▸', 'none' => '✕' ];
        $html  = '';
        foreach ( $policy->lines( $this->lang === 'es' ? 'es' : 'en' ) as $tier => $line ) {
            $html .= '<p>' . $icons[ $tier ] . ' ' . esc_html( $line ) . '</p>';
        }
        return $html;
    }

    public static function text_fields(): array {
        return [
            'subject'       => [ 'label' => self::field_label( 'Asunto', 'Subject' ), 'es' => '✅ Tu reserva está confirmada — {ref}', 'en' => '✅ Your booking is confirmed — {ref}' ],
            'intro_title'   => [ 'label' => self::field_label( 'Título', 'Title' ), 'es' => '¡Tu reserva está confirmada! 🎉', 'en' => 'Your booking is confirmed! 🎉' ],
            'intro_body'    => [ 'label' => self::field_label( 'Saludo', 'Greeting' ), 'es' => 'Hola <strong>{name}</strong>,<br>Todo está listo para tu aventura. Aquí están los detalles de tu reserva:', 'en' => 'Hello <strong>{name}</strong>,<br>Everything is ready for your adventure. Here are your booking details:' ],
            'custom_html_block' => [ 'label' => self::field_label( 'Bloque HTML personalizado (opcional) — banner, imagen, contenido de marca', 'Custom HTML block (optional) — banner, image, brand content' ), 'es' => '', 'en' => '' ],
            'policy_title'  => [ 'label' => self::field_label( 'Título de la política de cancelación', 'Cancellation policy title' ), 'es' => 'Política de cancelación:', 'en' => 'Cancellation policy:' ],
            'policy_full'   => [ 'label' => self::field_label( 'Política — reembolso completo', 'Policy — full refund' ), 'es' => '7+ días antes: reembolso completo', 'en' => '7+ days before: full refund' ],
            'policy_partial'=> [ 'label' => self::field_label( 'Política — reembolso parcial', 'Policy — partial refund' ), 'es' => '3–6 días antes: reembolso del 50%', 'en' => '3–6 days before: 50% refund' ],
            'policy_none'   => [ 'label' => self::field_label( 'Política — sin reembolso', 'Policy — no refund' ), 'es' => 'Menos de 3 días: sin reembolso', 'en' => 'Less than 3 days before: no refund' ],
        ];
    }

    protected function get_subject(): string {
        return $this->text( 'subject', [ 'ref' => $this->booking->booking_ref ] );
    }

    protected function get_body_content(): string {
        $b  = $this->booking;
        $wa = get_option( 'amir_wa_phone', '' );

        $intro = '<h1>' . $this->text( 'intro_title' ) . '</h1>'
               . '<p>' . $this->text( 'intro_body', [ 'name' => esc_html( $b->customer_name ) ] ) . '</p>';

        // Bloque HTML libre del operador (piloto — CONTRIBUTING.md § 16.101),
        // sin escapar a propósito: es contenido de marca (banner, imagen,
        // texto propio), ya sanitizado con wp_kses_post() al guardarse en
        // EmailTestPage::handle_save_texts(). Vacío por defecto — no agrega
        // nada si el operador no cargó ninguno.
        $custom_html_block = $this->text( 'custom_html_block' );

        $ref_box = '<div class="ref-box">
          <div class="ref-label">' . $this->t('booking_ref') . '</div>
          <div class="ref-value">' . esc_html($b->booking_ref) . '</div>
        </div>';

        $recs_block = $this->recs_html(
            'amir_email_recs_es', 'amir_email_recs_en',
            [ 'Llega 10 minutos antes al punto de encuentro.', 'Usa ropa cómoda y protector solar biodegradable.', 'Trae agua y snacks ligeros.', 'Lleva tu documento de identidad.' ],
            [ 'Arrive 10 minutes before departure.', 'Wear comfortable clothes and biodegradable sunscreen.', 'Bring water and light snacks.', 'Carry a photo ID.' ]
        );

        $policy = '<div class="policy-box"><p><strong>' . $this->text( 'policy_title' ) . '</strong></p>'
                . $this->policy_lines_html() . '</div>';

        // Toggle en Configuración → General (pedido explícito del cliente,
        // 2026-12-01: "poder desactivar el envío del voucher y solo mantener
        // el email") — si está apagado, el email sigue con todos sus datos y
        // el link de estado, solo se oculta el botón de descarga del PDF.
        $voucher_enabled = get_option( 'amir_voucher_pdf_enabled', '1' ) === '1';
        $pdf_url = rest_url( 'amir/v1/bookings/' . rawurlencode($b->booking_ref) . '/pdf' )
                   . '?token=' . rawurlencode( $b->access_token ?? '' );

        $actions = '
        <p style="text-align:center;margin-top:24px;">'
          . ( $voucher_enabled ? '<a href="' . esc_url($pdf_url) . '" class="btn">' . $this->t('download_pdf') . '</a>&nbsp;&nbsp;' : '' )
          . '<a href="' . $this->calendar_url() . '" class="btn btn-outline">' . $this->t('add_cal') . '</a>
        </p>
        <p style="text-align:center;font-size:13px;margin-top:12px;">
          <a href="' . esc_url( $this->verify_url() ) . '" style="color:#5a7068;">' . esc_html( $this->t('view_status') ) . '</a>
        </p>' . ( $wa ? '
        <p style="text-align:center;font-size:13px;color:#5a7068;margin-top:8px;">
          ' . $this->t('wa_help') . ': <a href="https://wa.me/' . esc_attr( $wa ) . '" style="color:' . esc_attr( $this->brand_color() ) . ';">wa.me/' . esc_html( $wa ) . '</a>
        </p>' : '' );

        $custom_note = '';
        if ( ! empty( $b->custom_email_note ) ) {
            $custom_note = '<div style="background:#e8f5e9;border-left:4px solid ' . esc_attr( $this->brand_color() ) . ';padding:12px 16px;'
                         . 'margin:16px 0;border-radius:0 8px 8px 0;">'
                         . '<p style="font-size:14px;color:#1a2e24;margin:0;">'
                         . '<strong>' . esc_html( $this->t('operator_note') ) . '</strong><br>'
                         . nl2br( esc_html( $b->custom_email_note ) )
                         . '</p></div>';
        }

        // Contenido extra por TOUR (Tarea 24 del roadmap, CONTRIBUTING.md
        // § 5.5/16.91) — ej. "este tour requiere pasaporte". Distinto de
        // $custom_note de arriba (nota puntual de ESTA reserva, cargada por
        // el operador al aprobar/confirmar) — esto lo carga el operador UNA
        // vez en el editor del tour y aplica a TODAS sus confirmaciones.
        // Solo aplica a reservas de tour (una de habitación no tiene tour_id).
        $tour_note = '';
        if ( ( $b->item_type ?? 'tour' ) === 'tour' && ! empty( $b->tour_id ) ) {
            global $wpdb;
            $col  = $this->lang === 'es' ? 'email_extra_note_es' : 'email_extra_note_en';
            $note = $wpdb->get_var( $wpdb->prepare(
                "SELECT {$col} FROM {$wpdb->prefix}amir_tours WHERE id = %d", (int) $b->tour_id
            ) );
            if ( ! empty( $note ) ) {
                $tour_note = '<div style="background:#fff7ed;border-left:4px solid #f97316;padding:12px 16px;'
                           . 'margin:16px 0;border-radius:0 8px 8px 0;">'
                           . '<p style="font-size:14px;color:#1a2e24;margin:0;">'
                           . nl2br( esc_html( $note ) )
                           . '</p></div>';
            }
        }

        return $intro
            . $custom_html_block
            . $ref_box
            . $this->booking_info_table()
            . $custom_note
            . $tour_note
            . $recs_block
            . $policy
            . $actions;
    }
}

// ── Email recordatorio ────────────────────────────────────────────────────────

class ReminderEmail extends BaseEmail {

    protected function type_key(): string {
        return 'reminder';
    }

    public static function text_fields(): array {
        return [
            'subject'     => [ 'label' => self::field_label( 'Asunto', 'Subject' ), 'es' => '⏰ ¡Tu tour es mañana! — {tour}', 'en' => '⏰ Your tour is tomorrow! — {tour}' ],
            'intro_title' => [ 'label' => self::field_label( 'Título', 'Title' ), 'es' => '¡Tu aventura es mañana! ⛵', 'en' => 'Your adventure is tomorrow! ⛵' ],
            'intro_body'  => [ 'label' => self::field_label( 'Saludo', 'Greeting' ), 'es' => 'Hola <strong>{name}</strong>,<br>Un recordatorio de tu reserva para mañana:', 'en' => 'Hello <strong>{name}</strong>,<br>A reminder about your booking for tomorrow:' ],
            'custom_html_block' => [ 'label' => self::field_label( 'Bloque HTML personalizado (opcional) — banner, imagen, contenido de marca', 'Custom HTML block (optional) — banner, image, brand content' ), 'es' => '', 'en' => '' ],
        ];
    }

    protected function get_subject(): string {
        return $this->text( 'subject', [ 'tour' => $this->booking->tour_name ] );
    }

    protected function get_body_content(): string {
        $b  = $this->booking;
        $wa = get_option( 'amir_wa_phone', '' );

        $intro = '<h1>' . $this->text( 'intro_title' ) . '</h1>'
               . '<p>' . $this->text( 'intro_body', [ 'name' => esc_html( $b->customer_name ) ] ) . '</p>';

        // Ver nota análoga en ConfirmationEmail::get_body_content() — mismo
        // piloto, mismo campo, sin escapar a propósito.
        $custom_html_block = $this->text( 'custom_html_block' );

        $recs_block = $this->recs_html(
            'amir_email_recs_es', 'amir_email_recs_en',
            [ 'Ropa cómoda y traje de baño', 'Protector solar biodegradable (obligatorio en la laguna)', 'Agua y snacks ligeros', 'Documento de identidad', 'Cámara o celular en bolsa impermeable' ],
            [ 'Comfortable clothes and swimsuit', 'Biodegradable sunscreen (required on the lagoon)', 'Water and light snacks', 'Photo ID', 'Camera or phone in a waterproof bag' ]
        );

        $footer_wa = $wa ? '<p style="text-align:center;margin-top:24px;font-size:13px;color:#5a7068;">' . $this->t('wa_help') . ': <a href="https://wa.me/' . esc_attr( $wa ) . '" style="color:' . esc_attr( $this->brand_color() ) . ';">wa.me/' . esc_html( $wa ) . '</a></p>' : '';

        return $intro
            . $custom_html_block
            . $this->booking_info_table()
            . $recs_block
            . $footer_wa;
    }
}

// ── Email solicitud de reseña ─────────────────────────────────────────────────

class ReviewEmail extends BaseEmail {

    protected function type_key(): string {
        return 'review';
    }

    public static function text_fields(): array {
        return [
            'subject'          => [ 'label' => self::field_label( 'Asunto', 'Subject' ), 'es' => '⭐ ¿Cómo fue tu experiencia? — {company}', 'en' => '⭐ How was your experience? — {company}' ],
            'intro_title'      => [ 'label' => self::field_label( 'Título', 'Title' ), 'es' => '¿Disfrutaste tu aventura? 🌊', 'en' => 'Did you enjoy your adventure? 🌊' ],
            'intro_body'       => [ 'label' => self::field_label( 'Saludo', 'Greeting' ), 'es' => 'Hola <strong>{name}</strong>,<br>Esperamos que hayas tenido una experiencia increíble con nosotros en <em>{tour}</em>.', 'en' => 'Hello <strong>{name}</strong>,<br>We hope you had an amazing experience with us at <em>{tour}</em>.' ],
            'ask_body'         => [ 'label' => self::field_label( 'Pedido de reseña', 'Review request' ), 'es' => 'Tu opinión nos ayuda a seguir mejorando y a que más viajeros nos descubran. Si tienes un minuto, nos encantaría que compartieras tu experiencia:', 'en' => "Your feedback helps us keep improving and helps more travelers find us. If you have a minute, we'd love for you to share your experience:" ],
            'cta_tripadvisor'  => [ 'label' => self::field_label( 'Botón — TripAdvisor', 'Button — TripAdvisor' ), 'es' => 'Reseña en TripAdvisor', 'en' => 'Review on TripAdvisor' ],
            'cta_google'       => [ 'label' => self::field_label( 'Botón — Google', 'Button — Google' ), 'es' => 'Reseña en Google', 'en' => 'Review on Google' ],
            'closing'          => [ 'label' => self::field_label( 'Cierre', 'Closing' ), 'es' => '¡Gracias por elegirnos! Esperamos verte de nuevo pronto. 🐊', 'en' => 'Thanks for choosing us! We hope to see you again soon. 🐊' ],
        ];
    }

    protected function get_subject(): string {
        return $this->text( 'subject', [ 'company' => get_option( 'amir_company_name', 'TourFlow' ) ] );
    }

    protected function get_body_content(): string {
        $b = $this->booking;
        // Default vacío, NUNCA la página real de Amir Adventours — antes
        // cualquier instalación sin su propia URL configurada mandaba a los
        // clientes a dejar reseña en el negocio de OTRO operador (bug real
        // reportado 2026-08-05, mismo patrón que el footer hardcodeado de
        // arriba). Cada botón se oculta si no hay URL configurada, en vez
        // de mostrar un link roto/ajeno.
        $tripadvisor_url = get_option( 'amir_tripadvisor_review_url', '' );
        $google_url      = get_option( 'amir_google_review_url', '' );

        $ta_btn     = $tripadvisor_url ? '<a href="' . esc_url( $tripadvisor_url ) . '" class="btn">⭐ ' . $this->text( 'cta_tripadvisor' ) . '</a>' : '';
        $google_btn = $google_url      ? '<a href="' . esc_url( $google_url )      . '" class="btn btn-outline">⭐ ' . $this->text( 'cta_google' ) . '</a>' : '';
        $buttons    = trim( $ta_btn . ( $ta_btn && $google_btn ? '&nbsp;&nbsp;' : '' ) . $google_btn );

        return '<h1>' . $this->text( 'intro_title' ) . '</h1>
        <p>' . $this->text( 'intro_body', [ 'name' => esc_html( $b->customer_name ), 'tour' => esc_html( $b->tour_name ) ] ) . '</p>
        <p>' . $this->text( 'ask_body' ) . '</p>'
        . ( $buttons ? '<p style="text-align:center;margin:24px 0;">' . $buttons . '</p>' : '' )
        . '<p style="font-size:13px;color:#5a7068;text-align:center;">' . $this->text( 'closing' ) . '</p>';
    }
}

// ── Email cancelación ─────────────────────────────────────────────────────────

class CancellationEmail extends BaseEmail {

    private string $reason_type;

    public function __construct( object $booking, string $reason_type ) {
        parent::__construct( $booking );
        $this->reason_type = $reason_type;
    }

    protected function type_key(): string {
        return 'cancellation';
    }

    /** Sin cobro ni confirmación, y nada que devolver. */
    private function never_charged(): bool {
        $b = $this->booking;
        return empty( $b->confirmed_at ) && empty( $b->gateway_charge_id ) && empty( $b->stripe_charge_id )
            && (float) ( $b->refund_amount_mxn ?? 0 ) <= 0;
    }

    /** Lo que se le dice al cliente sobre el dinero, según lo que quedó guardado al cancelar. */
    private function client_refund_message(): string {
        $b = $this->booking;

        if ( in_array( $b->booking_source ?? '', [ 'tripadvisor', 'getyourguide' ], true ) ) {
            return $this->text( 'refund_external' );
        }

        if ( $this->never_charged() && (int) $b->cancellation_policy_pct === 0 ) {
            return $this->text( 'refund_not_charged' );
        }

        $pct = 100 - (int) $b->cancellation_policy_pct;
        if ( (float) $b->refund_amount_mxn <= 0 || $pct <= 0 ) {
            $standard = \AmirBooking\Core\CancellationPolicy::from_json( $b->cancellation_policy ?? null )->is_standard();
            return $this->text( $standard ? 'refund_none' : 'refund_none_policy' );
        }
        if ( $pct >= 100 ) {
            return $this->text( 'refund_full' );
        }

        $vars = [ 'amount' => \AmirBooking\Core\Currency::format( (float) $b->refund_amount_mxn ), 'pct' => $pct ];

        // Un texto editado antes de que el porcentaje fuera variable suele
        // decir "50%" a mano: con otro porcentaje, usar el texto por defecto.
        if ( $pct !== 50 ) {
            $override = EmailTexts::get_override( $this->type_key(), 'refund_partial', $this->lang );
            if ( $override !== null && ! str_contains( $override, '{pct}' ) ) {
                $field = static::text_fields()['refund_partial'];
                $tpl   = $this->lang === 'es' ? $field['es'] : $field['en'];
                return str_replace( [ '{pct}', '{amount}' ], [ (string) $pct, $vars['amount'] ], $tpl );
            }
        }
        return $this->text( 'refund_partial', $vars );
    }

    public static function text_fields(): array {
        return [
            'subject'               => [ 'label' => self::field_label( 'Asunto', 'Subject' ), 'es' => 'Cancelación de reserva — {ref}', 'en' => 'Booking cancellation — {ref}' ],
            'weather_title'         => [ 'label' => self::field_label( 'Título — cancelado por clima', 'Title — cancelled due to weather' ), 'es' => 'Tour cancelado por condiciones climáticas ⛈', 'en' => 'Tour cancelled due to weather ⛈' ],
            'min_pax_title'         => [ 'label' => self::field_label( 'Título — mínimo de pasajeros no alcanzado', 'Title — minimum passengers not reached' ), 'es' => 'Tour cancelado — mínimo de pasajeros no alcanzado', 'en' => 'Tour cancelled — minimum passengers not reached' ],
            'operator_msg_not_charged' => [ 'label' => self::field_label( 'Mensaje — cancelado por el operador, sin cobro', 'Message — cancelled by the operator, nothing charged' ), 'es' => 'Hola <strong>{name}</strong>,<br>Lamentamos informarte que tu reserva <strong>{ref}</strong> ha sido cancelada. No se había realizado ningún cobro.', 'en' => "Hello <strong>{name}</strong>,<br>We're sorry to let you know that your booking <strong>{ref}</strong> has been cancelled. No payment had been taken." ],
            'operator_msg'          => [ 'label' => self::field_label( 'Mensaje — cancelado por el operador', 'Message — cancelled by the operator' ), 'es' => 'Hola <strong>{name}</strong>,<br>Lamentamos informarte que tu reserva <strong>{ref}</strong> ha sido cancelada. Se ha procesado un <strong>reembolso completo</strong> que aparecerá en tu cuenta en 3–5 días hábiles.', 'en' => "Hello <strong>{name}</strong>,<br>We're sorry to let you know that your booking <strong>{ref}</strong> has been cancelled. A <strong>full refund</strong> has been processed and will appear in your account within 3–5 business days." ],
            'provider_title'        => [ 'label' => self::field_label( 'Título — no se pudo confirmar (proveedor)', 'Title — could not be confirmed (provider)' ), 'es' => 'No pudimos confirmar tu reserva', 'en' => "We couldn't confirm your booking" ],
            'provider_expired_msg'  => [ 'label' => self::field_label( 'Mensaje — el proveedor no respondió', 'Message — the provider did not respond' ), 'es' => 'Hola <strong>{name}</strong>,<br>El operador local no respondió a tiempo para confirmar tu reserva <strong>{ref}</strong>. Se ha procesado un <strong>reembolso completo</strong> que aparecerá en tu cuenta en 3–5 días hábiles.', 'en' => "Hello <strong>{name}</strong>,<br>The local operator didn't respond in time to confirm your booking <strong>{ref}</strong>. A <strong>full refund</strong> has been processed and will appear in your account within 3–5 business days." ],
            'provider_rejected_msg' => [ 'label' => self::field_label( 'Mensaje — el proveedor rechazó', 'Message — the provider rejected it' ), 'es' => 'Hola <strong>{name}</strong>,<br>El operador local no pudo confirmar tu reserva <strong>{ref}</strong>.{reason_note} Se ha procesado un <strong>reembolso completo</strong> que aparecerá en tu cuenta en 3–5 días hábiles.', 'en' => "Hello <strong>{name}</strong>,<br>The local operator couldn't confirm your booking <strong>{ref}</strong>.{reason_note} A <strong>full refund</strong> has been processed and will appear in your account within 3–5 business days." ],
            'reason_note'           => [ 'label' => self::field_label( 'Nota con el motivo del proveedor', 'Note with the provider\'s reason' ), 'es' => ' El operador indicó: "{reason}".', 'en' => ' The operator said: "{reason}".' ],
            'client_title'          => [ 'label' => self::field_label( 'Título — cancelada por el cliente', 'Title — cancelled by the customer' ), 'es' => 'Reserva cancelada', 'en' => 'Booking cancelled' ],
            'client_msg'            => [ 'label' => self::field_label( 'Mensaje — cancelada por el cliente', 'Message — cancelled by the customer' ), 'es' => 'Hola <strong>{name}</strong>,<br>Tu reserva <strong>{ref}</strong> ha sido cancelada. {refund_msg}', 'en' => 'Hello <strong>{name}</strong>,<br>Your booking <strong>{ref}</strong> has been cancelled. {refund_msg}' ],
            'refund_full'           => [ 'label' => self::field_label( 'Reembolso — completo', 'Refund — full' ), 'es' => 'Se ha procesado un reembolso completo que aparecerá en tu cuenta en 3–5 días hábiles.', 'en' => 'A full refund has been processed and will appear in your account within 3–5 business days.' ],
            'refund_partial'        => [ 'label' => self::field_label( 'Reembolso — parcial', 'Refund — partial' ), 'es' => 'Se ha procesado un reembolso del {pct}% por {amount}.', 'en' => 'A {pct}% refund of {amount} has been processed.' ],
            'refund_none_policy'    => [ 'label' => self::field_label( 'Reembolso — no aplica (tour con política propia)', 'Refund — not applicable (tour with its own policy)' ), 'es' => 'De acuerdo con la política de cancelación que aceptaste al reservar, no aplica reembolso.', 'en' => 'Per the cancellation policy you accepted when booking, no refund applies.' ],
            'refund_not_charged'    => [ 'label' => self::field_label( 'Reembolso — no se había cobrado nada', 'Refund — nothing had been charged' ), 'es' => 'No se había realizado ningún cobro por esta reserva.', 'en' => 'No payment had been taken for this booking.' ],
            'refund_external'       => [ 'label' => self::field_label( 'Reembolso — reserva de otra plataforma', 'Refund — booking from another platform' ), 'es' => 'El reembolso, si corresponde, lo gestiona la plataforma donde reservaste.', 'en' => 'Any refund is handled by the platform where you booked.' ],
            'refund_none'           => [ 'label' => self::field_label( 'Reembolso — no aplica', 'Refund — not applicable' ), 'es' => 'De acuerdo con nuestra política, no aplica reembolso para cancelaciones dentro de los 2 días previos al tour.', 'en' => 'Per our policy, no refund applies for cancellations within 2 days of the tour.' ],
        ];
    }

    protected function get_subject(): string {
        return $this->text( 'subject', [ 'ref' => $this->booking->booking_ref ] );
    }

    protected function get_body_content(): string {
        $b = $this->booking;
        $is_operator = in_array( $this->reason_type, [ 'weather', 'min_pax' ], true );
        $is_provider = in_array( $this->reason_type, [ 'provider_rejected', 'provider_expired' ], true );

        if ( $is_operator ) {
            $title = '<h1>' . ( $this->reason_type === 'weather' ? $this->text('weather_title') : $this->text('min_pax_title') ) . '</h1>';
            $msg = '<p>' . $this->text( $this->never_charged() ? 'operator_msg_not_charged' : 'operator_msg', [
                'name' => esc_html( $b->customer_name ), 'ref' => esc_html( $b->booking_ref ),
            ] ) . '</p>';
        } elseif ( $is_provider ) {
            // Reserva de un tour operado por un proveedor externo (marketplace,
            // § 11 CONTRIBUTING.md) — el proveedor rechazó, o venció el plazo de
            // respuesta sin contestar. En ambos casos, reembolso 100% (no es
            // responsabilidad del cliente). No se nombra al proveedor.
            $title = '<h1>' . $this->text('provider_title') . '</h1>';
            if ( $this->reason_type === 'provider_expired' ) {
                $msg = '<p>' . $this->text( 'provider_expired_msg', [
                    'name' => esc_html( $b->customer_name ), 'ref' => esc_html( $b->booking_ref ),
                ] ) . '</p>';
            } else {
                $reason_note = ! empty( $b->provider_reject_reason )
                    ? $this->text( 'reason_note', [ 'reason' => esc_html( $b->provider_reject_reason ) ] )
                    : '';
                $msg = '<p>' . $this->text( 'provider_rejected_msg', [
                    'name' => esc_html( $b->customer_name ), 'ref' => esc_html( $b->booking_ref ), 'reason_note' => $reason_note,
                ] ) . '</p>';
            }
        } else {
            $title = '<h1>' . $this->text('client_title') . '</h1>';
            $msg = '<p>' . $this->text( 'client_msg', [
                'name' => esc_html( $b->customer_name ), 'ref' => esc_html( $b->booking_ref ), 'refund_msg' => $this->client_refund_message(),
            ] ) . '</p>';
        }

        $wa     = get_option( 'amir_wa_phone', '' );
        $footer = $wa ? '<p style="text-align:center;margin-top:24px;font-size:13px;color:#5a7068;">' . $this->t('wa_help') . ': <a href="https://wa.me/' . esc_attr( $wa ) . '" style="color:' . esc_attr( $this->brand_color() ) . ';">wa.me/' . esc_html( $wa ) . '</a></p>' : '';

        return $title . $msg . $footer;
    }
}

// ── Emails: cobro adicional ────────────────────────────────────────────────

class ChargeLinkEmail extends BaseEmail {

    public function __construct( object $booking, private ?object $charge = null ) {
        parent::__construct( $booking );
    }

    protected function type_key(): string {
        return 'charge_link';
    }

    public static function text_fields(): array {
        return [
            'subject' => [ 'label' => self::field_label( 'Asunto', 'Subject' ), 'es' => 'Pago adicional de tu reserva — {ref}', 'en' => 'Additional payment for your booking — {ref}' ],
            'title'   => [ 'label' => self::field_label( 'Título', 'Title' ), 'es' => 'Tenés un pago pendiente', 'en' => 'You have a pending payment' ],
            'body'    => [ 'label' => self::field_label( 'Mensaje', 'Message' ), 'es' => 'Hola <strong>{name}</strong>,<br>Este es el link para pagar <strong>{concept}</strong> ({amount}) de tu reserva <strong>{ref}</strong>.', 'en' => 'Hello <strong>{name}</strong>,<br>Here is the link to pay <strong>{concept}</strong> ({amount}) for your booking <strong>{ref}</strong>.' ],
        ];
    }

    protected function get_subject(): string {
        return $this->text( 'subject', [ 'ref' => $this->booking->booking_ref ] );
    }

    protected function get_body_content(): string {
        $b      = $this->booking;
        $charge = $this->charge;
        return '<h1>' . $this->text( 'title' ) . '</h1><p>' . $this->text( 'body', [
            'name'    => esc_html( $b->customer_name ),
            'ref'     => esc_html( $b->booking_ref ),
            'concept' => esc_html( $charge->concept ?? 'Extra' ),
            'amount'  => \AmirBooking\Core\Currency::format( (float) ( $charge->amount_mxn ?? 50 ) ),
        ] ) . '</p><p style="text-align:center;margin-top:24px;"><a href="'
            . esc_url( $charge ? \AmirBooking\Core\BookingCharges::pay_url( $charge ) : $this->verify_url() )
            . '" class="btn">' . esc_html( $this->t('pay_now') ) . '</a></p>';
    }
}

class ChargePaidEmail extends BaseEmail {

    public function __construct( object $booking, private ?object $charge = null ) {
        parent::__construct( $booking );
    }

    protected function type_key(): string {
        return 'charge_paid';
    }

    public static function text_fields(): array {
        return [
            'subject' => [ 'label' => self::field_label( 'Asunto', 'Subject' ), 'es' => 'Recibimos tu pago — {ref}', 'en' => 'We received your payment — {ref}' ],
            'title'   => [ 'label' => self::field_label( 'Título', 'Title' ), 'es' => 'Pago recibido', 'en' => 'Payment received' ],
            'body'    => [ 'label' => self::field_label( 'Mensaje', 'Message' ), 'es' => 'Hola <strong>{name}</strong>,<br>Recibimos <strong>{amount}</strong> por <strong>{concept}</strong>, en tu reserva <strong>{ref}</strong>.', 'en' => 'Hello <strong>{name}</strong>,<br>We received <strong>{amount}</strong> for <strong>{concept}</strong>, on your booking <strong>{ref}</strong>.' ],
        ];
    }

    protected function get_subject(): string {
        return $this->text( 'subject', [ 'ref' => $this->booking->booking_ref ] );
    }

    protected function get_body_content(): string {
        $b = $this->booking;
        return '<h1>' . $this->text( 'title' ) . '</h1><p>' . $this->text( 'body', [
            'name'    => esc_html( $b->customer_name ),
            'ref'     => esc_html( $b->booking_ref ),
            'concept' => esc_html( $this->charge->concept ?? 'Extra' ),
            'amount'  => \AmirBooking\Core\Currency::format( (float) ( $this->charge->amount_mxn ?? 50 ) ),
        ] ) . '</p>';
    }
}

// ── Email: se anuló un extra ───────────────────────────────────────────────

class ExtraRefundedEmail extends BaseEmail {

    public function __construct( object $booking, private string $extra_name, private float $amount ) {
        parent::__construct( $booking );
    }

    protected function type_key(): string {
        return 'extra_refunded';
    }

    public static function text_fields(): array {
        return [
            'subject' => [ 'label' => self::field_label( 'Asunto', 'Subject' ), 'es' => 'Un extra de tu reserva {ref} fue anulado', 'en' => 'An extra on your booking {ref} was cancelled' ],
            'title'   => [ 'label' => self::field_label( 'Título', 'Title' ), 'es' => 'Extra anulado', 'en' => 'Extra cancelled' ],
            'body'    => [ 'label' => self::field_label( 'Mensaje', 'Message' ), 'es' => 'Hola <strong>{name}</strong>,<br>No podemos ofrecer <strong>{extra}</strong> en tu reserva <strong>{ref}</strong>. Te devolvemos <strong>{amount}</strong>. El resto de tu reserva sigue confirmado.', 'en' => 'Hello <strong>{name}</strong>,<br>We are unable to provide <strong>{extra}</strong> on your booking <strong>{ref}</strong>. We are refunding <strong>{amount}</strong>. The rest of your booking remains confirmed.' ],
        ];
    }

    protected function get_subject(): string {
        return $this->text( 'subject', [ 'ref' => $this->booking->booking_ref ] );
    }

    protected function get_body_content(): string {
        $b = $this->booking;
        // Sin nombre/importe (vista de prueba de TourFlow → Emails) se muestran ejemplos.
        return '<h1>' . $this->text( 'title' ) . '</h1><p>' . $this->text( 'body', [
            'name'   => esc_html( $b->customer_name ),
            'ref'    => esc_html( $b->booking_ref ),
            'extra'  => esc_html( $this->extra_name ),
            'amount' => \AmirBooking\Core\Currency::format( $this->amount ),
        ] ) . '</p>';
    }
}

// ── Email: tour de la lista de interés abrió ────────────────────────────────

class TourOpenedEmail extends BaseEmail {

    /**
     * Sin emoji ni "completá tu pago" en el asunto — la combinación
     * entusiasmo + pedido de pago + link es un patrón clásico que Gmail
     * suele filtrar como spam en plantillas nuevas sin historial de envío,
     * aunque wp_mail() devuelva éxito (confirmado: el mismo mecanismo que
     * confirmación/reprogramación, que sí llegan, con este único cambio
     * de contenido). El CTA de pago queda solo en el cuerpo, como en el
     * resto de los emails transaccionales del sistema.
     */
    protected function type_key(): string {
        return 'tour_opened';
    }

    public static function text_fields(): array {
        return [
            'subject'     => [ 'label' => self::field_label( 'Asunto', 'Subject' ), 'es' => '{tour} ya tiene fecha confirmada', 'en' => '{tour} now has a confirmed date' ],
            'intro_title' => [ 'label' => self::field_label( 'Título', 'Title' ), 'es' => '¡Buenas noticias!', 'en' => 'Good news!' ],
            'intro_body'  => [ 'label' => self::field_label( 'Saludo', 'Greeting' ), 'es' => 'Hola <strong>{name}</strong>,<br>Nos pediste que te avisáramos cuando <strong>{tour}</strong> abriera — y ya está disponible. Tu lugar para el {date} está reservado — completá el pago para confirmarlo.', 'en' => "Hello <strong>{name}</strong>,<br>You asked us to let you know when <strong>{tour}</strong> opened — and it's now available. Your spot for {date} is reserved — complete the payment to confirm it." ],
        ];
    }

    protected function get_subject(): string {
        return $this->text( 'subject', [ 'tour' => $this->booking->tour_name ] );
    }

    protected function get_body_content(): string {
        $b = $this->booking;

        $intro = '<h1>' . $this->text( 'intro_title' ) . '</h1>'
               . '<p>' . $this->text( 'intro_body', [
                   'name' => esc_html( $b->customer_name ), 'tour' => esc_html( $b->tour_name ), 'date' => esc_html( $this->fmt_date( $b->tour_date ) ),
               ] ) . '</p>';

        $ref_box = '<div class="ref-box">
          <div class="ref-label">' . $this->t('booking_ref') . '</div>
          <div class="ref-value">' . esc_html( $b->booking_ref ) . '</div>
        </div>';

        return $intro . $ref_box . '<p style="text-align:center;margin-top:24px;">'
             . '<a href="' . esc_url( $this->verify_url() ) . '" class="btn">' . esc_html( $this->t('pay_now') ) . '</a>'
             . '</p>';
    }
}

// ── Email: reserva manual cargada por el operador, pendiente de pago ───────

class PaymentLinkEmail extends BaseEmail {

    protected function type_key(): string {
        return 'payment_link';
    }

    public static function text_fields(): array {
        return [
            'subject'     => [ 'label' => self::field_label( 'Asunto', 'Subject' ), 'es' => 'Completá el pago de tu reserva — {ref}', 'en' => 'Complete payment for your booking — {ref}' ],
            'intro_title' => [ 'label' => self::field_label( 'Título', 'Title' ), 'es' => 'Tu reserva está lista 🎉', 'en' => 'Your booking is ready 🎉' ],
            'intro_body'  => [ 'label' => self::field_label( 'Saludo', 'Greeting' ), 'es' => 'Hola <strong>{name}</strong>,<br>Ya armamos tu reserva para <strong>{tour}</strong> el {date} — solo falta completar el pago para confirmarla.', 'en' => "Hello <strong>{name}</strong>,<br>We've set up your booking for <strong>{tour}</strong> on {date} — just complete the payment to confirm it." ],
        ];
    }

    protected function get_subject(): string {
        return $this->text( 'subject', [ 'ref' => $this->booking->booking_ref ] );
    }

    protected function get_body_content(): string {
        $b = $this->booking;

        $intro = '<h1>' . $this->text( 'intro_title' ) . '</h1>'
               . '<p>' . $this->text( 'intro_body', [
                   'name' => esc_html( $b->customer_name ), 'tour' => esc_html( $b->tour_name ), 'date' => esc_html( $this->fmt_date( $b->tour_date ) ),
               ] ) . '</p>';

        $ref_box = '<div class="ref-box">
          <div class="ref-label">' . $this->t('booking_ref') . '</div>
          <div class="ref-value">' . esc_html( $b->booking_ref ) . '</div>
        </div>';

        $custom_note = '';
        if ( ! empty( $b->custom_email_note ) ) {
            $custom_note = '<div style="background:#e8f5e9;border-left:4px solid ' . esc_attr( $this->brand_color() ) . ';padding:12px 16px;'
                         . 'margin:16px 0;border-radius:0 8px 8px 0;">'
                         . '<p style="font-size:14px;color:#1a2e24;margin:0;">'
                         . '<strong>' . esc_html( $this->t('operator_note') ) . '</strong><br>'
                         . nl2br( esc_html( $b->custom_email_note ) )
                         . '</p></div>';
        }

        return $intro . $ref_box . $custom_note . '<p style="text-align:center;margin-top:24px;">'
             . '<a href="' . esc_url( $this->verify_url() ) . '" class="btn">' . esc_html( $this->t('pay_now') ) . '</a>'
             . '</p>';
    }
}

// ── Email: pago rechazado — actualizá tu tarjeta ────────────────────────────
// Se envía UNA vez, en el primer intento de pago fallido de una reserva
// (BookingManager::record_payment_failure()). La reserva sigue guardada hasta
// `{deadline}` (PendingExpiry::hold_deadline()) — mismo criterio de las
// plataformas de alquiler vacacional con una tarjeta inválida: no se asume
// ninguna obligación de pago, pero se congela el lugar un rato para que el
// cliente corrija los datos.

class PaymentFailedEmail extends BaseEmail {

    protected function type_key(): string {
        return 'payment_failed';
    }

    public static function text_fields(): array {
        return [
            'subject'     => [ 'label' => self::field_label( 'Asunto', 'Subject' ), 'es' => 'No pudimos procesar tu pago — {ref}', 'en' => "We couldn't process your payment — {ref}" ],
            'intro_title' => [ 'label' => self::field_label( 'Título', 'Title' ), 'es' => 'Tu pago no se pudo completar', 'en' => "Your payment couldn't be completed" ],
            'intro_body'  => [ 'label' => self::field_label( 'Mensaje', 'Message' ), 'es' => 'Hola <strong>{name}</strong>,<br>Intentamos cobrar tu reserva de <strong>{tour}</strong> para el {date} pero el pago fue rechazado (datos de la tarjeta incorrectos, fondos insuficientes o rechazo del banco).<br><br>No pasa nada: <strong>te guardamos el lugar hasta el {deadline}</strong>. Revisá los datos o usá otra tarjeta y completá el pago desde el botón de abajo.', 'en' => "Hello <strong>{name}</strong>,<br>We tried to charge your booking for <strong>{tour}</strong> on {date} but the payment was declined (incorrect card details, insufficient funds or a bank refusal).<br><br>No worries: <strong>we're holding your spot until {deadline}</strong>. Check your details or use another card and complete the payment with the button below." ],
            'button'      => [ 'label' => self::field_label( 'Botón', 'Button' ), 'es' => 'Actualizar mi tarjeta y pagar', 'en' => 'Update my card and pay' ],
            'footer_note' => [ 'label' => self::field_label( 'Aviso de vencimiento', 'Expiry notice' ), 'es' => 'Pasado ese plazo la reserva se cancela sola y el lugar vuelve a estar disponible para otras personas.', 'en' => 'After that time the booking is cancelled automatically and the spot becomes available to other people again.' ],
        ];
    }

    protected function get_subject(): string {
        return $this->text( 'subject', [ 'ref' => $this->booking->booking_ref ] );
    }

    /** Fecha/hora límite del plazo de gracia, en la hora local del sitio. */
    private function deadline_label(): string {
        $ts = \AmirBooking\Core\PendingExpiry::hold_deadline( $this->booking );
        return $this->lang === 'en' ? gmdate( 'M j, Y g:i A', $ts ) : gmdate( 'd/m/Y H:i', $ts ) . ' h';
    }

    protected function get_body_content(): string {
        $b = $this->booking;

        $intro = '<h1>' . $this->text( 'intro_title' ) . '</h1>'
               . '<p>' . $this->text( 'intro_body', [
                   'name'     => esc_html( $b->customer_name ),
                   'tour'     => esc_html( $b->tour_name ),
                   'date'     => esc_html( $this->fmt_date( $b->tour_date ) ),
                   'deadline' => esc_html( $this->deadline_label() ),
               ] ) . '</p>';

        $ref_box = '<div class="ref-box">
          <div class="ref-label">' . $this->t('booking_ref') . '</div>
          <div class="ref-value">' . esc_html( $b->booking_ref ) . '</div>
        </div>';

        return $intro . $ref_box . '<p style="text-align:center;margin-top:24px;">'
             . '<a href="' . esc_url( $this->verify_url() ) . '" class="btn">' . esc_html( $this->text( 'button' ) ) . '</a>'
             . '</p>'
             . '<p style="text-align:center;font-size:12px;color:#5a7068;">' . $this->text( 'footer_note' ) . '</p>';
    }
}

// ── Email: reserva reprogramada ─────────────────────────────────────────────
// Bug real encontrado probando en vivo: reprogramar desde el admin actualizaba
// la reserva pero nunca avisaba al cliente — ver send_reschedule_notice().

class RescheduleEmail extends BaseEmail {

    protected function type_key(): string {
        return 'reschedule';
    }

    public static function text_fields(): array {
        return [
            'subject'       => [ 'label' => self::field_label( 'Asunto', 'Subject' ), 'es' => '🔄 Tu reserva fue reprogramada — {ref}', 'en' => '🔄 Your booking was rescheduled — {ref}' ],
            'intro_title'   => [ 'label' => self::field_label( 'Título', 'Title' ), 'es' => 'Tu reserva cambió de fecha', 'en' => 'Your booking date has changed' ],
            'intro_body'    => [ 'label' => self::field_label( 'Saludo', 'Greeting' ), 'es' => 'Hola <strong>{name}</strong>,<br>Tu reserva <strong>{ref}</strong> fue reprogramada. Estos son los nuevos detalles:', 'en' => 'Hello <strong>{name}</strong>,<br>Your booking <strong>{ref}</strong> was rescheduled. Here are the new details:' ],
            'footer_prompt' => [ 'label' => self::field_label( 'Pie', 'Footer' ), 'es' => '¿La nueva fecha no te sirve? Escribinos y lo resolvemos.', 'en' => "Does the new date not work for you? Message us and we'll sort it out." ],
        ];
    }

    protected function get_subject(): string {
        return $this->text( 'subject', [ 'ref' => $this->booking->booking_ref ] );
    }

    protected function get_body_content(): string {
        $b = $this->booking;

        $intro = '<h1>' . $this->text( 'intro_title' ) . '</h1>'
               . '<p>' . $this->text( 'intro_body', [ 'name' => esc_html( $b->customer_name ), 'ref' => esc_html( $b->booking_ref ) ] ) . '</p>';

        $wa     = get_option( 'amir_wa_phone', '' );
        $footer = $wa ? '<p style="text-align:center;margin-top:24px;font-size:13px;color:#5a7068;">'
                . $this->text( 'footer_prompt' )
                . ' ' . $this->t('wa_help') . ': <a href="https://wa.me/' . esc_attr( $wa ) . '" style="color:' . esc_attr( $this->brand_color() ) . ';">wa.me/' . esc_html( $wa ) . '</a></p>' : '';

        return $intro . $this->booking_info_table() . $footer;
    }
}

// ── Email: proveedor externo, nueva reserva a confirmar ──────────────────────
// Marketplace de proveedores (§ 11 CONTRIBUTING.md). Se envía al proveedor
// (no al cliente — usa $to_override) con los datos de contacto completos del
// cliente y los links de Aprobar/Rechazar tokenizados. Reusado tal cual para
// el recordatorio a las 24h (mismo token, no se regenera).

class ProviderNoticeEmail extends BaseEmail {

    protected function type_key(): string {
        return 'provider_notice';
    }

    public static function text_fields(): array {
        return [
            'subject'       => [ 'label' => self::field_label( 'Asunto', 'Subject' ), 'es' => 'Nueva reserva por confirmar — {ref}', 'en' => 'New booking to confirm — {ref}' ],
            'intro_title'   => [ 'label' => self::field_label( 'Título', 'Title' ), 'es' => 'Nueva reserva para confirmar disponibilidad', 'en' => 'New booking to confirm availability' ],
            'intro_body'    => [ 'label' => self::field_label( 'Saludo', 'Greeting' ), 'es' => 'Hola {name},<br>Recibiste una nueva reserva desde TourFlow para <strong>{tour}</strong>. Por favor confirmá si tenés disponibilidad.', 'en' => 'Hello {name},<br>You received a new booking from TourFlow for <strong>{tour}</strong>. Please confirm whether you have availability.' ],
            'deadline_note' => [ 'label' => self::field_label( 'Aviso de vencimiento', 'Expiration notice' ), 'es' => 'Si no respondés dentro de {hours} horas, la reserva se cancelará automáticamente y se reembolsará al cliente.', 'en' => "If you don't respond within {hours} hours, the booking will be automatically cancelled and refunded to the client." ],
            'hidden_client_note' => [ 'label' => self::field_label( 'Aviso de datos ocultos', 'Hidden details notice' ), 'es' => 'Los datos de contacto del cliente te los mandamos apenas confirmes.', 'en' => "We'll send you the customer's contact details as soon as you confirm." ],
        ];
    }

    protected function get_subject(): string {
        return $this->text( 'subject', [ 'ref' => $this->booking->booking_ref ] );
    }

    protected function get_body_content(): string {
        $b = $this->booking;
        $greeting_name = $b->provider_contact_name ?: $b->provider_business_name;

        $intro = '<h1>' . $this->text( 'intro_title' ) . '</h1>'
               . '<p>' . $this->text( 'intro_body', [ 'name' => esc_html( $greeting_name ), 'tour' => esc_html( $b->tour_name ) ] ) . '</p>';

        // Cuándo ve el proveedor los datos de contacto del cliente — opción
        // configurable (2026-10, pedido del cliente, GUIA-CIRCUITO-
        // PROVEEDORES-EXTERNOS.md): 'approval' oculta nombre/email/teléfono/
        // pedidos especiales en ESTE primer email — se le mandan aparte recién
        // si confirma (ver ProviderClientDetailsEmail, disparada por
        // amir_provider_booking_approved). 'request' (default) es el
        // comportamiento de siempre.
        $reveal_now = get_option( 'amir_provider_reveal_client_at', 'request' ) !== 'approval';

        $special = '';
        if ( $reveal_now && ! empty( $b->special_requests ) ) {
            $special = '<tr><td>' . $this->t('special_requests') . '</td><td>' . nl2br( esc_html( $b->special_requests ) ) . '</td></tr>';
        }

        // Habitación (2026-10, GUIA-CIRCUITO-PROVEEDORES-EXTERNOS.md): no hay
        // horario/schedule_id como un tour — check-in/check-out en su lugar,
        // "huéspedes" en vez de adultos/niños/bebés (una reserva de
        // habitación siempre guarda todo en `adults`, ver RoomBookingManager).
        if ( $b->item_type === 'room' ) {
            $stay_rows = '
          <tr><td>' . $this->t('check_in') . '</td><td>' . $this->fmt_date( $b->tour_date ) . '</td></tr>
          <tr><td>' . $this->t('check_out') . '</td><td>' . $this->fmt_date( $b->check_out_date ) . '</td></tr>
          <tr><td>' . $this->t('guests') . '</td><td>' . (int) $b->adults . '</td></tr>';
        } else {
            $stay_rows = '
          <tr><td>' . $this->t('date') . '</td><td>' . $this->fmt_date( $b->tour_date ) . '</td></tr>
          <tr><td>' . $this->t('time') . '</td><td>' . ( $b->time_start ? $this->fmt_time( $b->time_start ) : '—' ) . '</td></tr>
          <tr><td>' . $this->t('people') . '</td><td>' . $this->pax_summary() . '</td></tr>';
        }

        $client_rows = $reveal_now
            ? '
          <tr><td>' . $this->t('client') . '</td><td>' . esc_html( $b->customer_name ) . '</td></tr>
          <tr><td>' . $this->t('contact') . '</td><td>' . esc_html( $b->customer_email ) . ( $b->customer_phone ? ' / ' . esc_html( $b->customer_phone ) : '' ) . '</td></tr>'
            : '
          <tr><td>' . $this->t('client') . '</td><td style="color:#5a7068;font-style:italic;">' . esc_html( $this->text( 'hidden_client_note' ) ) . '</td></tr>';

        $details = '
        <table class="info-table">
          <tr><td>' . $this->t('reference') . '</td><td>' . esc_html( $b->booking_ref ) . '</td></tr>'
          . $stay_rows . $client_rows
          . $special . '
        </table>';

        $response_hours = (int) get_option( 'amir_provider_response_hours', 48 );
        $deadline_note = '<p style="font-size:13px;color:#5a7068;">' . $this->text( 'deadline_note', [ 'hours' => $response_hours ] ) . '</p>';

        $actions = '<p style="text-align:center;margin-top:24px;">'
            . '<a href="' . esc_url( $this->provider_action_url( 'approve' ) ) . '" class="btn">✅ ' . $this->t('approve') . '</a>'
            . '&nbsp;&nbsp;'
            . '<a href="' . esc_url( $this->provider_action_url( 'reject' ) ) . '" class="btn btn-outline">❌ ' . $this->t('reject') . '</a>'
            . '</p>';

        return $intro . $details . $deadline_note . $actions;
    }

    /**
     * Link a la pantalla de confirmación en /proveedor-reserva/ (no ejecuta
     * la acción directo — evita que scanners de email/antivirus corporativos
     * disparen la aprobación/rechazo por prefetch). Ver Shortcodes::provider_action().
     */
    private function provider_action_url( string $do ): string {
        $page_id = (int) get_option( 'amir_provider_page_id', 0 );
        $base    = $page_id ? get_permalink( $page_id ) : false;
        $base    = $base ?: ( \AmirBooking\Core\FrontendUrl::base() . '/proveedor-reserva/' );

        return add_query_arg(
            [
                'ref'   => $this->booking->booking_ref,
                'token' => $this->booking->provider_response_token ?? '',
                'do'    => $do,
            ],
            $base
        );
    }
}

// ── Email: datos de contacto del cliente, revelados recién al confirmar ──────
// Solo se envía cuando amir_provider_reveal_client_at='approval' — el primer
// email (ProviderNoticeEmail) ocultó nombre/email/teléfono/pedidos especiales
// a propósito; este es el complemento que los entrega una vez que el
// proveedor ya se comprometió. 2026-10, GUIA-CIRCUITO-PROVEEDORES-EXTERNOS.md.

class ProviderClientDetailsEmail extends BaseEmail {

    protected function type_key(): string {
        return 'provider_client_details';
    }

    public static function text_fields(): array {
        return [
            'subject'     => [ 'label' => self::field_label( 'Asunto', 'Subject' ), 'es' => 'Datos de contacto del cliente — {ref}', 'en' => 'Customer contact details — {ref}' ],
            'intro_title' => [ 'label' => self::field_label( 'Título', 'Title' ), 'es' => '¡Gracias por confirmar!', 'en' => 'Thanks for confirming!' ],
            'intro_body'  => [ 'label' => self::field_label( 'Saludo', 'Greeting' ), 'es' => 'Hola {name},<br>Acá tenés los datos de contacto del cliente de la reserva {ref}.', 'en' => 'Hello {name},<br>Here are the customer\'s contact details for booking {ref}.' ],
        ];
    }

    protected function get_subject(): string {
        return $this->text( 'subject', [ 'ref' => $this->booking->booking_ref ] );
    }

    protected function get_body_content(): string {
        $b = $this->booking;
        $greeting_name = $b->provider_contact_name ?: $b->provider_business_name;

        $intro = '<h1>' . $this->text( 'intro_title' ) . '</h1>'
               . '<p>' . $this->text( 'intro_body', [ 'name' => esc_html( $greeting_name ), 'ref' => esc_html( $b->booking_ref ) ] ) . '</p>';

        $special = '';
        if ( ! empty( $b->special_requests ) ) {
            $special = '<tr><td>' . $this->t('special_requests') . '</td><td>' . nl2br( esc_html( $b->special_requests ) ) . '</td></tr>';
        }

        $details = '
        <table class="info-table">
          <tr><td>' . $this->t('client') . '</td><td>' . esc_html( $b->customer_name ) . '</td></tr>
          <tr><td>' . $this->t('contact') . '</td><td>' . esc_html( $b->customer_email ) . ( $b->customer_phone ? ' / ' . esc_html( $b->customer_phone ) : '' ) . '</td></tr>'
          . $special . '
        </table>';

        return $intro . $details;
    }
}

// ── Email: aviso interino al cliente mientras se confirma con el proveedor ──
// Su pago ya se procesó — este correo evita que se pregunte por qué no
// recibió la confirmación habitual. No nombra al proveedor (aviso discreto,
// mismo criterio que el badge de la ficha del tour).

class ProviderPendingNoticeEmail extends BaseEmail {

    protected function type_key(): string {
        return 'provider_pending';
    }

    public static function text_fields(): array {
        return [
            'subject'     => [ 'label' => self::field_label( 'Asunto', 'Subject' ), 'es' => 'Estamos confirmando tu reserva — {ref}', 'en' => "We're confirming your booking — {ref}" ],
            'intro_title' => [ 'label' => self::field_label( 'Título', 'Title' ), 'es' => 'Tu reserva fue recibida', 'en' => 'Your booking was received' ],
            'intro_body'  => [ 'label' => self::field_label( 'Saludo', 'Greeting' ), 'es' => 'Hola <strong>{name}</strong>,<br>Tu pago se procesó correctamente. Estamos confirmando disponibilidad con el operador local para tu reserva del {date} — te avisamos en cuanto quede confirmada.', 'en' => "Hello <strong>{name}</strong>,<br>Your payment was processed successfully. We're confirming availability with the local operator for your booking on {date} — we'll let you know as soon as it's confirmed." ],
        ];
    }

    protected function get_subject(): string {
        return $this->text( 'subject', [ 'ref' => $this->booking->booking_ref ] );
    }

    protected function get_body_content(): string {
        $b = $this->booking;

        $intro = '<h1>' . $this->text( 'intro_title' ) . '</h1>'
               . '<p>' . $this->text( 'intro_body', [
                   'name' => esc_html( $b->customer_name ), 'date' => esc_html( $this->fmt_date( $b->tour_date ) ),
               ] ) . '</p>';

        $ref_box = '<div class="ref-box">
          <div class="ref-label">' . $this->t('booking_ref') . '</div>
          <div class="ref-value">' . esc_html( $b->booking_ref ) . '</div>
        </div>';

        $footer = '<p style="text-align:center;font-size:13px;margin-top:12px;">'
            . '<a href="' . esc_url( $this->verify_url() ) . '" style="color:#5a7068;">' . esc_html( $this->t('view_status') ) . '</a>'
            . '</p>';

        return $intro . $ref_box . $footer;
    }
}

/**
 * Aviso al cliente de que su solicitud de fecha se recibió — sin cobrar
 * todavía. Cubre los dos orígenes que disparan amir_booking_date_requested:
 * tours "solo a pedido" (BookingManager::create_pending()) y "solicitar
 * otra fecha" en un tour de fecha fija (BookingManager::create_date_request()).
 * Mismo texto que ya usa el widget (own_request_sent_title/own_request_sent_sub
 * en i18n.js) para no prometer algo distinto por email de lo que ya vio en
 * pantalla.
 */
class DateRequestedEmail extends BaseEmail {

    protected function type_key(): string {
        return 'date_requested';
    }

    public static function text_fields(): array {
        return [
            'subject'     => [ 'label' => self::field_label( 'Asunto', 'Subject' ), 'es' => 'Recibimos tu solicitud — {ref}', 'en' => 'We received your request — {ref}' ],
            'intro_title' => [ 'label' => self::field_label( 'Título', 'Title' ), 'es' => '¡Solicitud recibida!', 'en' => 'Request received!' ],
            'intro_body'  => [ 'label' => self::field_label( 'Saludo', 'Greeting' ), 'es' => 'Hola <strong>{name}</strong>,<br>Recibimos tu solicitud para <strong>{tour}</strong> el {date}. Todavía no te cobramos nada — te confirmamos disponibilidad y te mandamos el link de pago por email en cuanto la revisemos.', 'en' => "Hello <strong>{name}</strong>,<br>We received your request for <strong>{tour}</strong> on {date}. We haven't charged you anything yet — we'll confirm availability and email you the payment link once we review it." ],
        ];
    }

    protected function get_subject(): string {
        return $this->text( 'subject', [ 'ref' => $this->booking->booking_ref ] );
    }

    protected function get_body_content(): string {
        $b = $this->booking;

        $intro = '<h1>' . $this->text( 'intro_title' ) . '</h1>'
               . '<p>' . $this->text( 'intro_body', [
                   'name' => esc_html( $b->customer_name ),
                   'tour' => esc_html( $b->tour_name ?? '' ),
                   'date' => esc_html( $this->fmt_date( $b->tour_date ) ),
               ] ) . '</p>';

        $ref_box = '<div class="ref-box">
          <div class="ref-label">' . $this->t('booking_ref') . '</div>
          <div class="ref-value">' . esc_html( $b->booking_ref ) . '</div>
        </div>';

        $footer = '<p style="text-align:center;font-size:13px;margin-top:12px;">'
            . '<a href="' . esc_url( $this->verify_url() ) . '" style="color:#5a7068;">' . esc_html( $this->t('view_status') ) . '</a>'
            . '</p>';

        return $intro . $ref_box . $footer;
    }
}

/**
 * Aviso al cliente cuando el operador rechaza una solicitud de fecha (tour
 * de fecha fija que pidió otra fecha, o tour "solo a pedido") — bug real
 * reportado por el cliente (2026-08-14): rechazar una solicitud no le
 * avisaba nada al cliente. Incluye el mensaje opcional del operador
 * (`custom_email_note`, mismo campo/caja que ya usan ConfirmationEmail y
 * CancellationEmail para "Nota del operador") con el motivo o una
 * sugerencia alternativa.
 */
class DateRequestRejectedEmail extends BaseEmail {

    protected function type_key(): string {
        return 'date_request_rejected';
    }

    public static function text_fields(): array {
        return [
            'subject'     => [ 'label' => self::field_label( 'Asunto', 'Subject' ), 'es' => 'No podemos confirmar tu solicitud — {ref}', 'en' => "We can't confirm your request — {ref}" ],
            'intro_title' => [ 'label' => self::field_label( 'Título', 'Title' ), 'es' => 'Tu solicitud no fue posible', 'en' => "Your request wasn't possible" ],
            'intro_body'  => [ 'label' => self::field_label( 'Saludo', 'Greeting' ), 'es' => 'Hola <strong>{name}</strong>,<br>No pudimos confirmar tu solicitud para <strong>{tour}</strong> el {date}. No te cobramos nada.', 'en' => "Hello <strong>{name}</strong>,<br>We weren't able to confirm your request for <strong>{tour}</strong> on {date}. You haven't been charged anything." ],
        ];
    }

    protected function get_subject(): string {
        return $this->text( 'subject', [ 'ref' => $this->booking->booking_ref ] );
    }

    protected function get_body_content(): string {
        $b = $this->booking;

        $intro = '<h1>' . $this->text( 'intro_title' ) . '</h1>'
               . '<p>' . $this->text( 'intro_body', [
                   'name' => esc_html( $b->customer_name ),
                   'tour' => esc_html( $b->tour_name ?? '' ),
                   'date' => esc_html( $this->fmt_date( $b->tour_date ) ),
               ] ) . '</p>';

        $ref_box = '<div class="ref-box">
          <div class="ref-label">' . $this->t('booking_ref') . '</div>
          <div class="ref-value">' . esc_html( $b->booking_ref ) . '</div>
        </div>';

        // Mismo patrón exacto que ConfirmationEmail/CancellationEmail para
        // el mensaje libre del operador — no inventar una caja nueva.
        $custom_note = '';
        if ( ! empty( $b->custom_email_note ) ) {
            $custom_note = '<div style="background:#e8f5e9;border-left:4px solid ' . esc_attr( $this->brand_color() ) . ';padding:12px 16px;'
                         . 'margin:16px 0;border-radius:0 8px 8px 0;">'
                         . '<p style="font-size:14px;color:#1a2e24;margin:0;">'
                         . '<strong>' . esc_html( $this->t('operator_note') ) . '</strong><br>'
                         . nl2br( esc_html( $b->custom_email_note ) )
                         . '</p></div>';
        }

        $footer = '<p style="text-align:center;font-size:13px;margin-top:12px;">'
            . '<a href="' . esc_url( \AmirBooking\Core\FrontendUrl::base() . ( $this->lang === \AmirBooking\Core\Languages::default_lang() ? '/tours/' : "/{$this->lang}/" ) ) . '" style="color:#5a7068;">' . esc_html( $this->lang === 'es' ? 'Ver otros tours' : 'Browse other tours' ) . '</a>'
            . '</p>';

        return $intro . $ref_box . $custom_note . $footer;
    }
}

/**
 * Link de pago para el SALDO restante de un depósito parcial ("Depósito
 * parcial por tour") — la reserva ya está confirmada (el depósito ya se
 * cobró), esto es para cobrar el resto online en vez de en persona.
 * Wording distinto de PaymentLinkEmail a propósito: ahí la reserva todavía
 * no está confirmada, acá sí — "completá el pago" sería engañoso.
 */
class BalancePaymentLinkEmail extends BaseEmail {

    protected function type_key(): string {
        return 'balance_payment_link';
    }

    private function balance_mxn(): float {
        $deposit_charged = round( (float) $this->booking->total_mxn * (int) ( $this->booking->deposit_pct ?? 0 ) / 100, 2 );
        return round( (float) $this->booking->total_mxn - $deposit_charged, 2 );
    }

    public static function text_fields(): array {
        return [
            'subject'     => [ 'label' => self::field_label( 'Asunto', 'Subject' ), 'es' => 'Saldo pendiente de tu reserva — {ref}', 'en' => 'Remaining balance for your booking — {ref}' ],
            'intro_title' => [ 'label' => self::field_label( 'Título', 'Title' ), 'es' => 'Falta el saldo de tu reserva', 'en' => 'Your booking has a remaining balance' ],
            'intro_body'  => [ 'label' => self::field_label( 'Saludo', 'Greeting' ), 'es' => 'Hola <strong>{name}</strong>,<br>Tu reserva para <strong>{tour}</strong> el {date} ya está confirmada — solo falta el saldo restante de <strong>{balance}</strong>.', 'en' => 'Hello <strong>{name}</strong>,<br>Your booking for <strong>{tour}</strong> on {date} is already confirmed — you just have a remaining balance of <strong>{balance}</strong>.' ],
        ];
    }

    protected function get_subject(): string {
        return $this->text( 'subject', [ 'ref' => $this->booking->booking_ref ] );
    }

    protected function get_body_content(): string {
        $b = $this->booking;

        $intro = '<h1>' . $this->text( 'intro_title' ) . '</h1>'
               . '<p>' . $this->text( 'intro_body', [
                   'name'    => esc_html( $b->customer_name ),
                   'tour'    => esc_html( $b->tour_name ?? '' ),
                   'date'    => esc_html( $this->fmt_date( $b->tour_date ) ),
                   'balance' => esc_html( \AmirBooking\Core\Currency::format( $this->balance_mxn() ) ),
               ] ) . '</p>';

        $ref_box = '<div class="ref-box">
          <div class="ref-label">' . $this->t('booking_ref') . '</div>
          <div class="ref-value">' . esc_html( $b->booking_ref ) . '</div>
        </div>';

        $custom_note = '';
        if ( ! empty( $b->custom_email_note ) ) {
            $custom_note = '<div style="background:#e8f5e9;border-left:4px solid ' . esc_attr( $this->brand_color() ) . ';padding:12px 16px;'
                         . 'margin:16px 0;border-radius:0 8px 8px 0;">'
                         . '<p style="font-size:14px;color:#1a2e24;margin:0;">'
                         . '<strong>' . esc_html( $this->t('operator_note') ) . '</strong><br>'
                         . nl2br( esc_html( $b->custom_email_note ) )
                         . '</p></div>';
        }

        return $intro . $ref_box . $custom_note . '<p style="text-align:center;margin-top:24px;">'
             . '<a href="' . esc_url( ( $this->booking->charge_pay_url ?? '' ) ?: $this->verify_url() ) . '" class="btn">' . esc_html( $this->t('pay_now') ) . '</a>'
             . '</p>';
    }
}

/**
 * Recibo corto cuando el cliente paga el saldo restante (vía el link de
 * arriba, o registrado a mano por el operador desde "💰 Marcar saldo
 * cobrado" — en ese caso este email NO se manda, ver
 * BookingManager::confirm(), el registro manual no dispara
 * amir_booking_balance_paid con intención de avisar, es solo un asiento
 * interno). A propósito NO reusa ConfirmationEmail — la reserva ya estaba
 * confirmada, reenviar "¡reserva confirmada!" completo sería confuso.
 */
class BalancePaidEmail extends BaseEmail {

    protected function type_key(): string {
        return 'balance_paid';
    }

    public static function text_fields(): array {
        return [
            'subject'     => [ 'label' => self::field_label( 'Asunto', 'Subject' ), 'es' => 'Recibimos tu pago — {ref}', 'en' => 'We received your payment — {ref}' ],
            'intro_title' => [ 'label' => self::field_label( 'Título', 'Title' ), 'es' => '¡Saldo recibido! ✅', 'en' => 'Balance received! ✅' ],
            'intro_body'  => [ 'label' => self::field_label( 'Saludo', 'Greeting' ), 'es' => 'Hola <strong>{name}</strong>,<br>Recibimos el saldo restante de tu reserva para <strong>{tour}</strong> el {date}. Ya está todo pago — nos vemos pronto.', 'en' => "Hello <strong>{name}</strong>,<br>We received the remaining balance for your booking for <strong>{tour}</strong> on {date}. Everything is paid — see you soon." ],
        ];
    }

    protected function get_subject(): string {
        return $this->text( 'subject', [ 'ref' => $this->booking->booking_ref ] );
    }

    protected function get_body_content(): string {
        $b = $this->booking;

        $intro = '<h1>' . $this->text( 'intro_title' ) . '</h1>'
               . '<p>' . $this->text( 'intro_body', [
                   'name' => esc_html( $b->customer_name ),
                   'tour' => esc_html( $b->tour_name ?? '' ),
                   'date' => esc_html( $this->fmt_date( $b->tour_date ) ),
               ] ) . '</p>';

        $ref_box = '<div class="ref-box">
          <div class="ref-label">' . $this->t('booking_ref') . '</div>
          <div class="ref-value">' . esc_html( $b->booking_ref ) . '</div>
        </div>';

        return $intro . $ref_box;
    }
}

// ── Mensaje libre del operador al cliente ──────────────────────────────────────
// Pedido explícito del cliente (2026-11-21), pensando en Piera/Panel rápido:
// "el operador debe poder enviarle mensajes al cliente". A diferencia de los
// demás emails de esta clase, el cuerpo entero es texto que el operador
// escribe en el momento (QuickSection::handle_send_message()) — no hay copia
// fija que editar desde TourFlow → Emails, así que no suma text_fields().
// Recibir una respuesta del cliente queda fuera a propósito (pedido explícito
// del cliente, "más difícil de implementar" — necesitaría un canal de
// entrada, ej. WhatsApp Business API, agendado para otra sesión).
class CustomerMessageEmail extends BaseEmail {

    private string $message_text;

    public function __construct( object $booking, string $message_text ) {
        parent::__construct( $booking );
        $this->message_text = $message_text;
    }

    protected function type_key(): string {
        return 'operator_message';
    }

    protected function get_subject(): string {
        return $this->lang === 'en'
            ? sprintf( 'New message about your booking — %s', $this->booking->booking_ref )
            : sprintf( 'Nuevo mensaje sobre tu reserva — %s', $this->booking->booking_ref );
    }

    protected function get_body_content(): string {
        $b       = $this->booking;
        $company = get_option( 'amir_company_name', 'TourFlow' );
        $is_en   = $this->lang === 'en';

        $intro = '<h1>' . ( $is_en ? 'You have a new message 💬' : 'Tenés un mensaje nuevo 💬' ) . '</h1>'
            . '<p>' . sprintf(
                $is_en
                    ? 'Hello <strong>%s</strong>, the team at <strong>%s</strong> sent you a message about your booking <strong>%s</strong>:'
                    : 'Hola <strong>%s</strong>, el equipo de <strong>%s</strong> te escribió sobre tu reserva <strong>%s</strong>:',
                esc_html( $b->customer_name ),
                esc_html( $company ),
                esc_html( $b->booking_ref )
            ) . '</p>';

        $message_box = '<div style="background:#f4f7f5;border-radius:8px;padding:16px 20px;margin:16px 0;white-space:pre-wrap;font-size:15px;">'
            . nl2br( esc_html( $this->message_text ) ) . '</div>';

        $footer_note = '<p style="font-size:13px;color:#5a7068;">' . ( $is_en
            ? 'If you need to reply, please reach us through our usual contact channels (phone/WhatsApp/email).'
            : 'Si necesitás responder, escribinos por los medios de contacto habituales (teléfono/WhatsApp/email).'
        ) . '</p>';

        return $intro . $message_box . $footer_note;
    }
}
