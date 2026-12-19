<?php
namespace TourFlow\Panel;
use AmirBooking\Core\Equipment;
defined('ABSPATH') || exit;

final class Operations {
    public static function allowed(): bool {
        return current_user_can('manage_amir_booking') || current_user_can('manage_options');
    }

    public static function register(): void {
        register_rest_route('amir/v1','/operations/today',[
            'methods'=>'GET','permission_callback'=>[self::class,'allowed'],
            'callback'=>static fn()=>rest_ensure_response(self::today()),
        ]);
    }

    public static function today(): array {
        global $wpdb;
        $now=current_time('timestamp');
        $day=current_time('Y-m-d');
        $stats=['date'=>$day,'out'=>0,'overdue'=>0,'repair'=>0,'understaffed'=>0];
        foreach (Equipment::catalog() as $item) {
            foreach ($item['loans'] ?? [] as $loan) {
                $stats['out']+=$loan['out'];
                if ($loan['due']<=$now) $stats['overdue']+=$loan['out'];
                foreach ($loan['returns'] as $entry) {
                    if (!isset($entry['repaired'])) $stats['repair']+=$entry['damage'] ?? 0;
                }
            }
        }
        if (get_option(TeamSection::RATIOS,[])) {
            $slots=$wpdb->get_results($wpdb->prepare(
                "SELECT DISTINCT tour_id,schedule_id FROM {$wpdb->prefix}amir_bookings
                 WHERE tour_date=%s AND item_type='tour' AND status IN ('pending','confirmed','awaiting_payment','cancellation_requested')",$day
            ));
            foreach ($slots ?? [] as $slot) {
                if (TeamSection::remaining((int)$slot->tour_id,$day,(int)$slot->schedule_id)<0) $stats['understaffed']++;
            }
        }
        return $stats;
    }

    public static function cards(): string {
        if (!self::allowed()) return '';
        $data=self::today();
        $html='<div class="tfp-stats tf-operations">';
        foreach (['out'=>['Por devolver','Out on loan'],'overdue'=>['Con retraso','Overdue'],
            'repair'=>['En reparación','In repair'],'understaffed'=>['Salidas sin cobertura','Understaffed trips']] as $key=>$labels) {
            if ( ! ManagerModules::enabled( $key === 'understaffed' ? 'tf-team' : 'tf-equipment' ) ) continue;
            $url=ManagerPanel::url($key==='understaffed'?'calendario':'tf-equipment');
            $style=$data[$key] && $key!=='out' ? 'border:2px solid #c76831;' : '';
            $html.='<a class="tfp-stat" style="text-decoration:none;'.$style.'" href="'.esc_url($url).'"><span>'.
                esc_html($labels[(int)str_starts_with(get_locale(),'en')]).'</span><strong>'.(int)$data[$key].'</strong></a>';
        }
        return $html.'</div>';
    }
}
