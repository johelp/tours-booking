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
            $items[$id] = [
                'id'=>$id, 'variant'=>($p['variant'] ?? '')==='yes',
                'name'=>$name, 'provider'=>sanitize_text_field($p['provider'] ?? ''),
                'photo'=>esc_url_raw($p['photo'] ?? '', ['https']),
                'stock'=>(int)$p['stock'], 'seats'=>(int)$p['seats'], 'buffer'=>(int)$p['buffer'],
                'from'=>$from, 'until'=>$until, 'tours'=>array_unique($links),
                'blocks'=>$items[$id]['blocks'] ?? [],
            ];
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
        $token = wp_create_nonce('tf-stock-'.md5(serialize($items)));
        $url = static fn($d) => esc_url(ManagerPanel::url('tf-equipment',['day'=>$d,'activity'=>$activity]));
        require __DIR__.'/equipment-view.php';
    }
}
