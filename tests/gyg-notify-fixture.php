<?php
defined('ABSPATH') || exit;
use AmirBooking\Core\Equipment;
use const TourFlowConnect\GYG\{NOTIFY_HOOK,NOTIFY_PAUSE};
use function TourFlowConnect\GYG\{notify_key,notify_changes,notify_budget};

$key=notify_key('KAYAK-DOBLE');
$other=notify_key('KAYAK-INDIVIDUAL');
$cleanup=[$key,$other,NOTIFY_PAUSE,'tfc_gyg_sent','tfc_gyg_cursor'];
foreach ($cleanup as $name) if (get_option($name,null)!==null) throw new Exception('requires clean fixture');
register_shutdown_function(static function()use($cleanup){
    foreach ($cleanup as $name) delete_option($name);
    wp_clear_scheduled_hook(NOTIFY_HOOK);
    delete_transient('amir_rl_'.md5('tfc_gyg_hold'));
    delete_transient('amir_rl_'.md5('tfc_gyg_release'));
});
$mock=202;
$calls=[];
add_filter('pre_http_request',static function($pre,$args,$url)use(&$calls,&$mock){
    if ($url!==TFC_GYG_TEST_BASE.'/1/notify-availability-update') return $pre;
    if ($args['method']!=='POST' || $args['redirection']!==0 ||
        $args['headers']['Authorization']!=='Basic '.base64_encode(TFC_GYG_OUT_USER.':'.TFC_GYG_OUT_PASSWORD)) {
        throw new Exception('unsafe transport');
    }
    $data=json_decode($args['body'],true,512,JSON_THROW_ON_ERROR);
    $calls[]=$data['data'];
    echo $args['body']."\n";
    if (!$mock) return new WP_Error('timeout');
    return ['response'=>['code'=>$mock],'headers'=>['retry-after'=>'750'],
        'body'=>wp_json_encode($mock===400?['errorCode'=>'INVALID_PRODUCT']:['data'=>['message'=>'Accepted']])];
},99,3);
$tick=static fn()=>do_action(NOTIFY_HOOK);
$counts=static fn($call)=>array_column($call['availabilities'],'vacancies');
stock_check((bool)wp_next_scheduled(NOTIFY_HOOK),'scheduled independently of checkout');
$tick();
stock_check(!$calls && count(get_option($key)['slots'])===3,'initial snapshot without dump');
$body=['adults'=>5,'reference'=>'test-notify']+$bodies[0];
stock_check(channel_call('hold',$body)['status']==='pending' && !$calls,'channel sale does not wait for HTTP');
$tick();
stock_check(count($calls)===1 && $counts($calls[0])===[2,2],'two affected high demand starts only');
$tick();
stock_check(count($calls)===1 && !get_option($key)['pending'],'202 clears queue and identical tick is silent');
channel_call('cancel',['channel'=>'viator','reference'=>'test-notify']);
$tick();
stock_check(count($calls)===1,'ordinary change back to eight left for pull');
$items[$double]['blocks']=[['start'=>strtotime("$day 09:00"),'end'=>strtotime("$day 10:00"),'units'=>4]];
update_option(Equipment::KEY,$items,false);
$mock=429;
$tick();
stock_check(count($calls)===2 && $counts($calls[1])===[0] && get_option(NOTIFY_PAUSE)>=time()+745,'maintenance closes first start and 429 pauses site');
$items[$double]['blocks']=[];
update_option(Equipment::KEY,$items,false);
$tick();
stock_check(count($calls)===2 && array_values(get_option($key)['pending'])===[8],'reopen coalesced during pause');
$due=static function()use($key){
    $state=get_option($key);
    $state['next']=0;
    update_option($key,$state,false);
    delete_option(NOTIFY_PAUSE);
};
$due();
$mock=0;
$tick();
stock_check(count($calls)===3 && $counts($calls[2])===[8] && get_option($key)['next']>time(),'timeout backs off with current vacancies');
$due();
$mock=202;
$tick();
stock_check(count($calls)===4 && !get_option($key)['pending'],'retry accepted');
$cart=['productId'=>'KAYAK-DOBLE','gygBookingReference'=>'notify-own',
    'dateTime'=>(new DateTimeImmutable("$day 09:00",wp_timezone()))->format(DATE_ATOM),
    'bookingItems'=>[['category'=>'ADULT','count'=>5]]];
$request=new WP_REST_Request('POST','/tourflow-gyg/1/reserve/');
$request->set_header('Authorization','Basic '.base64_encode(TFC_GYG_USER.':'.TFC_GYG_PASSWORD));
$request->set_header('Content-Type','application/json');
$request->set_body(wp_json_encode(['data'=>$cart]));
$hold=rest_do_request($request)->get_data();
stock_check(isset($hold->data->reservationReference),'GYG own hold');
$tick();
stock_check(count($calls)===5 && $counts($calls[4])===[2,2] && !str_contains($calls[4]['availabilities'][0]['dateTime'],'T09:00:'),'own start excluded, other starts notified');
$wpdb->update($p.'bookings',['hold_until_utc'=>time()-1],['booking_ref'=>$hold->data->reservationReference]);
$tick();
$items[$single]['stock']=1;
update_option(Equipment::KEY,$items,false);
$tick();
stock_check(count($calls)===5,'low stock alone does not qualify on ordinary product');
$items[$single]['blocks']=[['start'=>strtotime("$day 09:00"),'end'=>strtotime("$day 10:00"),'units'=>1]];
update_option(Equipment::KEY,$items,false);
$tick();
stock_check(count($calls)===6 && $calls[5]['productId']==='KAYAK-INDIVIDUAL' && $counts($calls[5])===[0],'ordinary sold out');
$items[$single]['blocks']=[];
update_option(Equipment::KEY,$items,false);
$mock=400;
$tick();
$tick();
stock_check(count($calls)===7 && $counts($calls[6])===[1] && get_option($other)['blocked'],'reopening and invalid product quarantined');
$far=gmdate(DATE_ATOM,time()+61*DAY_IN_SECONDS);
stock_check(!notify_changes([$far=>[8,0]],[$far=>[2,0]],[],true),'outside 60 days');
update_option('tfc_gyg_sent',array_fill(0,900,time()),false);
stock_check(!notify_budget(),'sliding-window limit');
ob_start();
TourFlowConnect\panel();
$html=ob_get_clean();
stock_check(str_contains($html,'Producto rechazado') && str_contains($html,'Reanudar tras corregir')
    && !str_contains($html,TFC_GYG_OUT_PASSWORD),'manager shows rejection with no secrets');
$resume=['resume_gyg'=>'KAYAK-INDIVIDUAL'];
stock_check(is_wp_error(TourFlowConnect\GYG\resume_notification($resume)) && get_option($other)['blocked'],'nonce required');
$resume['nonce']=wp_create_nonce('tfc-resume-KAYAK-INDIVIDUAL');
stock_check(TourFlowConnect\GYG\resume_notification($resume)===true && count($calls)===7,'resume only queues');
delete_option('tfc_gyg_sent');
$mock=202;
$tick();
stock_check(count($calls)===8 && !get_option($other)['pending'],'resumed product accepted');
$manager=new AmirBooking\Core\BookingManager();
$manual=$manager->create_manual(['tour_id'=>$ids[0],'schedule_id'=>$slots[0],'date'=>$day,
    'customer_name'=>'Demo','customer_email'=>'example@example.invalid','total_mxn'=>240,
    'adults'=>8,'equipment'=>[$double=>4]]);
stock_check($manual->success && count($calls)===8,'manual checkout does not call provider');
$tick();
stock_check(count($calls)===9 && $counts($calls[8])===[0,0],'manual sale closes both overlaps');
stock_check($manager->cancel($manual->booking_id,'weather')->success && count($calls)===9,'weather cancellation is asynchronous');
$tick();
stock_check(count($calls)===10 && $counts($calls[9])===[8,8],'weather cancellation reopens both overlaps');
remove_all_actions('shutdown');
