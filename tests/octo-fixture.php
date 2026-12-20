<?php
defined('ABSPATH') || exit;
register_shutdown_function(static fn()=>delete_transient('amir_rl_'.md5('tfc_octo_read')));
function octo_call($path,$body=null,$status=200,$auth=true) {
    $patch=str_starts_with($path,'PATCH ');
    $request=new WP_REST_Request($patch?'PATCH':($body===null?'GET':'POST'),'/tourflow-octo/v1/'.($patch?substr($path,6):$path));
    if ($auth) $request->set_header('Authorization','Bearer '.TFC_OCTO_TOKEN);
    if ($body!==null) {
        $request->set_header('Content-Type','application/json');
        $request->set_body(wp_json_encode($body));
    }
    $res=rest_do_request($request);
    $data=$res->get_data();
    stock_check($res->get_status()===$status,"$path HTTP $status ".($data['error']??''));
    if ($status===200 || $status===400) echo wp_json_encode([$path,$status,$data])."\n";
    return $data;
}
if (getenv('TF_TEST_MODES')) return;
foreach (['Rental','Buffer','After'] as $i=>$option) {
    stock_check(link_lot('octo',$option,$slots[$i+1],$double)===true,"OCTO link $option");
}
stock_check(str_contains($html,TFC_OCTO_BOOKINGS?'OCTO · Reservas de prueba':'OCTO · Solo lectura') && !str_contains($html,TFC_OCTO_TOKEN),'OCTO panel hides access token');
octo_call('supplier',null,401,false);
$_SERVER['HTTPS']='off';
octo_call('supplier',null,401);
$_SERVER['HTTPS']='on';
octo_call('supplier');
$catalog=octo_call('products');
$item=octo_call('products/KAYAK-DOBLE');
stock_check($catalog===[$item] && $item['options'][0]['availabilityLocalStartTimes']===['09:00','10:15','10:30'],'catalog selection');
octo_call('products/KAYAK-INDIVIDUAL',null,400);
$base=['productId'=>'KAYAK-DOBLE','optionId'=>'DEFAULT'];
$query=$base+['localDate'=>$day];
$range=$base+['localDateStart'=>$day,'localDateEnd'=>current_datetime()->modify('+5 days')->format('Y-m-d')];
$starts=octo_call('availability',$query);
stock_check(array_column($starts,'vacancies')===[8,8,8],'OCTO applies equipment ceiling');
$calendar=octo_call('availability/calendar',$range);
stock_check(array_column($calendar,'vacancies')===[8,0] && $calendar[1]['status']==='CLOSED','calendar takes peak, fixed date only');
$external=['adults'=>5,'reference'=>'octo-hold']+$bodies[0];
stock_check(channel_call('hold',$external)['status']==='pending','hold on overlapping simulated channel');
$after=octo_call('availability',$range);
stock_check(array_column($after,'vacancies')===[2,2,8] && array_column($after,'vacancies')===vacancies_for('KAYAK-DOBLE',$day),'OCTO and GYG agree after shared equipment allocation');
$probe=$base+['availabilityIds'=>[$starts[0]['id']],'units'=>[['id'=>'adult','quantity'=>3]]];
$one=octo_call('availability',$probe);
stock_check(count($one)===1 && !$one[0]['available'] && $one[0]['vacancies']===2,'lookup by stable ID checks party size');
channel_call('cancel',['channel'=>'viator','reference'=>'octo-hold']);
stock_check(octo_call('availability',$probe)[0]['available'],'cancellation restores capacity');
octo_call('availability',['optionId'=>'wrong']+$query,400);
octo_call('availability',['localDate'=>'2027-02-29']+$query,400);
octo_call('availability',['availabilityIds'=>[$day.'-bad']]+$base,400);
octo_call('availability',['units'=>[['id'=>'child','quantity'=>1]]]+$query,400);
octo_call('availability/calendar',['localDateEnd'=>'2099-12-31']+$range,400);
if (TFC_OCTO_BOOKINGS) require __DIR__.'/octo-bookings-fixture.php';
else octo_call('bookings',[],404);
stock_check(channel_call('hold',['channel'=>'octo','option'=>'Rental']+$external)['code']==='invalid_channel','OCTO cannot write lab bookings');
