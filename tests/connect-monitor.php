<?php
// Run only with local disposable WordPress and both plugins active.
use TourFlow\Panel\{ManagerPanel,ManagerAuth};
use function TourFlowConnect\{event_list,monitor_summary,events_table,check_link,mapping_key};
if (PHP_SAPI!=='cli'||getenv('TF_TEST_DISPOSABLE')!=='yes') exit(1);
define('TOURFLOW_CONNECT_LAB',true);
$_SERVER['HTTP_HOST']='example.invalid';
$_SERVER['REQUEST_METHOD']='GET';
require getenv('WP_ROOT').'/wp-load.php';
if (wp_get_environment_type()!=='local'||!TourFlowConnect\enabled()) exit(2);
add_filter('pre_wp_mail','__return_true');
function monitor_assert($ok,$msg) {
    if (!$ok) throw new Exception($msg);
    fwrite(STDERR,"OK $msg\n");
}
function lab_request($op,$payload) {
    $request=new WP_REST_Request('POST','/tourflow-connect/v1/lab/'.$op);
    $request->set_header('Content-Type','application/json');
    $request->set_body(wp_json_encode($payload));
    return rest_do_request($request)->get_data();
}
monitor_assert(!monitor_summary()&&!event_list(),'no anonymous access');
wp_set_current_user(1);
ob_start();
TourFlowConnect\diagnostics();
$html=ob_get_clean();
monitor_assert(str_contains($html,'Entorno permitido · local') && str_contains($html,'Ningún marketplace conectado'),'admin diagnostics');
monitor_assert(TourFlowConnect\prepare_events(),'table ready');
$table=events_table();
$schema=$wpdb->get_row("SHOW CREATE TABLE {$table}",ARRAY_N)[1];
monitor_assert(false!==$wpdb->query(str_replace('CREATE TABLE','CREATE TEMPORARY TABLE',$schema)),'isolated event history');
$day=current_datetime()->modify('+4 days')->format('Y-m-d');
$slug='monitor-'.bin2hex(random_bytes(6));
$prefix=$wpdb->prefix.'amir_';
$wpdb->insert($prefix.'tours',['slug'=>$slug,'name_es'=>'Ruta por los acantilados','fixed_date'=>$day,'status'=>'active','max_capacity'=>8]);
$tour=$wpdb->insert_id;
monitor_assert($tour>0,'created activity');
register_shutdown_function(static function()use($wpdb,$prefix,$tour){
    foreach(['bookings','prices','tour_schedules'] as $table) $wpdb->delete($prefix.$table,['tour_id'=>$tour]);
    $wpdb->delete($prefix.'tours',['id'=>$tour]);
});
$wpdb->insert($prefix.'tour_schedules',['tour_id'=>$tour,'time_start'=>'10:00','time_end'=>'12:00']);
$slot=$wpdb->insert_id;
$wpdb->insert($prefix.'prices',['tour_id'=>$tour,'person_type'=>'adult','price_mxn'=>35]);
$maps=[];
foreach (['viator','getyourguide','tripadvisor'] as $channel) {
    $maps[]=['channel'=>$channel,'product'=>'ACANTILADOS','option'=>'AM','tour_id'=>$tour,'schedule_id'=>$slot,'requires_equipment'=>false];
}
add_filter('tourflow_connect_lab_mappings',static fn()=>$maps);
$request=['channel'=>'viator','product'=>'ACANTILADOS','option'=>'AM','adults'=>2,'date'=>$day];
$ref=['channel'=>'viator','reference'=>$slug];
$before=monitor_summary()['viator'];
monitor_assert(lab_request('availability',$request)['comparison']==='unknown','missing observation');
monitor_assert(lab_request('availability',$request+['observed_remaining'=>8])['comparison']==='match','matching observation');
monitor_assert(lab_request('availability',$request+['observed_remaining'=>-1])['code']==='invalid_observation','invalid observation');
monitor_assert(lab_request('hold',$ref+$request)['status']==='pending','hold created');
monitor_assert(monitor_summary()['viator']['pending']===$before['pending']+1,'pending counted');
$created=$wpdb->get_var("SELECT created_at FROM {$prefix}bookings WHERE tour_id=$tour");
$wpdb->update($prefix.'bookings',['created_at'=>'2001-01-01 00:00:00'],['tour_id'=>$tour]);
monitor_assert(monitor_summary()['viator']['pending']===$before['pending'],'expired hold excluded before cron');
$wpdb->update($prefix.'bookings',['created_at'=>$created],['tour_id'=>$tour]);
lab_request('confirm',$ref);
lab_request('confirm',$ref);
$after=monitor_summary()['viator'];
monitor_assert($after['received']===1 && $after['confirmed']===$before['confirmed']+1,'no duplicate sale');
monitor_assert($after['replays']===1 && $after['pending']===$before['pending'],'replay counted');
lab_request('availability',$request+['email'=>'ignored@example.invalid']);
$uid=wp_insert_user(['user_login'=>$slug,'user_pass'=>wp_generate_password(32),'role'=>'amir_tour_manager']);
if (is_wp_error($uid)) throw new Exception('Manager not created');
register_shutdown_function(static function()use($uid){
    require_once ABSPATH.'wp-admin/includes/user.php';
    wp_delete_user($uid);
});
wp_set_current_user($uid);
$check=['link'=>mapping_key($maps[1]),'date'=>$day,'adults'=>'2','children'=>'0','babies'=>'0','observed_remaining'=>'8','nonce'=>wp_create_nonce('tfc-probe')];
monitor_assert(check_link(['nonce'=>'bad']+$check)->get_error_code()==='forbidden','nonce');
monitor_assert(check_link(['link'=>'stale']+$check)->get_error_code()==='mapping_changed','stale link');
$probe=check_link(['operation'=>'book']+$check);
monitor_assert($probe['comparison']==='mismatch' && $probe['remaining']===6,'read-only manager probe');
monitor_assert(monitor_summary()['getyourguide']['received']===0,'manager cannot sell via probe');
monitor_assert(count(event_list('getyourguide',true))===1,'incident filter');
monitor_assert(!str_contains(json_encode(event_list()),$slug) && !str_contains(json_encode(event_list()),'ignored@'),'no external reference or email logged');
monitor_assert(count(event_list('tripadvisor'))===0,'no invented activity');
monitor_assert(!in_array(false,array_slice(TourFlowConnect\sandbox_checks(),0,3),true),'sandbox database checks');
if (getenv('TF_RENDER_PANEL')) {
    $_COOKIE[ManagerAuth::COOKIE_NAME]=ManagerAuth::issue_token($uid);
    $_SERVER['REQUEST_METHOD']='POST';
    $_POST=$check;
    $GLOBALS['wp_query']->set(ManagerPanel::QUERY_VAR,'tf-monitor');
    ManagerPanel::maybe_render();
}
wp_set_current_user(1);
lab_request('cancel',$ref);
monitor_assert(monitor_summary()['viator']['confirmed']===$before['confirmed'],'cancel reflected');
wp_set_current_user($uid);
monitor_assert(check_link($check)['comparison']==='match','repeat read after cancellation');
$wpdb->update($prefix.'tours',['max_capacity'=>0],['id'=>$tour]);
monitor_assert(check_link($check)['comparison']==='unknown','unlimited capacity');
$wpdb->update($prefix.'tours',['price_model'=>'group'],['id'=>$tour]);
$wpdb->insert($prefix.'prices',['tour_id'=>$tour,'person_type'=>'group','group_min'=>2,'group_max'=>8,'price_mxn'=>100]);
monitor_assert(check_link($check)->get_error_code()==='invalid_observation','reject person count in private slot');
monitor_assert(check_link(['observed_remaining'=>'1']+$check)['comparison']==='match','private slot unit');
$wpdb->query("UPDATE {$table} SET happened=1");
monitor_assert(event_list()===[],'retention window');
check_link(['observed_remaining'=>'1']+$check);
monitor_assert((int)$wpdb->get_var("SELECT COUNT(*) FROM {$table}")===1,'expired history pruned');
