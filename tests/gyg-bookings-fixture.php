<?php
defined('ABSPATH') || exit;
// A lead traveler may represent several participants. All details are synthetic.
$basket = ['gygBookingReference'=>'GYG1B2D34GHI']+$cart;
$hold = cart_request('reserve',$basket);
$purchase = [
    'reservationReference'=>$hold['reservationReference'],'currency'=>'EUR','comment'=>'Prueba',
    'travelers'=>[['firstName'=>'José','lastName'=>'Prueba','phoneNumber'=>'+34 000','email'=>'demo@example.invalid']],
    'bookingItems'=>[['category'=>'ADULT','count'=>5,'retailPrice'=>3000]],
]+$basket;
$void = ['productId'=>$basket['productId'],'gygBookingReference'=>$basket['gygBookingReference'],'bookingReference'=>'BK-0000000000000000'];
foreach (['book'=>'book','cancel-booking'=>'cancel'] as $op=>$key) {
    cart_request($op,[],'AUTHORIZATION_FAILURE',false);
    cart_request($op,[],'VALIDATION_FAILURE');
    $limit='amir_rl_'.md5('tfc_gyg_'.$key);
    set_transient($limit,120,60);
    cart_request($op,[],'RATE_LIMIT_EXCEEDED');
    delete_transient($limit);
    $block=static fn($sql)=>str_contains($sql,'information_schema.TABLES')?'SELECT 0':$sql;
    add_filter('query',$block);
    cart_request($op,$op==='book'?$purchase:$void,'INTERNAL_SYSTEM_FAILURE');
    remove_filter('query',$block);
}
cart_request('cancel-booking',$void,'INVALID_BOOKING');
cart_request('book',['productId'=>'other']+$purchase,'INVALID_RESERVATION');
cart_request('book',['addonItems'=>[['id'=>'unsupported']]]+$purchase,'INVALID_ADDONS_CONFIGURATION');
cart_request('book',['bookingItems'=>[['category'=>'GROUP']]]+$purchase,'INVALID_TICKET_CATEGORY');
cart_request('book',['bookingItems'=>[['category'=>'ADULT','count'=>2,'retailPrice'=>3000]]]+$purchase,'INVALID_PARTICIPANTS_CONFIGURATION');
$sales=TourFlowConnect\GYG\sales_table();
$where=['ref'=>$hold['reservationReference']];
$match=['booking_ref'=>$where['ref']];
$wpdb->update($p.'bookings',['hold_until_utc'=>time()-1],$match);
cart_request('book',$purchase,'INVALID_RESERVATION');
$wpdb->update($p.'bookings',['hold_until_utc'=>time()+3600],$match);
$wpdb->update($sales,['starts'=>time()-3600],$where);
$past=(int)$wpdb->get_var($wpdb->prepare("SELECT starts FROM $sales WHERE ref=%s",$where['ref']));
cart_request('book',['dateTime'=>wp_date(DATE_ATOM,$past)]+$purchase,'NO_AVAILABILITY');
$wpdb->update($sales,['starts'=>strtotime($purchase['dateTime'])],$where);
$reject=static fn($sql)=>str_starts_with($sql,"UPDATE `{$p}bookings`")?'UPDATE '.$p.'bookings SET id=id WHERE 0':$sql;
add_filter('query',$reject);
cart_request('book',$purchase,'INTERNAL_SYSTEM_FAILURE');
remove_filter('query',$reject);
stock_check($wpdb->get_var($wpdb->prepare("SELECT tickets FROM $sales WHERE ref=%s",$where['ref']))===null,'rollback tickets after failed confirmation');
// Both workers see the same pending row before issuing concurrent confirmations.
for ($i=0;$i<2;$i++) {
    $jobs[$i]=proc_open([PHP_BINARY,__DIR__.'/connect-inventory.php','gyg-book'],[['pipe','r'],['pipe','w'],STDERR],$io[$i]);
}
foreach ($io as $pair) if (trim(fgets($pair[1]))!=='ready') throw new Exception('booking worker unavailable');
foreach ($io as $pair) {
    fwrite($pair[0],wp_json_encode($purchase)."\n");
    fclose($pair[0]);
}
foreach ($io as $i=>$pair) {
    $answer=json_decode(stream_get_contents($pair[1]),true);
    fclose($pair[1]);
    if (proc_close($jobs[$i])!==0 || !isset($answer['data']['tickets'])) throw new Exception('booking worker failed');
    $answers[]=$answer['data'];
    echo wp_json_encode(['book',$answer])."\n";
}
$paid=cart_request('book',$purchase);
stock_check($answers===[$paid,$paid],'concurrent book calls return identical ticket sets');
stock_check(count(array_unique(array_column($paid['tickets'],'ticketCode')))===5 && $read(0)['remaining']===2,'five distinct tickets, no second allocation');
stock_check(cart_request('book',$purchase)===$paid,'retry returns original tickets');
$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$p}bookings WHERE booking_ref=%s",$where['ref']));
stock_check($row->customer_name==='José Prueba' && $row->customer_email==='demo@example.invalid'
    && (float)$row->total_mxn===150.0 && $row->status==='confirmed','lead traveler and gross EUR');
$void['bookingReference']=$paid['bookingReference'];
$wpdb->update($p.'bookings',['checked_in_at'=>current_time('mysql')],$match);
cart_request('cancel-booking',$void,'BOOKING_REDEEMED');
$wpdb->update($p.'bookings',['checked_in_at'=>null],$match);
$wpdb->update($sales,['starts'=>$past],$where);
cart_request('cancel-booking',$void,'BOOKING_IN_PAST');
$wpdb->update($sales,['starts'=>strtotime($purchase['dateTime'])],$where);
$basket['bookingItems'][0]['count']=2;
$replacement=cart_request('reserve',$basket);
$purchase['reservationReference']=$replacement['reservationReference'];
$purchase['bookingItems'][0]['count']=2;
$changed=cart_request('book',$purchase);
stock_check($paid['bookingReference']!==$changed['bookingReference'] && $read(0)['remaining']===0,'amendment with same GYG reference and independent tickets');
cart_request('cancel-booking',$void);
cart_request('cancel-booking',$void,'BOOKING_ALREADY_CANCELED');
stock_check($read(0)['remaining']===6 && cart_request('book',$purchase)===$changed,'old cancellation preserves amended booking');
$void['bookingReference']=$changed['bookingReference'];
cart_request('cancel-booking',$void);
stock_check($read(0)['remaining']===8,'final cancellation restores all four doubles');
