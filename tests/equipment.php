<?php
use AmirBooking\Core\{Equipment,AvailabilityEngine,BookingManager};
use TourFlow\Panel\{ManagerPanel,ManagerAuth,EquipmentSection};
if (PHP_SAPI!=='cli'||getenv('TF_TEST_DISPOSABLE')!=='yes') exit(1);
define('TOURFLOW_CONNECT_LAB',true);
define('TOURFLOW_WHATSAPP_LAB',true);
$_SERVER['HTTP_HOST']='example.invalid';
$_SERVER['REQUEST_METHOD']='GET';
require getenv('WP_ROOT').'/wp-load.php';
if (wp_get_environment_type()!=='local') exit(2);
if (isset($argv[1])) {
    [$data,$start,$proof]=json_decode($argv[1],true);
    if (!hash_equals(wp_hash(serialize([$data,$start])), $proof)) exit(3);
    add_filter('pre_wp_mail','__return_true');
    add_filter('pre_http_request',static fn()=>new WP_Error('disabled'));
    wp_set_current_user(1);
    usleep(max(0,(int)(($start-microtime(true))*1000000)));
    $result=(new BookingManager())->create_manual($data);
    remove_all_actions('shutdown');
    echo $result->success?'yes':$result->error;
    exit;
}
if (get_option(Equipment::KEY,null)!==null || get_option('tfbc_whatsapp_previews',null)!==null) exit(2);
if (!class_exists(TourFlowBotConnector\Catalog::class)) {
    $bot=getenv("WP_ROOT")."/wp-content/plugins/tourflow-bot-connector/tourflow-bot-connector.php";
    require is_file($bot) ? $bot : dirname(__DIR__)."/tourflow-bot-connector/tourflow-bot-connector.php";
}
register_shutdown_function(static fn()=>delete_option('tfbc_whatsapp_previews'));
add_filter('pre_wp_mail','__return_true');
add_filter('pre_http_request',static fn()=>new WP_Error('disabled'));
function verify_stock($ok,$msg) {
    if (!$ok) throw new Exception($msg);
    fwrite(STDERR,"OK $msg\n");
}
wp_set_current_user(1);
$day=current_datetime()->modify('+4 days')->format('Y-m-d');
$_GET['day']=$day;
$prefix=$wpdb->prefix.'amir_';
$ids=[];
register_shutdown_function(static function()use(&$ids,$wpdb,$prefix){
    delete_option(Equipment::KEY);
    foreach($ids as $tour){
        foreach(['bookings','prices','tour_schedules'] as $table) $wpdb->delete($prefix.$table,['tour_id'=>$tour]);
        $wpdb->delete($prefix.'tours',['id'=>$tour]);
    }
});
foreach (['Amanecer en kayak doble','Alquiler por horas'] as $name) {
    $wpdb->insert($prefix.'tours',['slug'=>'stock-'.bin2hex(random_bytes(6)),'name_es'=>$name,'fixed_date'=>$day,'status'=>'active','max_capacity'=>10]);
    $ids[]=$wpdb->insert_id;
    verify_stock(end($ids)>0,'tour');
    $wpdb->insert($prefix.'prices',['tour_id'=>end($ids),'person_type'=>'adult','price_mxn'=>30]);
}
[$a,$b]=$ids;
foreach ([[$a,'07:00','10:00'],[$b,'09:00','11:00'],[$b,'10:15','12:00'],[$b,'10:30','13:00'],[$a,'08:00','11:00']] as [$tour,$from,$until]) {
    $wpdb->insert($prefix.'tour_schedules',['tour_id'=>$tour,'time_start'=>$from,'time_end'=>$until]);
    $slots[]=$wpdb->insert_id;
}
function submit_stock($post) {
    $_SERVER['REQUEST_METHOD']='POST';
    $_POST=$post+['token'=>wp_create_nonce('tf-stock-'.md5(serialize(Equipment::catalog())))];
    ob_start();
    EquipmentSection::render();
    $html=ob_get_clean();
    $_SERVER['REQUEST_METHOD']='GET';
    $_POST=[];
    return str_contains($html,'Material actualizado.');
}
$form=['op'=>'save','name'=>'Kayak doble','provider'=>'Costa Tropical','stock'=>'4','buffer'=>'30','seats'=>'2','tours'=>array_map('strval',$ids)];
verify_stock(!submit_stock(['token'=>'bad']+$form),'invalid token');
verify_stock(!submit_stock(['seats'=>'00']+$form),'reject zero seats');
verify_stock(submit_stock($form),'link both activities');
$key=array_key_first(Equipment::catalog());
$stock=fn($i)=>Equipment::limit($b,$day,$slots[$i]);
verify_stock($stock(1)===8,'shared starting stock');
$manager=new BookingManager();
$data=['date'=>$day,'adults'=>3,'customer_name'=>'Demo','customer_email'=>'example@example.invalid','total_mxn'=>90];
$booking=$manager->create_manual(['tour_id'=>$a,'schedule_id'=>$slots[0]]+$data);
remove_all_actions('shutdown'); // Skip voucher rendering in this isolated inventory fixture.
verify_stock($booking->success,'manual booking '.$booking->error);
$today=current_time('Y-m-d');
$now=current_time('timestamp');
$loanId=$booking->booking_id;
$ref=['item'=>$key,'booking'=>(string)$loanId];
verify_stock(!submit_stock(['op'=>'issue']+$ref),'no early issue on future date');
$wpdb->update($prefix.'bookings',['tour_date'=>$today],['id'=>$loanId]);
$wpdb->update($prefix.'tour_schedules',['time_start'=>gmdate('H:i:s',$now),'time_end'=>gmdate('H:i:s',$now+3600)],['id'=>$slots[0]]);
$original=Equipment::catalog();
verify_stock(!submit_stock(['item'=>$key,'serials'=>"D-1\nD-1\nD-3\nD-4"]+$form),'reject duplicate codes');
verify_stock(submit_stock(['item'=>$key,'serials'=>"D-1\nD-2\nD-3\nD-4"]+$form),'label each unit');
$_GET['labels']=$key;
if (getenv('TF_RENDER_LABELS')) {
    $_COOKIE[ManagerAuth::COOKIE_NAME]=ManagerAuth::issue_token(1);
    $GLOBALS['wp_query']->set(ManagerPanel::QUERY_VAR,'tf-equipment');
    ManagerPanel::maybe_render();
}
ob_start();
EquipmentSection::render();
$labels=ob_get_clean();
unset($_GET['labels']);
verify_stock(substr_count($labels,'data:image/svg+xml')===4 && !str_contains($labels,$booking->booking_ref),'four private labels without reference');
verify_stock(!submit_stock(['op'=>'issue','codes'=>['D-1','D-1']]+$ref),'reject duplicate unit');
verify_stock(submit_stock(['op'=>'issue','codes'=>['D-1','D-2']]+$ref),'two labelled units issued');
verify_stock(!submit_stock(['op'=>'return','qty'=>'1','code'=>'D-3']+$ref),'wrong unit rejected');
verify_stock(submit_stock(['op'=>'return','qty'=>'1','code'=>'D-2','damage'=>'1','note'=>'Grieta']+$ref),'labelled damage');
$states=EquipmentSection::unitStates(Equipment::catalog()[$key],$now);
$stats=rest_do_request(new WP_REST_Request('GET','/amir/v1/operations/today'))->get_data();
verify_stock($stats['out']===1 && $stats['repair']===1 && !str_contains(json_encode($stats),'Grieta'),'private operations aggregate');
wp_set_current_user(0);
verify_stock(rest_do_request(new WP_REST_Request('GET','/amir/v1/operations/today'))->get_status()===401,'anonymous operations blocked');
wp_set_current_user(1);
if (getenv('TF_RENDER_HOME')) {
    add_filter('locale',static fn()=>'es_ES');
    $_COOKIE[ManagerAuth::COOKIE_NAME]=ManagerAuth::issue_token(1);
    $GLOBALS['wp_query']->set(ManagerPanel::QUERY_VAR,'dashboard');
    ManagerPanel::maybe_render();
}
verify_stock($states['D-2']==='En reparación' && $states['D-1']==='En uso','distinct unit states');
update_option(Equipment::KEY,$original,false);
verify_stock(submit_stock(['op'=>'issue']+$ref),'issue confirmed booking');
verify_stock(!submit_stock(['op'=>'issue']+$ref),'duplicate issue rejected');
$peakNow=fn()=>Equipment::peak(Equipment::usage(Equipment::catalog()[$key],$today),$now,$now+60);
verify_stock($peakNow()===2 && $stock(1)===8,'no double count during loan');
verify_stock(!submit_stock(['op'=>'return','qty'=>'3']+$ref),'over-return rejected');
$stale=wp_create_nonce('tf-stock-'.md5(serialize(Equipment::catalog())));
verify_stock(submit_stock(['op'=>'return','qty'=>'1']+$ref),'partial return');
verify_stock(!submit_stock(['op'=>'return','qty'=>'1','token'=>$stale]+$ref),'stale double tap ignored');
$catalog=Equipment::catalog();
$catalog[$key]['loans'][$loanId]['due']=$now-60;
update_option(Equipment::KEY,$catalog,false);
verify_stock($stock(1)===6,'overdue unit held beyond scheduled day');
verify_stock(!submit_stock(['op'=>'return','qty'=>'1','damage'=>'1']+$ref),'require damage reason');
verify_stock(submit_stock(['op'=>'return','qty'=>'1','damage'=>'1','note'=>'Asiento roto']+$ref),'return damaged equipment');
verify_stock($stock(1)===6 && $peakNow()===2,'damage continues without double counting');
if (getenv('TF_RENDER_RETURN')) {
    $_GET['day']=$today;
    $_COOKIE[ManagerAuth::COOKIE_NAME]=ManagerAuth::issue_token(1);
    $GLOBALS['wp_query']->set(ManagerPanel::QUERY_VAR,'tf-equipment');
    ManagerPanel::maybe_render();
}
verify_stock(submit_stock(['op'=>'repair','entry'=>'1']+$ref) && $stock(1)===8,'repair releases future stock');
verify_stock(!submit_stock(['op'=>'repair','entry'=>'1']+$ref),'duplicate repair rejected');
$wpdb->update($prefix.'bookings',['tour_date'=>$day],['id'=>$loanId]);
$wpdb->update($prefix.'tour_schedules',['time_start'=>'07:00','time_end'=>'10:00'],['id'=>$slots[0]]);
$catalog=Equipment::catalog();
$catalog[$key]['loans']=[];
update_option(Equipment::KEY,$catalog,false);
verify_stock($stock(1)===4,'three guests use two doubles');
verify_stock($stock(2)===4 && $stock(3)===8,'preparation and exact end');
verify_stock(!(new BookingManager())->create_manual(['tour_id'=>$b,'schedule_id'=>$slots[1],'adults'=>5]+$data)->success,'reject overbooking');
$block=['op'=>'block','item'=>$key,'start'=>$day.'T09:00','end'=>$day.'T10:00','units'=>'1'];
verify_stock(submit_stock($block) && $stock(1)===2,'maintenance');
$r=new WP_REST_Request('GET','/amir/v1/availability/day');
$r->set_query_params(['tour_id'=>$b,'date'=>$day,'party_size'=>3]);
$out=rest_do_request($r)->get_data();
verify_stock($out[0]['slots_remaining']===2 && !$out[0]['fits_party'],'public REST');
$map=['tour_id'=>$a,'schedule_id'=>$slots[0],'product'=>'DEMO','option'=>'AM','channel'=>'viator','requires_equipment'=>false];
add_filter('tourflow_connect_lab_mappings',static fn()=>[$map]);
$r=new WP_REST_Request('POST','/tourflow-connect/v1/lab/availability');
$r->set_header('Content-Type','application/json');
$r->set_body(wp_json_encode(['product'=>'DEMO','option'=>'AM','channel'=>'viator','date'=>$day,'adults'=>1]));
verify_stock(rest_do_request($r)->get_data()['code']==='equipment_unverified','lab cannot bypass linked stock');
$_GET['plan_date']=$day;
ob_start();
(new \AmirBooking\Admin\CalendarPage())->render(ManagerPanel::url('calendario'),ManagerPanel::url('reservas'));
$calendar=ob_get_clean();
verify_stock(str_contains($calendar,'tf-equipment') && str_contains($calendar,'activity='.$a),'planning link');
function render_plan(array $filters): string {
    $old=$_GET;
    $_GET=$filters+$old;
    ob_start();
    $page=new \AmirBooking\Admin\CalendarPage();
    $page->set_lang('es');
    $page->render(ManagerPanel::url('calendario'),ManagerPanel::url('reservas'));
    $_GET=$old;
    return ob_get_clean();
}
function cards(string $html): string {
    preg_match('~<div class="tf-plan">(.*?)</div>~s',$html,$matches);
    return $matches[1] ?? '';
}
$filtered=render_plan(['plan_tour'=>(string)$b,'plan_time'=>'am','plan_stock'=>'linked']);
verify_stock(substr_count(cards($filtered),'<article>')===3 && str_contains(cards($filtered),'Kayak doble · 1 libre'),'planning balances and activity filter');
verify_stock(str_contains($filtered,'plan_stock=linked#tf-planning') && str_contains($filtered,'name="tourflow_manager_page"'),'retain filters and route');
verify_stock(cards(render_plan(['plan_time'=>'pm']))!=='' && !str_contains(cards(render_plan(['plan_time'=>'pm'])),'<article>'),'start time filter');
verify_stock(substr_count(cards(render_plan(['plan_source'=>'manual'])),'<article>')===1,'source filter');
verify_stock(!str_contains(cards(render_plan(['plan_stock'=>'alert'])),'<article>'),'no false shortage');
verify_stock(submit_stock(['units'=>'2']+$block),'additional maintenance');
$alert=cards(render_plan(['plan_stock'=>'alert']));
verify_stock(str_contains($alert,'Faltan 1') && !str_contains($alert,'10:30 – 13:00'),'shortage limited to overlap');
$blocks=Equipment::catalog()[$key]['blocks'];
verify_stock(submit_stock(['op'=>'release','item'=>$key,'block'=>array_key_last($blocks)]),'remove second block');
if (getenv('TF_RENDER_PLAN')) {
    add_filter('locale',static fn()=>'es_ES');
    $_COOKIE[ManagerAuth::COOKIE_NAME]=ManagerAuth::issue_token(1);
    $GLOBALS['wp_query']->set(ManagerPanel::QUERY_VAR,'calendario');
    ManagerPanel::maybe_render();
}
if (getenv('TF_RENDER_PANEL')) {
    $_COOKIE[ManagerAuth::COOKIE_NAME]=ManagerAuth::issue_token(1);
    $GLOBALS['wp_query']->set(ManagerPanel::QUERY_VAR,'tf-equipment');
    ManagerPanel::maybe_render();
}
$blockId=array_key_first(Equipment::catalog()[$key]['blocks']);
verify_stock(submit_stock(['op'=>'release','item'=>$key,'block'=>$blockId]) && $stock(1)===4,'release maintenance');
verify_stock((new BookingManager())->reschedule($booking->booking_id,$day,$slots[4])->success && $stock(3)===4,'move overlapping booking');
$wpdb->update($prefix.'bookings',['status'=>'cancelled_client'],['id'=>$booking->booking_id]);
verify_stock($stock(1)===8,'cancel frees stock');
$original=Equipment::catalog();
verify_stock(submit_stock(['item'=>$key,'variant'=>'yes']+$form),'double as variant');
verify_stock(submit_stock(['name'=>'Kayak individual','variant'=>'yes','seats'=>'1','stock'=>'2']+$form),'single as variant');
$single=array_key_last(Equipment::catalog());
verify_stock(submit_stock(['name'=>'Chaleco','seats'=>'1','stock'=>'7']+$form),'mandatory vests');
verify_stock($stock(1)===7,'mandatory gear caps sum of alternatives');
$r=new WP_REST_Request('GET','/amir/v1/availability/day');
$r->set_query_params(['tour_id'=>$b,'date'=>$day,'party_size'=>5]);
$out=rest_do_request($r)->get_data();
verify_stock(count($out[0]['equipment'])===2 && !str_contains(json_encode($out),'Costa Tropical'),'only public choices');
if (getenv('TF_RENDER_MANUAL')) {
    add_filter('locale',static fn()=>'es_ES');
    $_COOKIE[ManagerAuth::COOKIE_NAME]=ManagerAuth::issue_token(1);
    $_GET['action']='new';
    $GLOBALS['wp_query']->set(ManagerPanel::QUERY_VAR,'reservas');
    ManagerPanel::maybe_render();
}
$mix=['tour_id'=>$a,'schedule_id'=>$slots[0],'adults'=>5]+$data;
foreach ([[$key=>1],[$key=>3,$single=>3],['other'=>5],[$key=>-1],[$key=>'2.5'],[$key=>[1]]] as $invalid) {
    verify_stock(!(new BookingManager())->create_manual(['equipment'=>$invalid]+$mix)->success,'reject invalid selection');
}
$selection=[$key=>2,$single=>1];
$botParams=['policy_accepted'=>true,'terms_accepted'=>true,'children'=>0,'babies'=>0,'lang'=>'es']+$mix;
verify_stock(TourFlowBotConnector\Catalog::quote(['equipment'=>$selection,'schedule_id'=>0]+$botParams)['status']===400,'bot requires a slot for equipment');
$resp=TourFlowBotConnector\Catalog::quote(['equipment'=>[$key=>1]]+$botParams);
verify_stock($resp['ok'] && !$resp['data']['available'],'bot checks selected equipment');
$botRequest=new WP_REST_Request('POST','/tfbc/v1/book');
$botRequest->set_body_params(['equipment'=>$selection]+$botParams);
$botResult=TourFlowBotConnector\Rest::post_book($botRequest);
verify_stock($botResult->get_status()===201 && $stock(1)===2,'bot booking with mixed equipment');
$wpdb->update($prefix.'bookings',['status'=>'cancelled_client'],['tour_id'=>$a,'status'=>'pending']);
$confirmed=(new BookingManager())->create_manual(['equipment'=>$selection]+$mix);
remove_all_actions('shutdown');
verify_stock($confirmed->success,'mixed manual booking');
delete_option('tfbc_whatsapp_previews');
foreach (TourFlowBotConnector\Previews::EVENTS as $event=>$label) {
    verify_stock(has_action($event)!==false,'preview hook registered');
    TourFlowBotConnector\Previews::record($event,$confirmed->booking_id);
    TourFlowBotConnector\Previews::record($event,$confirmed->booking_id);
}
$previews=get_option('tfbc_whatsapp_previews');
verify_stock(count($previews)===3 && !str_contains(json_encode($previews),$confirmed->booking_ref) &&
    !str_contains(json_encode($previews),'example.invalid'),'preview dedup and minimization');
$saved=$wpdb->get_var("SELECT equipment_selection FROM {$prefix}bookings WHERE id=".(int)$confirmed->booking_id);
verify_stock(json_decode($saved,true)===$selection,'saved exact quantities');
$remaining=Equipment::choices($b,$day,$slots[1]);
verify_stock(array_column($remaining,'free')===[2,1] && $stock(1)===2,'shared stock and mandatory after sale');
$wpdb->update($prefix.'bookings',['status'=>'cancelled_client'],['id'=>$confirmed->booking_id]);
verify_stock($stock(1)===7,'release all lots');
$r=new WP_REST_Request('POST','/amir/v1/bookings');
$r->set_header('Content-Type','application/json');
$r->set_body(wp_json_encode(['equipment'=>$selection,'policy_accepted'=>true,'terms_accepted'=>true,'customer_phone'=>'600000000','lang'=>'es']+$mix));
$_SERVER['REMOTE_ADDR']='192.0.2.'.random_int(1,250);
// Local payment double, never send a charge or depend on configured gateway keys.
add_filter('pre_option_amir_default_gateway',static fn()=>'test_stock');
add_filter('amir_payment_gateway_resolve',static fn()=>new class implements \AmirBooking\Payments\PaymentGatewayInterface {
    public function id(): string {return 'test_stock';}
    public function is_configured(): bool {return true;}
    public function create_payment($booking): \AmirBooking\Payments\PaymentCreationResult {
        return \AmirBooking\Payments\PaymentCreationResult::success('fake-'.$booking->booking_id,[]);
    }
    public function verify_webhook_signature($payload,$headers): bool {return false;}
    public function parse_webhook_event($payload): ?\AmirBooking\Payments\PaymentEvent {return null;}
    public function fetch_payment_status($reference): ?\AmirBooking\Payments\PaymentStatusResult {return null;}
    public function refund($ref,$amount): bool {return false;}
},999);
$reply=rest_do_request($r);
verify_stock($reply->get_status()===201 && $reply->get_data()['gateway']==='test_stock','REST booking '.($reply->get_status()>=300?wp_json_encode($reply->get_data()):''));
verify_stock($stock(1)===2,'REST reduces free places');
$wpdb->update($prefix.'bookings',['status'=>'cancelled_client'],['tour_id'=>$a,'status'=>'pending']);
$auto=(new BookingManager())->create_manual($mix);
remove_all_actions('shutdown');
verify_stock($auto->success && array_column(Equipment::choices($b,$day,$slots[1]),'free')===[1,2],'automatic allocation preserves unused singles');
$wpdb->update($prefix.'bookings',['status'=>'cancelled_client'],['id'=>$auto->booking_id]);
update_option(Equipment::KEY,$original,false);
verify_stock(submit_stock(['item'=>$key,'until'=>gmdate('Y-m-d',strtotime($day)-86400)]+$form) && $stock(1)===0,'provider expiry');
verify_stock(Equipment::peak([['start'=>1,'end'=>5,'units'=>2],['start'=>5,'end'=>8,'units'=>3]],0,10)===3,'consecutive peak');

verify_stock(submit_stock(['item'=>$key,'stock'=>'1']+$form),'last unit');
$start=microtime(true)+1;
$jobs=[];
foreach ($ids as $i=>$tour) {
    $request=['tour_id'=>$tour,'schedule_id'=>$slots[$i],'adults'=>2]+$data;
    $params=json_encode([$request,$start,wp_hash(serialize([$request,$start]))]);
    $job=proc_open([PHP_BINARY,__FILE__,$params],[1=>['pipe','w']],$pipes);
    $jobs[]=[$job,$pipes[1]];
}
$results=[];
foreach ($jobs as [$job,$pipe]) {
    $results[]=stream_get_contents($pipe);
    fclose($pipe);
    verify_stock(proc_close($job)===0,'worker finished');
}
sort($results);
verify_stock($results===['Material o cobertura de monitores insuficiente.','yes'],'one winner across two activities '.json_encode($results));
verify_stock($stock(1)===0,'no units left');
