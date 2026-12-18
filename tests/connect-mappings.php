<?php
// CLI only, like connect-lab.php. Refuse to overwrite any operator configuration.
use TourFlow\Panel\{ManagerPanel,ManagerAuth};
use function TourFlowConnect\{revision,save_mapping,all_mappings};
use const TourFlowConnect\MAPS;
if (PHP_SAPI!=='cli' || getenv('TF_TEST_DISPOSABLE')!=='yes') exit(1);
define('TOURFLOW_CONNECT_LAB',true);
$_SERVER['HTTP_HOST']='example.invalid';
$_SERVER['REQUEST_METHOD']='GET';
require getenv('WP_ROOT').'/wp-load.php';
if (wp_get_environment_type()!=='local' || !TourFlowConnect\enabled() || get_option(MAPS,null)!==null) exit(2);
function expect_mapping($ok,$msg){
    if (!$ok) throw new Exception($msg);
    fwrite(STDERR,"OK $msg\n");
}
function form_data($action,$id=''){
    return ['action'=>$action,'id'=>$id,'nonce'=>wp_create_nonce('tf-connect-edit'),'revision'=>revision(get_option(MAPS,[]))];
}
function lookup_mapping($p){
    $request=new WP_REST_Request('POST','/tourflow-connect/v1/lab/availability');
    $request->set_header('Content-Type','application/json');
    $request->set_body(wp_json_encode($p));
    return rest_do_request($request)->get_data();
}
$prefix=$wpdb->prefix.'amir_';
$day=current_datetime()->modify('+4 days')->format('Y-m-d');
$slug='map-'.bin2hex(random_bytes(6));
$wpdb->insert($prefix.'tours',['slug'=>$slug,'name_es'=>'Ruta en bicicleta','fixed_date'=>$day,'status'=>'active','max_capacity'=>4]);
$tour=$wpdb->insert_id;
expect_mapping($tour>0,'created tour');
register_shutdown_function(static function()use($wpdb,$prefix,$tour){
    delete_option(MAPS);
    foreach(['prices','tour_schedules'] as $table) $wpdb->delete($prefix.$table,['tour_id'=>$tour]);
    $wpdb->delete($prefix.'tours',['id'=>$tour]);
});
$wpdb->insert($prefix.'tour_schedules',['tour_id'=>$tour,'time_start'=>'10:00','time_end'=>'12:00']);
$slot=$wpdb->insert_id;
$wpdb->insert($prefix.'prices',['tour_id'=>$tour,'person_type'=>'adult','price_mxn'=>35]);
$input=['channel'=>'viator','product'=>'RUTA-12','option'=>'AM','slot'=>(string)$slot];
$payload=['channel'=>'viator','product'=>'RUTA-12','option'=>'AM','date'=>$day,'adults'=>2];
expect_mapping(save_mapping(form_data('save')+$input)->get_error_code()==='forbidden','permission');
$uid=wp_insert_user(['user_login'=>$slug,'user_pass'=>wp_generate_password(32),'role'=>'amir_tour_manager']);
if (is_wp_error($uid)) throw new Exception('Cannot create test manager');
register_shutdown_function(static function()use($uid){
    require_once ABSPATH.'wp-admin/includes/user.php';
    wp_delete_user($uid);
});
wp_set_current_user($uid);
expect_mapping(TourFlowConnect\can_manage() && !current_user_can('manage_options'),'manager can access mappings');
expect_mapping(isset(lookup_mapping($payload)['code']),'manager cannot call admin REST');

expect_mapping(save_mapping(['nonce'=>'bad']+form_data('save')+$input)->get_error_code()==='forbidden','nonce');
expect_mapping(save_mapping(['slot'=>'9999999']+form_data('save')+$input)->get_error_code()==='invalid','invalid slot');
$stale=form_data('save')+$input;
expect_mapping(save_mapping($stale)===true,'saved');
expect_mapping(save_mapping($stale)->get_error_code()==='stale','stale edit rejected');
expect_mapping(save_mapping(form_data('save')+$input)->get_error_code()==='duplicate','duplicate rejected');
$id=array_key_first(get_option(MAPS));
wp_set_current_user(1);
expect_mapping(lookup_mapping($payload)['code']==='equipment_unverified','equipment protected');
expect_mapping(save_mapping(form_data('save',$id)+$input+['equipment'=>'none'])===true,'edited');
expect_mapping(lookup_mapping($payload)['available']===true,'available via REST');
expect_mapping(save_mapping(form_data('toggle',$id))===true && lookup_mapping($payload)['code']==='mapping_paused','pause');
expect_mapping(save_mapping(form_data('toggle',$id))===true && lookup_mapping($payload)['available']===true,'resume');
add_filter('tourflow_connect_lab_mappings',static fn($rows)=>array_merge($rows,[[
    'channel'=>'getyourguide','product'=>'BIKE-08','option'=>'MORNING','tour_id'=>$tour,'schedule_id'=>$slot,'requires_equipment'=>false
]]));
$other=['channel'=>'getyourguide','product'=>'BIKE-08','option'=>'MORNING']+$input;
expect_mapping(save_mapping(form_data('save')+$other)->get_error_code()==='duplicate','protected code mapping');
expect_mapping(count(all_mappings())===2,'combined mappings');
if (getenv('TF_RENDER_PANEL')) {
    save_mapping(['channel'=>'tripadvisor']+form_data('save')+$input);
    $_COOKIE[ManagerAuth::COOKIE_NAME]=ManagerAuth::issue_token(1);
    $GLOBALS['wp_query']->set(ManagerPanel::QUERY_VAR,'tf-connect');
    ManagerPanel::maybe_render();
}
expect_mapping(save_mapping(form_data('delete',$id))===true && lookup_mapping($payload)['code']==='mapping_missing_or_ambiguous','delete');
expect_mapping(count(all_mappings())===1,'preserved code mapping');
