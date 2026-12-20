<?php
namespace TourFlowConnect\GYG;

use TourFlowConnect\Generated\gyg\Model\{Availability, NotifyAvailabilityUpdateRequest, NotifyAvailabilityUpdateRequestData};
use TourFlowConnect\Generated\gyg\ObjectSerializer;
use function TourFlowConnect\enabled;

defined('ABSPATH') || exit;

const NOTIFY_HOOK = 'tfc_gyg_notify_tick';
const NOTIFY_PAUSE = 'tfc_gyg_notify_pause';

function notify_enabled(): bool {
    return enabled() && defined('TFC_GYG_TEST') && TFC_GYG_TEST === true
        && defined('TFC_GYG_NOTIFY') && TFC_GYG_NOTIFY === true
        && defined('TFC_GYG_PRODUCTS') && is_array(TFC_GYG_PRODUCTS) && TFC_GYG_PRODUCTS;
}

function notify_destination(): ?string {
    if (!defined('TFC_GYG_TEST_BASE') || !is_string(TFC_GYG_TEST_BASE)
        || !defined('TFC_GYG_OUT_USER') || !is_string(TFC_GYG_OUT_USER) || TFC_GYG_OUT_USER === ''
        || !defined('TFC_GYG_OUT_PASSWORD') || !is_string(TFC_GYG_OUT_PASSWORD) || TFC_GYG_OUT_PASSWORD === ''
        || str_contains(TFC_GYG_OUT_USER, ':')
        || (defined('TFC_GYG_PASSWORD') && TFC_GYG_PASSWORD === TFC_GYG_OUT_PASSWORD)) return null;
    $base = rtrim(TFC_GYG_TEST_BASE,'/');
    // Never fall back to the production server in the bundled specification.
    if (!preg_match('~^https://[a-z0-9-]+(?:\.[a-z0-9-]+)*\.getyourguide\.com$~D',$base)
        || $base === 'https://supplier-api.getyourguide.com') return null;
    return $base.'/1/notify-availability-update';
}

function notify_key(string $product): string {
    return 'tfc_gyg_notify_'.hash('sha256',$product);
}

add_filter('cron_schedules', static function ($schedules) {
    $schedules['tfc_minute'] = ['interval'=>60,'display'=>'TourFlow Connect · 1 min'];
    return $schedules;
});
add_action('init', static function () {
    $scheduled = wp_next_scheduled(NOTIFY_HOOK);
    if (notify_enabled()) {
        if (!$scheduled) wp_schedule_event(time()+60,'tfc_minute',NOTIFY_HOOK);
    } elseif ($scheduled) wp_clear_scheduled_hook(NOTIFY_HOOK);
});
register_deactivation_hook(__DIR__.'/tourflow-connect.php',static function () {
    wp_clear_scheduled_hook(NOTIFY_HOOK);
});
add_action(NOTIFY_HOOK,__NAMESPACE__.'\\notify_tick');

/** Reconcile actual availability, including edits and shared equipment without a booking hook. */
function notify_snapshot(string $product): ?array {
    global $wpdb;
    $slots = mapped_slots($product);
    if (is_string($slots)) return null;
    [, $row] = reset($slots);
    $now = current_datetime();
    $from = $now->setTime(0,0);
    $days = defined('TFC_GYG_NOTIFY_DAYS') ? min(60,max(1,(int)TFC_GYG_NOTIFY_DAYS)) : 7;
    if ($row->fixed_date) {
        $from = new \DateTimeImmutable($row->fixed_date,wp_timezone());
        $days = 1;
    }
    $to = $from->modify("+$days days")->modify('-1 second');
    if ($to < $now) return [];
    availability_models();
    $body = query_slots($product,$from,$to)->get_data();
    if (!isset($body->data->availabilities)) return null;
    // Track first-party holds by product and start. An overlapping rental under
    // another product still needs notification when its own capacity runs out.
    $sales = sales_table();
    $own = $wpdb->get_results($wpdb->prepare(
        "SELECT s.starts, SUM(b.adults+b.children+b.babies) AS seats
         FROM {$sales} s JOIN {$wpdb->prefix}amir_bookings b ON b.booking_ref=s.ref
         WHERE BINARY s.product=%s AND s.starts BETWEEN %d AND %d
         AND b.payment_gateway='tfc_gyg' AND b.status IN ('pending','confirmed','cancellation_requested')
         GROUP BY s.starts", $product,$from->getTimestamp(),$to->getTimestamp()
    ),OBJECT_K);
    if ($wpdb->last_error) return null;
    $snapshot = [];
    foreach ($body->data->availabilities as $slot) {
        $start = strtotime($slot->dateTime);
        if ($row->period) $start=(new \DateTimeImmutable(substr($slot->dateTime,0,10).' '.$row->time_end,wp_timezone()))->getTimestamp();
        if ($start <= time()) continue;
        $snapshot[$slot->dateTime] = [(int)$slot->vacancies,(int)($own[$start]->seats ?? 0)];
    }
    return $snapshot;
}

function notify_changes(array $previous, array $current, array $queued, bool $high): array {
    $next = [];
    foreach ($current as $when=>[$free,$own]) {
        if (!isset($previous[$when])) continue; // Establish a baseline, never dump the catalog.
        [$before,$oldOwn] = $previous[$when];
        if (isset($queued[$when])) {
            // A timeout may already have applied the previous value. Retry only the latest absolute count.
            $next[$when] = $free;
            continue;
        }
        if ($free === $before || ($free < $before && $own > $oldOwn)) continue;
        if ($free === 0 || $before === 0 || ($high && $free < 7 && strtotime($when) <= time()+60*DAY_IN_SECONDS)) {
            $next[$when] = $free;
        }
    }
    return $next;
}

function notify_payload(string $product, array $pending): string {
    require_once __DIR__.'/generated/gyg/Model/ModelInterface.php';
    require_once __DIR__.'/generated/gyg/ObjectSerializer.php';
    foreach (['Availability','NotifyAvailabilityUpdateRequestData','NotifyAvailabilityUpdateRequest'] as $name) {
        require_once __DIR__."/generated/gyg/Model/$name.php";
    }
    $mapped=mapped_slots($product);
    if (!is_array($mapped)) throw new \RuntimeException('mapping changed');
    [, $row]=reset($mapped);
    $updates = [];
    foreach ($pending as $when=>$count) {
        $fields=['date_time'=>new \DateTime($when),'vacancies'=>$count];
        if ($row->period) $fields['opening_times']=opening_times($row);
        $updates[] = new Availability($fields);
    }
    $request = new NotifyAvailabilityUpdateRequest(['data'=>new NotifyAvailabilityUpdateRequestData([
        'product_id'=>$product, 'availabilities'=>$updates,
    ])]);
    return wp_json_encode(ObjectSerializer::sanitizeForSerialization($request),JSON_THROW_ON_ERROR);
}

// Serialized by the site worker. Reserve headroom under the 1000/10 min partner limit.
function notify_budget(): bool {
    $recent = array_filter(get_option('tfc_gyg_sent',[]),static fn($ts)=>$ts > time()-600);
    if (count($recent) >= 900) return false;
    $recent[] = time();
    return update_option('tfc_gyg_sent',array_values($recent),false);
}

function notify_product(string $product): void {
    $key = notify_key($product);
    $state = get_option($key,[]) + ['pending'=>[],'slots'=>[],'tries'=>0,'next'=>0,'result'=>'','blocked'=>false];
    if ($state['blocked']) return;
    $snapshot = notify_snapshot($product);
    if ($snapshot === null) {
        $state['result'] = 'mapping_error';
        update_option($key,$state,false);
        return;
    }
    $high = defined('TFC_GYG_HIGH_DEMAND') && is_array(TFC_GYG_HIGH_DEMAND)
        && in_array($product,TFC_GYG_HIGH_DEMAND,true);
    $state['pending'] = notify_changes($state['slots'],$snapshot,$state['pending'],$high);
    $state['slots'] = $snapshot;
    $state['checked'] = time();
    if ($state['result'] === 'mapping_error') $state['result'] = '';
    if (!$state['pending']) {
        $state['tries'] = $state['next'] = 0;
        update_option($key,$state,false);
        return;
    }
    $url = notify_destination();
    if (!$url) $state['result'] = 'configuration';
    // Persist before dispatch. Do not send if the durable write failed.
    if (!update_option($key,$state,false) && get_option($key) !== $state) return;
    if (!$url || $state['next'] > time() || (int)get_option(NOTIFY_PAUSE,0) > time() || !notify_budget()) return;
    $response = wp_safe_remote_post($url,[
        'redirection'=>0,'timeout'=>5,'limit_response_size'=>16384,
        'headers'=>['Content-Type'=>'application/json','Accept'=>'application/json',
            'Authorization'=>'Basic '.base64_encode(TFC_GYG_OUT_USER.':'.TFC_GYG_OUT_PASSWORD)],
        'body'=>notify_payload($product,$state['pending']),
    ]);
    $status = (int)wp_remote_retrieve_response_code($response);
    $error = json_decode(wp_remote_retrieve_body($response),true)['errorCode'] ?? null;
    $state['result'] = $status ? "HTTP $status" : 'network_error';
    if ($status === 202 && !$error) {
        $state['accepted'] = time();
        $state['pending'] = [];
        $state['tries'] = $state['next'] = 0;
    } elseif ($error === 'INVALID_PRODUCT' || ($status >= 400 && $status < 500 && !in_array($status,[408,429],true))) {
        $state['blocked'] = true;
        if ($error === 'INVALID_PRODUCT') $state['result'] = 'INVALID_PRODUCT';
    } else {
        $delay = min(3600,60 * (2 ** min(6,$state['tries']++)));
        if ($status === 429) {
            $retry = (string)wp_remote_retrieve_header($response,'retry-after');
            $delay = max(600,$delay,ctype_digit($retry) ? (int)$retry : (int)strtotime($retry)-time());
            update_option(NOTIFY_PAUSE,time()+$delay,false);
        }
        $state['next'] = time()+$delay;
    }
    update_option($key,$state,false);
}

function notify_tick(): void {
    global $wpdb;
    if (!notify_enabled()) return;
    $lock = 'tfc_notify_'.md5(DB_NAME.'/'.$wpdb->prefix);
    if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$lock)) !== 1) return;
    try {
        if (!prepare_sales()) return;
        // Bound each pass even if wp-cron is invoked repeatedly. Rotate through large lists.
        $products = array_values(array_unique(TFC_GYG_PRODUCTS));
        $cursor = (int)get_option('tfc_gyg_cursor',0);
        $start = time();
        for ($i=0; $i<min(count($products),10); $i++) {
            $product = $products[$cursor++ % count($products)];
            if (!is_string($product) || $product === '') continue;
            try {
                notify_product($product);
            } catch (\Throwable $e) {
                do_action('tfc_gyg_notify_failed',$product);
            }
            if (time()-$start >= 15) break;
        }
        update_option('tfc_gyg_cursor',$cursor % count($products),false);
    } finally {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));
    }
}

/** After fixing a rejected product, queue a fresh check. Never do HTTP on a panel request. */
function resume_notification(array $input) {
    $product = $input['resume_gyg'] ?? null;
    if (!notify_enabled() || !current_user_can('manage_options') || !is_string($product)
        || !in_array($product,TFC_GYG_PRODUCTS,true) || !is_string($input['nonce'] ?? null)
        || !wp_verify_nonce($input['nonce'],'tfc-resume-'.$product)) {
        return \TourFlowConnect\failure('forbidden',403);
    }
    $key = notify_key($product);
    $state = get_option($key,[]);
    if (empty($state['blocked'])) return \TourFlowConnect\failure('stale');
    $state['blocked'] = false;
    $state['tries'] = $state['next'] = 0;
    $state['result'] = '';
    return update_option($key,$state,false) ?: \TourFlowConnect\failure('retry',503);
}
