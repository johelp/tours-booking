<?php
namespace TourFlow\Panel;
use AmirBooking\Core\Equipment;
defined('ABSPATH') || exit;

final class EquipmentSection {
    public static function register(array $sections): array {
        $sections['tf-equipment'] = ['label'=>'Material', 'icon'=>'◫', 'render'=>[self::class,'render']];
        return $sections;
    }

    private static function date(string $value): bool {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)
            && gmdate('Y-m-d',strtotime($value.' UTC')) === $value;
    }

    private static function save(array $post, array $items, array $tours): string {
        global $wpdb;
        $p = array_filter($post,'is_string');
        if (!wp_verify_nonce($p['token'] ?? '', 'tf-stock-'.md5(serialize($items)))) {
            return 'Datos desactualizados. Recarga antes de guardar.';
        }
        $old = $items;
        $id = $p['item'] ?? '';
        if ($id && !isset($items[$id])) return 'Material desconocido.';
        $op = $p['op'] ?? '';
        if ($op === 'save') {
            foreach ($items[$id]['loans'] ?? [] as $loan) {
                if ($loan['out']) return 'Devuelve primero el material en uso.';
                foreach ($loan['returns'] as $entry) {
                    if ($entry['damage'] && !isset($entry['repaired'])) return 'Cierra las incidencias antes de editar el lote.';
                }
            }
            $name = sanitize_text_field($p['name'] ?? '');
            if (!$name) return 'Indica el nombre del material.';
            foreach (['stock'=>9999,'seats'=>100,'buffer'=>720] as $key=>$max) {
                if (!ctype_digit($p[$key] ?? '') || $p[$key]>$max || ($key==='seats' && (int)$p[$key]<1)) return 'Revisa cantidades y preparación.';
            }
            $from = $p['from'] ?? '';
            $until = $p['until'] ?? '';
            if (($from && !self::date($from)) || ($until && !self::date($until)) || ($until && $from>$until)) return 'Revisa la vigencia.';
            $links = [];
            foreach ((array)($post['tours'] ?? []) as $tour) {
                if (!is_string($tour) || !isset($tours[$tour])) return 'Actividad desconocida.';
                $links[] = (int)$tour;
            }
            $id = $id ?: wp_generate_uuid4();
            $serials=[];
            foreach (preg_split('/\R/',trim($p['serials'] ?? '')) as $code) {
                $code=strtoupper(trim($code));
                if ($code==='') continue;
                if (!preg_match('/^[A-Z0-9._-]{1,32}$/D',$code) || in_array($code,$serials,true)) return 'Usa códigos únicos de hasta 32 letras, números, guiones o puntos.';
                $serials[substr(hash('sha256',$id.'/'.$code),0,24)]=$code;
            }
            if ($serials && count($serials)!==(int)$p['stock']) return 'Indica un código por unidad del lote.';
            $items[$id] = [
                'serials'=>$serials,
                'id'=>$id, 'variant'=>($p['variant'] ?? '')==='yes',
                'name'=>$name, 'provider'=>sanitize_text_field($p['provider'] ?? ''),
                'photo'=>esc_url_raw($p['photo'] ?? '', ['https']),
                'stock'=>(int)$p['stock'], 'seats'=>(int)$p['seats'], 'buffer'=>(int)$p['buffer'],
                'from'=>$from, 'until'=>$until, 'tours'=>array_unique($links),
                'blocks'=>$items[$id]['blocks'] ?? [],
                'loans'=>$items[$id]['loans'] ?? [],
            ];
        } elseif ($id && in_array($op,['issue','return','repair'],true)) {
            $p['codes']=array_values(array_filter((array)($post['codes'] ?? []),'is_string'));
            return self::movement($items,$id,$p);
        } elseif ($op === 'block' && $id) {
            foreach (['start','end'] as $key) {
                $v = $p[$key] ?? '';
                if (!preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d$/D',$v)
                    || gmdate('Y-m-d\TH:i',strtotime($v.' UTC')) !== $v) return 'Revisa fecha y hora.';
            }
            if ($p['start'] >= $p['end'] || !ctype_digit($p['units'] ?? '') || $p['units']<1 || $p['units']>$items[$id]['stock']) return 'Revisa intervalo y unidades.';
            $items[$id]['blocks'][wp_generate_uuid4()] = [
                'label'=>sanitize_text_field($p['label'] ?? '') ?: 'Mantenimiento',
                'start'=>strtotime($p['start'].' UTC'), 'end'=>strtotime($p['end'].' UTC'), 'units'=>(int)$p['units'],
            ];
        } elseif ($op === 'release' && isset($items[$id]['blocks'][$p['block'] ?? ''])) {
            unset($items[$id]['blocks'][$p['block']]);
        } else return 'Operación desconocida.';

        // Compare and swap prevents two managers from silently overwriting one another.
        if ($items === $old) return 'Sin cambios.';
        if (!$old) {
            $ok = add_option(Equipment::KEY, $items, '', false);
        } else {
            $ok = $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND BINARY option_value=%s",
                maybe_serialize($items), Equipment::KEY, maybe_serialize($old)
            ));
            wp_cache_delete(Equipment::KEY,'options');
        }
        return $ok ? 'Material actualizado.' : 'No se guardó. Recarga y revisa los cambios.';
    }

    public static function unitStates(array $item,int $now): array {
        $states=[];
        foreach ($item['loans'] ?? [] as $loan) {
            foreach ($loan['codes'] ?? [] as $code) $states[$code]='En uso';
            foreach ($loan['returns'] as $entry) {
                if (empty($entry['code'])) continue;
                if ($entry['damage'] && !isset($entry['repaired'])) $states[$entry['code']]='En reparación';
                elseif ($entry['end']>$now) $states[$entry['code']]='Reservado o en preparación';
            }
        }
        return $states;
    }

    private static function movement(array $items, string $id, array $p): string {
        global $wpdb;
        if ($wpdb->query('START TRANSACTION') === false) return 'Error de base de datos.';
        try {
            $raw=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s FOR UPDATE", Equipment::KEY));
            if ($raw !== maybe_serialize($items)) return 'El inventario cambió. Recarga la agenda.';
            $item=&$items[$id];
            $booking=(int)($p['booking'] ?? 0);
            $now=current_time('timestamp');
            if ($p['op']==='issue') {
                if (!$booking || isset($item['loans'][$booking])) return 'Entrega no válida.';
                $day=$wpdb->get_var($wpdb->prepare("SELECT tour_date FROM {$wpdb->prefix}amir_bookings WHERE id=%d AND status='confirmed' FOR UPDATE",$booking));
                if (!$day || $day !== current_time('Y-m-d')) return 'Solo reservas confirmadas de hoy.';
                $rows=Equipment::usage($item,$day);
                foreach ($rows ?? [] as $row) {
                    if (($row['booking'] ?? 0)===$booking) $target=$row;
                }
                if (!isset($target)) return 'Revisa la reserva y el horario.';
                $due=$target['end']-$item['buffer']*60;
                $start=min($now,$target['start']);
                if ($now >= $due || ($item['from'] && $day<$item['from']) ||
                    ($item['until'] && gmdate('Y-m-d',$target['end']-1)>$item['until'])) return 'Fuera del periodo de entrega.';
                $others=array_filter($rows,static fn($r)=>($r['booking'] ?? 0)!==$booking);
                if (Equipment::peak($others,$start,$target['end'])+$target['units']>$item['stock']) return 'Sin unidades para entregar ahora.';
                $codes=[];
                if (!empty($item['serials'])) {
                    $codes=array_values(array_unique($p['codes']));
                    $free=array_diff_key($item['serials'],self::unitStates($item,$now));
                    if (count($codes)!==$target['units'] || array_diff($codes,$free)) return 'Selecciona las unidades libres exactas de la entrega.';
                }
                $item['loans'][$booking]=[
                    'codes'=>$codes,'issued_codes'=>$codes,
                    'start'=>$start,'end'=>$target['end'],'due'=>$due,'issued'=>$now,
                    'operator'=>get_current_user_id(),'label'=>$target['label'],'out'=>$target['units'],
                    'returns'=>[], 'buffer'=>$item['buffer'],
                ];
            } elseif ($p['op']==='return') {
                if (!isset($item['loans'][$booking])) return 'Entrega desconocida.';
                $loan=&$item['loans'][$booking];
                if (!ctype_digit($p['qty'] ?? '') || $p['qty']<1 || $p['qty']>$loan['out']) return 'Revisa las unidades pendientes.';
                $qty=(int)$p['qty'];
                $code=$p['code'] ?? '';
                if (!empty($loan['codes'])) {
                    if ($qty!==1 || !in_array($code,$loan['codes'],true)) return 'Selecciona una unidad de esta entrega.';
                    $loan['codes']=array_values(array_diff($loan['codes'],[$code]));
                } else $code='';
                $loan['out']-=$qty;
                $end=max($loan['end'],$now+$loan['buffer']*60);
                $damage=$p['damage'] ?? '0';
                $note=sanitize_text_field($p['note'] ?? '');
                if (!ctype_digit($damage) || $damage>$qty || ((int)$damage && !$note)) return 'Indica las unidades dañadas y describe la incidencia.';
                $loan['returns'][]=['units'=>$qty,'at'=>$now,'end'=>$end,'operator'=>get_current_user_id(),
                    'damage'=>(int)$damage,'note'=>$note,'code'=>$code];
            } elseif ($p['op']==='repair') {
                $idx=$p['entry'] ?? '';
                if (!ctype_digit($idx) || empty($item['loans'][$booking]['returns'][$idx]['damage'])) return 'Incidencia desconocida.';
                $entry=&$item['loans'][$booking]['returns'][$idx];
                if (isset($entry['repaired'])) return 'Incidencia ya cerrada.';
                $entry['repaired']=$now;
                $entry['technician']=get_current_user_id();
            } else return 'Operación no disponible.';
            if (1 !== $wpdb->update($wpdb->options,['option_value'=>maybe_serialize($items)],['option_name'=>Equipment::KEY])) return 'No se pudo guardar.';
            if (false === $wpdb->query('COMMIT')) return 'Revisa el estado de la entrega.';
            $committed=true;
            wp_cache_delete(Equipment::KEY,'options');
            return 'Material actualizado.';
        } finally {
            if (empty($committed)) $wpdb->query('ROLLBACK');
        }
    }

    public static function render(): void {
        global $wpdb;
        if (!current_user_can('manage_amir_booking') && !current_user_can('manage_options')) wp_die('Acceso restringido.');
        $tours = $wpdb->get_results("SELECT id,name_es FROM {$wpdb->prefix}amir_tours ORDER BY name_es",OBJECT_K);
        $items = Equipment::catalog();
        $day = is_string($_GET['day'] ?? null) && self::date($_GET['day']) ? $_GET['day'] : current_time('Y-m-d');
        $start = strtotime("$day UTC");
        $message = '';
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['op'])) {
            $message = self::save(wp_unslash($_POST), $items, $tours);
            $items = Equipment::catalog();
        }
        $activity = absint($_GET['activity'] ?? 0);
        if (!isset($tours[$activity])) $activity = 0;
        $labels=is_string($_GET['labels'] ?? null) ? $_GET['labels'] : '';
        if (!empty($items[$labels]['serials'])) {
            $item=$items[$labels];
            require __DIR__.'/equipment-labels.php';
            return;
        }
        $token = wp_create_nonce('tf-stock-'.md5(serialize($items)));
        $url = static fn($d) => esc_url(ManagerPanel::url('tf-equipment',['day'=>$d,'activity'=>$activity]));
        require __DIR__.'/equipment-view.php';
    }
}
