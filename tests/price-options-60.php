<?php
if(PHP_SAPI!=='cli'||getenv('TF_TEST_DISPOSABLE')!=='yes')exit(1);
$_SERVER['HTTP_HOST']='example.invalid';
$_SERVER['REQUEST_METHOD']='GET';
require getenv('WP_ROOT').'/wp-load.php';
if(wp_get_environment_type()!=='local'||is_multisite())exit(2);
wp_set_current_user(1);
add_filter('pre_wp_mail','__return_true');
add_filter('pre_http_request',fn()=>new WP_Error('disabled'));
use AmirBooking\CPT\PriceOptions;
$p=$wpdb->prefix.'amir_';
$d=current_datetime()->modify('+91 days')->format('Y-m-d');
$wpdb->insert($p.'tours',['price_model'=>'fixed_options','name_es'=>'Edit Demo','slug'=>'demo-edit-'.bin2hex(random_bytes(5)),'status'=>'active','max_capacity'=>9,'fixed_date'=>$d,'require_participant_names'=>1,'request_only'=>1]);
$t=$wpdb->insert_id;
$post=wp_insert_post(['post_type'=>'post','post_title'=>'Test edit','post_status'=>'draft']);
update_post_meta($post,'_amir_price_model','fixed_options');
register_shutdown_function(function()use($wpdb,$p,$t,$post){
 foreach(['bookings','prices','tour_schedules'] as $table)$wpdb->delete($p.$table,['tour_id'=>$t]);
 $wpdb->delete($p.'tours',['id'=>$t]);wp_delete_post($post,true);
});
function verify60($v,$msg){if(!$v)throw new Exception($msg);echo "OK $msg\n";}
$c=new AmirBooking\CPT\TourPostType();
$m=new ReflectionMethod($c,'sync_schedules_prices');
$read=fn()=>$wpdb->get_results("SELECT * FROM {$p}prices WHERE tour_id=$t ORDER BY id");
$save=function($json,$rev=null)use($m,$c,$post,$t,$read){
 $_POST=['amir_tour_nonce'=>wp_create_nonce('amir_tour_meta'),'amir_options_revision'=>$rev??PriceOptions::revision($read()),'amir_price_options_json'=>wp_slash($json)];
 delete_transient('amir_sync_error_'.$post);
 $m->invoke($c,$post,$t);
 return !get_transient('amir_sync_error_'.$post);
};
$opt=['id'=>0,'name_es'=>'Doble','name_en'=>'','desc_es'=>'','desc_en'=>'','price'=>1180,'stock'=>1];
verify60($save(json_encode([$opt])),'new variant');
$id=(int)$read()[0]->id;
$opt['id']=$id;
$wpdb->insert($p.'tour_schedules',['tour_id'=>$t,'time_start'=>'10:00','time_end'=>'11:00']);
$b=['tour_id'=>$t,'schedule_id'=>$wpdb->insert_id,'date'=>$d,'adults'=>2,'option_id'=>$id,'lang'=>'es','customer_name'=>'Demo Test','customer_email'=>'demo@example.invalid','participant_names'=>['Demo Test','Demo Dos'],'policy_accepted'=>true,'terms_accepted'=>true];
$req=new WP_REST_Request('POST','/amir/v1/bookings');$req->set_body_params($b);
$r=rest_do_request($req);
verify60($r->get_status()===201,'REST creates request with names');
$stored=$wpdb->get_row("SELECT * FROM {$p}bookings WHERE tour_id=$t");
verify60(json_decode($stored->participant_names,true)===$b['participant_names'],'names persisted');
$wpdb->update($p.'bookings',['status'=>'confirmed'],['id'=>$stored->id]);
$stale=PriceOptions::revision($read());
$opt['name_es']='Doble superior';
verify60($save(json_encode([$opt])) && $save(json_encode([$opt])) && (int)$read()[0]->id===$id,'stable ID after two saves');
verify60(!$save(json_encode([$opt]),$stale),'reject stale');
foreach(['','{','[]',json_encode([['id'=>999999]+$opt]),json_encode([$opt,$opt]),json_encode([['id'=>0]+$opt])] as $bad){
 verify60(!$save($bad) && count($read())===1 && (int)$read()[0]->id===$id,'preserve sold option');
}
$req=new WP_REST_Request('POST','/amir/v1/bookings/quote');$req->set_body_params($b);
verify60(rest_do_request($req)->get_status()===422,'sold out after editing');
