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
function lookup_mapping($p,$op='availability'){
    $request=new WP_REST_Request('POST','/tourflow-connect/v1/lab/'.$op);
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
    $wpdb->delete($prefix.'bookings',['tour_id'=>$tour]);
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

// A single Viator option can have multiple independent departures.
use TourFlowConnect\Viator as V;
if (get_option(V\CATALOG,null)!==null || get_option(V\PROFILE,null)!==null) exit(2);
register_shutdown_function(static function(){delete_option(V\CATALOG);delete_option(V\PROFILE);});
$catalog=V\parse_catalog(implode(',',V\HEADER)."\n".'001,Demo,RUTA-12,Ruta en bicicleta,AM,10:00 15:00,DEFAULT,,,,,,FALSE');
$wpdb->insert($prefix.'tour_schedules',['tour_id'=>$tour,'time_start'=>'15:00','time_end'=>'17:00']);
$later=$wpdb->insert_id;
expect_mapping(save_mapping(form_data('save')+$input+['equipment'=>'none'])===true,'legacy link');
$oldId=array_key_first(get_option(MAPS));
expect_mapping(V\departure($catalog,'RUTA-12/AM/15:00')['supplier']==='001'
    && V\departure($catalog,'RUTA-12/AM/14:00')===null,'only catalog starts selectable');
update_option(V\CATALOG,$catalog,false);
$create=static function($time,$s,$id='')use($catalog,$input){
    return save_mapping(form_data('save',$id)+['supplier'=>'001','start_time'=>$time,'slot'=>(string)$s,
        'equipment'=>'none','catalog_revision'=>revision($catalog)]+$input);
};
expect_mapping($create('10:00',$slot)->get_error_code()==='duplicate','no mixing with legacy');
expect_mapping($create('10:00',$slot,$oldId)===true,'convert legacy explicitly');
expect_mapping($create('15:00',$slot)->get_error_code()==='mapping_changed','reject wrong local time');
expect_mapping($create('15:00',$later)===true,'second departure');
expect_mapping($create('15:00',$later)->get_error_code()==='duplicate','duplicate departure');
expect_mapping(save_mapping(form_data('save')+$input)->get_error_code()==='catalog_required','cannot bypass catalog');
expect_mapping(lookup_mapping($payload)['code']==='mapping_missing_or_ambiguous','missing time cannot fall back');
expect_mapping(lookup_mapping($payload+['start_time'=>'25:00'])['code']==='invalid_start_time','bad time');
$early=$payload+['start_time'=>'10:00'];
$late=$payload+['start_time'=>'15:00'];
expect_mapping(lookup_mapping($early)['schedule_id']===$slot && lookup_mapping($late)['schedule_id']===$later,'two separate schedules');
$probe=TourFlowConnect\check_link(['nonce'=>wp_create_nonce('tfc-probe'),'date'=>$day,'adults'=>'1','children'=>'0','babies'=>'0',
    'link'=>TourFlowConnect\mapping_key(get_option(MAPS)[$oldId])]);
expect_mapping(is_array($probe) && $probe['schedule_id']===$slot,'monitor selects start');
$_GET['departure']='RUTA-12/AM/15:00';
$_GET['edit']=array_key_last(get_option(MAPS));
ob_start();
TourFlowConnect\panel();
$html=ob_get_clean();
expect_mapping(str_contains($html,'name="start_time" value="15:00"')
    && !str_contains($html,'<option value="'.$slot.'"') && str_contains($html,'<option value="'.$later.'"'),'filtered editor');
if (getenv('TF_RENDER_DEPARTURES')) {
    $_GET['linked']=1;
    $_COOKIE[ManagerAuth::COOKIE_NAME]=ManagerAuth::issue_token(1);
    $GLOBALS['wp_query']->set(ManagerPanel::QUERY_VAR,'tf-connect');
    ManagerPanel::maybe_render();
}
$ref=['reference'=>$slug];
$profileForm=static function($mode='review'){
    return ['supplier'=>'001','mode'=>$mode,'nonce'=>wp_create_nonce('tfc-viator-site'),
        'revision'=>V\site_form_key(get_option(V\PROFILE,[]),get_option(V\CATALOG,[]))];
};
$form=$profileForm();
expect_mapping(is_wp_error(V\save_profile(['nonce'=>'bad']+$form)),'site nonce');
expect_mapping(is_wp_error(V\save_profile(['supplier'=>'002']+$form)),'site supplier');
wp_set_current_user($uid);
expect_mapping(is_wp_error(V\save_profile($profileForm())),'manager cannot configure site');
wp_set_current_user(1);
expect_mapping(V\save_profile($form)===true,'site review');
expect_mapping(is_wp_error(V\save_profile($form)),'stale site form');
expect_mapping(lookup_mapping($early+$ref,'hold')['code']==='viator_review','review blocks holds');
expect_mapping(lookup_mapping($early)['remaining']===4,'review permits availability');
$zone='America/Cancun';
$home='https://example.invalid';
add_filter('pre_option_timezone_string',static function()use(&$zone){return $zone;});
add_filter('pre_option_home',static function()use(&$home){return $home;});
expect_mapping(is_wp_error(V\save_profile($profileForm('test'))),'isolation confirmation required');
$testForm=['verified'=>'yes']+$profileForm('test');
expect_mapping(V\save_profile($testForm)===true,'enable local test');
expect_mapping(lookup_mapping($payload+$ref,'book')['code']==='invalid_start_time','test requires exact start');
$home='https://clone.invalid';
expect_mapping(lookup_mapping($early+$ref,'book')['code']==='viator_review','clone blocked');
$home='https://example.invalid';
$zone='Europe/Madrid';
expect_mapping(lookup_mapping($early+$ref,'hold')['code']==='viator_review','zone drift blocked');
$zone='America/Cancun';
expect_mapping(lookup_mapping($early+$ref,'hold')['status']==='pending','hold morning seats');
expect_mapping(lookup_mapping($early+$ref,'hold')['replayed']===true,'idempotent hold');
expect_mapping(lookup_mapping($late+$ref,'hold')['code']==='reference_conflict','reference cannot switch times');
expect_mapping(lookup_mapping($early)['remaining']===2 && lookup_mapping($late)['remaining']===4,'independent capacity');
$wpdb->update($prefix.'tour_schedules',['time_start'=>'16:00'],['id'=>$later]);
expect_mapping(lookup_mapping($late)['code']==='mapping_changed','local time changed');
$catalog['items']['RUTA-12/AM']['times']=['15:00'];
update_option(V\CATALOG,$catalog,false);
expect_mapping(lookup_mapping($early)['code']==='mapping_changed','removed start blocked');
expect_mapping($create('10:00',$slot,$oldId)->get_error_code()==='mapping_changed','stale form blocked');

expect_mapping(V\save_profile($profileForm())===true,'return to review');
expect_mapping(lookup_mapping(['channel'=>'viator']+$ref,'confirm')['code']==='viator_review','review blocks confirmations');
expect_mapping(lookup_mapping(['channel'=>'viator']+$ref,'cancel')['status']==='cancelled_client','cancel after removal by reference');

unset($_GET['departure'],$_GET['edit']);
ob_start();
TourFlowConnect\panel();
expect_mapping(str_contains(ob_get_clean(),'Vínculos sin hora en el catálogo · 1'),'orphan warning');
