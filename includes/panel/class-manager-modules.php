<?php
namespace TourFlow\Panel;

defined( 'ABSPATH' ) || exit;

/** Per-site preferences. Missing settings keep the existing installation unchanged. */
final class ManagerModules {
    private const KEY = 'tourflow_disabled_modules';
    private const ALIASES = [
        'liquidacion-partners' => 'partners',
        'disponibilidad-habitaciones' => 'habitaciones',
    ];

    private static function disabled(): array {
        return array_filter( (array) get_option( self::KEY, [] ), 'is_string' );
    }

    public static function enabled( string $page ): bool {
        return ! in_array( self::ALIASES[$page] ?? $page, self::disabled(), true );
    }

    private static function choices( string $lang, array $sections ): array {
        $es = $lang !== 'en';
        $items = [
            'modo-campo' => $es ? 'Modo campo y escáner' : 'Field mode and scanner',
            'partners' => $es ? 'Partners y liquidaciones' : 'Partners and payouts',
        ];
        if ( AMIR_EDITION === 'pro_max' ) {
            $items['habitaciones'] = $es ? 'Habitaciones y disponibilidad' : 'Rooms and availability';
        }
        foreach ( $sections as $slug => $section ) {
            $items[$slug] = $section['label'];
        }
        return $items;
    }

    public static function render( string $lang, array $sections ): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Forbidden', '', [ 'response' => 403 ] );
        }
        $es = $lang !== 'en';
        $items = self::choices( $lang, $sections );
        $keys = array_keys( $items );
        if ( AMIR_EDITION === 'pro_max' ) {
            $keys[] = 'room-sales';
        }
        $action = static fn() => 'tf-modules-' . md5( serialize( [ get_current_blog_id(), $keys, self::disabled() ] ) );
        $message = '';
        if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) === 'POST' ) {
            $nonce = $_POST['tf_modules_nonce'] ?? '';
            if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, $action() ) || empty( $_POST['tf_complete'] ) ) {
                wp_die( $es ? 'Recarga la página para guardar los cambios.' : 'Reload the page to save changes.', '', [ 'response' => 403 ] );
            }
            $disabled = array_diff( self::disabled(), $keys );
            foreach ( $keys as $key ) {
                $value = $_POST['tf_modules'][$key] ?? null;
                if ( ! in_array( $value, [ '0', '1' ], true ) ) {
                    wp_die( 'Incomplete form', '', [ 'response' => 400 ] );
                }
                if ( $value === '0' ) {
                    $disabled[] = $key;
                }
            }
            $disabled = array_values( array_unique( $disabled ) );
            update_option( self::KEY, $disabled );
            $message = self::disabled() === $disabled
                ? ( $es ? 'Configuración guardada.' : 'Settings saved.' )
                : ( $es ? 'No se pudo guardar.' : 'Unable to save.' );
        }
        $toggle = static function ( $key, $label ) {
            echo '<label class="tf-module"><input type="hidden" name="tf_modules[' . esc_attr( $key ) . ']" value="0">'
                . '<input type="checkbox" name="tf_modules[' . esc_attr( $key ) . ']" value="1" '
                . checked( self::enabled( $key ), true, false ) . '><span>' . esc_html( $label ) . '</span></label>';
        };
        ?>
        <style>
        .tf-modules{max-width:680px;margin:0 auto;padding:16px;box-sizing:border-box}
        .tf-modules fieldset{min-width:0;margin:20px 0;padding:12px;border:1px solid #c8dcd7;border-radius:12px;background:white}
        .tf-modules legend{font-weight:700;font-size:17px;padding:0 6px}
        .tf-modules .tf-module{display:flex;align-items:center;gap:14px;min-height:54px;padding:4px 8px;cursor:pointer;font-size:16px;border-bottom:1px solid #edf2f1;overflow-wrap:anywhere}
        .tf-modules .tf-module:last-child{border:0}
        .tf-modules .tf-module input[type=checkbox]{appearance:auto;width:23px;height:23px;flex-shrink:0;margin:0;accent-color:#086458}
        .tf-module input:before{display:none!important}
        .tf-modules button{width:100%;min-height:48px;color:white;background:#086458;font-weight:700;border-radius:8px;border:0;cursor:pointer}
        </style>
        <form class="tf-modules" method="post">
            <h1><?php echo $es ? 'Módulos' : 'Modules'; ?></h1>
            <?php if ( $message ) echo '<p role="status">' . esc_html( $message ) . '</p>'; ?>
            <?php wp_nonce_field( $action(), 'tf_modules_nonce', false ); ?>
            <fieldset>
                <legend><?php echo $es ? 'Panel de gestión' : 'Manager panel'; ?></legend>
                <p><?php echo $es ? 'Elige las secciones para todo el equipo. Desactivarlas bloquea su acceso en el gestor. Los datos, las reglas de cupo y la venta siguen activos.' : 'Choose sections for the whole team. Disabled sections cannot be opened in the manager. Data, capacity rules and sales remain active.'; ?></p>
                <?php foreach ( $items as $slug => $label ) $toggle( $slug, $label ); ?>
            </fieldset>
            <?php if ( AMIR_EDITION === 'pro_max' ) : ?>
            <fieldset>
                <legend><?php echo $es ? 'Venta de alojamiento' : 'Room sales'; ?></legend>
                <?php $toggle( 'room-sales', $es ? 'Aceptar nuevas reservas de habitaciones' : 'Accept new room bookings' ); ?>
                <p><?php echo $es ? 'Desactivar esta opción cierra las nuevas reservas de Rooms, también por API y carrito. Conserva las reservas existentes y los viajes con hotel incluido.' : 'Switching this off blocks new room bookings, including API and cart requests. Existing bookings and tours with a hotel stay are preserved.'; ?></p>
            </fieldset>
            <?php endif; ?>
            <input type="hidden" name="tf_complete" value="1">
            <button type="submit"><?php echo $es ? 'Guardar cambios' : 'Save changes'; ?></button>
        </form>
        <?php
    }
}
