<?php
/**
 * Plugin Name:  Custom Emails for TourFlow
 * Description:  Reemplazá la plantilla COMPLETA de los emails al cliente (confirmación, recordatorio, cancelación, pago, etc.) y del voucher PDF por tu propio HTML, con variables tipo {{customer_name}}. Plugin satélite — no toca el núcleo (usa los filtros amir_email_render_html y amir_voucher_render_html). Ver GUIA-PLUGINS-SATELITE-TOURFLOW.md.
 * Version:      0.4.4
 * Author:       TourFlow
 * Text Domain:  tourflow-custom-emails
 * Requires PHP: 8.1
 * Requires WP:  6.5
 * Requires Plugins: amir-booking
 */

namespace TourFlowCustomEmails;

defined( 'ABSPATH' ) || exit;

define( 'TFCE_VERSION',    '0.4.4' );
define( 'TFCE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

require_once TFCE_PLUGIN_DIR . 'includes/class-tfce-types.php';
require_once TFCE_PLUGIN_DIR . 'includes/class-tfce-vars.php';
require_once TFCE_PLUGIN_DIR . 'includes/class-tfce-renderer.php';
require_once TFCE_PLUGIN_DIR . 'includes/class-tfce-settings.php';
require_once TFCE_PLUGIN_DIR . 'includes/class-tfce-template.php';
require_once TFCE_PLUGIN_DIR . 'includes/class-tfce-voucher.php';

add_action( 'plugins_loaded', function (): void {
	// class_exists de cortesía — si alguna vez se instala sin el núcleo
	// activo, este satélite queda inerte en vez de fatalear (mismo criterio
	// que el resto de los satélites de este repo).
	if ( ! class_exists( '\AmirBooking\Core\Plugin' ) ) {
		return;
	}
	Settings::register_menu();
	Template::register();
	// Voucher PDF (pedido del cliente 2026-11-19) — pantalla y filtro
	// propios, ver includes/class-tfce-voucher.php.
	Voucher::register();
} );
