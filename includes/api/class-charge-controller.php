<?php
namespace AmirBooking\Api;

use AmirBooking\Core\BookingCharges;
use AmirBooking\Core\BookingManager;
use AmirBooking\Core\Currency;
use AmirBooking\Core\RateLimiter;

defined( 'ABSPATH' ) || exit;

/**
 * Pago de un cobro adicional (BookingCharges). El token de 256 bits del link es
 * la única credencial.
 *
 * GET  /wp-json/amir/v1/charges/{token}/pay     → página de pago
 * POST /wp-json/amir/v1/charges/{token}/intent  → inicia o retoma el pago
 * POST /wp-json/amir/v1/charges/{token}/confirm → verifica contra la pasarela
 *
 * La página la sirve el plugin (bajo /wp-json, que los sitios headless ya
 * exponen) para que el link funcione aunque el frontend no sepa de cobros.
 */
class ChargeController {

    private const NAMESPACE = 'amir/v1';
    private const BASE      = '/charges/(?P<token>[a-f0-9]{64})';

    public function register_routes(): void {
        foreach ( [
            'pay'     => [ \WP_REST_Server::READABLE, 'pay_page' ],
            'intent'  => [ \WP_REST_Server::CREATABLE, 'intent' ],
            'confirm' => [ \WP_REST_Server::CREATABLE, 'confirm' ],
        ] as $path => [ $methods, $callback ] ) {
            register_rest_route( self::NAMESPACE, self::BASE . '/' . $path, [
                'methods'             => $methods,
                'callback'            => [ $this, $callback ],
                'permission_callback' => '__return_true',
            ] );
        }
    }

    private function limited( string $action ): bool {
        return RateLimiter::too_many_attempts( "charge_{$action}_" . RateLimiter::client_ip(), 40, 300 );
    }

    public function intent( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $this->limited( 'intent' ) ) {
            return new \WP_REST_Response( [ 'error' => 'Too many attempts. Try again in a few minutes.' ], 429 );
        }
        $charge = BookingCharges::by_token( (string) $request->get_param( 'token' ) );
        if ( ! $charge ) {
            return new \WP_REST_Response( [ 'error' => 'Not found' ], 404 );
        }
        $result = BookingCharges::start_payment( $charge );
        if ( ! $result['success'] ) {
            return new \WP_REST_Response( [ 'error' => $result['error'] ], 422 );
        }
        return new \WP_REST_Response( [
            'gateway'   => $result['gateway'],
            'reference' => $result['reference'],
            'payload'   => $result['payload'],
        ], 200 );
    }

    public function confirm( \WP_REST_Request $request ): \WP_REST_Response {
        if ( $this->limited( 'confirm' ) ) {
            return new \WP_REST_Response( [ 'error' => 'Too many attempts. Try again in a few minutes.' ], 429 );
        }
        $charge = BookingCharges::by_token( (string) $request->get_param( 'token' ) );
        if ( ! $charge ) {
            return new \WP_REST_Response( [ 'error' => 'Not found' ], 404 );
        }
        $state = BookingCharges::verify( $charge );
        return new \WP_REST_Response( [ 'paid' => $state === 'paid', 'state' => $state ], 200 );
    }

    public function pay_page( \WP_REST_Request $request ): void {
        if ( ! headers_sent() ) {
            header( 'Content-Type: text/html; charset=utf-8' );
            header( 'Cache-Control: no-store, private' );
            header( 'Referrer-Policy: no-referrer' );
            header( 'X-Robots-Tag: noindex, nofollow' );
            header( 'X-Frame-Options: DENY' );
        }
        do_action( 'litespeed_control_set_nocache', 'tourflow charge page' );

        $charge = $this->limited( 'page' ) ? null : BookingCharges::by_token( (string) $request->get_param( 'token' ) );
        if ( ! $charge ) {
            status_header( 404 );
        }
        echo $this->render( $charge ); // phpcs:ignore WordPress.Security.EscapeOutput -- cada dato se escapa en render()
        exit;
    }

    /** Pública para poder probarla sin enviar cabeceras. */
    public function render( ?object $charge ): string {
        $booking = $charge ? ( new BookingManager() )->get_booking( (int) $charge->booking_id ) : null;
        $lang    = $booking->lang ?? 'en';
        $lang    = in_array( $lang, [ 'es', 'it' ], true ) ? $lang : 'en';
        $t       = self::texts( $lang );
        $company = get_option( 'amir_company_name', 'TourFlow' );
        $color   = sanitize_hex_color( (string) get_option( 'amir_brand_color', '#1D9E75' ) ) ?: '#1D9E75';

        $state = 'unavailable';
        if ( $charge && $booking ) {
            if ( in_array( $charge->status, [ 'paid', 'refunded' ], true ) ) {
                $state = $charge->status;
            } elseif ( $charge->status === 'pending' && in_array( $booking->status, BookingCharges::CHARGEABLE_STATUSES, true ) ) {
                $state = 'pending';
            }
        }

        $mode   = get_option( 'amir_stripe_mode', 'test' );
        $config = [
            'state'     => $state,
            'base'      => $charge ? rest_url( self::NAMESPACE . '/charges/' . $charge->token ) : '',
            'stripeKey' => (string) get_option( "amir_stripe_pk_{$mode}", '' ),
            'mpMode'    => (string) get_option( 'amir_mp_mode', 'test' ),
            'lang'      => $lang,
            'texts'     => $t,
        ];

        $details = '';
        if ( $charge && $booking ) {
            $details = '<p class="ref">' . esc_html( $t['booking'] . ' ' . $booking->booking_ref ) . '</p>'
                . '<p class="concept">' . esc_html( $charge->concept ) . '</p>'
                . '<p class="amount">' . esc_html( wp_strip_all_tags( Currency::format( (float) $charge->amount_mxn ) ) ) . '</p>';
        }

        $message = $state === 'pending' ? '' : $t[ $state ];

        return '<!doctype html><html lang="' . esc_attr( $lang ) . '"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
            . '<title>' . esc_html( $t['title'] . ' — ' . $company ) . '</title>'
            . '<style>body{margin:0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;background:#f4f7f5;color:#1a2e24}'
            . 'main{max-width:440px;margin:32px auto;background:#fff;border-radius:12px;padding:24px;box-shadow:0 2px 12px rgba(0,0,0,.06)}'
            . 'h1{font-size:20px;margin:0 0 16px}.ref{font-size:13px;color:#5a7068;margin:0}.concept{font-size:16px;margin:6px 0}'
            . '.amount{font-size:30px;font-weight:700;margin:8px 0 20px}#msg{margin:14px 0 0;font-size:14px}'
            . 'button{width:100%;margin-top:16px;padding:13px;border:0;border-radius:8px;background:' . $color . ';color:#fff;font-size:16px;font-weight:600;cursor:pointer}'
            . 'button[disabled]{opacity:.55;cursor:default}[hidden]{display:none}</style></head><body><main>'
            . '<h1>' . esc_html( $company ) . '</h1>' . $details
            . ( $state === 'pending' ? '<div id="element"></div><button id="pay" type="button">' . esc_html( $t['pay'] ) . '</button>' : '' )
            . '<p id="msg" role="status">' . esc_html( $message ) . '</p></main>'
            . '<script>window.amirCharge=' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP ) . ';</script>'
            . ( $state === 'pending' ? '<script src="https://js.stripe.com/v3/"></script><script>' . self::script() . '</script>' : '' )
            . '</body></html>';
    }

    private static function script(): string {
        return <<<'JS'
(function () {
  var c = window.amirCharge, t = c.texts;
  var button = document.getElementById('pay'), msg = document.getElementById('msg');
  var stripe = null, elements = null;

  function say(text) { msg.textContent = text; }
  function postForm(p) {
    var form = document.createElement('form');
    form.method = 'POST';
    form.action = p.redsys_action_url;
    [['Ds_SignatureVersion', p.redsys_signature_version], ['Ds_MerchantParameters', p.redsys_merchant_parameters], ['Ds_Signature', p.redsys_signature]].forEach(function (field) {
      var input = document.createElement('input');
      input.type = 'hidden'; input.name = field[0]; input.value = field[1];
      form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
  }
  // Al volver atrás desde la pasarela, la página restaurada no queda bloqueada.
  window.addEventListener('pageshow', function (e) { if (e.persisted) { button.disabled = false; say(''); } });
  function post(path) {
    return fetch(c.base + '/' + path, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' })
      .then(function (r) { return r.json().then(function (d) { if (!r.ok) throw new Error(d.error || t.error); return d; }); });
  }
  function confirmPaid(tries) {
    say(t.checking);
    return post('confirm').then(function (d) {
      if (d.paid) { button.hidden = true; document.getElementById('element').hidden = true; say(t.paid); return; }
      if (tries > 0) return new Promise(function (ok) { setTimeout(ok, 3000); }).then(function () { return confirmPaid(tries - 1); });
      say(t.processing);
    }).catch(function () { say(t.processing); });
  }

  // Vuelta de un método de pago con redirección.
  if (/[?&](payment_intent|payment_id|collection_id)=/.test(location.search)) { confirmPaid(3); }

  button.addEventListener('click', function () {
    button.disabled = true;
    if (!elements) {
      say(t.loading);
      post('intent').then(function (d) {
        var url = d.payload.init_point && (c.mpMode === 'test' ? (d.payload.sandbox_init_point || d.payload.init_point) : d.payload.init_point);
        if (url) { location.href = url; return; }
        // Redsys no tiene URL de pago: pide un formulario POST firmado.
        if (d.payload.redsys_action_url) { postForm(d.payload); return; }
        if (!d.payload.client_secret || !c.stripeKey || !window.Stripe) throw new Error(t.unsupported);
        stripe = window.Stripe(c.stripeKey, { locale: c.lang });
        elements = stripe.elements({ clientSecret: d.payload.client_secret });
        elements.create('payment').mount('#element');
        say(''); button.disabled = false; button.textContent = t.confirm;
      }).catch(function (e) { say(e.message || t.error); button.disabled = false; });
      return;
    }
    say(t.checking);
    stripe.confirmPayment({ elements: elements, confirmParams: { return_url: location.href.split('#')[0] }, redirect: 'if_required' })
      .then(function (r) {
        if (r.error && r.error.code !== 'payment_intent_unexpected_state') { say(r.error.message || t.error); button.disabled = false; return; }
        confirmPaid(5);
      });
  });
})();
JS;
    }

    private static function texts( string $lang ): array {
        $texts = [
            'es' => [
                'title' => 'Pago', 'booking' => 'Reserva', 'pay' => 'Pagar', 'confirm' => 'Confirmar pago', 'loading' => 'Preparando el pago…',
                'checking' => 'Verificando el pago…', 'paid' => '✓ Pago recibido. Gracias.', 'refunded' => 'Este pago fue reembolsado.',
                'unavailable' => 'Este cobro ya no está disponible. Si tenés dudas, escribinos.', 'error' => 'No se pudo completar el pago. Intentá de nuevo.',
                'processing' => 'Todavía no pudimos confirmar el pago. Si se hizo, te llegará un email.', 'unsupported' => 'El pago online no está disponible. Escribinos.',
            ],
            'en' => [
                'title' => 'Payment', 'booking' => 'Booking', 'pay' => 'Pay', 'confirm' => 'Confirm payment', 'loading' => 'Preparing your payment…',
                'checking' => 'Checking your payment…', 'paid' => '✓ Payment received. Thank you.', 'refunded' => 'This payment was refunded.',
                'unavailable' => 'This payment is no longer available. Please contact us if you have questions.', 'error' => 'The payment could not be completed. Please try again.',
                'processing' => 'We could not confirm the payment yet. If it went through, you will receive an email.', 'unsupported' => 'Online payment is not available. Please contact us.',
            ],
            'it' => [
                'title' => 'Pagamento', 'booking' => 'Prenotazione', 'pay' => 'Paga', 'confirm' => 'Conferma il pagamento', 'loading' => 'Stiamo preparando il pagamento…',
                'checking' => 'Verifica del pagamento…', 'paid' => '✓ Pagamento ricevuto. Grazie.', 'refunded' => 'Questo pagamento è stato rimborsato.',
                'unavailable' => 'Questo pagamento non è più disponibile. Contattaci in caso di dubbi.', 'error' => 'Non è stato possibile completare il pagamento. Riprova.',
                'processing' => 'Non siamo ancora riusciti a confermare il pagamento. Se è andato a buon fine, riceverai un\'email.', 'unsupported' => 'Il pagamento online non è disponibile. Contattaci.',
            ],
        ];
        return $texts[ $lang ];
    }
}
