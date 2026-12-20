<?php
if (PHP_SAPI !== 'cli' || getenv('TF_TEST_DISPOSABLE') !== 'yes') exit(1);
define('TOURFLOW_CONNECT_LAB',true);
define('TFC_GYG_TEST',true);
define('TFC_GYG_USER','fixture');
define('TFC_GYG_PASSWORD',bin2hex(random_bytes(24)));
define('TFC_GYG_PRODUCTS',['prod123','missing']);
$_SERVER['HTTP_HOST']='example.invalid';
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['HTTPS']='on';
require getenv('WP_ROOT').'/wp-load.php';
if (wp_get_environment_type() !== 'local' || !TourFlowConnect\enabled() || is_multisite()) exit(2);
add_filter('pre_option_timezone_string',static fn()=>'Europe/Madrid');
add_filter('pre_http_request',static fn()=>new WP_Error('disabled'));
add_filter('pre_wp_mail','__return_true');
function verify_gyg($ok,$msg) {
    if (!$ok) throw new Exception($msg);
    fwrite(STDERR,"OK $msg\n");
}
function gyg_get($q,$auth=true) {
    $request=new WP_REST_Request('GET','/tourflow-gyg/1/get-availabilities/');
    $request->set_query_params($q);
    if ($auth!==null) $request->set_header('Authorization',$auth===true?'Basic '.base64_encode(TFC_GYG_USER.':'.TFC_GYG_PASSWORD):$auth);
    $res=rest_do_request($request);
    $data=json_decode(wp_json_encode($res->get_data()),true);
    if ($res->get_status()!==200 || !str_contains($res->get_headers()['Content-Type']??'','application/json')
        || isset($data['errorCode'])===isset($data['data'])) throw new Exception('Unexpected envelope '.json_encode($data));
    echo wp_json_encode($data)."\n";
    return $data;
}
verify_gyg(!isset(rest_get_server()->get_routes()['/tourflow-gyg/1/book/?']) && !isset(rest_get_server()->get_routes()['/tourflow-gyg/1/cancel-booking/?']), 'read only mode hides booking routes');
verify_gyg(!TourFlowConnect\GYG\notify_enabled() && !wp_next_scheduled(TourFlowConnect\GYG\NOTIFY_HOOK), 'outbound sync disabled by default');
verify_gyg(!isset(rest_get_server()->get_routes()['/tourflow-octo/v1/supplier/?']), 'OCTO disabled by default');
$p=$wpdb->prefix.'amir_';
$limit='amir_rl_'.md5('tfc_gyg_availability');
if (get_transient($limit)!==false || get_option(TourFlowConnect\MAPS,[])!==[]) exit(2);
$date=current_datetime()->modify('+4 days')->format('Y-m-d');
$at=static fn($time)=>(new DateTimeImmutable("$date $time",wp_timezone()))->format(DATE_ATOM);
$q=['productId'=>'prod123','fromDateTime'=>$at('10:00'),'toDateTime'=>$at('15:00')];
$wpdb->insert($p.'tours',['slug'=>wp_generate_uuid4(),'name_es'=>'Excursión 测试','fixed_date'=>$date,'status'=>'active','max_capacity'=>10]);
$tour=(int)$wpdb->insert_id;
if (!$tour) exit(3);
register_shutdown_function(static function()use($wpdb,$p,$tour,$limit){
    delete_transient($limit);
    foreach(['bookings','prices','tour_schedules'] as $t) $wpdb->delete($p.$t,['tour_id'=>$tour]);
    $wpdb->delete($p.'tours',['id'=>$tour]);
});
$wpdb->insert($p.'prices',['tour_id'=>$tour,'person_type'=>'adult','price_mxn'=>30]);
foreach (['15:00','10:00'] as $start) {
    $wpdb->insert($p.'tour_schedules',['tour_id'=>$tour,'time_start'=>$start,'time_end'=>'17:00']);
    $maps[]=['tour_id'=>$tour,'schedule_id'=>(int)$wpdb->insert_id,'channel'=>'getyourguide','product'=>'prod123','option'=>$start,'requires_equipment'=>false];
}
add_filter('tourflow_connect_lab_mappings',static function()use(&$maps){return $maps;});
verify_gyg(TourFlowConnect\GYG\local_time('2028-07-01T10:00:00+02:00')!==null,'summer offset');
verify_gyg(TourFlowConnect\GYG\local_time('2028-03-26T02:30:00+01:00')===null,'nonexistent spring time');
verify_gyg(gyg_get($q,null)['errorCode']==='AUTHORIZATION_FAILURE','missing credentials');
verify_gyg(gyg_get($q,'Basic '.base64_encode('fixture:wrong'))['errorCode']==='AUTHORIZATION_FAILURE','invalid credentials');
$_SERVER['HTTPS']='off';
verify_gyg(gyg_get($q)['errorCode']==='AUTHORIZATION_FAILURE','HTTPS required');
$_SERVER['HTTPS']='on';
verify_gyg(gyg_get(['productId'=>'other']+$q)['errorCode']==='INVALID_PRODUCT','unknown product');
verify_gyg(gyg_get(['productId'=>'missing']+$q)['errorCode']==='INTERNAL_SYSTEM_FAILURE','incomplete mapping');
verify_gyg(gyg_get(['fromDateTime'=>'2028-02-31T12:00:00+01:00']+$q)['errorCode']==='VALIDATION_FAILURE','invalid calendar day');
verify_gyg(gyg_get(['fromDateTime'=>$at('16:00')]+$q)['errorCode']==='VALIDATION_FAILURE','inverted interval');
verify_gyg(gyg_get(['fromDateTime'=>$date.'T10:00:00+00:00']+$q)['errorCode']==='VALIDATION_FAILURE','wrong activity offset');
$r=gyg_get($q+['futureField'=>'Información 測試']);
$expected=[['productId'=>'prod123','dateTime'=>$at('10:00'),'vacancies'=>10],['productId'=>'prod123','dateTime'=>$at('15:00'),'vacancies'=>10]];
verify_gyg(($r['data']['availabilities']??null)==$expected,'two starts, inclusive range and extension field '.json_encode($r));
verify_gyg(gyg_get(['fromDateTime'=>$at('11:00'),'toDateTime'=>$at('14:59')]+$q)['data']['availabilities']===[],'empty interval');
$maps[0]['paused']=true;
verify_gyg(gyg_get($q)['data']['availabilities'][1]['vacancies']===0,'paused start returns zero');
$maps[0]['paused']=false;
$maps[]=$maps[0];
verify_gyg(gyg_get($q)['errorCode']==='INTERNAL_SYSTEM_FAILURE','duplicate time');
array_pop($maps);
wp_set_current_user(1);
$request=new WP_REST_Request('POST','/tourflow-connect/v1/lab/hold');
$request->set_header('Content-Type','application/json');
$request->set_body(wp_json_encode(['product'=>'prod123','option'=>'10:00','channel'=>'getyourguide','date'=>$date,'adults'=>10,'reference'=>wp_generate_uuid4()]));
verify_gyg(rest_do_request($request)->get_status()===200,'local hold created');
wp_set_current_user(0);
$slots=gyg_get($q)['data']['availabilities'];
verify_gyg(array_column($slots,'vacancies')===[0,10],'sold out slot without NO_AVAILABILITY');
set_transient($limit,120,60);
verify_gyg(gyg_get($q)['errorCode']==='RATE_LIMIT_EXCEEDED','throttle');
