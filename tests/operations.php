<?php
use TourFlow\Panel\{TeamSection,ManagerPanel,ManagerAuth};
use AmirBooking\Core\PricingEngine;
if (PHP_SAPI!=='cli'||getenv('TF_TEST_DISPOSABLE')!=='yes') exit(1);
$_SERVER['HTTP_HOST']='example.invalid';
$_SERVER['REQUEST_METHOD']='GET';
require getenv('WP_ROOT').'/wp-load.php';
if (wp_get_environment_type()!=='local'||get_option(TeamSection::RATIOS,null)!==null||get_option(TeamSection::KEY,null)!==null) exit(2);
wp_set_current_user(1);
add_filter('locale',static fn()=>'es_ES');
function check_op($ok,$msg) {
    if (!$ok) throw new Exception($msg);
    fwrite(STDERR,"OK $msg\n");
}
$day=current_datetime()->modify('+4 days')->format('Y-m-d');
$_GET['day']=$day;
$prefix=$wpdb->prefix.'amir_';
$wpdb->insert($prefix.'tours',['slug'=>'ops-'.bin2hex(random_bytes(6)),'name_es'=>'Ruta en kayak','fixed_date'=>$day,'status'=>'active','max_capacity'=>10]);
$tour=(int)$wpdb->insert_id;
check_op($tour>0,'temporary tour');
register_shutdown_function(static function()use($wpdb,$prefix,$tour){
    delete_option(TeamSection::KEY);
    delete_option(TeamSection::RATIOS);
    foreach(['bookings','prices','tour_schedules'] as $table) $wpdb->delete($prefix.$table,['tour_id'=>$tour]);
    $wpdb->delete($prefix.'tours',['id'=>$tour]);
});
foreach ([['07:00','10:00'],['09:30','11:00'],['10:15','11:00'],['10:30','12:00'],['22:00','01:00']] as [$start,$end]) {
    $wpdb->insert($prefix.'tour_schedules',['tour_id'=>$tour,'time_start'=>$start,'time_end'=>$end]);
    $slots[]=(string)$wpdb->insert_id;
}
function team_post($post) {
    global $day;
    $_SERVER['REQUEST_METHOD']='POST';
    $_POST=$post+['token'=>TeamSection::token(TeamSection::roster(),$day)];
    ob_start();
    TeamSection::render();
    $html=ob_get_clean();
    $_SERVER['REQUEST_METHOD']='GET';
    $_POST=[];
    if (preg_match('~role="status">(.*?)</p>~',$html,$m)) fwrite(STDERR,$m[1].PHP_EOL);
    return str_contains($html,'Equipo actualizado.');
}
function screen_op($page) {
    $_COOKIE[ManagerAuth::COOKIE_NAME]=ManagerAuth::issue_token(1);
    $GLOBALS['wp_query']->set(ManagerPanel::QUERY_VAR,$page);
    ManagerPanel::maybe_render();
}
$profile=['name'=>'Ana Demo','languages'=>'ES · EN','buffer'=>'30','tours'=>[(string)$tour],'act'=>'profile'];
check_op(!team_post(['token'=>'fake']+$profile),'reject invalid nonce');
check_op(team_post($profile),'create guide');
$id=array_key_first(TeamSection::roster());
$assign=['person'=>$id,'act'=>'assign'];
$absence=['person'=>$id,'act'=>'away','from'=>$day.'T10:30','to'=>$day.'T14:00'];
$token=TeamSection::token(TeamSection::roster(),$day);
check_op(team_post(['slot'=>$slots[0]]+$assign),'assign guide');
check_op(!team_post(['token'=>$token]+$profile),'stale form rejected');
check_op(!team_post(['slot'=>$slots[1]]+$assign),'reject overlap');
check_op(!team_post(['slot'=>$slots[2]]+$assign),'reject transfer conflict');
check_op(team_post($absence),'absence after buffer');
check_op(!team_post(['slot'=>$slots[3]]+$assign),'absence prevents assignment');
check_op(!team_post(['from'=>$day.'T09:00']+$absence),'absence must not displace job');
check_op(team_post(['name'=>'Leo Demo','external'=>'1','until'=>$day]+$profile),'external guide');
$second=array_key_last(TeamSection::roster());
check_op(team_post(['person'=>$second,'slot'=>$slots[0]]+$assign),'second guide same trip');
check_op(!team_post(['person'=>$second,'slot'=>$slots[4]]+$assign),'expiry on overnight trip');
$_GET['plan_date']=$day;
$_GET['plan_monitor']=$id;
ob_start();
(new AmirBooking\Admin\CalendarPage())->render(ManagerPanel::url('calendario'),ManagerPanel::url('reservas'));
$html=ob_get_clean();
check_op(str_contains($html,'Ana Demo · Leo Demo') && substr_count($html,'<article>')===1,'calendar by guide');
$wpdb->update($prefix.'tour_schedules',['time_end'=>'10:45'],['id'=>$slots[0]]);
$changed=TeamSection::assigned(TeamSection::roster(),TeamSection::shifts($day)[$slots[0]],$day);
check_op(str_contains($changed[$id],'Revisar'),'timetable change flagged');
check_op(!team_post(['person'=>$second,'slot'=>$slots[3]]+$assign),'stale timetable cannot double-book guide');
$wpdb->update($prefix.'tour_schedules',['time_end'=>'10:00'],['id'=>$slots[0]]);
function ratio_post($count) {
    global $tour;
    $_SERVER['REQUEST_METHOD']='POST';
    $_POST=['act'=>'ratio','tour'=>(string)$tour,'ratio'=>(string)$count,'token'=>wp_create_nonce(TeamSection::ratioAction(get_option(TeamSection::RATIOS,[])))];
    ob_start();
    TeamSection::render();
    $html=ob_get_clean();
    $_SERVER['REQUEST_METHOD']='GET';
    $_POST=[];
    return str_contains($html,'Ratio actualizado.');
}
check_op(ratio_post(5),'enable 1:5 staffing');
$remaining=fn($i)=>TeamSection::remaining($tour,$day,(int)$slots[$i]);
check_op($remaining(0)===10 && $remaining(1)===0,'two guides vs unstaffed');
check_op(team_post(['person'=>$second,'act'=>'jobs','key'=>$day.'-'.$slots[0]]),'unassign second');
check_op($remaining(0)===5,'one guide five guests');
add_filter('pre_wp_mail','__return_true');
add_filter('pre_http_request',static fn()=>new WP_Error('disabled'));
$manual=fn($n)=>(new AmirBooking\Core\BookingManager())->create_manual(['tour_id'=>$tour,'schedule_id'=>$slots[0],'date'=>$day,'customer_email'=>'example@example.invalid','customer_name'=>'Demo','total_mxn'=>90,'adults'=>$n]);
check_op(!$manual(6)->success,'cannot exceed ratio');
$sale=$manual(4);
remove_all_actions('shutdown');
check_op($sale->success && $remaining(0)===1,'four consume four of five');
$r=new WP_REST_Request('GET','/amir/v1/availability/day');
$r->set_query_params(['tour_id'=>$tour,'date'=>$day,'party_size'=>2]);
$public=rest_do_request($r)->get_data();
check_op(!$public[0]['fits_party'] && $public[0]['slots_remaining']===1 && !str_contains(json_encode($public),'Ana Demo'),'public limit without names');
check_op(team_post(['person'=>$id,'act'=>'jobs','key'=>$day.'-'.$slots[0]]) && $remaining(0)===-4,'uncovered bookings flagged');
check_op(!$manual(1)->success,'cannot sell without staff');
$wpdb->delete($prefix.'bookings',['id'=>$sale->booking_id]);
check_op(ratio_post(0),'return to advisory');
check_op(team_post(['slot'=>$slots[0]]+$assign),'restore guide');
if (getenv('TF_RENDER_TEAM')) screen_op('tf-team');
check_op(team_post(['act'=>'jobs','person'=>$id,'key'=>$day.'-'.$slots[0]]),'unassign guide');
check_op(team_post(['person'=>$id,'tours'=>[]]+$profile),'remove qualification');
check_op(!team_post(['slot'=>$slots[0]]+$assign),'reject unqualified guide');

$_GET['activity']=$tour;
add_filter('pre_option_amir_currency',static fn()=>'EUR');
function rates_form($post=[]) {
    $_SERVER['REQUEST_METHOD']=$post?'POST':'GET';
    $_POST=$post;
    ob_start();
    TourFlow\Panel\RatesSection::render();
    $html=ob_get_clean();
    $_POST=[];
    $_SERVER['REQUEST_METHOD']='GET';
    return $html;
}
function rates_token() {
    preg_match('/name="token" value="([^"]+)"/',rates_form(),$m);
    return $m[1];
}
function publish_rate($values) {
    return str_contains(rates_form($values+['publish'=>'1','token'=>rates_token(),'cost'=>'10','type'=>'adult']),'Tarifa publicada.');
}
$stale=rates_token();
check_op(publish_rate(['price'=>'30']),'base rate');
$season=['price'=>'35','from'=>$day,'until'=>$day];
check_op(!publish_rate(['token'=>$stale]+$season),'reject stale price update');
check_op(publish_rate($season),'season rate');
check_op(!publish_rate($season),'reject ambiguous season');
check_op(!publish_rate(['price'=>'3.456','slot'=>$slots[0]]),'invalid decimal');
check_op(publish_rate(['price'=>'40','slot'=>$slots[0],'cost'=>'12,50']+$season),'time rate');
$engine=new PricingEngine();
check_op($engine->quote($tour,(int)$slots[1],gmdate('Y-m-d',strtotime($day)-86400))->total_mxn==30,'base price outside dates');
check_op($engine->quote($tour,(int)$slots[1],$day)->total_mxn==35,'season inclusive');
check_op($engine->quote($tour,(int)$slots[0],$day)->total_mxn==40,'time priority');
check_op($engine->calculate_provider_cost($tour,(int)$slots[0],$day)==12.5,'internal cost');
$preview=['simulate'=>'1','token'=>rates_token(),'date'=>$day,'slot'=>$slots[0],'adults'=>'2'];
$view=rates_form($preview);
check_op(str_contains($view,'Venta 80.00') && str_contains($view,'Coste 25.00'),'simulate two adults');
$r=new WP_REST_Request('GET','/amir/v1/availability/day');
$r->set_query_params(['tour_id'=>$tour,'date'=>$day]);
$output=rest_do_request($r)->get_data();
check_op($output[0]['rates'][0]['price_mxn']==40 && !str_contains(json_encode($output),'provider_cost'),'widget rate without cost');
if (getenv('TF_RENDER_RATES')) {
    $_POST=$preview;
    $_SERVER['REQUEST_METHOD']='POST';
    screen_op('tf-rates');
}
$wpdb->update($prefix.'tours',['price_model'=>'group'],['id'=>$tour]);
$group=['type'=>'group','price'=>'100','min'=>'1','max'=>'4'];
check_op(publish_rate($group),'group rate');
check_op(!publish_rate(['min'=>'4','max'=>'7']+$group),'reject group overlap');
check_op(publish_rate(['min'=>'5','max'=>'7','price'=>'135']+$group),'adjacent group');
check_op($engine->quote($tour,(int)$slots[1],$day,5)->total_mxn==135,'group quote');
