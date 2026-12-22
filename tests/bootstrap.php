<?php
/**
 * Bootstrap de tests unitarios.
 *
 * Esto NO es un entorno de integración de WordPress (no hay wp-phpunit ni
 * una base de datos real). Es deliberadamente liviano: define solo las
 * funciones/constantes de WordPress que las clases de dominio bajo test
 * (BookingManager, PricingEngine, AvailabilityEngine) necesitan para
 * cargar y ejecutar su lógica de negocio pura.
 *
 * Si una clase nueva necesita otra función de WP, agregarla acá — no
 * instalar un mock framework completo para esto todavía.
 */

if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', __DIR__ . '/' );
}

if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
    define( 'HOUR_IN_SECONDS', 3600 );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
    define( 'DAY_IN_SECONDS', 86400 );
}

// La suite ejercita el feature set completo (edición Pro) salvo que un test
// puntual necesite simular Lite — en ese caso, redefinir antes de incluir la
// clase bajo test no es posible (constante), así que ese caso se cubriría
// con un test de integración aparte si hiciera falta.
if ( ! defined( 'AMIR_EDITION' ) ) {
    define( 'AMIR_EDITION', 'pro' );
}

// ── Opciones de WordPress (en memoria, configurables desde los tests) ──────

$GLOBALS['__amir_test_options'] = [];

if ( ! function_exists( 'get_option' ) ) {
    function get_option( string $key, $default = false ) {
        return $GLOBALS['__amir_test_options'][ $key ] ?? $default;
    }
}
if ( ! function_exists( 'update_option' ) ) {
    function update_option( string $key, $value ): bool {
        $GLOBALS['__amir_test_options'][ $key ] = $value;
        return true;
    }
}
if ( ! function_exists( 'add_option' ) ) {
    function add_option( string $key, $value ): bool {
        $GLOBALS['__amir_test_options'][ $key ] ??= $value;
        return true;
    }
}
if ( ! function_exists( 'get_transient' ) ) {
    function get_transient( string $key ) {
        return false;
    }
}
if ( ! function_exists( 'set_transient' ) ) {
    function set_transient( string $key, $value, int $expiration ): bool {
        return true;
    }
}
if ( ! function_exists( 'delete_transient' ) ) {
    function delete_transient( string $key ): bool {
        return true;
    }
}

// ── Fecha/hora ──────────────────────────────────────────────────────────────

if ( ! function_exists( 'current_time' ) ) {
    function current_time( string $type ) {
        if ( $type === 'timestamp' ) {
            return time();
        }
        if ( $type === 'mysql' ) {
            return date( 'Y-m-d H:i:s' );
        }
        return date( $type );
    }
}

// ── Hooks (no se disparan de verdad — solo evitan fatales en clases de
//    dominio que los usan para desacoplar efectos secundarios, ej.
//    BookingManager::confirm()/cancel() disparando amir_booking_confirmed/
//    amir_process_gateway_refund) ─────────────────────────────────────────

if ( ! function_exists( 'do_action' ) ) {
    function do_action( string $hook, ...$args ) {}
}
if ( ! function_exists( 'add_action' ) ) {
    function add_action( string $hook, $callback, int $priority = 10, int $accepted_args = 1 ) {}
}
if ( ! function_exists( 'apply_filters' ) ) {
    function apply_filters( string $hook, $value, ...$args ) {
        return $value;
    }
}
if ( ! function_exists( 'add_filter' ) ) {
    function add_filter( string $hook, $callback, int $priority = 10, int $accepted_args = 1 ) {}
}

// ── HTTP (no se usan en los tests actuales, solo evitan fatales) ──────────

if ( ! function_exists( 'wp_remote_get' ) ) {
    function wp_remote_get( string $url, array $args = [] ) {
        return new WP_Error( 'no_http_in_tests', 'HTTP deshabilitado en tests unitarios' );
    }
}
if ( ! function_exists( 'wp_remote_post' ) ) {
    function wp_remote_post( string $url, array $args = [] ) {
        return new WP_Error( 'no_http_in_tests', 'HTTP deshabilitado en tests unitarios' );
    }
}
if ( ! function_exists( 'is_wp_error' ) ) {
    function is_wp_error( $thing ): bool {
        return $thing instanceof WP_Error;
    }
}
if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
    function wp_remote_retrieve_body( $response ): string {
        return '';
    }
}
if ( ! class_exists( 'WP_Error' ) ) {
    class WP_Error {
        public $code;
        public $message;
        public function __construct( $code = '', $message = '' ) {
            $this->code    = $code;
            $this->message = $message;
        }
    }
}

// ── Sanitización (no validan de verdad — solo dejan pasar el valor) ───────

foreach ( [ 'sanitize_text_field', 'sanitize_textarea_field', 'sanitize_key', 'sanitize_email', 'esc_html', 'esc_attr', 'esc_url' ] as $fn ) {
    if ( ! function_exists( $fn ) ) {
        eval( "function {$fn}( \$value ) { return is_string( \$value ) ? trim( \$value ) : \$value; }" );
    }
}

if ( ! function_exists( 'is_email' ) ) {
    function is_email( string $email ) {
        return filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : false;
    }
}
if ( ! function_exists( 'wp_json_encode' ) ) {
    function wp_json_encode( $data, int $options = 0, int $depth = 512 ) {
        return json_encode( $data, $options, $depth );
    }
}
// ManagerAuth (panel de gestión) — salt fija en tests, alcanza para probar
// la firma/verificación del token, no hace falta que sea criptográficamente
// impredecible acá.
if ( ! function_exists( 'wp_salt' ) ) {
    function wp_salt( string $scheme = 'auth' ) {
        return 'test-salt-' . $scheme;
    }
}
// Stub mínimo de WP_User/get_userdata — solo lo que ManagerAuth necesita
// (has_cap()), controlado desde el test vía $GLOBALS['__amir_test_users'].
if ( ! class_exists( 'WP_User' ) ) {
    class WP_User {
        public int $ID;
        private array $caps;
        public function __construct( int $id, array $caps = [] ) {
            $this->ID   = $id;
            $this->caps = $caps;
        }
        public function has_cap( string $cap ): bool {
            return ! empty( $this->caps[ $cap ] );
        }
    }
}
$GLOBALS['__amir_test_users'] = [];
if ( ! function_exists( 'get_userdata' ) ) {
    function get_userdata( int $user_id ) {
        return $GLOBALS['__amir_test_users'][ $user_id ] ?? false;
    }
}

// ── i18n (sin gettext real: devuelven el msgid tal cual) ──────────────────
foreach ( [ '__', 'esc_html__', 'esc_attr__' ] as $fn ) {
    if ( ! function_exists( $fn ) ) {
        eval( "function {$fn}( \$text, \$domain = 'default' ) { return \$text; }" );
    }
}
foreach ( [ '_e', 'esc_html_e' ] as $fn ) {
    if ( ! function_exists( $fn ) ) {
        eval( "function {$fn}( \$text, \$domain = 'default' ) { echo \$text; }" );
    }
}

require_once __DIR__ . '/fakes/FakeWpdb.php';

// ── Clases de dominio bajo test (requeridas directamente, sin el bootstrap
//    completo del plugin — no necesitamos registrar hooks de WP para
//    probar lógica de negocio pura) ─────────────────────────────────────────
require_once __DIR__ . '/../includes/core/class-currency.php';
require_once __DIR__ . '/../includes/core/class-languages.php';
require_once __DIR__ . '/../includes/core/class-structured-data.php';
require_once __DIR__ . '/../includes/core/class-pending-expiry.php';
require_once __DIR__ . '/../includes/core/class-availability-engine.php';
require_once __DIR__ . '/../includes/core/class-coupon-engine.php';
require_once __DIR__ . '/../includes/core/class-cancellation-policy.php';
require_once __DIR__ . '/../includes/core/class-departures.php';
require_once __DIR__ . '/../includes/core/class-booking-charges.php';
require_once __DIR__ . '/../includes/core/class-pricing-engine.php';
require_once __DIR__ . '/../includes/core/class-booking-manager.php';
require_once __DIR__ . '/../includes/core/class-rate-limiter.php';
require_once __DIR__ . '/../includes/payments/class-payment-gateway-interface.php';
require_once __DIR__ . '/../includes/payments/class-payment-creation-result.php';
require_once __DIR__ . '/../includes/payments/class-payment-event.php';
require_once __DIR__ . '/../includes/payments/class-payment-event-logger.php';
require_once __DIR__ . '/../includes/payments/class-payment-status-result.php';
require_once __DIR__ . '/../includes/payments/class-mercado-pago-gateway.php';
require_once __DIR__ . '/../includes/rooms/class-room-availability.php';
require_once __DIR__ . '/../includes/rooms/class-room-booking-result.php';
require_once __DIR__ . '/../includes/rooms/class-room-booking-manager.php';
require_once __DIR__ . '/../includes/core/class-tour-importer.php';
require_once __DIR__ . '/../includes/core/class-quick-panel-role.php';
require_once __DIR__ . '/../includes/panel/class-manager-auth.php';
