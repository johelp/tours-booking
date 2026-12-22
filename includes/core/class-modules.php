<?php
namespace TourFlow\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Interruptor de los módulos propios de Pro Max: habitaciones, flujos
 * Discovery/Explore, carrito, extras globales y venta de productos.
 *
 * Existe para que un sitio que viene de Lite/Pro pueda instalar Pro Max sin
 * que cambie nada: sin la página /book/, sin el CPT de habitaciones (y su
 * archivo público /rooms/), sin rutas REST ni menús nuevos. Un sitio que ya
 * usaba Pro Max y una instalación nueva quedan con los módulos prendidos,
 * igual que antes de que existiera el interruptor.
 *
 * Google Calendar y el depósito parcial no dependen de este interruptor: no
 * hacen nada hasta que alguien los configura.
 */
class Modules {

	public const PROMAX_OPTION = 'amir_module_promax';

	/** ¿Están activos los módulos propios de Pro Max en este sitio? */
	public static function promax(): bool {
		return AMIR_EDITION === 'pro_max' && (string) get_option( self::PROMAX_OPTION, '1' ) === '1';
	}

	/**
	 * Fija el valor inicial una sola vez. Tiene que correr ANTES de registrar
	 * módulos y de crear páginas (Plugin::init() e Installer::activate_for_blog()):
	 * al reemplazar el ZIP desde wp-admin no se dispara la activación.
	 */
	public static function seed_default(): void {
		if ( AMIR_EDITION !== 'pro_max' || get_option( self::PROMAX_OPTION, null ) !== null ) {
			return;
		}
		$enabled = ! self::is_existing_install() || self::has_promax_data();
		add_option( self::PROMAX_OPTION, $enabled ? '1' : '0' );
	}

	/** El plugin ya estaba en este sitio (aunque se haya borrado y vuelto a subir). */
	private static function is_existing_install(): bool {
		return get_option( 'amir_db_version', false ) !== false || self::count_rows( 'amir_tours' ) > 0;
	}

	/** Rastros de que este sitio ya usó algo propio de Pro Max. */
	private static function has_promax_data(): bool {
		// La activación de Pro Max siempre deja esta opción.
		if ( (int) get_option( 'amir_discovery_page_id', 0 ) > 0 ) {
			return true;
		}
		return self::count_rows( 'flow_rooms' ) > 0
			|| self::count_rows( 'amir_addons', "applies_to = 'global'" ) > 0
			|| self::count_rows( 'amir_bookings', 'cart_group_id IS NOT NULL' ) > 0;
	}

	/** Filas de una tabla propia; 0 si la tabla o la columna todavía no existen. */
	private static function count_rows( string $table, string $where = '1=1' ): int {
		global $wpdb;
		$name = $wpdb->prefix . $table;
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ) !== $name ) {
			return 0;
		}
		$previous = $wpdb->suppress_errors( true );
		$count    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$name} WHERE {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL -- nombres y condiciones fijos
		$wpdb->suppress_errors( $previous );
		return $count;
	}
}
