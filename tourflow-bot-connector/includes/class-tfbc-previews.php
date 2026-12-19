<?php
namespace TourFlowBotConnector;
defined('ABSPATH') || exit;

/** Local-only WhatsApp rehearsal. No transport, customer data or delivery credentials. */
final class Previews {
    public const KEY='tfbc_whatsapp_previews';
    public const EVENTS=[
        'amir_booking_confirmed'=>'Reserva confirmada',
        'amir_booking_rescheduled'=>'Cambio de horario',
        'amir_booking_cancelled'=>'Reserva cancelada',
    ];

    public static function enabled(): bool {
        return defined('TOURFLOW_WHATSAPP_LAB') && TOURFLOW_WHATSAPP_LAB===true &&
            in_array(wp_get_environment_type(),['local','development','staging'],true);
    }

    public static function register(): void {
        if (!self::enabled()) return;
        foreach (array_keys(self::EVENTS) as $hook) {
            add_action($hook,static function($id) use ($hook) {
                self::record($hook,(int)$id);
            });
        }
        add_filter('tourflow_manager_sections',static function($sections) {
            $sections['tf-whatsapp']=['label'=>'WhatsApp · Ensayo','icon'=>'◌','render'=>[self::class,'render']];
            return $sections;
        });
    }

    public static function record(string $event,int $id): void {
        global $wpdb;
        if (!self::enabled() || !isset(self::EVENTS[$event]) || !$id) return;
        $row=$wpdb->get_row($wpdb->prepare(
            "SELECT b.tour_date,s.time_start FROM {$wpdb->prefix}amir_bookings b
             JOIN {$wpdb->prefix}amir_tour_schedules s ON s.id=b.schedule_id AND s.tour_id=b.tour_id
             WHERE b.id=%d AND b.item_type='tour'",$id));
        if (!$row) return;
        $fake='DEMO-'.strtoupper(substr(wp_hash((string)$id),0,8));
        $text=self::EVENTS[$event].' · '.$fake.' · '.substr($row->tour_date,8,2).'/'.substr($row->tour_date,5,2).'/'.substr($row->tour_date,0,4).' · '.substr($row->time_start,0,5);
        $items=get_option(self::KEY,[]);
        if (($items[0]['message'] ?? '')===$text) return;
        array_unshift($items,['time'=>time(),'message'=>$text]);
        update_option(self::KEY,array_slice($items,0,30),false);
    }

    public static function render(): void {
        if (!self::enabled() || !(current_user_can('manage_amir_booking') || current_user_can('manage_options'))) wp_die('Acceso restringido.');
        echo '<section style="max-width:680px;margin:auto"><h1>WhatsApp · Ensayo</h1><p>Solo vistas previas con referencia ficticia. No se envían mensajes.</p>';
        $items=get_option(self::KEY,[]);
        if (!$items) echo '<p>Confirma, cambia o cancela una reserva de prueba con horario.</p>';
        foreach ($items as $item) {
            echo '<article style="border-radius:14px;background:#dff5e7;padding:16px;margin:12px 0;color:#153a2f"><small>'.
                esc_html(wp_date('d/m H:i',$item['time'])).'</small><p>'.esc_html($item['message']).'</p></article>';
        }
        echo '</section>';
    }
}
