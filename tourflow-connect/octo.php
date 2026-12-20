<?php
namespace TourFlowConnect\Octo;

use AmirBooking\Core\RateLimiter;
use function TourFlowConnect\{enabled,product_slots,slot_vacancies};

defined('ABSPATH') || exit;

function active(): bool {
    return enabled() && defined('TFC_OCTO_TEST') && TFC_OCTO_TEST === true
        && defined('TFC_OCTO_TOKEN') && is_string(TFC_OCTO_TOKEN) && strlen(TFC_OCTO_TOKEN) >= 32
        && defined('TFC_OCTO_PRODUCTS') && is_array(TFC_OCTO_PRODUCTS) && TFC_OCTO_PRODUCTS
        && defined('TFC_OCTO_SUPPLIER') && is_string(TFC_OCTO_SUPPLIER) && TFC_OCTO_SUPPLIER !== '';
}

add_action('rest_api_init',static function () {
    if (!active()) return;
    $paths=['supplier'=>'GET','products'=>'GET','products/(?P<id>[A-Za-z0-9._:-]{1,80})'=>'GET',
        'availability/calendar'=>'POST','availability'=>'POST'];
    if (writes_enabled()) {
        $booking='bookings/(?P<uuid>[a-fA-F0-9-]{36})';
        $paths += ['bookings'=>'POST',$booking=>'GET,PATCH',"$booking/extend"=>'POST',"$booking/confirm"=>'POST',"$booking/cancel"=>'POST'];
    }
    foreach ($paths as $path=>$method) {
        register_rest_route('tourflow-octo/v1','/'.$path.'/?',[
            'methods'=>$method,
            'permission_callback'=>static function ($request) {
                if (!is_ssl() || !hash_equals('Bearer '.TFC_OCTO_TOKEN,(string)$request->get_header('authorization'))) {
                    return new \WP_Error('unauthorized','Bearer token required',['status'=>401]);
                }
                return true;
            },
            'callback'=>static fn($request)=>handle($request,$path),
        ]);
    }
});

function reply(array $result,int $status=200): \WP_REST_Response {
    return new \WP_REST_Response($result,$status,['Cache-Control'=>'private, no-store','Octo-Capabilities'=>'']);
}

function invalid(string $code='BAD_REQUEST',int $status=400): \WP_REST_Response {
    return reply(['error'=>$code,'errorMessage'=>str_replace('_',' ',strtolower($code))],$status);
}

function handle(\WP_REST_Request $request,string $path): \WP_REST_Response {
    if (RateLimiter::too_many_attempts('tfc_octo_read',120,60)) return invalid('RATE_LIMIT_EXCEEDED',429);
    if ($request->get_header('octo-capabilities')) return invalid('UNSUPPORTED_CAPABILITY');
    if (str_starts_with($path,'bookings')) return booking($request,$path);
    if ($path==='supplier') {
        return reply(['id'=>TFC_OCTO_SUPPLIER,'name'=>get_bloginfo('name'),'endpoint'=>rest_url('tourflow-octo/v1'),
            'contact'=>['website'=>home_url('/'),'email'=>null,'telephone'=>null,'address'=>null]]);
    }
    $catalog = str_starts_with($path,'products');
    $body = $catalog ? [] : $request->get_json_params();
    $id = $catalog ? ($request->get_url_params()['id'] ?? null) : ($body['productId'] ?? null);
    if ($path!=='products' && (!is_string($id) || !in_array($id,TFC_OCTO_PRODUCTS,true))) {
        return invalid('INVALID_PRODUCT_ID');
    }
    $products=[];
    foreach ($path==='products' ? array_unique(TFC_OCTO_PRODUCTS) : [$id] as $product) {
        $slots=product_slots('octo',$product);
        if (!is_array($slots)) return invalid('MAPPING_UNAVAILABLE',503);
        foreach ($slots as [, $row]) {
            if (!$row->time_end || $row->time_start===$row->time_end) return invalid('MAPPING_UNAVAILABLE',503);
        }
        if (!$catalog) return availability($product,$slots,$body,$path==='availability/calendar');
        $products[]=describe_product($product,$slots);
    }
    return reply($path==='products' ? $products : $products[0]);
}

function describe_product(string $id,array $slots): array {
    [, $row]=reset($slots);
    $min=max(1,(int)$row->min_passengers);
    $max=(int)$row->max_capacity;
    $unit=['id'=>'adult','internalName'=>'Adulto','type'=>'ADULT','requiredContactFields'=>[],
        'restrictions'=>['minAge'=>max(18,(int)$row->min_age),'maxAge'=>max(99,(int)$row->min_age),'idRequired'=>false,'minQuantity'=>$min,'maxQuantity'=>$max,
            'paxCount'=>1,'accompaniedBy'=>[]]];
    if ($row->group_range) {
        $min=$max=1;
        $unit['id']='group';
        $unit['internalName']='Grupo privado';
        $unit['type']='OTHER';
        $unit['restrictions']['minQuantity']=$unit['restrictions']['maxQuantity']=1;
        $unit['restrictions']['paxCount']=$row->group_range[1];
    }
    $option=['id'=>'DEFAULT','default'=>true,'internalName'=>$row->name_es,'reference'=>null,
        'availabilityLocalStartTimes'=>$row->period?['00:00']:array_map(static fn($time)=>substr($time,0,5),array_keys($slots)),
        'cancellationCutoff'=>'0 hours','cancellationCutoffAmount'=>0,'cancellationCutoffUnit'=>'hour',
        'requiredContactFields'=>writes_enabled()?['firstName','lastName','emailAddress']:[],'restrictions'=>['minUnits'=>$min,'maxUnits'=>$max],'units'=>[$unit]];
    return ['id'=>$id,'internalName'=>$row->name_es,'reference'=>null,'locale'=>'es-ES','timeZone'=>wp_timezone_string(),
        'allowFreesale'=>false,'instantConfirmation'=>writes_enabled(),'instantDelivery'=>false,'availabilityRequired'=>true,
        'availabilityType'=>$row->period?'OPENING_HOURS':'START_TIME','deliveryFormats'=>[],'deliveryMethods'=>[],'redemptionMethod'=>'MANIFEST',
        'options'=>[$option]];
}

function day(mixed $value): ?\DateTimeImmutable {
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value)) return null;
    $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$value,wp_timezone());
    return $date && $date->format('Y-m-d')===$value ? $date : null;
}

function availability(string $product,array $slots,array $body,bool $calendar): \WP_REST_Response {
    if (($body['optionId'] ?? null)!=='DEFAULT') return invalid('INVALID_OPTION_ID');
    [, $first]=reset($slots);
    $unitId=$first->group_range?'group':'adult';
    $quantity=null;
    if (array_key_exists('units',$body)) {
        $units=$body['units'];
        if (!is_array($units) || count($units)!==1 || ($units[0]['id'] ?? '')!==$unitId) return invalid('INVALID_UNIT_ID');
        $quantity=$units[0]['quantity'] ?? null;
        if (!is_int($quantity) || $quantity<1 || $quantity>255) return invalid();
    }
    $wanted=[];
    $dates=[];
    if (isset($body['availabilityIds'])) {
        $ids=$body['availabilityIds'];
        if ($calendar || !is_array($ids) || !$ids || !array_is_list($ids) || count($ids)>31
            || isset($body['localDate']) || isset($body['localDateStart']) || isset($body['localDateEnd'])) return invalid();
        foreach ($ids as $id) {
            if (!is_string($id) || !($date=day(substr($id,0,10)))) return invalid('INVALID_AVAILABILITY_ID');
            $wanted[$id]=true;
            $dates[$date->format('Y-m-d')]=$date;
        }
    } else {
        $single=isset($body['localDate']);
        if ($single && ($calendar || isset($body['localDateStart']) || isset($body['localDateEnd']))) return invalid();
        $from=day($body['localDate'] ?? $body['localDateStart'] ?? null);
        $to=$single ? $from : day($body['localDateEnd'] ?? null);
        if (!$from || !$to || $to<$from || $to>$from->modify('+30 days')) return invalid();
        for ($date=$from;$date<=$to;$date=$date->modify('+1 day')) $dates[$date->format('Y-m-d')]=$date;
    }
    $result=[];
    foreach ($dates as $ymd=>$date) {
        $best=['localDate'=>$ymd,'available'=>false,'status'=>'CLOSED','vacancies'=>0,'capacity'=>null,'openingHours'=>[]];
        foreach ($slots as $time=>[$map,$row]) {
            if ($row->fixed_date && $row->fixed_date!==$ymd) continue;
            $start=new \DateTimeImmutable("$ymd $time",wp_timezone());
            if ($start->format('Y-m-d H:i:s')!=="$ymd $time") continue;
            $end=new \DateTimeImmutable("$ymd $row->time_end",wp_timezone());
            if ($end<=$start) $end=$end->modify('+1 day');
            $id=departure_id($product,$map,$start);
            if ($wanted && !isset($wanted[$id])) continue;
            $open=$row->active && $row->status==='active' && empty($map['paused']) && ($row->period?$end:$start)->getTimestamp()>time();
            $min=max(1,(int)$row->min_passengers);
            $free=$open ? slot_vacancies($map,$ymd,$row->group_range[1]??$min) : 0;
            if ($free===null) return invalid('MAPPING_UNAVAILABLE',503);
            if ($row->group_range) $min=1;
            $hours=$row->period?[['from'=>substr($time,0,5),'to'=>substr($row->time_end,0,5)]]:[];
            $ok=$free>=($quantity ?? $min) && ($quantity===null || $quantity>=$min);
            $status=!$open ? 'CLOSED' : ($free===0 ? 'SOLD_OUT' : ($ok ? 'AVAILABLE' : 'LIMITED'));
            $base=['available'=>$ok,'status'=>$status,'vacancies'=>$free,'capacity'=>$row->group_range?1:(int)$row->max_capacity,'openingHours'=>$hours];
            if ($calendar) {
                // Capacity is shared: show the largest bookable departure, never sum overlapping starts.
                if ($free>$best['vacancies'] || ($best['status']==='CLOSED' && $open)) $best=['localDate'=>$ymd]+$base;
            } else {
                $result[$id]=$base+['id'=>$id,'localDateTimeStart'=>($row->period?$date:$start)->format(DATE_ATOM),
                    'localDateTimeEnd'=>($row->period?$date->modify('+1 day'):$end)->format(DATE_ATOM),
                    'allDay'=>$row->period,'maxUnits'=>$free,'utcCutoffAt'=>gmdate('Y-m-d\TH:i:s\Z',($row->period?$end:$start)->getTimestamp())];
            }
        }
        if ($calendar) $result[]=$best;
    }
    if (array_diff_key($wanted,$result)) return invalid('INVALID_AVAILABILITY_ID');
    return reply(array_values($result));
}

function departure_id(string $product,array $map,\DateTimeImmutable $start): string {
    return $start->format('Y-m-d').'-'.substr(hash('sha256',$product.'/'.$map['schedule_id'].'/'.$start->format(DATE_ATOM)),0,24);
}
