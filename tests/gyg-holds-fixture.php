<?php
// Loaded by connect-inventory.php after the disposable site's mappings are ready.
defined('ABSPATH') || exit;
function cart_request($op,$data,$expected=null,$auth=true) {
    $request=new WP_REST_Request('POST','/tourflow-gyg/1/'.$op.'/');
    if ($auth) $request->set_header('Authorization','Basic '.base64_encode(TFC_GYG_USER.':'.TFC_GYG_PASSWORD));
    $request->set_header('Content-Type','application/json');
    $request->set_body(wp_json_encode(['data'=>$data]));
    $response=rest_do_request($request);
    $json=wp_json_encode($response->get_data());
    $body=json_decode($json,true);
    stock_check($response->get_status()===200 && ($body['errorCode']??null)===$expected
        && isset($body['data'])===($expected===null),"$op $json");
    echo wp_json_encode([$op,$response->get_data()])."\n";
    return $body['data']??null;
}
register_shutdown_function(static function(){
    foreach (['hold','release','book','cancel'] as $name) delete_transient('amir_rl_'.md5('tfc_gyg_'.$name));
});
if (getenv('TF_TEST_MODES')) return;
$cart=['productId'=>'KAYAK-DOBLE','gygBookingReference'=>'GYG189H3K1',
    'dateTime'=>(new DateTimeImmutable("$day 09:00",wp_timezone()))->format(DATE_ATOM),
    'bookingItems'=>[['category'=>'ADULT','count'=>5]]];
foreach (['reserve'=>'hold','cancel-reservation'=>'release'] as $op=>$key) {
    cart_request($op,[],'AUTHORIZATION_FAILURE',false);
    cart_request($op,[],'VALIDATION_FAILURE');
    $limit='amir_rl_'.md5('tfc_gyg_'.$key);
    set_transient($limit,120,60);
    cart_request($op,[],'RATE_LIMIT_EXCEEDED');
    delete_transient($limit);
    $block=static fn($sql)=>str_contains($sql,'information_schema.TABLES')?'SELECT 0':$sql;
    add_filter('query',$block);
    cart_request($op,$cart,'INTERNAL_SYSTEM_FAILURE');
    remove_filter('query',$block);
}
cart_request('reserve',['productId'=>'unlisted']+$cart,'INVALID_PRODUCT');
cart_request('reserve',['bookingItems'=>[['category'=>'GROUP','count'=>1]]]+$cart,'INVALID_TICKET_CATEGORY');
cart_request('reserve',['bookingItems'=>[['category'=>'ADULT','count'=>11]]]+$cart,'INVALID_PARTICIPANTS_CONFIGURATION');
$begin=time();
$held=cart_request('reserve',$cart);
$until=strtotime($held['reservationExpiration']);
stock_check($until >= $begin+3600 && $until <= time()+3600 && str_ends_with($held['reservationExpiration'],'+00:00'),'one hour UTC');
stock_check(cart_request('reserve',$cart)===$held && $read(0)['remaining']===2,'retry preserves expiry and stock');
cart_request('reserve',['bookingItems'=>[['category'=>'ADULT','count'=>2]]]+$cart,'VALIDATION_FAILURE');
cart_request('reserve',['gygBookingReference'=>'other']+$cart,'NO_AVAILABILITY');
$release=['gygBookingReference'=>$cart['gygBookingReference'],'reservationReference'=>$held['reservationReference']];
cart_request('cancel-reservation',['gygBookingReference'=>'other']+$release,'INVALID_RESERVATION');
$match=['booking_ref'=>$held['reservationReference']];
$wpdb->update($p.'bookings',['created_at'=>gmdate('Y-m-d H:i:s',current_time('timestamp')-1800)],$match);
AmirBooking\Core\PendingExpiry::release();
stock_check(vacancies_for('KAYAK-DOBLE',$day)===[2,2,2],'30 minutes later still three doubles held');
cart_request('cancel-reservation',$release);
cart_request('cancel-reservation',$release);
stock_check($read(0)['remaining']===8,'cancel twice restores stock once');
cart_request('reserve',$cart,'NO_AVAILABILITY');
$next=cart_request('reserve',['gygBookingReference'=>'expiry']+$cart);
$wpdb->update($p.'bookings',['hold_until_utc'=>time()-1],['booking_ref'=>$next['reservationReference']]);
stock_check($read(0)['remaining']===8,'UTC expiry releases material');
$next=cart_request('reserve',['gygBookingReference'=>'confirmed']+$cart);
$match=['booking_ref'=>$next['reservationReference']];
$wpdb->update($p.'bookings',['status'=>'confirmed'],$match);
cart_request('cancel-reservation',['gygBookingReference'=>'confirmed','reservationReference'=>$next['reservationReference']],'INVALID_RESERVATION');
stock_check($read(0)['remaining']===2,'cart cannot cancel a confirmed purchase');
$wpdb->delete(TourFlowConnect\GYG\sales_table(),['ref'=>$match['booking_ref']]);
$wpdb->delete($p.'bookings',$match);
