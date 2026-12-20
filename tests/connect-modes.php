<?php
defined('ABSPATH') || exit;
require __DIR__.'/octo-fixture.php';
require __DIR__.'/gyg-holds-fixture.php';
if ($group) {
    $wpdb->update($p.'tours',['price_model'=>'group','min_passengers'=>2],['id'=>$ids[0]]);
    $wpdb->insert($p.'prices',['tour_id'=>$ids[0],'person_type'=>'group','group_min'=>2,'group_max'=>6,'price_mxn'=>180]);
}
foreach (['getyourguide','octo'] as $channel) {
    stock_check(link_lot($channel,'Tour',$slots[0],$double)===true,"link $channel");
}
$base=['productId'=>'AMANECER','optionId'=>'DEFAULT','localDate'=>$day];
$product=octo_call('products/AMANECER');
$unit=$product['options'][0]['units'][0];
stock_check($unit['restrictions']['paxCount']===($group?5:1),'product paxCount');
$slot=octo_call('availability',$base)[0];
stock_check($slot['allDay']===$open && $slot['vacancies']===($group?1:8),'OCTO vacancy unit and period');
if ($open) stock_check($slot['openingHours']===[['from'=>'07:00','to'=>'10:00']],'opening hours');
$payload=['productId'=>'AMANECER','optionId'=>'DEFAULT','uuid'=>wp_generate_uuid4(),'availabilityId'=>$slot['id'],
    'unitItems'=>array_fill(0,$group?1:5,['unitId'=>$unit['id']])];
$held=octo_call('bookings',$payload);
stock_check(vacancies_for('KAYAK-DOBLE',$day)===[2,2,8],'OCTO allocation across overlapping starts');
stock_check(vacancies_for('AMANECER',$day)===[$group?0:2],'GYG sees OCTO allocation in correct units');
$contact=['firstName'=>'Ana','lastName'=>'Demo','emailAddress'=>'demo@example.invalid'];
octo_call('bookings/'.$held['uuid'].'/confirm',['contact'=>$contact]);
octo_call('bookings/'.$held['uuid'].'/cancel',[]);
$at=static fn($time)=>(new DateTimeImmutable("$day $time",wp_timezone()))->format(DATE_ATOM);
$request=new WP_REST_Request('GET','/tourflow-gyg/1/get-availabilities/');
$request->set_header('Authorization','Basic '.base64_encode(TFC_GYG_USER.':'.TFC_GYG_PASSWORD));
$request->set_query_params(['productId'=>'AMANECER','fromDateTime'=>$at('00:00'),'toDateTime'=>$at('23:59')]);
$body=rest_do_request($request)->get_data();
echo wp_json_encode(['get-availabilities',$body])."\n";
$available=$body->data->availabilities[0];
stock_check($available->dateTime===$at($open?'00:00':'07:00') && $available->vacancies===($group?1:8),'GYG start and vacancies');
if ($open) {
    stock_check($available->openingTimes[0]['fromTime']==='07:00','GYG opening time');
    $push=TourFlowConnect\GYG\notify_payload('AMANECER',[$available->dateTime=>0]);
    stock_check(json_decode($push,true)['data']['availabilities'][0]['openingTimes'][0]['toTime']==='10:00','notification includes hours');
}
$item=$group?['category'=>'GROUP','count'=>1,'groupSize'=>5]:['category'=>'ADULT','count'=>5];
$cart=['productId'=>'AMANECER','gygBookingReference'=>'GYG-MODE','dateTime'=>$available->dateTime,'bookingItems'=>[$item]];
if ($group) {
    cart_request('reserve',['bookingItems'=>[['groupSize'=>7]+$item]]+$cart,'INVALID_PARTICIPANTS_CONFIGURATION');
    cart_request('reserve',['bookingItems'=>[$item,$item]]+$cart,'INVALID_PARTICIPANTS_CONFIGURATION');
}
$hold=cart_request('reserve',$cart);
stock_check(octo_call('availability',$base)[0]['vacancies']===($group?0:2),'OCTO sees GYG hold');
$purchase=['reservationReference'=>$hold['reservationReference'],'currency'=>'EUR','comment'=>'','travelers'=>[[
    'firstName'=>'Ana','lastName'=>'Demo','email'=>'demo@example.invalid','phoneNumber'=>'111']],
    'bookingItems'=>[['retailPrice'=>$group?18000:3000]+$item]]+$cart;
$paid=cart_request('book',$purchase);
stock_check(count($paid['tickets'])===($group?1:5) && $paid['tickets'][0]['category']===$item['category'],'tickets by category');
cart_request('cancel-booking',['bookingReference'=>$paid['bookingReference'],'gygBookingReference'=>'GYG-MODE','productId'=>'AMANECER']);
stock_check(vacancies_for('KAYAK-DOBLE',$day)===[8,8,8],'all stock restored');
