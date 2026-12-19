<?php
use AmirBooking\Core\{Equipment,AvailabilityEngine,BookingManager};
use TourFlow\Panel\{ManagerPanel,ManagerAuth,EquipmentSection};
if (PHP_SAPI!=='cli'||getenv('TF_TEST_DISPOSABLE')!=='yes') exit(1);
define('TOURFLOW_CONNECT_LAB',true);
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
if (get_option(Equipment::KEY,null)!==null) exit(2);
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
verify_stock($results===['Material insuficiente para esta salida.','yes'],'one winner across two activities '.json_encode($results));
verify_stock($stock(1)===0,'no units left');
