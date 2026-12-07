<?php
namespace TourFlowPush;

defined( 'ABSPATH' ) || exit;

/**
 * Una fila por dispositivo suscripto (un mismo usuario puede tener varios —
 * celular + PC, por ejemplo). `endpoint_hash` (sha256 del endpoint) es la
 * UNIQUE KEY real — el endpoint en sí es texto libre de largo variable
 * (puede superar los límites prácticos de un índice MySQL directo).
 */
final class Subscriptions {

	public const OPT_DB_VERSION = 'tfpn_db_version';
	public const DB_VERSION     = '1';

	private static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'tfpn_subscriptions';
	}

	public static function create_table(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset_collate = $wpdb->get_charset_collate();
		$table           = self::table();

		dbDelta( "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT UNSIGNED NOT NULL,
			endpoint TEXT NOT NULL,
			endpoint_hash CHAR(64) NOT NULL,
			p256dh VARCHAR(255) NOT NULL,
			auth_key VARCHAR(255) NOT NULL,
			user_agent VARCHAR(255) DEFAULT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY endpoint_hash (endpoint_hash),
			KEY user_id (user_id)
		) {$charset_collate};" );

		update_option( self::OPT_DB_VERSION, self::DB_VERSION );
	}

	/** Mismo patrón que Installer::ensure_booking_status_enum() del núcleo — se autocorrige sin depender de reactivar el plugin. */
	public static function maybe_create_table(): void {
		global $wpdb;
		if ( get_option( self::OPT_DB_VERSION ) === self::DB_VERSION ) {
			return;
		}
		$table = self::table();
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			self::create_table();
			return;
		}
		update_option( self::OPT_DB_VERSION, self::DB_VERSION );
	}

	public static function save( int $user_id, string $endpoint, string $p256dh, string $auth_key ): void {
		global $wpdb;
		$wpdb->replace(
			self::table(),
			[
				'user_id'       => $user_id,
				'endpoint'      => $endpoint,
				'endpoint_hash' => hash( 'sha256', $endpoint ),
				'p256dh'        => $p256dh,
				'auth_key'      => $auth_key,
				'user_agent'    => substr( (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ), 0, 255 ),
				'created_at'    => current_time( 'mysql' ),
			],
			[ '%d', '%s', '%s', '%s', '%s', '%s', '%s' ]
		);
	}

	public static function delete( string $endpoint ): void {
		global $wpdb;
		$wpdb->delete( self::table(), [ 'endpoint_hash' => hash( 'sha256', $endpoint ) ], [ '%s' ] );
	}

	/** Borra por endpoint crudo — usado cuando el servicio de push devuelve 404/410 (suscripción vencida). */
	public static function delete_by_endpoint_hash( string $endpoint_hash ): void {
		global $wpdb;
		$wpdb->delete( self::table(), [ 'endpoint_hash' => $endpoint_hash ], [ '%s' ] );
	}

	/** @return object[] Todas las suscripciones vigentes (cualquier rol — el filtro de "quién se suscribió" ya pasó por ManagerAuth al guardar). */
	public static function all(): array {
		global $wpdb;
		return $wpdb->get_results( "SELECT id, user_id, endpoint, endpoint_hash, p256dh, auth_key FROM " . self::table() ) ?? [];
	}

	public static function count(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() );
	}
}
