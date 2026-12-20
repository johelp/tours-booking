<?php
namespace TourFlowConnect\GYG;

use AmirBooking\Core\RateLimiter;
use TourFlowConnect\Generated\supplier\Model\{
    EmptySuccessResponse, ErrorResponseReservation, ErrorResponseReservationCancellation,
    ErrorParticipantSizeConstraint, ParticipantsConfiguration, ReservationResponse, ReservationResponseData
};
use function TourFlowConnect\{enabled, execute_operation, inventory_transactional};

defined('ABSPATH') || exit;

function holds_enabled(): bool {
    return enabled() && defined('TFC_GYG_TEST') && TFC_GYG_TEST === true
        && defined('TFC_GYG_HOLDS') && TFC_GYG_HOLDS === true;
}

add_action('rest_api_init', static function () {
    if (!holds_enabled()) return;
    foreach (['reserve', 'cancel-reservation'] as $operation) {
        register_rest_route('tourflow-gyg', "/1/$operation/?", [
            'methods'=>'POST',
            'permission_callback'=>'__return_true', // Protocol errors must return HTTP 200.
            'callback'=>static fn($request)=>reservation($request, $operation === 'cancel-reservation'),
        ]);
    }
});

function reservation(\WP_REST_Request $request, bool $cancel): \WP_REST_Response {
    require_once __DIR__.'/generated/Model/ModelInterface.php';
    require_once __DIR__.'/generated/ObjectSerializer.php';
    foreach (['EmptySuccessResponse','ErrorResponseReservation','ErrorResponseReservationCancellation',
              'ErrorParticipantSizeConstraint','ParticipantsConfiguration','ReservationResponse','ReservationResponseData'] as $name) {
        require_once __DIR__."/generated/Model/$name.php";
    }
    $errorClass = $cancel ? ErrorResponseReservationCancellation::class : ErrorResponseReservation::class;
    $fail = static fn(string $code)=>response(new $errorClass(['error_code'=>$code]));
    if (!authorized($request)) return $fail('AUTHORIZATION_FAILURE');
    try {
        if (RateLimiter::too_many_attempts($cancel ? 'tfc_gyg_release' : 'tfc_gyg_hold',120,60)) {
            return $fail('RATE_LIMIT_EXCEEDED');
        }
        $data = $request->get_json_params()['data'] ?? null;
        $reference = $data['gygBookingReference'] ?? null;
        if (!is_string($reference) || !preg_match('/^[a-zA-Z0-9._:-]{1,80}$/D',$reference)) {
            return $fail('VALIDATION_FAILURE');
        }
        if (!inventory_transactional() || (!$cancel && !prepare_sales())) return $fail('INTERNAL_SYSTEM_FAILURE');
        $params = ['channel'=>'getyourguide','reference'=>$reference];
        if ($cancel) {
            $id = $data['reservationReference'] ?? null;
            if (!is_string($id) || $id === '') return $fail('VALIDATION_FAILURE');
            $guard = ['reservation'=>$id];
        } else {
            $id = $data['productId'] ?? null;
            $when = local_time($data['dateTime'] ?? null);
            $items = $data['bookingItems'] ?? null;
            $activity = $data['gygActivityReference'] ?? '';
            if (!is_string($activity) || strlen($activity)>255) return $fail('VALIDATION_FAILURE');
            if (!is_string($id) || $id === '' || !$when || !is_array($items) || !$items || !array_is_list($items)) {
                return $fail('VALIDATION_FAILURE');
            }
            $slots = mapped_slots($id);
            if (is_string($slots)) return $fail($slots);
            [, $first]=reset($slots);
            $time=$when->format('H:i:s');
            $cutoff=$when;
            if ($first->period) {
                if ($time!=='00:00:00') return $fail('NO_AVAILABILITY');
                $time=$first->time_start;
                $cutoff=new \DateTimeImmutable($when->format('Y-m-d').' '.$first->time_end,wp_timezone());
            }
            if (!isset($slots[$time])) return $fail('NO_AVAILABILITY');
            [$map,$row]=$slots[$time];
            if ($row->group_range) {
                [$min,$max]=$row->group_range;
                if (($items[0]['category']??null)!=='GROUP') return $fail('INVALID_TICKET_CATEGORY');
                $size=$items[0]['groupSize']??null;
                if (count($items)!==1 || ($items[0]['count']??null)!==1 || !is_int($size) || $size<$min || $size>$max) {
                    return response(new ErrorParticipantSizeConstraint([
                        'error_code'=>'INVALID_PARTICIPANTS_CONFIGURATION',
                        'participants_configuration'=>new ParticipantsConfiguration(compact('min','max')),
                    ]));
                }
                $params['adults']=$size;
            } else {
                foreach ($items as $item) {
                    $count = $item['count'] ?? null;
                    if (!is_int($count) || $count < 1 || $count > 255 || !is_string($item['category'] ?? null)
                        || array_key_exists('groupSize',$item)) return $fail('VALIDATION_FAILURE');
                    $key = match ($item['category']) {
                        'ADULT'=>'adults', 'CHILD'=>'children', 'INFANT'=>'babies', default=>null,
                    };
                    if (!$key) return $fail('INVALID_TICKET_CATEGORY');
                    if (isset($params[$key])) return $fail('VALIDATION_FAILURE');
                    $params[$key] = $count;
                }
                if (!isset($params['adults'])) return $fail('VALIDATION_FAILURE');
            }
            $params += ['product'=>$id,'option'=>$map['option'],'date'=>$when->format('Y-m-d')];
            $guard = compact('map','time','activity') + ['start'=>$cutoff->getTimestamp(),'api_start'=>$when->getTimestamp(),'model'=>$row->price_model];
        }
        $internal = new \WP_REST_Request('POST');
        $internal->set_url_params(['operation'=>$cancel ? 'cancel' : 'hold']);
        $internal->set_header('Content-Type','application/json');
        $internal->set_body(wp_json_encode($params));
        $context = [];
        $result = execute_operation($internal, $context, $guard);
        if (is_wp_error($result)) {
            if (isset($context['limits'])) {
                return response(new ErrorParticipantSizeConstraint([
                    'error_code'=>'INVALID_PARTICIPANTS_CONFIGURATION',
                    'participants_configuration'=>new ParticipantsConfiguration($context['limits']),
                ]));
            }
            return $fail(match ($result->get_error_code()) {
                'unknown_reference','manual_review'=>'INVALID_RESERVATION',
                'reference_conflict'=>$cancel ? 'INVALID_RESERVATION' : 'VALIDATION_FAILURE',
                'sold_out','mapping_paused','unsupported_tour'=>'NO_AVAILABILITY',
                'party_restricted'=>'INVALID_TICKET_CATEGORY',
                default=>'INTERNAL_SYSTEM_FAILURE',
            });
        }
        if ($cancel) return response(new EmptySuccessResponse(['data'=>(object)[]]));
        if ($result['status'] !== 'pending' || $context['expires'] <= time()) return $fail('NO_AVAILABILITY');
        return response(new ReservationResponse(['data'=>new ReservationResponseData([
            'reservation_reference'=>$result['booking_ref'],
            'reservation_expiration'=>new \DateTime('@'.$context['expires']),
        ])]));
    } catch (\Throwable $e) {
        return $fail('INTERNAL_SYSTEM_FAILURE');
    }
}
