<?php
// CLI integration test with a fixed date and in-memory query responses.
namespace AmirBooking\Core {
    class PendingExpiry { public static function release($flag) {} }
}
namespace {
    if (isset($_SERVER['REQUEST_METHOD'])) exit;
    define('ABSPATH', __DIR__);
    function get_option($key,$default=false){return $default;}
    require __DIR__.'/../includes/core/class-equipment.php';
    require __DIR__.'/../includes/core/class-availability-engine.php';
    require __DIR__.'/../includes/core/class-pricing-engine.php';
    require __DIR__.'/../includes/api/class-availability-controller.php';
    class WP_REST_Request {
        public $params;
        function get_param($k){ return $this->params[$k] ?? null; }
    }
    class WP_REST_Response { public function __construct(public $data) {} }
    function rest_ensure_response($data){return new WP_REST_Response($data);}
    function current_time($key){return '2027-01-01';}
    function sanitize_text_field($s){return $s;}
    function sanitize_key($s){return $s;}
    $wpdb = new class {
        public $prefix='wp_', $model='person', $booked=0;
        function prepare($sql,...$params){return $sql;}
        function get_var($sql){return $this->booked;}
        function get_row($sql){return (object)['id'=>1,'price_model'=>$this->model,'max_capacity'=>5,'fixed_date'=>'2027-06-15'];}
        function get_results($sql){
            if (str_contains($sql,'amir_prices')) return [(object)['person_type'=>'group','group_min'=>2,'group_max'=>8,'price_mxn'=>150]];
            return [(object)['id'=>2,'time_start'=>'10:30','time_end'=>'12:00','label_es'=>'AM','label_en'=>'AM']];
        }
    };
    $request = new WP_REST_Request();
    $controller = new AmirBooking\Api\AvailabilityController();
    foreach ([['person',2,3,true],['person',2,4,false],['group',0,8,true],['group',0,9,false],['group',1,3,false]] as [$model,$booked,$size,$expected]) {
        $wpdb->model=$model;
        $wpdb->booked=$booked;
        $request->params=['date'=>'2027-06-15','tour_id'=>1,'party_size'=>$size];
        $slot=$controller->get_day($request)->data[0];
        if ($slot['fits_party'] !== $expected || $slot['capacity_unit'] !== $model) throw new Exception("Failed $model/$booked/$size");
    }
    echo "OK party size\n";
}
