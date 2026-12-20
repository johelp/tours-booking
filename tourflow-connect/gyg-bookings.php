<?php
namespace TourFlowConnect\GYG;

use AmirBooking\Core\RateLimiter;
use TourFlowConnect\Generated\supplier\Model\{
    BookingResponse, BookingResponseData, EmptySuccessResponse, ErrorParticipantSizeConstraint,
    ErrorResponseBooking, ErrorResponseBookingCancellation, ParticipantsConfiguration, Ticket
};
use function TourFlowConnect\{inventory_transactional, invalidate_month};

defined('ABSPATH') || exit;

function sales_table(): string {
    global $wpdb;
    return $wpdb->prefix.'tfc_gyg_sales';
}

// Keep immutable product/start and the tickets separate from editable booking notes.
// DDL must run before the stock transaction.
function prepare_sales(): bool {
    global $wpdb;
    $table = sales_table();
    $engine = $wpdb->get_var($wpdb->prepare(
        'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table
    ));
    if ($engine !== null) {
        if ($engine !== 'InnoDB') return false;
        if (!$wpdb->get_var("SHOW COLUMNS FROM {$table} LIKE 'profile'")) {
            $wpdb->query("ALTER TABLE {$table} ADD COLUMN profile varchar(40) DEFAULT NULL");
            if (!$wpdb->get_var("SHOW COLUMNS FROM {$table} LIKE 'profile'")) return false;
        }
        return true;
    }
    $charset = $wpdb->get_charset_collate();
    return false !== $wpdb->query("CREATE TABLE IF NOT EXISTS {$table} (
        ref varchar(20) NOT NULL PRIMARY KEY,
        product varchar(80) NOT NULL,
        starts bigint unsigned NOT NULL,
        profile varchar(40) DEFAULT NULL,
        activity varchar(255) NOT NULL,
        tickets mediumtext NULL,
        currency char(3) NULL,
        gross_minor bigint NULL
    ) ENGINE=InnoDB {$charset}");
}

function bookings_enabled(): bool {
    return holds_enabled() && defined('TFC_GYG_BOOKINGS') && TFC_GYG_BOOKINGS === true;
}

add_action('rest_api_init', static function () {
    if (!bookings_enabled()) return;
    foreach (['book','cancel-booking'] as $op) {
        register_rest_route('tourflow-gyg', "/1/$op/?", [
            'methods'=>'POST', 'permission_callback'=>'__return_true',
            'callback'=>static fn($request)=>booking($request,$op === 'cancel-booking'),
        ]);
    }
});

function booking(\WP_REST_Request $request, bool $cancel): \WP_REST_Response {
    require_once __DIR__.'/generated/Model/ModelInterface.php';
    require_once __DIR__.'/generated/ObjectSerializer.php';
    foreach (['BookingResponse','BookingResponseData','Ticket','CategoryCollective','TicketCodeType',
              'EmptySuccessResponse','ErrorResponseBooking','ErrorResponseBookingCancellation',
              'ErrorParticipantSizeConstraint','ParticipantsConfiguration'] as $model) {
        require_once __DIR__."/generated/Model/$model.php";
    }
    $errorClass = $cancel ? ErrorResponseBookingCancellation::class : ErrorResponseBooking::class;
    $fail = static fn($code)=>response(new $errorClass(['error_code'=>$code]));
    if (!authorized($request)) return $fail('AUTHORIZATION_FAILURE');
    try {
        if (RateLimiter::too_many_attempts($cancel?'tfc_gyg_cancel':'tfc_gyg_book',120,60)) {
            return $fail('RATE_LIMIT_EXCEEDED');
        }
        $data = $request->get_json_params()['data'] ?? null;
        $key = $cancel ? 'bookingReference' : 'reservationReference';
        foreach (['productId','gygBookingReference',$key] as $field) {
            if (!is_string($data[$field] ?? null) || $data[$field] === '') return $fail('VALIDATION_FAILURE');
        }
        $invalid = $cancel ? 'INVALID_BOOKING' : 'INVALID_RESERVATION';
        if (!preg_match($cancel ? '/^BK-[A-F0-9]{16}$/D' : '/^GYG-[A-F0-9]{16}$/D',$data[$key])) {
            return $fail($invalid);
        }
        $ref = 'GYG-'.substr($data[$key],-16);
        if (!inventory_transactional() || !prepare_sales()) return $fail('INTERNAL_SYSTEM_FAILURE');
        return process_booking($ref,$data,$cancel,$fail,$invalid);
    } catch (\Throwable $e) {
        return $fail('INTERNAL_SYSTEM_FAILURE');
    }
}

function process_booking(string $ref, array $data, bool $cancel, callable $fail, string $invalid): \WP_REST_Response {
    global $wpdb;
    $table = $wpdb->prefix.'amir_bookings';
    $sales = sales_table();
    if (false === $wpdb->query('START TRANSACTION')) return $fail('INTERNAL_SYSTEM_FAILURE');
    $committed = false;
    try {
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT b.*,s.product,s.starts,s.profile,s.activity,s.tickets FROM {$table} b
             JOIN {$sales} s ON s.ref=b.booking_ref WHERE b.booking_ref=%s FOR UPDATE",$ref
        ));
        if ($wpdb->last_error) return $fail('INTERNAL_SYSTEM_FAILURE');
        if (!$row || $row->payment_gateway !== 'tfc_gyg' || $row->booking_source !== 'getyourguide'
            || $row->gateway_reference !== $data['gygBookingReference'] || $row->product !== $data['productId']) {
            return $fail($invalid);
        }
        if ($cancel) {
            if (!$row->tickets) return $fail($invalid);
            if ($row->checked_in_at || $row->status === 'completed') return $fail('BOOKING_REDEEMED');
            if (str_starts_with($row->status,'cancelled_')) return $fail('BOOKING_ALREADY_CANCELED');
            if ((int)$row->starts <= time()) return $fail('BOOKING_IN_PAST');
            if ($row->status !== 'confirmed') return $fail($invalid);
            $changes = ['status'=>'cancelled_client'];
            $answer = response(new EmptySuccessResponse(['data'=>(object)[]]));
        } else {
            $when = local_time($data['dateTime'] ?? null);
            if (!$when) return $fail('VALIDATION_FAILURE');
            [$model,$apiStart]=$row->profile ? explode('/',$row->profile) : ['percapita',$row->starts];
            $group=$model==='group';
            if ($when->getTimestamp() !== (int)($apiStart ?: $row->starts) ||
                (isset($data['gygActivityReference']) && $row->activity !== '' && $row->activity !== $data['gygActivityReference'])) {
                return $fail($invalid);
            }
            if (!empty($data['addonItems'])) return $fail('INVALID_ADDONS_CONFIGURATION');
            $items = $data['bookingItems'] ?? null;
            $travelers = $data['travelers'] ?? null;
            if (!is_array($items) || !$items || !array_is_list($items) || !is_array($travelers)
                || !$travelers || !array_is_list($travelers) || !is_string($data['comment'] ?? null)
                || !is_string($data['currency'] ?? null) || !preg_match('/^[A-Z]{3}$/D',$data['currency'])) {
                return $fail('VALIDATION_FAILURE');
            }
            $expected = ['ADULT'=>(int)$row->adults,'CHILD'=>(int)$row->children,'INFANT'=>(int)$row->babies];
            if ($group) $expected=['GROUP'=>1];
            $counts = [];
            $gross = 0;
            foreach ($items as $item) {
                $cat = $item['category'] ?? null;
                if (!is_string($cat) || !isset($expected[$cat])) return $fail('INVALID_TICKET_CATEGORY');
                if ($group && ($item['groupSize']??null)!==(int)$row->adults) return $fail($invalid);
                if (isset($counts[$cat]) || (!$group && isset($item['groupSize'])) || !is_int($item['count'] ?? null)
                    || $item['count'] < 1 || $item['count'] > 255 || !is_int($item['retailPrice'] ?? null)) {
                    return $fail('VALIDATION_FAILURE');
                }
                $counts[$cat] = $item['count'];
                $gross += $item['count'] * $item['retailPrice'];
            }
            if ($counts != array_filter($expected)) {
                $size = array_sum($expected);
                if (array_sum($counts) === $size) return $fail($invalid);
                return response(new ErrorParticipantSizeConstraint([
                    'error_code'=>'INVALID_PARTICIPANTS_CONFIGURATION',
                    'participants_configuration'=>new ParticipantsConfiguration(['min'=>$size,'max'=>$size]),
                ]));
            }
            $names = [];
            foreach ($travelers as $person) {
                foreach (['firstName','lastName','email','phoneNumber'] as $field) {
                    if (!is_string($person[$field] ?? null)) return $fail('VALIDATION_FAILURE');
                }
                $names[] = sanitize_text_field($person['firstName'].' '.$person['lastName']);
            }
            if ($row->tickets && in_array($row->status,['confirmed','completed'],true)) {
                return ticket_response($ref,json_decode($row->tickets,true,512,JSON_THROW_ON_ERROR));
            }
            if ($row->status !== 'pending' || (int)$row->hold_until_utc <= time()) return $fail($invalid);
            if ((int)$row->starts <= time()) return $fail('NO_AVAILABILITY');
            $tickets = [];
            foreach ($counts as $category=>$count) {
                for ($i=0; $i<$count; $i++) {
                    $tickets[] = ['category'=>$category,'ticket_code'=>bin2hex(random_bytes(16)),'ticket_code_type'=>'QR_CODE'];
                }
            }
            $answer = ticket_response($ref,$tickets);
            $changes = [
                'status'=>'confirmed','confirmed_at'=>current_time('mysql'),'hold_until_utc'=>null,
                'customer_name'=>$names[0],'customer_email'=>sanitize_email($travelers[0]['email']),
                'customer_phone'=>sanitize_text_field($travelers[0]['phoneNumber']),
                'participant_names'=>wp_json_encode($names),'special_requests'=>sanitize_textarea_field($data['comment']),
            ];
            // Preserve the channel gross separately from payouts and direct payments.
            if ($data['currency'] === 'EUR' && get_option('amir_currency') === 'EUR' && $gross >= 0 && $gross <= 9999999999) {
                $changes['total_mxn'] = $gross / 100;
            }
            if (1 !== $wpdb->update($sales,[
                'tickets'=>wp_json_encode($tickets),'gross_minor'=>is_int($gross)?$gross:null,'currency'=>$data['currency'],
            ],['ref'=>$ref,'tickets'=>null])) return $fail('INTERNAL_SYSTEM_FAILURE');
        }
        if (1 !== $wpdb->update($table,$changes,['id'=>$row->id,'status'=>$row->status])
            || false === $wpdb->query('COMMIT')) return $fail('INTERNAL_SYSTEM_FAILURE');
        $committed = true;
        invalidate_month((int)$row->tour_id,$row->tour_date);
        return $answer;
    } finally {
        if (!$committed) $wpdb->query('ROLLBACK');
    }
}

function ticket_response(string $ref, array $tickets): \WP_REST_Response {
    return response(new BookingResponse(['data'=>new BookingResponseData([
        'booking_reference'=>'BK-'.substr($ref,4),
        'tickets'=>array_map(static fn($ticket)=>new Ticket($ticket),$tickets),
    ])]));
}
