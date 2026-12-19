<?php
use AmirBooking\Core\{BankTransfers,PendingExpiry,BookingManager};
if ( PHP_SAPI !== 'cli' || getenv('TF_TEST_DISPOSABLE') !== 'yes' ) exit(1);
$_SERVER['HTTP_HOST']='example.invalid';
$_SERVER['REQUEST_METHOD']='GET';
require getenv('WP_ROOT').'/wp-load.php';
if(wp_get_environment_type()!=='local'||is_multisite())exit(2);
$_SERVER['REMOTE_ADDR']='2001:db8::'.bin2hex(random_bytes(2));
$mails=[];
add_filter('pre_wp_mail',function($skip,$args)use(&$mails){
 if ($args['to']==='demo@example.invalid') $mails[]=$args;
 return true;
},10,2);
add_filter('pre_option_timezone_string',fn()=>'Europe/Madrid');
add_filter('pre_http_request',fn()=>new WP_Error('disabled'));
add_filter('pre_option_amir_currency',fn()=>'EUR');
add_filter('pre_option_amir_default_gateway',fn()=>'stripe');
add_filter('pre_option_amir_stripe_secret_key',fn()=>'');
function probe($path,$body=null) {
 $req=new WP_REST_Request($body?'POST':'GET','/amir/v1/'.$path);
 if($body)$req->set_body_params($body);
 $resp=rest_do_request($req);
 $a=$resp->get_data();
 return [$resp->get_status(),$a,$resp->get_headers()];
}
function check_transfer($ok,$name){
 if(!$ok)throw new Exception($name);
 echo "OK $name\n";
}
if (($argv[1] ?? '')==='pdf') {
 $req=new WP_REST_Request('GET','/amir/v1/bookings/'.$argv[2].'/pdf');
 $req->set_query_params(['email'=>'demo@example.invalid']);
 add_filter('status_header',function($header,$code){fwrite(STDERR,"$code");return $header;},10,2);
 rest_do_request($req);
 exit;
}
function download_test($ref){
 $child=proc_open([PHP_BINARY,__FILE__,'pdf',$ref],[0=>STDIN,1=>['pipe','w'],2=>['pipe','w']],$pipes);
 $data=stream_get_contents($pipes[1]);
 $code=stream_get_contents($pipes[2]);
 fclose($pipes[1]);
 fclose($pipes[2]);
 if(proc_close($child)!==0) throw new Exception('PDF worker');
 return [$code,substr($data,0,5)];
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
$d=current_datetime()->modify('+2 days')->format('Y-m-d');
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
check_transfer(probe('bookings',['schedule_id'=>999999999]+$b)[0]===422,'unknown schedule refused');
check_transfer(probe('bookings',['date'=>wp_date('Y-m-d',time()-DAY_IN_SECONDS)]+$b)[0]===422,'past departure refused');
[$status,$a,$headers]=probe('bookings',$b);
check_transfer($status===201 && $a['status']==='pending' && $a['amount_due_now']==490.8 && $a['total_mxn']==1636
 && $a['transfer']['reference']===$a['booking_ref'] && $a['instructions_sent'],'pending + deposit + instructions '.($a['error']??''));
$bid=$a['booking_id'];
$manager=new BookingManager();
check_transfer(str_contains($headers['Cache-Control']??'','no-store'),'no shared cache for instructions');
$ref=$a['booking_ref'];
$limit=$a['transfer']['expires_at'];
check_transfer($limit===(new DateTimeImmutable("$d 10:00",wp_timezone()))->format(DATE_ATOM),'deadline capped at departure');
check_transfer(count($mails)===1 && str_contains($mails[0]['message'],$ref)
 && str_contains($mails[0]['message'],$limit) && str_contains($mails[0]['message'],$config['iban'])
 && str_contains($mails[0]['message'],'490,80 EUR'),'instruction email');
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
check_transfer((int)$wpdb->get_var("SELECT deadline FROM $transfer WHERE booking_id=$bid")===strtotime($limit),'stored deadline');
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
check_transfer(count($mails)===2 && !str_contains($mails[1]['message'],'/pdf'),'no voucher before deposit');
check_transfer(download_test($ref)[0]==='409','pending PDF endpoint refused');
check_transfer((new AmirBooking\Core\VoucherGenerator())->generate($bid)==='','no pending voucher via generator');
remove_all_actions('shutdown');
check_transfer(receipt($bid,'390,80','b') && $manager->get_booking($bid)->status==='confirmed' && $confirmed===1,'deposit confirms once');
do_action('shutdown');
remove_all_actions('shutdown');
$booking=$manager->get_booking($bid);
$token=$booking->access_token;
$pdf=$booking->pdf_voucher_path;
$qr=$booking->qr_code_path;
check_transfer(is_file($pdf) && file_get_contents($pdf,false,null,0,5)==='%PDF-' && is_file($qr),'local PDF and QR');
check_transfer(download_test($ref)[1]==='%PDF-','authorized confirmed PDF download');
register_shutdown_function(static function()use($pdf,$qr){
 foreach([$pdf,$qr] as $path) if(is_file($path))unlink($path);
});
check_transfer(count(array_filter($mails,fn($m)=>str_contains($m['message'],"$ref/pdf?token=$token")))===1,'one private PDF link');
if(getenv('TF_CHECK_QR')==='yes'){
 $scan=proc_open(['python',__DIR__.'/check-voucher-qr.py',$pdf,$qr],[['pipe','r'],STDOUT,STDERR],$inputs);
 fwrite($inputs[0],$token);
 fclose($inputs[0]);
 check_transfer(proc_close($scan)===0,'QR token from PNG and rendered PDF');
}
check_transfer(!receipt($bid,'1145.21','c') && !receipt($bid,'0','c') && !receipt($bid,'1.234','c'),'overpayment and invalid amounts');
BankTransfers::configure([]);
check_transfer(receipt($bid,'1145.20','c') && $manager->get_booking($bid)->balance_paid_at && $confirmed===1,'settlement after deactivation');
check_transfer(count($mails)===5 && count(array_filter($mails,fn($m)=>str_contains($m['subject'],'Ingreso recibido')))===3,'one receipt per payment');
check_transfer(did_action('amir_booking_balance_paid')===1,'balance event preserved');
check_transfer(transfer_status($ref,$auth)['payment_status']==='paid','settled status');
$config['days']=1;
BankTransfers::configure($config);
$before=time();
$fail=static fn()=>false;
add_filter('pre_wp_mail',$fail,99);
$b['option_id']=$opt[1];
[$status,$a]=probe('bookings',$b);
remove_filter('pre_wp_mail',$fail,99);
check_transfer($status===201 && $a['instructions_sent']===false && $a['transfer']['iban']===$config['iban'],'instructions remain available on mail failure');
$deadline=strtotime($a['transfer']['expires_at']);
check_transfer($deadline>=$before+DAY_IN_SECONDS && $deadline<=time()+DAY_IN_SECONDS,'shorter configured deadline preserved');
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
