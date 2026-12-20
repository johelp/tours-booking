<?php
namespace TourFlowConnect\GYG;

use AmirBooking\Core\RateLimiter;
use TourFlowConnect\Generated\supplier\Model\{Availability, AvailabilityResponse, AvailabilityResponseData, ErrorResponseAvailability as Error};
use TourFlowConnect\Generated\supplier\ObjectSerializer;
use function TourFlowConnect\{enabled, all_mappings, execute_operation};

defined('ABSPATH') || exit;

add_action('rest_api_init', static function () {
    if (!enabled() || !defined('TFC_GYG_TEST') || TFC_GYG_TEST !== true) return;
    register_rest_route('tourflow-gyg', '/1/get-availabilities/?', [
        'methods'=>'GET',
        // The supplier protocol requires HTTP 200 even on authentication failure.
        'permission_callback'=>'__return_true',
        'callback'=>__NAMESPACE__ . '\\availability',
    ]);
});

function authorized(\WP_REST_Request $request): bool {
    if (!is_ssl() || !defined('TFC_GYG_USER') || !defined('TFC_GYG_PASSWORD')
        || !is_string(TFC_GYG_USER) || !is_string(TFC_GYG_PASSWORD)
        || TFC_GYG_USER === '' || TFC_GYG_PASSWORD === '' || str_contains(TFC_GYG_USER, ':')) return false;
    $header = $request->get_header('authorization');
    if ($header === null && isset($_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'])) {
        $pair = $_SERVER['PHP_AUTH_USER'].':'.$_SERVER['PHP_AUTH_PW'];
    } elseif (preg_match('/^Basic +([A-Za-z0-9+\/=]+)$/iD', (string)$header, $match)) {
        $pair = base64_decode($match[1], true);
    } else {
        return false;
    }
    return is_string($pair) && hash_equals(TFC_GYG_USER.':'.TFC_GYG_PASSWORD, $pair);
}

function response(\TourFlowConnect\Generated\supplier\Model\ModelInterface $body): \WP_REST_Response {
    return new \WP_REST_Response(ObjectSerializer::sanitizeForSerialization($body), 200, [
        'Content-Type'=>'application/json; charset=UTF-8', 'Cache-Control'=>'private, no-store',
    ]);
}

function error(string $code): \WP_REST_Response {
    return response(new Error(['error_code'=>$code]));
}

function local_time(mixed $value): ?\DateTimeImmutable {
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/D',$value)) return null;
    $date = \DateTimeImmutable::createFromFormat('!'.DATE_ATOM, $value);
    if (!$date) return null;
    $date = $date->setTimezone(wp_timezone());
    return $date->format(DATE_ATOM) === $value ? $date : null;
}

function availability_models(): void {
    require_once __DIR__.'/generated/Model/ModelInterface.php';
    require_once __DIR__.'/generated/ObjectSerializer.php';
    foreach (['Availability', 'AvailabilityResponse', 'AvailabilityResponseData', 'ErrorResponseAvailability'] as $model) {
        require_once __DIR__.'/generated/Model/'.$model.'.php';
    }
}

function availability(\WP_REST_Request $request): \WP_REST_Response {
    availability_models();
    if (!authorized($request)) return error(Error::ERROR_CODE_AUTHORIZATION_FAILURE);
    try {
        if (RateLimiter::too_many_attempts('tfc_gyg_availability', 120, 60)) {
            return error(Error::ERROR_CODE_RATE_LIMIT_EXCEEDED);
        }
        $query = $request->get_query_params();
        $id = $query['productId'] ?? null;
        $from = local_time($query['fromDateTime'] ?? null);
        $to = local_time($query['toDateTime'] ?? null);
        if (!is_string($id) || !preg_match('/^[^%\x00-\x1f]{1,255}$/uD',$id)
            || !$from || !$to || $from > $to || $to > $from->modify('+366 days')) {
            return error(Error::ERROR_CODE_VALIDATION_FAILURE);
        }
        return query_slots($id, $from, $to);
    } catch (\Throwable $e) {
        return error(Error::ERROR_CODE_INTERNAL_SYSTEM_FAILURE);
    }
}

/** One allowlisted GYG product maps to every linked start of one activity and equipment option. */
function mapped_slots(string $id): array|string {
    global $wpdb;
    if (!defined('TFC_GYG_PRODUCTS') || !is_array(TFC_GYG_PRODUCTS) || !in_array($id, TFC_GYG_PRODUCTS, true)) {
        return 'INVALID_PRODUCT';
    }
    $slots = [];
    $identity = null;
    foreach (all_mappings() as $map) {
        if (($map['channel'] ?? '') !== 'getyourguide' || ($map['product'] ?? '') !== $id) continue;
        $tour = (int)$map['tour_id'];
        $key = [$tour, $map['inventory'] ?? null];
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT s.time_start, s.active, t.status, t.price_model, t.fixed_date, t.min_passengers, t.max_capacity
             FROM {$wpdb->prefix}amir_tour_schedules s JOIN {$wpdb->prefix}amir_tours t ON s.tour_id=t.id
             WHERE t.id=%d AND s.id=%d", $tour, $map['schedule_id']
        ));
        if (!$row || ($identity !== null && $key !== $identity) || isset($slots[$row->time_start])
            || $row->price_model !== 'percapita' || (int)$row->max_capacity < 1) {
            return 'INTERNAL_SYSTEM_FAILURE';
        }
        $identity = $key;
        $slots[$row->time_start] = [$map, $row];
    }
    if (!$slots) return 'INTERNAL_SYSTEM_FAILURE';
    ksort($slots);
    return $slots;
}

function query_slots(string $id, \DateTimeImmutable $from, \DateTimeImmutable $to): \WP_REST_Response {
    $slots = mapped_slots($id);
    if (is_string($slots)) return error($slots);
    $result = [];
    for ($date=$from->setTime(0,0); $date <= $to; $date=$date->modify('+1 day')) {
        $day = $date->format('Y-m-d');
        foreach ($slots as $time=>[$map,$row]) {
            if ($row->fixed_date && $day !== $row->fixed_date) continue;
            $when = \DateTime::createFromFormat('!Y-m-d H:i:s', "$day $time", wp_timezone());
            if (!$when || $when->format('Y-m-d H:i:s') !== "$day $time" || $when < $from || $when > $to) continue;
            $remaining = 0;
            if ($row->active && $row->status === 'active' && empty($map['paused']) && $when->getTimestamp() > time()) {
                $probe = new \WP_REST_Request('POST');
                $probe->set_url_params(['operation'=>'availability']);
                $probe->set_header('Content-Type','application/json');
                $probe->set_body(wp_json_encode([
                    'channel'=>'getyourguide','product'=>$id,'option'=>$map['option'],
                    'date'=>$day,'adults'=>max(1,(int)$row->min_passengers),
                ]));
                $context = [];
                $check = execute_operation($probe,$context);
                if (is_wp_error($check) || !isset($check['remaining']) || $check['schedule_id'] !== (int)$map['schedule_id']) {
                    return error(Error::ERROR_CODE_INTERNAL_SYSTEM_FAILURE);
                }
                $remaining = $check['available'] ? $check['remaining'] : 0;
            }
            $result[] = new Availability(['product_id'=>$id,'date_time'=>$when,'vacancies'=>$remaining]);
        }
    }
    return response(new AvailabilityResponse(['data'=>new AvailabilityResponseData(['availabilities'=>$result])]));
}
