<?php
// CLI fixture. Renders the real calendar template with simulated WordPress and inventory.
namespace AmirBooking\Core {
    class Equipment { public static function catalog(){return [];} }
    class AvailabilityEngine {
        public function capacity_unit($id) { return $id === 2 ? 'group' : 'person'; }
        public function check($id, $date, $slot) {
            return (object)['available'=>$id !== 3,'slots_remaining'=>$id === 1 ? 6 : 1,'reason'=>'Sin cupos'];
        }
    }
}
namespace AmirBooking\Admin {
    class DashboardPage {
        static function day_list_styles(){}
        function get_day_summary($day){return ['tours'=>[]];}
        function set_bookings_base_url($url){}
        function render_day_tours($tours){}
    }
}
namespace {
    if (isset($_SERVER['REQUEST_METHOD'])) exit;
    define('ABSPATH',__DIR__);
    define('AMIR_EDITION','pro');
    require __DIR__.'/../includes/admin/class-calendar-page.php';
    function get_user_locale(){return 'es';}
    function current_user_can(){return true;}
    function current_time($key){return '2027-06-15';}
    function sanitize_text_field($s){return $s;}
    function esc_html($s){return htmlspecialchars($s);}
    function esc_attr($s){return esc_html($s);}
    function esc_url($s){return esc_html($s);}
    function _e($s){echo $s;}
    function _x($s){return $s;}
    function date_i18n($format,$ts){return $format==='F Y' ? 'Junio 2027' : 'Martes 15 de junio';}
    function add_query_arg($args,$url){return $url.'&'.http_build_query($args);}
    function apply_filters($key,$default){return $default;}
    $wpdb = new class {
        public $prefix='wp_';
        function prepare($sql,...$params){return $sql;}
        function get_results($sql){
            if (str_contains($sql,'GROUP BY tour_date')) return [(object)['tour_date'=>'2027-06-15','bookings_count'=>2,'pax_count'=>4]];
            if (str_contains($sql,'GROUP BY tour_id')) return [
                (object)['tour_id'=>1,'schedule_id'=>1,'booking_source'=>'direct','status'=>'pending','n'=>1],
                (object)['tour_id'=>1,'schedule_id'=>1,'booking_source'=>'getyourguide','status'=>'confirmed','n'=>1],
                (object)['tour_id'=>3,'schedule_id'=>3,'booking_source'=>'manual','status'=>'confirmed','n'=>1],
            ];
            $slots=[];
            foreach ([1=>'Kayak al amanecer',2=>'Ruta privada en bicicleta',3=>'Iniciación a la escalada'] as $i=>$name) {
                $slots[]=(object)['id'=>$i,'tour_id'=>$i,'time_start'=>sprintf('%02d:00',4+3*$i),'time_end'=>sprintf('%02d:00',7+3*$i),'name_es'=>$name,'name_en'=>''];
            }
            return $slots;
        }
    };
    $calendar=new AmirBooking\Admin\CalendarPage();
    foreach (['2027-01-01'=>'2026-12-31','2028-02-29'=>'2028-03-01','2027-12-31'=>'2028-01-01','2027-02-30'=>'2027-02-02'] as $day=>$target) {
        $_GET=['month'=>substr($day,0,7),'day'=>$day];
        ob_start();
        $calendar->render('?page=calendar','?page=bookings');
        $html=ob_get_clean();
        if (!str_contains($html,'plan_date='.$target.'#tf-planning')) throw new Exception($day);
    }
    $_GET=[];
    $calendar->render('?tourflow_manager_page=calendario','?tourflow_manager_page=reservas');
}
