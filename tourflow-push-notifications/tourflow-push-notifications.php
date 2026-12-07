<?php
/**
 * Plugin Name:  Push Notifications for TourFlow
 * Description:  Notificaciones push al celular del operador/staff (nueva reserva, cancelación, solicitud pendiente) + "Agregar a inicio" como app. Plugin satélite — no toca el núcleo (hooks de do_action/filtros ya existentes del panel de gestión). Ver GUIA-PLUGINS-SATELITE-TOURFLOW.md.
 * Version:      0.1.1
 * Author:       TourFlow
 * Text Domain:  tourflow-push-notifications
 * Requires PHP: 8.1
 * Requires WP:  6.5
 * Requires Plugins: amir-booking
 */

namespace TourFlowPush;

defined( 'ABSPATH' ) || exit;

define( 'TFPN_VERSION',    '0.1.1' );
define( 'TFPN_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'TFPN_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

if ( file_exists( TFPN_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
	require_once TFPN_PLUGIN_DIR . 'vendor/autoload.php';
}

require_once TFPN_PLUGIN_DIR . 'includes/class-tfpn-subscriptions.php';
require_once TFPN_PLUGIN_DIR . 'includes/class-tfpn-settings.php';
require_once TFPN_PLUGIN_DIR . 'includes/class-tfpn-sender.php';
require_once TFPN_PLUGIN_DIR . 'includes/class-tfpn-rest.php';
require_once TFPN_PLUGIN_DIR . 'includes/class-tfpn-hooks.php';
require_once TFPN_PLUGIN_DIR . 'includes/class-tfpn-panel-ui.php';

register_activation_hook( __FILE__, [ Subscriptions::class, 'create_table' ] );

add_action( 'plugins_loaded', function (): void {
	// class_exists de cortesía — mismo criterio que el resto de los
	// satélites de este repo: si alguna vez se instala sin el núcleo
	// activo (o sin el Panel de gestión, que solo existe en el núcleo),
	// este satélite queda inerte en vez de fatalear.
	if ( ! class_exists( '\AmirBooking\Core\Plugin' ) || ! class_exists( '\TourFlow\Panel\ManagerAuth' ) ) {
		return;
	}
	// Red de seguridad para instalaciones ya activas que solo actualizan de
	// versión (sin pasar por activate) — mismo patrón que
	// Installer::ensure_booking_status_enum() del núcleo.
	Subscriptions::maybe_create_table();

	Settings::register();
	Rest::register();
	Hooks::register();
	PanelUI::register();
} );
