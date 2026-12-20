<?php
use AmirBooking\Core\{Equipment, BookingManager};
use const TourFlowConnect\MAPS;
use function TourFlowConnect\{revision, save_mapping};
if (PHP_SAPI !== 'cli' || getenv('TF_TEST_DISPOSABLE') !== 'yes') exit(1);
define('TOURFLOW_CONNECT_LAB', true);
define('TFC_GYG_TEST', true);
define('TFC_GYG_HOLDS', true);
define('TFC_GYG_BOOKINGS', true);
$mode=getenv('TF_TEST_MODES');
if ($mode) {
    $group=in_array($mode,['group','both'],true);
    $open=in_array($mode,['open','both'],true);
    define('TFC_OCTO_OPEN',$open?['AMANECER']:[]);
    define('TFC_GYG_OPEN',TFC_OCTO_OPEN);
    define('TFC_OCTO_GROUPS',$group?['AMANECER'=>5]:[]);
    define('TFC_GYG_GROUPS',$group?['AMANECER'=>[2,6]]:[]);
}
if (getenv('TF_TEST_OCTO')==='yes' || $mode) {
    define('TFC_OCTO_TEST',true);
    define('TFC_OCTO_BOOKINGS',$mode || getenv('TF_OCTO_WRITE')==='yes');
    define('TFC_OCTO_TOKEN',bin2hex(random_bytes(24)));
    define('TFC_OCTO_SUPPLIER','laboratorio');
    define('TFC_OCTO_PRODUCTS',$mode?['AMANECER']:['KAYAK-DOBLE']);
}
define('TFC_GYG_USER','fixture');
define('TFC_GYG_PASSWORD', bin2hex(random_bytes(24)));
define('TFC_GYG_PRODUCTS',$mode?['AMANECER','KAYAK-DOBLE']:['KAYAK-DOBLE','KAYAK-INDIVIDUAL']);
if (getenv('TF_TEST_NOTIFY')==='yes') {
    define('TFC_GYG_NOTIFY',true);
    define('TFC_GYG_OUT_USER','outbound-test');
    define('TFC_GYG_OUT_PASSWORD',bin2hex(random_bytes(24)));
    define('TFC_GYG_TEST_BASE','https://fixture.getyourguide.com');
    define('TFC_GYG_HIGH_DEMAND',['KAYAK-DOBLE']);
}
$_SERVER['HTTPS']='on';
$_SERVER['HTTP_HOST']='example.invalid';
$_SERVER['REQUEST_METHOD']='GET';
require getenv('WP_ROOT').'/wp-load.php';
if (wp_get_environment_type() !== 'local' || !TourFlowConnect\enabled() || is_multisite()) exit(2);
add_filter('pre_option_timezone_string',static fn()=>'Europe/Madrid');
add_filter('pre_option_amir_currency',static fn()=>'EUR');
wp_set_current_user(1);
add_filter('pre_wp_mail','__return_true');
add_filter('pre_http_request',static fn()=>new WP_Error('disabled'));
function stock_check($ok,$label){
    if (!$ok) throw new Exception($label);
    fwrite(STDERR,"OK $label\n");
}
function channel_call($op,$body){
    $request=new WP_REST_Request('POST','/tourflow-connect/v1/lab/'.$op);
    $request->set_header('Content-Type','application/json');
    $request->set_body(wp_json_encode($body));
    return rest_do_request($request)->get_data();
}
if (isset($argv[1])) {
    echo "ready\n";
    $body=json_decode(fgets(STDIN),true);
    if ($argv[1]==='octo') {
        $request=new WP_REST_Request('POST','/tourflow-octo/v1/bookings');
        $request->set_header('Authorization','Bearer '.TFC_OCTO_TOKEN);
        $request->set_header('Content-Type','application/json');
        $request->set_body(wp_json_encode($body));
        $response=rest_do_request($request);
        echo wp_json_encode(['bookings',$response->get_status(),$response->get_data()]);
        exit;
    }
    if ($argv[1]==='gyg-book') {
        $request=new WP_REST_Request('POST','/tourflow-gyg/1/book/');
        $request->set_header('Authorization','Basic '.base64_encode(TFC_GYG_USER.':'.TFC_GYG_PASSWORD));
        $request->set_header('Content-Type','application/json');
        $request->set_body(wp_json_encode(['data'=>$body]));
        echo wp_json_encode(rest_do_request($request)->get_data());
        exit;
    }
    if ($argv[1]==='direct') {
        $ok=(new BookingManager())->create_manual($body)->success;
        remove_all_actions('shutdown');
    } else {
        $ok=(channel_call('hold',$body)['status']??'')==='pending';
    }
    echo (int)$ok;
    exit;
}
if (get_option(Equipment::KEY,null)!==null || get_option(MAPS,null)!==null) exit(2);
$p=$wpdb->prefix.'amir_';
$ids=[];
register_shutdown_function(static function()use(&$ids,$wpdb,$p){
    delete_transient('amir_rl_'.md5('tfc_gyg_availability'));
    delete_option(MAPS);
    delete_option(Equipment::KEY);
    foreach ($ids as $id) {
        if (defined('TFC_OCTO_BOOKINGS') && TFC_OCTO_BOOKINGS) {
            $wpdb->query($wpdb->prepare("DELETE s FROM {$wpdb->prefix}tfc_octo_bookings s JOIN {$p}bookings b ON b.booking_ref=s.ref WHERE b.tour_id=%d",$id));
        }
        $wpdb->query($wpdb->prepare("DELETE s FROM {$wpdb->prefix}tfc_gyg_sales s JOIN {$p}bookings b ON b.booking_ref=s.ref WHERE b.tour_id=%d",$id));
        foreach (['bookings','prices','tour_schedules'] as $table) $wpdb->delete($p.$table,['tour_id'=>$id]);
        $wpdb->delete($p.'tours',['id'=>$id]);
    }
});
$day=current_datetime()->modify('+4 days')->format('Y-m-d');
foreach (['Amanecer','Alquiler'] as $name) {
    $wpdb->insert($p.'tours',['slug'=>wp_generate_uuid4(),'name_es'=>$name,'fixed_date'=>$day,'status'=>'active','max_capacity'=>10]);
    $ids[]=$wpdb->insert_id;
    $wpdb->insert($p.'prices',['tour_id'=>end($ids),'person_type'=>'adult','price_mxn'=>30]);
}
foreach ([[0,'07:00','10:00'],[1,'09:00','11:00'],[1,'10:15','12:00'],[1,'10:30','13:00']] as [$idx,$start,$end]) {
    $wpdb->insert($p.'tour_schedules',['tour_id'=>$ids[$idx],'time_start'=>$start,'time_end'=>$end]);
    $slots[]=$wpdb->insert_id;
}
$items=[];
foreach ([['Doble',4,2,true],['Individual',6,1,true],['Chalecos',20,1,false]] as [$name,$stock,$seats,$variant]) {
    $id=wp_generate_uuid4();
    $items[$id]=compact('id','name','stock','seats','variant')+['tours'=>$ids,'buffer'=>30,'from'=>'','until'=>'','blocks'=>[],'loans'=>[]];
}
[$double,$single,$vest]=array_keys($items);
update_option(Equipment::KEY,$items,false);
function product_for($option){
    return match ($option) {
        'Tour'=>'AMANECER',
        'Single'=>'KAYAK-INDIVIDUAL',
        default=>'KAYAK-DOBLE',
    };
}
function vacancies_for($product,$day){
    $request=new WP_REST_Request('GET','/tourflow-gyg/1/get-availabilities/');
    $request->set_header('Authorization','Basic '.base64_encode(TFC_GYG_USER.':'.TFC_GYG_PASSWORD));
    $request->set_query_params(['productId'=>$product,
        'fromDateTime'=>(new DateTimeImmutable($day.' 00:00',wp_timezone()))->format(DATE_ATOM),
        'toDateTime'=>(new DateTimeImmutable($day.' 23:59',wp_timezone()))->format(DATE_ATOM)]);
    $res=json_decode(wp_json_encode(rest_do_request($request)->get_data()),true);
    if(!isset($res['data']['availabilities'])) throw new Exception(wp_json_encode($res));
    return array_column($res['data']['availabilities'],'vacancies');
}
function link_lot($channel,$option,$slot,$lot){
    return save_mapping(['nonce'=>wp_create_nonce('tf-connect-edit'),'revision'=>revision(get_option(MAPS,[])),
        'action'=>'save','product'=>product_for($option),'channel'=>$channel,'option'=>$option,'slot'=>(string)$slot,'equipment'=>'lot:'.$lot]);
}
stock_check(is_wp_error(link_lot('viator','Bad',$slots[0],$vest)),'mandatory lot cannot replace a choice');
foreach (['Tour','Rental','Buffer','After','Single'] as $i=>$option) {
    $channel=$i===0?'viator':'getyourguide';
    stock_check(link_lot($channel,$option,$slots[$i===4?1:$i],$i===4?$single:$double)===true,"link $option");
    $bodies[$i]=compact('channel','option')+['product'=>product_for($option),'adults'=>1,'date'=>$day];
}
foreach (['gyg','octo'] as $key) {
    delete_transient('tfc_incident_'.$key);
}
register_shutdown_function(static function(){
    foreach (['gyg','octo'] as $key) delete_transient('tfc_incident_'.$key);
});
$probe=new WP_REST_Request('GET','/tourflow-gyg/1/get-availabilities/');
$probe->set_header('authorization','Basic '.base64_encode('fixture:wrong'));
rest_do_request($probe);
$event=get_transient('tfc_incident_gyg');
stock_check(($event['reason']??'')==='auth' && count($event)===3,'GYG HTTP 200 auth incident without payload');
if (getenv('TF_RENDER_PANEL') && defined('TFC_OCTO_TEST')) link_lot('octo','Rental',$slots[1],$double);
ob_start();
TourFlowConnect\panel();
$html=ob_get_clean();
stock_check(str_contains($html,'Material · Doble') && str_contains($html,'lot:'.$single),'panel shows mapped stock');
stock_check(str_contains($html,'Revisa HTTPS y las credenciales') && !str_contains($html,TFC_GYG_PASSWORD),'safe incident in dashboard');
TourFlowConnect\record_incident(new WP_REST_Response(['data'=>[]]),[],$probe);
stock_check(!get_transient('tfc_incident_gyg'),'same operation clears incident');
if (getenv("TF_RENDER_PANEL")) {
    $_COOKIE[TourFlow\Panel\ManagerAuth::COOKIE_NAME]=TourFlow\Panel\ManagerAuth::issue_token(1);
    $GLOBALS["wp_query"]->set(TourFlow\Panel\ManagerPanel::QUERY_VAR,"tf-connect");
    TourFlow\Panel\ManagerPanel::maybe_render();
}
if ($mode) {
    require __DIR__.'/connect-modes.php';
    exit;
}
$read=static fn($i,$n=1)=>channel_call('availability',['adults'=>$n]+$bodies[$i]);
stock_check($read(0)['remaining']===8,'four doubles cap ten places at eight');
stock_check(vacancies_for('KAYAK-DOBLE',$day)===[8,8,8],'GYG three fixed starts at eight passengers');
$quote=(new AmirBooking\Core\PricingEngine())->quote($ids[1],$slots[1],$day,5);
stock_check($quote->is_valid() && $quote->total_mxn==150,'five passengers charged per person at 30 EUR');
if (getenv('TF_TEST_NOTIFY')==='yes') {
    require __DIR__.'/gyg-notify-fixture.php';
    exit;
}
if (getenv('TF_TEST_OCTO')==='yes') {
    require __DIR__.'/octo-fixture.php';
    exit;
}
require __DIR__.'/gyg-holds-fixture.php';
require __DIR__.'/gyg-bookings-fixture.php';
$ref='DEMO-'.wp_generate_uuid4();
$hold=['adults'=>5,'reference'=>$ref]+$bodies[0];
$ticket=['channel'=>'viator','reference'=>$ref];
$r=channel_call('hold',$hold);
stock_check(($r['status']??'')==='pending','hold five passengers '.wp_json_encode($r));
$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$p}bookings WHERE booking_ref=%s",$r['booking_ref']));
$selection=json_decode($row->equipment_selection,true);
stock_check($selection[$double]===3 && $selection[$single]===0,'three doubles, zero singles');
stock_check(vacancies_for('KAYAK-DOBLE',$day)===[2,2,8],'GYG double stock respects overlap and preparation');
stock_check(vacancies_for('KAYAK-INDIVIDUAL',$day)===[6],'GYG single stock unchanged');
stock_check($read(1)['remaining']===2 && $read(4)['remaining']===6,'other channel sees remaining stock by option');
stock_check($read(2)['remaining']===2 && $read(3)['remaining']===8,'turnaround buffer and exclusive end');
stock_check(!$read(1,3)['available'] && $read(1,3)['remaining']===2,'party too large still reports absolute capacity');
stock_check(channel_call('book',['reference'=>'sold-'.$ref,'adults'=>3]+$bodies[1])['code']==='sold_out','no substitution');
stock_check(channel_call('hold',$hold)['replayed'] && $read(1)['remaining']===2,'replay does not consume stock');
stock_check(channel_call('confirm',$ticket)['status']==='confirmed' && channel_call('confirm',$ticket)['replayed'] && $read(1)['remaining']===2,'confirm once');
stock_check(channel_call('cancel',$ticket)['status']==='cancelled_client' && channel_call('cancel',$ticket)['replayed'] && $read(1)['remaining']===8,'cancel once');
stock_check(vacancies_for('KAYAK-DOBLE',$day)===[8,8,8],'GYG double stock restored when cancelled');
// Internal GetYourGuide lifecycle. Never contact an external API.
$gyg=['channel'=>'getyourguide','reference'=>'gyg-'.$ref];
$reserve=$gyg+['adults'=>3]+$bodies[1];
$pending=channel_call('hold',$reserve);
stock_check($pending['status']==='pending' && $pending['expires_in_seconds']>0 && $read(0)['remaining']===4,'GYG reserve affects Viator');
$wpdb->update($p.'bookings',['created_at'=>gmdate('Y-m-d H:i:s',current_time('timestamp')-DAY_IN_SECONDS)],
    ['booking_ref'=>$pending['booking_ref']]);
stock_check($read(0)['remaining']===8 && channel_call('confirm',$gyg)['code']==='hold_expired','expiry restores capacity and rejects late confirmation');
$gyg['reference']='renew-'.$ref;
stock_check(channel_call('hold',$gyg+$reserve)['status']==='pending' && channel_call('confirm',$gyg)['status']==='confirmed'
    && $read(0)['remaining']===4,'GYG book converts hold without double deduction');
stock_check(channel_call('cancel',$gyg)['status']==='cancelled_client' && $read(0)['remaining']===8,'GYG cancel restores availability');
stock_check(channel_call('availability',['observed_remaining'=>7]+$bodies[0])['comparison']==='mismatch','monitor compares equipment ceiling');
stock_check(channel_call('hold',['equipment'=>[$single=>2]]+$hold)['code']==='unsupported_fields','caller cannot select inventory');
$items[$double]['seats']=1;
update_option(Equipment::KEY,$items,false);
stock_check($read(1)['code']==='equipment_unverified','changed lot requires remap');
$items[$double]['seats']=2;
$items[$vest]['stock']=3;
update_option(Equipment::KEY,$items,false);
stock_check($read(1)['remaining']===3,'mandatory stock also limits sale');
$items[$vest]['stock']=20;
$items[$double]['stock']=1;
update_option(Equipment::KEY,$items,false);
$payloads=['direct'=>['tour_id'=>$ids[1],'schedule_id'=>$slots[1],'date'=>$day,'adults'=>2,'equipment'=>[$double=>1],
    'customer_name'=>'Demo','customer_email'=>'example@example.invalid','total_mxn'=>60],
    'channel'=>['reference'=>'race-'.$ref,'adults'=>2]+$bodies[0]];
foreach ($payloads as $kind=>$body) {
    $workers[$kind]=proc_open([PHP_BINARY,__FILE__,$kind],[['pipe','r'],['pipe','w'],STDERR],$pipes[$kind]);
}
foreach ($pipes as $pair) if (trim(fgets($pair[1]))!=='ready') throw new Exception('worker unavailable');
foreach ($pipes as $kind=>$pair) {
    fwrite($pair[0],wp_json_encode($payloads[$kind])."\n");
    fclose($pair[0]);
}
foreach ($pipes as $kind=>$pair) {
    $result=stream_get_contents($pair[1]);
    fclose($pair[1]);
    if (proc_close($workers[$kind])!==0 || !in_array($result,['0','1'],true)) throw new Exception('worker error '.$result);
    $wins[]=(int)$result;
}
stock_check(array_sum($wins)===1 && $read(0)['remaining']===0 && $read(1)['remaining']===0,'last double shared by direct and channel');
