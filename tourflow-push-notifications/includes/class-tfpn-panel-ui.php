<?php
namespace TourFlowPush;

defined( 'ABSPATH' ) || exit;

/**
 * Lo que este satélite suma al panel (`/gestor/`) sin tocar su código:
 * (1) el service worker real (reemplaza el mínimo del núcleo vía el filtro
 * `tourflow_manager_service_worker` — ManagerPanel::render_service_worker());
 * (2) un botón flotante "🔔 Activar notificaciones" (vía la action
 * `tourflow_manager_panel_footer` — ManagerPanel::render_shell()).
 */
final class PanelUI {

	public static function register(): void {
		add_filter( 'tourflow_manager_service_worker', [ __CLASS__, 'service_worker_js' ] );
		add_action( 'tourflow_manager_panel_footer', [ __CLASS__, 'render_toggle' ] );
	}

	/**
	 * `push`: muestra la notificación con los datos que mandó Sender::send_to_all()
	 * (título/cuerpo/url, ver class-tfpn-sender.php). `notificationclick`:
	 * si ya hay una pestaña del panel abierta, la enfoca en vez de abrir una
	 * nueva — mejor experiencia en celular, donde abrir pestañas de más se
	 * nota mucho más que en desktop.
	 */
	public static function service_worker_js( string $default_js ): string {
		return $default_js . "\n" . <<<'JS'
self.addEventListener('push', function (event) {
	var data = { title: 'TourFlow', body: '', url: '/' };
	try { data = Object.assign(data, event.data.json()); } catch (e) {}
	event.waitUntil(self.registration.showNotification(data.title, {
		body: data.body,
		icon: data.icon || undefined,
		data: { url: data.url }
	}));
});

self.addEventListener('notificationclick', function (event) {
	event.notification.close();
	var url = (event.notification.data && event.notification.data.url) || '/';
	event.waitUntil(self.clients.matchAll({ type: 'window' }).then(function (clients) {
		for (var i = 0; i < clients.length; i++) {
			if (clients[i].url.indexOf('tourflow_manager_page') !== -1 && 'focus' in clients[i]) {
				return clients[i].focus();
			}
		}
		if (self.clients.openWindow) {
			return self.clients.openWindow(url);
		}
	}));
});
JS;
	}

	public static function render_toggle(): void {
		if ( ! Settings::is_configured() ) {
			return; // el operador todavía no generó las claves VAPID — nada que activar.
		}
		$public_key = Settings::public_key();
		$subscribe_url   = rest_url( 'tfpn/v1/subscribe' );
		$unsubscribe_url = rest_url( 'tfpn/v1/unsubscribe' );
		$en = strpos( get_locale(), 'en' ) === 0;
		?>
		<style>
		.tfpn-toggle-btn {
			position: fixed;
			right: 14px;
			bottom: 14px;
			/* 500, NUNCA por encima de .tfp-sidebar (1000)/.tfp-nav-overlay
			   (999) del núcleo — bug real reportado por el cliente
			   (2026-11-22): con 9999 el botón quedaba ENCIMA del menú
			   hamburguesa al abrirlo en celular, tapándolo. */
			z-index: 500;
			border-radius: 999px;
			padding: 10px 18px;
			min-height: 44px;
			box-shadow: 0 2px 10px rgba(0,0,0,.18);
		}
		/* Espacio de scroll extra abajo en mobile — sin esto, el botón
		   flotante queda tapando el botón "Marcar cobrado"/el acordeón de
		   "Enviar mensaje" de la última tarjeta del Panel rápido. */
		@media (max-width: 782px) {
			.tfp-main { padding-bottom: 76px; }
		}
		</style>
		<button type="button" id="tfpn-toggle" class="button button-primary tfpn-toggle-btn" style="display:none;"></button>
		<script>
		(function () {
			var VAPID_KEY        = <?php echo wp_json_encode( $public_key ); ?>;
			var SUBSCRIBE_URL    = <?php echo wp_json_encode( $subscribe_url ); ?>;
			var UNSUBSCRIBE_URL  = <?php echo wp_json_encode( $unsubscribe_url ); ?>;
			var LABEL_ON  = <?php echo wp_json_encode( $en ? '🔔 Enable notifications' : '🔔 Activar notificaciones' ); ?>;
			var LABEL_OFF = <?php echo wp_json_encode( $en ? '🔕 Disable notifications' : '🔕 Desactivar notificaciones' ); ?>;

			if ( ! ( 'serviceWorker' in navigator ) || ! ( 'PushManager' in window ) ) {
				return; // navegador sin soporte (ej. Safari fuera de una PWA instalada) — nada que ofrecer.
			}

			function urlBase64ToUint8Array( base64 ) {
				var padding = '='.repeat( ( 4 - base64.length % 4 ) % 4 );
				var b64 = ( base64 + padding ).replace( /-/g, '+' ).replace( /_/g, '/' );
				var raw = window.atob( b64 );
				var out = new Uint8Array( raw.length );
				for ( var i = 0; i < raw.length; i++ ) { out[ i ] = raw.charCodeAt( i ); }
				return out;
			}

			var btn = document.getElementById( 'tfpn-toggle' );

			function refresh() {
				navigator.serviceWorker.ready.then( function ( reg ) {
					return reg.pushManager.getSubscription();
				} ).then( function ( sub ) {
					btn.style.display = '';
					btn.textContent = sub ? LABEL_OFF : LABEL_ON;
					btn.dataset.subscribed = sub ? '1' : '0';
				} ).catch( function () {} );
			}

			btn.addEventListener( 'click', function () {
				navigator.serviceWorker.ready.then( function ( reg ) {
					if ( btn.dataset.subscribed === '1' ) {
						return reg.pushManager.getSubscription().then( function ( sub ) {
							if ( ! sub ) { return; }
							var endpoint = sub.endpoint;
							return sub.unsubscribe().then( function () {
								return fetch( UNSUBSCRIBE_URL, {
									method: 'POST',
									headers: { 'Content-Type': 'application/json' },
									body: JSON.stringify( { endpoint: endpoint } )
								} );
							} );
						} );
					}
					return Notification.requestPermission().then( function ( perm ) {
						if ( perm !== 'granted' ) { return; }
						return reg.pushManager.subscribe( {
							userVisibleOnly: true,
							applicationServerKey: urlBase64ToUint8Array( VAPID_KEY )
						} ).then( function ( sub ) {
							var json = sub.toJSON();
							return fetch( SUBSCRIBE_URL, {
								method: 'POST',
								headers: { 'Content-Type': 'application/json' },
								body: JSON.stringify( { endpoint: json.endpoint, keys: json.keys } )
							} );
						} );
					} );
				} ).then( refresh ).catch( function () {} );
			} );

			refresh();
		})();
		</script>
		<?php
	}
}
