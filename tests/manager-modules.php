<?php
use TourFlow\Panel\{ManagerAuth,ManagerModules,ManagerPanel};

if ( PHP_SAPI !== 'cli' || getenv('TF_TEST_DISPOSABLE') !== 'yes' ) exit(1);
$_SERVER['HTTP_HOST']='example.invalid';
$_SERVER['REQUEST_METHOD']='GET';
require getenv('WP_ROOT').'/wp-load.php';
if ( wp_get_environment_type() !== 'local' || is_multisite() ) exit(2);
wp_set_current_user(1);
add_filter('pre_wp_mail','__return_true');
add_filter('pre_http_request',static fn()=>new WP_Error('disabled'));
add_filter('locale',static fn()=>'es_ES');
function check_mod($result,$name) {
    if (!$result) throw new Exception($name);
    echo "OK $name\n";
}
$key='tourflow_disabled_modules';
if (get_option($key,null)!==null) exit(3);
register_shutdown_function(static fn()=>delete_option('tourflow_disabled_modules'));
if (getenv('TF_MODULE_SCREEN')) {
    $_COOKIE[ManagerAuth::COOKIE_NAME]=ManagerAuth::issue_token(1);
    $GLOBALS['wp_query']->set(ManagerPanel::QUERY_VAR,'modulos');
    ManagerPanel::maybe_render();
    exit(4);
}
$nav=new ReflectionMethod(ManagerPanel::class,'nav');
function form_mod() {
    ob_start();
    ManagerModules::render('es',['tf-demo'=>['label'=>'Demo']]);
    return ob_get_clean();
}
function submit_mod($html,$value) {
    preg_match('/name="tf_modules_nonce" value="([^"]+)"/',$html,$matches);
    $_SERVER['REQUEST_METHOD']='POST';
    $_POST=['tf_complete'=>1,'tf_modules_nonce'=>$matches[1],
        'tf_modules'=>array_fill_keys(['modo-campo','partners','habitaciones','room-sales','tf-demo'],$value)];
    try { return form_mod(); } finally { $_SERVER['REQUEST_METHOD']='GET'; $_POST=[]; }
}
$html=form_mod();
check_mod(ManagerModules::enabled('partners') && ManagerModules::enabled('room-sales'),'defaults');
check_mod(str_contains($nav->invoke(null,'dashboard'),'modulos'),'admin navigation');
$off=submit_mod($html,'0');
check_mod(!ManagerModules::enabled('liquidacion-partners') && !ManagerModules::enabled('tf-demo'),'linked pages disabled');
check_mod(!str_contains($nav->invoke(null,'dashboard'),'liquidacion-partners'),'hidden in navigation');
if (AMIR_EDITION==='pro_max') {
    check_mod(!ManagerModules::enabled('disponibilidad-habitaciones'),'room calendar disabled');
    $result=(new TourFlow\Rooms\RoomBookingManager())->create_pending([]);
    check_mod(!$result->success && str_contains($result->error,'cerrada'),'room sales blocked');
} else {
    check_mod(!str_contains($off,'room-sales'),'no unavailable controls');
}
add_filter('wp_die_handler',static fn()=>static function($text,$title,$args){throw new RuntimeException('denied',$args['response']);});
try { submit_mod($html,'1'); throw new Exception('stale form accepted'); }
catch(RuntimeException $e) {check_mod($e->getCode()===403,'stale form denied');}
wp_set_current_user(0);
try { form_mod(); throw new Exception('anonymous access'); }
catch(RuntimeException $e) {check_mod($e->getCode()===403,'anonymous denied');}
wp_set_current_user(1);
submit_mod($off,'1');
check_mod(ManagerModules::enabled('room-sales') && ManagerModules::enabled('liquidacion-partners') && ManagerModules::enabled('tf-demo'),'restored');
