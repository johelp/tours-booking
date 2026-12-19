<?php
namespace TourFlow\Panel;
use AmirBooking\Core\{Languages,PricingEngine};
defined('ABSPATH') || exit;

final class RatesSection {
    public static function register(array $sections): array {
        $sections['tf-rates']=['label'=>'Tarifas','icon'=>'◷','render'=>[self::class,'render']];
        return $sections;
    }

    private static function rows(int $tour,bool $lock=false): array {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}amir_prices WHERE tour_id=%d ORDER BY schedule_id,valid_from,person_type,group_min,id",$tour
        ).($lock?' FOR UPDATE':''),OBJECT_K) ?? [];
    }

    private static function action(int $tour,array $rows): string {
        return 'tf-rates-'.$tour.'-'.md5(serialize($rows));
    }

    private static function publish(object $tour,array $slots,array $p): string {
        global $wpdb;
        $table=$wpdb->prefix.'amir_prices';
        $id=(int)$tour->id;
        $slot=$p['slot'] ?? '';
        if ($slot!=='' && !isset($slots[$slot])) return 'Horario no válido.';
        $type=$p['type'] ?? '';
        $group=$tour->price_model==='group';
        if (!in_array($type,$group?['group']:['adult','child','baby'],true)) return 'Tipo incorrecto.';
        $min=$max=null;
        if ($group) {
            $min=$p['min'] ?? '';
            $max=$p['max'] ?? '';
            if (!ctype_digit($min) || !ctype_digit($max) || $min<1 || $max>255 || $min>$max) return 'Rango de grupo incorrecto.';
        }
        foreach (['price','cost'] as $k) {
            $p[$k]=str_replace(',','.',$p[$k] ?? '');
            if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D',$p[$k])) return 'Revisa los importes.';
        }
        if (in_array($type,['adult','group'],true) && (float)$p['price']<=0) return 'Indica un precio de venta positivo.';
        $from=$p['from'] ?? '';
        $until=$p['until'] ?? '';
        if (($from || $until) && (!TeamSection::date($from) || !TeamSection::date($until) || $from>$until)) return 'Indica ambas fechas de temporada en orden.';
        $row=[
            'tour_id'=>$id,'schedule_id'=>$slot!==''?(int)$slot:null,'person_type'=>$type,
            'group_min'=>$min,'group_max'=>$max,'price_mxn'=>$p['price'],'provider_cost_mxn'=>$p['cost'],
            'valid_from'=>$from ?: null,'valid_until'=>$until ?: null,
        ];
        if (false===$wpdb->query('START TRANSACTION')) return 'No se pudo iniciar el guardado.';
        try {
            if (!$wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}amir_tours WHERE id=%d FOR UPDATE",$id))) return 'Actividad desconocida.';
            $rows=self::rows($id,true);
            if ($wpdb->last_error || !wp_verify_nonce($p['token'] ?? '',self::action($id,$rows))) return 'Las tarifas han cambiado. Recarga antes de guardar.';
            $edit=$p['edit'] ?? '';
            if ($edit!=='' && !isset($rows[$edit])) return 'Tarifa desconocida.';
            foreach ($rows as $other) {
                if ((string)$other->id===$edit || $other->person_type!==$type || (int)$other->schedule_id!==(int)$slot) continue;
                if ($group && ($max<$other->group_min || $min>$other->group_max)) continue;
                if ((bool)$from!==(bool)$other->valid_from) continue;
                if ($from && ($until<$other->valid_from || ($other->valid_until && $from>$other->valid_until))) continue;
                return 'Hay otra tarifa del mismo nivel con fechas o grupos solapados.';
            }
            $result=$edit!=='' ? $wpdb->update($table,$row,['id'=>(int)$edit,'tour_id'=>$id]) : $wpdb->insert($table,$row);
            if ($result===false || $wpdb->query('COMMIT')===false) return 'No se pudo guardar.';
            $committed=true;
        } finally {
            if (empty($committed)) $wpdb->query('ROLLBACK');
        }
        foreach (Languages::active() as $lang) {
            delete_transient("amir_tour_{$id}_{$lang}");
            delete_transient("amir_tours_list_{$lang}");
        }
        return 'Tarifa publicada.';
    }

    public static function render(): void {
        global $wpdb;
        if (!current_user_can('manage_amir_booking') && !current_user_can('manage_options')) wp_die('Acceso restringido.');
        $tours=$wpdb->get_results("SELECT id,name_es,price_model FROM {$wpdb->prefix}amir_tours WHERE status='active' ORDER BY name_es",OBJECT_K);
        $id=(int)($_GET['activity'] ?? 0);
        $tour=$tours[$id] ?? null;
        $message='';
        $simulation='';
        if ($tour) {
            $slots=$wpdb->get_results($wpdb->prepare("SELECT id,time_start,time_end FROM {$wpdb->prefix}amir_tour_schedules WHERE tour_id=%d AND active=1 ORDER BY time_start",$id),OBJECT_K);
            $p=array_filter(wp_unslash($_POST),'is_string');
            if (($_SERVER['REQUEST_METHOD'] ?? '')==='POST' && isset($p['publish'])) $message=self::publish($tour,$slots,$p);
            $rows=self::rows($id);
            $token=wp_create_nonce(self::action($id,$rows));
            $types=$tour->price_model==='group'?['group'=>'Grupo']:['adult'=>'Adulto','child'=>'Niño','baby'=>'Bebé'];
            $currency=get_option('amir_currency','MXN');
            if (isset($p['simulate']) && wp_verify_nonce($p['token'] ?? '',self::action($id,$rows))) {
                $slot=(int)($p['slot'] ?? 0);
                $date=$p['date'] ?? '';
                $adults=(int)($p['adults'] ?? 0);
                $children=(int)($p['children'] ?? 0);
                if (($slot && !isset($slots[$slot])) || !TeamSection::date($date) || $adults<1 || $children<0 || $adults+$children>255) {
                    $simulation='Revisa fecha, horario y participantes.';
                } else {
                    $engine=new PricingEngine();
                    $quote=$engine->quote($id,$slot,$date,$adults,$children);
                    $cost=$engine->calculate_provider_cost($id,$slot,$date,$adults,$children);
                    $simulation=$quote->is_valid() ? sprintf('Venta %.2f %s · Coste %.2f %s',$quote->total_mxn,$currency,$cost,$currency) : $quote->error;
                }
            }
        }
        require __DIR__.'/rates-view.php';
    }
}
