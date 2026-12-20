<?php
namespace TourFlowConnect;
defined('ABSPATH') || exit;

// A product covers several starts of exactly one tour and equipment selection.
function product_slots(string $channel, string $id): array|string {
    global $wpdb;
    $periods=$channel==='octo' ? (defined('TFC_OCTO_OPEN')?TFC_OCTO_OPEN:[]) : (defined('TFC_GYG_OPEN')?TFC_GYG_OPEN:[]);
    $groups=$channel==='octo' ? (defined('TFC_OCTO_GROUPS')?TFC_OCTO_GROUPS:[]) : (defined('TFC_GYG_GROUPS')?TFC_GYG_GROUPS:[]);
    if (!is_array($periods) || !is_array($groups)) return 'INTERNAL_SYSTEM_FAILURE';
    $period=in_array($id,$periods,true);
    $range=$groups[$id]??null;
    if ($range!==null && $channel==='octo') $range=[$range,$range];
    $slots = [];
    $identity = null;
    foreach (all_mappings() as $map) {
        if (($map['channel'] ?? '') !== $channel || ($map['product'] ?? '') !== $id) continue;
        $tour = (int)$map['tour_id'];
        $key = [$tour, $map['inventory'] ?? null];
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT s.time_start, s.time_end, t.name_es, t.min_age, s.active, t.status, t.price_model, t.fixed_date, t.min_passengers, t.max_capacity
             FROM {$wpdb->prefix}amir_tour_schedules s JOIN {$wpdb->prefix}amir_tours t ON s.tour_id=t.id
             WHERE t.id=%d AND s.id=%d", $tour, $map['schedule_id']
        ));
        if (!$row || ($identity !== null && $key !== $identity) || isset($slots[$row->time_start])
            || $row->price_model !== ($range===null?'percapita':'group') || (int)$row->max_capacity < 1) {
            return 'INTERNAL_SYSTEM_FAILURE';
        }
        if ($period && ($slots || !$row->time_end || $row->time_end<=$row->time_start || $row->time_end>='24:00:00')) {
            return 'INTERNAL_SYSTEM_FAILURE';
        }
        if ($range!==null && (!is_array($range) || !is_int($range[0]??null) || !is_int($range[1]??null)
            || $range[0]<max(1,(int)$row->min_passengers) || $range[1]<$range[0] || $range[1]>min(255,(int)$row->max_capacity))) {
            return 'INTERNAL_SYSTEM_FAILURE';
        }
        $row->period=$period;
        $row->group_range=$range;
        $identity = $key;
        $slots[$row->time_start] = [$map, $row];
    }
    if (!$slots) return 'INTERNAL_SYSTEM_FAILURE';
    ksort($slots);
    return $slots;
}

function slot_vacancies(array $map, string $day, int $minimum): ?int {
    $probe = new \WP_REST_Request('POST');
    $probe->set_url_params(['operation'=>'availability']);
    $probe->set_header('Content-Type','application/json');
    $probe->set_body(wp_json_encode([
        'channel'=>$map['channel'],'product'=>$map['product'],'option'=>$map['option'],
        'date'=>$day,'adults'=>$minimum,
    ]));
    $context = [];
    $check = execute_operation($probe,$context);
    if (is_wp_error($check) || !isset($check['remaining']) || $check['schedule_id'] !== (int)$map['schedule_id']) {
        return null;
    }
    return $check['available'] ? $check['remaining'] : 0;
}
