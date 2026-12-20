<?php
// CLI integration on disposable WordPress. No credentials or external calls.
use TourFlow\Panel\{AdminOperations,ManagerPanel};
if (PHP_SAPI!=='cli' || getenv('TF_TEST_DISPOSABLE')!=='yes') exit(1);
define('WP_ADMIN',true);
define('TOURFLOW_CONNECT_LAB',true);
$_SERVER['HTTP_HOST']='example.invalid';
$_SERVER['REQUEST_METHOD']='GET';
require getenv('WP_ROOT').'/wp-load.php';
require_once ABSPATH.'wp-admin/includes/admin.php';
if (wp_get_environment_type()!=='local' || is_multisite()) exit(2);
function assert_ops($test,$label){
    if (!$test) throw new Exception($label);
    echo "OK $label\n";
}
add_filter('pre_http_request',static fn()=>new WP_Error('disabled'));
add_filter('pre_wp_mail','__return_true');
add_filter('pre_option_tourflow_disabled_modules',static fn()=>['tf-rates'],10);
wp_set_current_user(0);
assert_ops(!AdminOperations::active(),'anonymous denied');
AdminOperations::register();
assert_ops(empty($submenu['amir-booking']),'no menu for anonymous users');
wp_set_current_user(1);
assert_ops(AdminOperations::active(),'administrator');
$admin_page_hooks['amir-booking']='tourflow';
AdminOperations::register();
$pages=array_column($submenu['amir-booking'],2);
assert_ops(!in_array('tf-rates',$pages,true),'disabled module hidden');
$prefix=$wpdb->prefix.'amir_';
$ref='QUICK-'.bin2hex(random_bytes(5));
foreach (['tf-equipment','tf-team','tf-connect','tf-monitor','modulos','rapido'] as $slug) {
    assert_ops(in_array($slug,$pages,true),"registered $slug");
    $hook=get_plugin_page_hookname($slug,'amir-booking');
    if ($slug==='rapido') {
        $wpdb->query('START TRANSACTION');
        register_shutdown_function(static function()use($wpdb){$wpdb->query('ROLLBACK');});
        $wpdb->insert($prefix.'tours',['slug'=>$ref,'name_es'=>'Ruta demo','status'=>'active']);
        $tour=$wpdb->insert_id;
        $wpdb->insert($prefix.'tour_schedules',['tour_id'=>$tour,'time_start'=>'06:30','time_end'=>'09:00']);
        $slot=$wpdb->insert_id;
        assert_ops($tour && $slot && $wpdb->insert($prefix.'bookings',[
            'tour_id'=>$tour,'schedule_id'=>$slot,'booking_ref'=>$ref,'tour_date'=>current_time('Y-m-d'),
            'status'=>'confirmed','deposit_pct'=>25,'total_mxn'=>800,
        ]),'quick fixture');
    }
    do_action("load-$hook");
    if ($slug==='rapido') $wpdb->query('ROLLBACK');
    ob_start();
    do_action($hook);
    $html=ob_get_clean();
    assert_ops(str_contains($html,'tf-admin-ops') && strlen($html)>200,"rendered $slug");
    if ($slug==='rapido') {
        assert_ops(str_contains($html,$ref) && str_contains($html,'6:30 AM'),'correct schedule');
        assert_ops(str_contains($html,'200.00') && str_contains($html,'600.00'),'deposit and remaining balance');
    }
    if (in_array($slug,['tf-team','tf-equipment','rapido'],true)) {
        assert_ops(str_contains($html,'name="page" value="'.$slug.'"'),'admin GET route');
    }
    if (in_array($slug,['tf-connect','tf-monitor'],true)) {
        assert_ops(str_contains($html,'wp-admin/admin.php?page=tf-') && !str_contains($html,'tourflow_manager_page='),'admin channel routes');
    }
}
assert_ops(str_contains(ManagerPanel::url('calendario'),'page=amir-calendar'),'admin calendar');
assert_ops(str_contains(ManagerPanel::manager_url('tf-equipment'),'tourflow_manager_page=tf-equipment'),'QR points to staff panel');
