<?php
namespace TourFlowConnect\Octo;

use function TourFlowConnect\{execute_operation,inventory_transactional,invalidate_month,product_slots};
defined('ABSPATH') || exit;

function writes_enabled(): bool {
    return active() && defined('TFC_OCTO_BOOKINGS') && TFC_OCTO_BOOKINGS === true
        && version_compare(AMIR_VERSION,'5.13.30','>=')
        && version_compare(get_option('amir_db_version','0'),'1.50.0','>=');
}

function table(): string {
    global $wpdb;
    return $wpdb->prefix.'tfc_octo_bookings';
}

// Keep customer details in the core booking. Store only the contract snapshot
// and identifiers needed to replay the same result after a catalog change.
function ready(): bool {
    global $wpdb;
    if (!inventory_transactional()) return false;
    $table=table();
    $engine=$wpdb->get_var($wpdb->prepare(
        'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$table));
    if ($engine!==null) return $engine==='InnoDB';
    $charset=$wpdb->get_charset_collate();
    return false!==$wpdb->query("CREATE TABLE IF NOT EXISTS {$table} (
        uuid char(36) NOT NULL PRIMARY KEY, ref varchar(20) NOT NULL UNIQUE,
        owner varchar(255) NOT NULL, snapshot mediumtext NOT NULL, digest char(64) NOT NULL,
        created bigint unsigned NOT NULL, confirmed bigint unsigned NULL, cancelled bigint unsigned NULL,
        confirmation char(64) NULL, reseller varchar(255) NULL, reason text NULL
    ) ENGINE=InnoDB {$charset}");
}

function booking(\WP_REST_Request $request,string $path): \WP_REST_Response {
    $data=$request->get_json_params() ?? [];
    if (!is_array($data) || !writes_enabled()) return invalid();
    $create=$path==='bookings';
    $uuid=$create ? ($data['uuid'] ?? wp_generate_uuid4()) : $request->get_url_params()['uuid'];
    if (!is_string($uuid) || !wp_is_uuid($uuid)) return invalid('INVALID_BOOKING_UUID');
    $uuid=strtolower($uuid);
    try {
        if (!ready()) return invalid('INTERNAL_ERROR',503);
        if ($create) return reserve($uuid,$data);
        $op=str_ends_with($path,'/confirm')?'confirm':(str_ends_with($path,'/cancel')?'cancel':'get');
        if ($request->get_method()==='PATCH') $op='patch';
        if (str_ends_with($path,'/extend')) $op='extend';
        return transition($uuid,$op,$data);
    } catch (\Throwable $e) {
        return invalid('INTERNAL_ERROR',503);
    }
}

function reserve(string $uuid,array $data): \WP_REST_Response {
    global $wpdb;
    $product=$data['productId'] ?? null;
    $id=$data['availabilityId'] ?? null;
    $units=$data['unitItems'] ?? null;
    $minutes=$data['expirationMinutes'] ?? 15;
    $notes=$data['notes'] ?? '';
    if (!is_string($product) || !in_array($product,TFC_OCTO_PRODUCTS,true)) return invalid('INVALID_PRODUCT_ID');
    if (($data['optionId'] ?? '')!=='DEFAULT') return invalid('INVALID_OPTION_ID');
    if (!is_string($id) || !is_string($notes) || !is_int($minutes) || $minutes<1 || $minutes>60
        || !is_array($units) || !array_is_list($units) || !$units || count($units)>255) return invalid();
    $slots=product_slots('octo',$product);
    if (!is_array($slots)) return invalid('MAPPING_UNAVAILABLE',503);
    [, $first]=reset($slots);
    $unitId=$first->group_range?'group':'adult';
    if ($first->group_range && count($units)!==1) return invalid('UNPROCESSABLE_ENTITY');
    $ids=[];
    foreach ($units as $unit) {
        if (($unit['unitId'] ?? null)!==$unitId) return invalid('INVALID_UNIT_ID');
        $item=$unit['uuid'] ?? null;
        if ($item!==null && (!is_string($item) || !wp_is_uuid($item) || in_array(strtolower($item),$ids,true))) return invalid();
        $ids[]=$item===null?null:strtolower($item);
    }
    $digest=hash('sha256',wp_json_encode([$product,$id,$ids,$minutes,$notes]));
    $existing=$wpdb->get_var($wpdb->prepare('SELECT digest FROM '.table().' WHERE uuid=%s',$uuid));
    if ($wpdb->last_error) return invalid('INTERNAL_ERROR',503);
    if ($existing!==null) return $existing===$digest ? transition($uuid,'get',[]) : invalid('UNPROCESSABLE_ENTITY');
    $answer=availability($product,$slots,['optionId'=>'DEFAULT','availabilityIds'=>[$id]],false);
    if ($answer->get_status()!==200) return $answer;
    // The transactional stock check below is authoritative, even on a concurrent retry.
    $slot=$answer->get_data()[0];
    $start=new \DateTimeImmutable($slot['localDateTimeStart']);
    $time=$first->period?$first->time_start:$start->format('H:i:s');
    [$map]=$slots[$time];
    $snapshot=[
        'product'=>describe_product($product,$slots),'cutoff'=>strtotime($slot['utcCutoffAt']),
        'availability'=>array_intersect_key($slot,array_flip(['id','localDateTimeStart','localDateTimeEnd','allDay','openingHours'])),
        'tour'=>(int)$map['tour_id'],'schedule'=>(int)$map['schedule_id'],'day'=>$start->format('Y-m-d'),
        'units'=>array_map(static fn($v)=>$v ?? wp_generate_uuid4(),$ids),
    ];
    $probe=new \WP_REST_Request('POST');
    $probe->set_url_params(['operation'=>'hold']);
    $probe->set_header('Content-Type','application/json');
    $probe->set_body(wp_json_encode(['channel'=>'octo','reference'=>$uuid,'product'=>$product,'option'=>$map['option'],
        'date'=>$start->format('Y-m-d'),'adults'=>$first->group_range[1]??count($ids)]));
    $context=[];
    $guard=compact('map','time','minutes','snapshot','digest')+[
        'start'=>$snapshot['cutoff'],'model'=>$first->price_model,'notes'=>sanitize_textarea_field($notes),
    ];
    $result=execute_operation($probe,$context,null,$guard);
    if (is_wp_error($result)) {
        return in_array($result->get_error_code(),['retry','storage_error','mapping_changed'],true)
            ? invalid('INTERNAL_ERROR',503) : invalid('UNPROCESSABLE_ENTITY');
    }
    return transition($uuid,'get',[]);
}

function transition(string $uuid,string $op,array $data): \WP_REST_Response {
    global $wpdb;
    $meta=table();
    $core=$wpdb->prefix.'amir_bookings';
    if (false===$wpdb->query('START TRANSACTION')) return invalid('INTERNAL_ERROR',503);
    $committed=false;
    try {
        $items=$op==='patch' ? \TourFlowConnect\locked_inventory() : [];
        if ($items===null) return invalid('INTERNAL_ERROR',503);
        $row=$wpdb->get_row($wpdb->prepare(
            "SELECT o.*, b.id AS booking_id,b.status,b.checked_in_at,b.hold_until_utc,b.customer_name,b.customer_email,
             b.customer_phone,b.special_requests,b.tour_id,b.tour_date,b.schedule_id,b.adults,b.children,b.babies,b.gateway_reference,b.updated_at
             FROM {$meta} o JOIN {$core} b ON b.booking_ref=o.ref
             WHERE o.uuid=%s AND b.payment_gateway='tfc_octo' AND b.booking_source='octo' FOR UPDATE",$uuid));
        if ($wpdb->last_error) return invalid('INTERNAL_ERROR',503);
        if (!$row || $row->owner!==TFC_OCTO_SUPPLIER || $row->gateway_reference!==$uuid) return invalid('INVALID_BOOKING_UUID');
        $snapshot=json_decode($row->snapshot,true,512,JSON_THROW_ON_ERROR);
        if (!in_array($snapshot['product']['id'],TFC_OCTO_PRODUCTS,true)) return invalid('INVALID_BOOKING_UUID');
        $now=time();
        $started=($snapshot['cutoff']??strtotime($snapshot['availability']['localDateTimeStart']))<=$now;
        $changes=$extra=[];
        $oldDay=$row->tour_date;
        $expectedStatus=$row->status;
        if ($row->status==='pending' && (int)$row->hold_until_utc<=$now) {
            $changes=['status'=>'payment_expired'];
        } elseif ($op==='extend' || $op==='patch') {
            if ($started || $row->checked_in_at || !in_array($row->status,['pending','confirmed'],true)) return invalid('UNPROCESSABLE_ENTITY');
            $update=amend($row,$snapshot,$data,$op,$items,$now);
            if ($update instanceof \WP_REST_Response) return $update;
            [$changes,$extra,$expectedStatus]=$update;
        } elseif ($op==='confirm') {
            if ((int)$row->tour_id!==$snapshot['tour'] || (int)$row->schedule_id!==$snapshot['schedule']
                || $row->tour_date!==$snapshot['day'] || (int)$row->adults!==count($snapshot['units'])*$snapshot['product']['options'][0]['units'][0]['restrictions']['paxCount']
                || (int)$row->children || (int)$row->babies) return invalid('UNPROCESSABLE_ENTITY');
            $contact=$data['contact'] ?? [];
            $reseller=$data['resellerReference'] ?? null;
            if (!is_array($contact) || ($reseller!==null && (!is_string($reseller) || strlen($reseller)>255))
                || !empty($data['emailReceipt']) || !empty($data['unitItems'])) return invalid('UNPROCESSABLE_ENTITY');
            foreach (['firstName','lastName','emailAddress'] as $required) {
                if (!is_string($contact[$required] ?? null) || trim($contact[$required])==='') return invalid();
            }
            $name=sanitize_text_field($contact['firstName'].' '.$contact['lastName']);
            $phone=$contact['phoneNumber'] ?? '';
            if (!$name || !is_email($contact['emailAddress']) || !is_string($phone) || strlen($phone)>50 || strlen($name)>255) return invalid();
            $digest=hash('sha256',wp_json_encode([$name,$contact['emailAddress'],$phone,$reseller]));
            if ($row->status==='pending' && !$started) {
                $changes=['status'=>'confirmed','confirmed_at'=>current_time('mysql'),'hold_until_utc'=>null,
                    'customer_name'=>$name,'customer_email'=>$contact['emailAddress'],'customer_phone'=>sanitize_text_field($phone)];
                $extra=['confirmed'=>$now,'confirmation'=>$digest,'reseller'=>$reseller];
            } elseif ($row->status!=='confirmed' || $digest!==$row->confirmation) return invalid('UNPROCESSABLE_ENTITY');
        } elseif ($op==='cancel' && !str_starts_with($row->status,'cancelled_')) {
            $reason=$data['reason'] ?? '';
            if (!is_string($reason) || $started || $row->checked_in_at || !in_array($row->status,['pending','confirmed'],true)) {
                return invalid('UNPROCESSABLE_ENTITY');
            }
            $changes=['status'=>'cancelled_client','hold_until_utc'=>null];
            $extra=['cancelled'=>$now,'reason'=>sanitize_textarea_field($reason)];
        }
        if ($changes || $extra) {
            if (($changes && false===$wpdb->update($core,$changes,['id'=>$row->booking_id,'status'=>$expectedStatus]))
                || ($extra && false===$wpdb->update($meta,$extra,['uuid'=>$uuid]))) return invalid('INTERNAL_ERROR',503);
            foreach ($changes+$extra as $key=>$value) $row->$key=$value;
        }
        if (false===$wpdb->query('COMMIT')) return invalid('INTERNAL_ERROR',503);
        $committed=true;
        if ($oldDay!==$row->tour_date) invalidate_month((int)$row->tour_id,$oldDay);
        if ($changes) invalidate_month((int)$row->tour_id,$row->tour_date);
        if ($op!=='get' && $row->status==='payment_expired') return invalid('UNPROCESSABLE_ENTITY');
        return present($row,$snapshot,$started);
    } finally {
        if (!$committed) $wpdb->query('ROLLBACK');
    }
}

function utc($timestamp): ?string {
    return $timestamp ? gmdate('Y-m-d\TH:i:s\Z',(int)$timestamp) : null;
}

function present(object $row,array $snapshot,bool $started): \WP_REST_Response {
    $status=match (true) {
        $row->checked_in_at!==null || $row->status==='completed'=>'REDEEMED',
        str_starts_with($row->status,'cancelled_')=>'CANCELLED',
        $row->status==='confirmed'=>'CONFIRMED',
        $row->status==='pending'=>'ON_HOLD',
        $row->status==='payment_expired'=>'EXPIRED',
        default=>'REJECTED',
    };
    if ($status==='CANCELLED' && !$row->cancelled) {
        $row->cancelled=(new \DateTimeImmutable($row->updated_at,wp_timezone()))->getTimestamp();
    }
    $product=$snapshot['product'];
    $option=$product['options'][0];
    $items=[];
    foreach ($snapshot['units'] as $id) {
        $items[]=['uuid'=>$id,'unitId'=>$option['units'][0]['id'],'unit'=>$option['units'][0],'status'=>$status,
            'utcRedeemedAt'=>null,'contact'=>(object)[],'supplierReference'=>null,'resellerReference'=>null];
    }
    $contact=$row->confirmed ? ['fullName'=>$row->customer_name,'emailAddress'=>$row->customer_email,
        'phoneNumber'=>$row->customer_phone] : (object)[];
    return reply(['id'=>$row->ref,'uuid'=>$row->uuid,'testMode'=>true,'status'=>$status,
        'resellerReference'=>$row->reseller,'supplierReference'=>$row->ref,'utcCreatedAt'=>utc($row->created),
        'utcUpdatedAt'=>utc($row->cancelled ?: ($snapshot['updated'] ?? $row->confirmed)),'utcExpiresAt'=>utc($row->hold_until_utc),
        'utcRedeemedAt'=>null,'utcConfirmedAt'=>utc($row->confirmed),
        'productId'=>$product['id'],'product'=>$product,'optionId'=>'DEFAULT','option'=>$option,
        'cancellable'=>!$started && in_array($status,['ON_HOLD','CONFIRMED'],true),
        'cancellation'=>$status==='CANCELLED'?['refund'=>'NONE','reason'=>$row->reason,'utcCancelledAt'=>utc($row->cancelled)]:null,
        'freesale'=>false,'availabilityId'=>$snapshot['availability']['id'],'availability'=>$snapshot['availability'],
        'contact'=>$contact,'notes'=>$row->special_requests,'deliveryMethods'=>[],'unitItems'=>$items]);
}

// Called only inside transition(), with the booking locked. A rejected change
// rolls back both the stock calculation and the original reservation.
function amend(object $row,array &$snapshot,array $data,string $op,array $items,int $now) {
    global $wpdb;
    $allowed=$op==='extend' ? ['expirationMinutes'] :
        ['productId','optionId','availabilityId','unitItems','expirationMinutes','notes','resellerReference','contact'];
    if (array_diff(array_keys($data),$allowed)) return invalid('UNPROCESSABLE_ENTITY');
    $product=$snapshot['product']['id'];
    if (($data['productId']??$product)!==$product || ($data['optionId']??'DEFAULT')!=='DEFAULT') return invalid('UNPROCESSABLE_ENTITY');
    $status=$row->status;
    $changes=$extra=[];
    $start=($snapshot['cutoff']??strtotime($snapshot['availability']['localDateTimeStart']));
    if (isset($data['availabilityId']) || isset($data['unitItems'])) {
        $id=$data['availabilityId']??$snapshot['availability']['id'];
        $date=is_string($id)?day(substr($id,0,10)):null;
        $slots=product_slots('octo',$product);
        if (!$date || !is_array($slots)) return invalid('INVALID_AVAILABILITY_ID');
        $ymd=$date->format('Y-m-d');
        foreach ($slots as $time=>[$map,$slot]) {
            $when=new \DateTimeImmutable("$ymd $time",wp_timezone());
            if (departure_id($product,$map,$when)===$id && $when->format('H:i:s')===$time) break;
        }
        if (departure_id($product,$map,$when)!==$id || $when->format('H:i:s')!==$time ||
            (int)$map['tour_id']!==$snapshot['tour'] || !$slot->time_end || $slot->time_end===$time) return invalid('INVALID_AVAILABILITY_ID');
        $ids=$snapshot['units'];
        if (isset($data['unitItems'])) {
            $units=$data['unitItems'];
            if (!is_array($units) || !$units || !array_is_list($units) || count($units)>255) return invalid();
            $ids=[];
            foreach ($units as $i=>$unit) {
                if (($unit['unitId']??null)!==$snapshot['product']['options'][0]['units'][0]['id']
                    || array_diff(array_keys($unit),['uuid','unitId'])) return invalid('INVALID_UNIT_ID');
                $uid=$unit['uuid']??$snapshot['units'][$i]??wp_generate_uuid4();
                if (!is_string($uid) || !wp_is_uuid($uid) || in_array(strtolower($uid),$ids,true)) return invalid();
                $ids[]=strtolower($uid);
            }
        }
        if ($slot->group_range && count($ids)!==1) return invalid('UNPROCESSABLE_ENTITY');
        if ((bool)$slot->period!==$snapshot['availability']['allDay']
            || ($slot->group_range[1]??1)!==$snapshot['product']['options'][0]['units'][0]['restrictions']['paxCount']) return invalid('UNPROCESSABLE_ENTITY');
        $party=['adults'=>$slot->group_range[1]??count($ids),'children'=>0,'babies'=>0];
        $closing=new \DateTimeImmutable("$ymd $slot->time_end",wp_timezone());
        $start=($slot->period?$closing:$when)->getTimestamp();
        $guard=compact('map','time','start')+['model'=>$slot->price_model];
        // Exclude the old assignment from all capacity queries in this transaction only.
        if (1!==$wpdb->update($wpdb->prefix.'amir_bookings',['status'=>'rescheduled'],['id'=>$row->booking_id,'status'=>$status])) {
            return invalid('INTERNAL_ERROR',503);
        }
        $context=[];
        $plan=\TourFlowConnect\slot_plan($map,$items,$ymd,$party,$guard,$context);
        if (is_wp_error($plan) || !$plan[4]) return invalid('UNPROCESSABLE_ENTITY');
        $changes=$party+['status'=>$status,'schedule_id'=>$plan[1],'tour_date'=>$ymd,
            'equipment_selection'=>$plan[6],'total_mxn'=>$plan[9]->total_mxn];
        $status='rescheduled';
        $end=new \DateTimeImmutable("$ymd $slot->time_end",wp_timezone());
        if ($end<=$when) $end=$end->modify('+1 day');
        $snapshot['cutoff']=$start;
        if ($slot->period) {
            $when=$date;
            $end=$date->modify('+1 day');
            $snapshot['availability']['openingHours']=[['from'=>substr($time,0,5),'to'=>substr($slot->time_end,0,5)]];
        }
        $snapshot['units']=$ids;
        $snapshot['schedule']=$plan[1];
        $snapshot['day']=$ymd;
        $snapshot['availability']=array_replace($snapshot['availability'],['id'=>$id,
            'localDateTimeStart'=>$when->format(DATE_ATOM),'localDateTimeEnd'=>$end->format(DATE_ATOM)]);
    }
    if ($op==='extend' || array_key_exists('expirationMinutes',$data)) {
        $minutes=$data['expirationMinutes']??15;
        if ($op==='patch' && is_string($minutes) && ctype_digit($minutes)) $minutes=(int)$minutes;
        if ($row->status!=='pending' || !is_int($minutes) || $minutes<1 || $minutes>60) return invalid('UNPROCESSABLE_ENTITY');
        $changes['hold_until_utc']=min($start,max((int)$row->hold_until_utc,$now+60*$minutes));
    } elseif ($row->status==='pending') {
        $changes['hold_until_utc']=min($start,(int)$row->hold_until_utc);
    }
    if (array_key_exists('notes',$data)) {
        if (!is_string($data['notes'])) return invalid();
        $changes['special_requests']=sanitize_textarea_field($data['notes']);
    }
    if (isset($data['contact']) || isset($data['resellerReference'])) {
        if ($row->status!=='confirmed') return invalid('UNPROCESSABLE_ENTITY');
        $person=$data['contact']??[];
        $reseller=$data['resellerReference']??$row->reseller;
        if (!is_array($person) || array_diff(array_keys($person),['firstName','lastName','phoneNumber','emailAddress'])
            || ($reseller!==null && (!is_string($reseller) || strlen($reseller)>255))) return invalid();
        $name=$row->customer_name;
        if (isset($person['firstName']) || isset($person['lastName'])) {
            if (!is_string($person['firstName']??null) || !is_string($person['lastName']??null)) return invalid();
            $name=sanitize_text_field($person['firstName'].' '.$person['lastName']);
        }
        $email=$person['emailAddress']??$row->customer_email;
        $phone=$person['phoneNumber']??$row->customer_phone;
        if (!$name || strlen($name)>255 || !is_string($email) || !is_email($email) || !is_string($phone) || strlen($phone)>50) return invalid();
        $changes+=['customer_name'=>$name,'customer_email'=>$email,'customer_phone'=>sanitize_text_field($phone)];
        $extra=['reseller'=>$reseller,'confirmation'=>hash('sha256',wp_json_encode([$name,$email,$phone,$reseller]))];
    }
    $snapshot['updated']=$now;
    $extra['snapshot']=wp_json_encode($snapshot);
    return [$changes,$extra,$status];
}
