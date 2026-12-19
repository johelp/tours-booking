<?php
use AmirBooking\Core\{BankTransfers,PendingExpiry,BookingManager};
if ( PHP_SAPI !== 'cli' || getenv('TF_TEST_DISPOSABLE') !== 'yes' ) exit(1);
$_SERVER['HTTP_HOST']='example.invalid';
$_SERVER['REQUEST_METHOD']='GET';
require getenv('WP_ROOT').'/wp-load.php';
if(wp_get_environment_type()!=='local'||is_multisite())exit(2);
$_SERVER['REMOTE_ADDR']='2001:db8::'.bin2hex(random_bytes(2));
add_filter('pre_wp_mail','__return_true');
add_filter('pre_http_request',fn()=>new WP_Error('disabled'));
add_filter('pre_option_amir_currency',fn()=>'EUR');
add_filter('pre_option_amir_default_gateway',fn()=>'stripe');
add_filter('pre_option_amir_stripe_secret_key',fn()=>'');
function probe($path,$body=null) {
 $req=new WP_REST_Request($body?'POST':'GET','/amir/v1/'.$path);
 if($body)$req->set_body_params($body);
 $resp=rest_do_request($req);
 $a=$resp->get_data();
 return [$resp->get_status(),$a];
}
function check_transfer($ok,$name){
 if(!$ok)throw new Exception($name);
 echo "OK $name\n";
}
// Dos procesos con sesiones SQL independientes esperan la misma señal.
if ( ($argv[1] ?? '') === 'worker' ) {
 echo "ready\n";
 $body=json_decode(fgets(STDIN),true);
 echo probe('bookings',$body)[0]."\n";
 exit;
}
if (get_option(BankTransfers::OPTION))exit(2);
$p=$wpdb->prefix.'amir_';
$d=current_datetime()->modify('+90 days')->format('Y-m-d');
$wpdb->insert($p.'tours',['slug'=>'tm-'.bin2hex(random_bytes(5)),'price_model'=>'fixed_options','name_es'=>'TM demo','fixed_date'=>$d,'status'=>'active','max_capacity'=>6,'require_participant_names'=>1,'deposit_enabled'=>1,'deposit_pct'=>30,'gallery_images'=>'["https://example.invalid/a.jpg"]']);
$id=(int)$wpdb->insert_id;
if(!$id)exit(3);
register_shutdown_function(function()use($wpdb,$p,$id){
 delete_option(BankTransfers::OPTION);
 foreach(['tf_receipts','tf_transfers'] as $table){
  $wpdb->query("DELETE FROM {$wpdb->prefix}{$table} WHERE booking_id IN (SELECT id FROM {$p}bookings WHERE tour_id=$id)");
 }
 $wpdb->query("DELETE FROM {$p}booking_addons WHERE booking_id IN (SELECT id FROM {$p}bookings WHERE tour_id=$id)");
 foreach(['bookings','prices','addons','tour_schedules'] as $t)$wpdb->delete($p.$t,['tour_id'=>$id]);
 $wpdb->delete($p.'tours',['id'=>$id]);
 delete_transient("amir_tour_{$id}_es");
});
$wpdb->insert($p.'tour_schedules',['tour_id'=>$id,'time_start'=>'10:00','time_end'=>'11:00']);
$s=$wpdb->insert_id;
foreach(['Doble'=>1180,'Cuádruple'=>1358] as $n=>$v){
$wpdb->insert($p.'prices',['tour_id'=>$id,'person_type'=>'option','option_name_es'=>$n,'price_mxn'=>$v,'option_stock'=>1]);
$opt[]=$wpdb->insert_id;
}
foreach ([['per_unit',88],['flat',200],['per_unit',40]] as [$type,$value]){
 $wpdb->insert($p.'addons',['tour_id'=>$id,'pricing_type'=>$type,'name_es'=>'Extra','price_mxn'=>$value]);
 $extras[]=['id'=>$wpdb->insert_id,'qty'=>2];
}
$b=['tour_id'=>$id,'schedule_id'=>$s,'date'=>$d,'adults'=>2,'addons'=>$extras,'option_id'=>99999,'lang'=>'es'];
$b['option_id']=$opt[0];$b['adults']=2;
$b+=['customer_name'=>'Demo Test','customer_email'=>'demo@example.invalid','participant_names'=>['Demo Test','Demo Dos'],'requires_payment'=>false,'policy_accepted'=>true,'terms_accepted'=>true];
$b['payment_method']='bank_transfer';
check_transfer(probe('bookings',$b)[0]===422,'disabled');
check_transfer(empty(probe("tours/$id")[1]['bank_transfer_available']),'cached detail off');
wp_set_current_user(1);
$config=['bank'=>'Demo','holder'=>'Ficticio','enabled'=>true,'iban'=>'ES9121000418450200051332','days'=>3,'tours'=>[$id]];
BankTransfers::configure($config);
$detail=probe("tours/$id")[1];
check_transfer($detail['bank_transfer_available'] && !str_contains(json_encode($detail),$config['iban']),'cached detail enabled without IBAN');
$events=[];
add_action('tourflow_inventory_changed',function($event)use(&$events){$events[]=$event['reason'];});
$confirmed=0;
add_action('amir_booking_confirmed',function()use(&$confirmed){$confirmed++;});
wp_set_current_user(0);
[$status,$a]=probe('bookings',$b);
check_transfer($status===201 && $a['status']==='pending' && $a['amount_due_now']==490.8 && $a['total_mxn']==1636
 && $a['transfer']['reference']===$a['booking_ref'] && $a['instructions_sent'],'pending + deposit + instructions '.($a['error']??''));
$bid=$a['booking_id'];
$manager=new BookingManager();
$ref=$a['booking_ref'];
$auth=['email'=>$b['customer_email']];
check_transfer(probe("bookings/$ref/init-payment",$auth)[0]===409,'no gateway');
check_transfer(probe("bookings/$bid/confirm-mp",$auth)[0]===409,'no MP');
check_transfer(probe("bookings/$bid/confirm-payment",['payment_intent_id'=>'demo'])[0]===409,'no card');
function transfer_status($ref,$auth){
 $req=new WP_REST_Request('GET','/amir/v1/bookings/'.$ref);
 $req->set_query_params($auth);
 return rest_do_request($req)->get_data();
}
$transfer=$wpdb->prefix.'tf_transfers';
$wpdb->update($p.'bookings',['created_at'=>wp_date('Y-m-d H:i:s',time()-3600)],['id'=>$bid]);
PendingExpiry::release_for_customer($b['customer_email']);
PendingExpiry::release();
check_transfer($manager->get_booking($bid)->status==='pending','cart retry and normal timeout preserve hold');
check_transfer(!$manager->confirm($bid,'fake'),'generic confirmation refused');
check_transfer(probe('bookings',$b)[0]===422,'option stock held');
function receipt($id,$amount,$ref){
 try{return BankTransfers::record($id,['reference'=>$ref,'amount'=>$amount,'received'=>current_time('Y-m-d'),'note'=>'demo']);}
 catch(RuntimeException $e){return false;}
}
check_transfer(!receipt($bid,'100','a'),'anonymous denied');
wp_set_current_user(1);
check_transfer(receipt($bid,'100','a') && !receipt($bid,'100','A'),'first payment and duplicate');
$state=transfer_status($ref,$auth);
check_transfer($state['payment_status']==='partial' && $state['balance_due']==1536 && !isset($state['transfer']),'private partial balance');
$wpdb->update($transfer,['deadline'=>time()-1],['booking_id'=>$bid]);
PendingExpiry::release();
check_transfer($manager->get_booking($bid)->status==='pending','preserve partial after deadline');
check_transfer(receipt($bid,'390,80','b') && $manager->get_booking($bid)->status==='confirmed' && $confirmed===1,'deposit confirms once');
remove_all_actions('shutdown');
check_transfer(!receipt($bid,'1145.21','c') && !receipt($bid,'0','c') && !receipt($bid,'1.234','c'),'overpayment and invalid amounts');
BankTransfers::configure([]);
check_transfer(receipt($bid,'1145.20','c') && $manager->get_booking($bid)->balance_paid_at && $confirmed===1,'settlement after deactivation');
check_transfer(transfer_status($ref,$auth)['payment_status']==='paid','settled status');
BankTransfers::configure($config);
$b['option_id']=$opt[1];
[$status,$a]=probe('bookings',$b);
check_transfer($status===201,'second option');
$bid=$a['booking_id'];
check_transfer(!receipt($bid,'100','a'),'duplicate across bookings');
$wpdb->update($transfer,['deadline'=>time()-1],['booking_id'=>$bid]);
check_transfer(!receipt($bid,'100','d'),'late payment refused');
PendingExpiry::release();
check_transfer($manager->get_booking($bid)->status==='payment_expired','expire unpaid');
check_transfer($events===['transfer_pending','transfer_confirmed','transfer_pending','transfer_expired'],'inventory events');
$workers=[];
foreach([1,2] as $n){
 $workers[$n]=proc_open([PHP_BINARY,__FILE__,'worker'],[['pipe','r'],['pipe','w'],STDERR],$pipes[$n]);
}
foreach($pipes as $pair)if(trim(fgets($pair[1]))!=='ready')throw new Exception('worker unavailable');
foreach($pipes as $n=>$pair){
 $b['customer_email']="demo$n@example.invalid";
 fwrite($pair[0],json_encode($b)."\n");
 fclose($pair[0]);
}
foreach($pipes as $n=>$pair){
 $statuses[]=(int)fgets($pair[1]);
 fclose($pair[1]);
 if(proc_close($workers[$n])!==0)throw new Exception('worker error');
}
sort($statuses);
$held=$wpdb->get_col($wpdb->prepare("SELECT id FROM {$p}bookings WHERE tour_id=%d AND status='pending'",$id));
check_transfer($statuses===[201,422] && count($held)===1,'stock restored and last option sold once');
wp_set_current_user(1);
ob_start();
TourFlow\Panel\TransferSection::render();
$html=ob_get_clean();
check_transfer(str_contains($html,'Registrar ingreso verificado') && str_contains($html,'TM demo'),'panel pending');
$_GET['ref']=$events ? $manager->get_booking($bid)->booking_ref : '';
ob_start();
TourFlow\Panel\TransferSection::render();
check_transfer(str_contains(ob_get_clean(),'payment_expired'),'closed history');

$last=(int)$held[0];
check_transfer(receipt($last,'35.45','e') && $manager->cancel($last,'weather')->success
 && $manager->get_booking($last)->refund_amount_mxn==35.45
 && end($events)==='transfer_cancelled','cancellation based on actual receipt');
