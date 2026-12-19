<?php
// Run only on a disposable local WP installation with both plugins activated.
if ( PHP_SAPI !== 'cli' || getenv('TF_TEST_DISPOSABLE') !== 'yes' ) exit(1);
define('TOURFLOW_CONNECT_LAB',true);
$_SERVER['HTTP_HOST']='example.invalid';
require getenv('WP_ROOT').'/wp-load.php';
if (wp_get_environment_type() !== 'local' || !\TourFlowConnect\enabled()) exit(2);
add_filter('pre_wp_mail','__return_true');
function verify_lab($ok,$msg) {
    if (!$ok) throw new Exception($msg);
    echo "OK $msg\n";
}
function call_lab($operation,$p) {
    $request=new WP_REST_Request('POST','/tourflow-connect/v1/lab/'.$operation);
    $request->set_header('Content-Type','application/json');
    $request->set_body(wp_json_encode($p));
    $r=rest_do_request($request);
    return $r->get_data();
}
function map_lab($tour,$slot) {
    add_filter('tourflow_connect_lab_mappings',static function()use($tour,$slot){
        $rows=[];
        foreach(['viator','getyourguide','tripadvisor'] as $channel) {
            foreach(['am','equipment'] as $option) $rows[]=compact('channel','option')+[
                'product'=>'route','tour_id'=>$tour,'schedule_id'=>$slot,'requires_equipment'=>$option==='equipment'
            ];
        }
        return $rows;
    });
}
if (isset($argv[1])) {
    wp_set_current_user(1);
    [$tour,$slot,$p,$start,$op]=json_decode($argv[1],true);
    map_lab($tour,$slot);
    while(microtime(true)<$start) usleep(1000);
    echo json_encode(call_lab($op,$p));
    exit;
}
verify_lab(!isset(rest_get_server()->get_routes()['/tourflow-gyg/1/get-availabilities/?']), 'external adapter disabled by default');
$day=current_datetime()->modify('+4 days')->format('Y-m-d');
$slug='lab-'.bin2hex(random_bytes(6));
$base=['channel'=>'viator','product'=>'route','option'=>'am','date'=>$day,'adults'=>1];
verify_lab(isset(call_lab('availability',$base)['code']),'anonymous denied');
wp_set_current_user(1);
$prefix=$wpdb->prefix.'amir_';
$wpdb->insert($prefix.'tours',['slug'=>$slug,'name_es'=>'Lab','fixed_date'=>$day,'status'=>'active','max_capacity'=>1]);
$tour=$wpdb->insert_id;
verify_lab($tour>0,'test tour');
try {
    $wpdb->insert($prefix.'tour_schedules',['tour_id'=>$tour,'time_start'=>'10:00','time_end'=>'12:00']);
    $slot=$wpdb->insert_id;
    $wpdb->insert($prefix.'prices',['tour_id'=>$tour,'person_type'=>'adult','price_mxn'=>35]);
    map_lab($tour,$slot);
    $p=$base+['reference'=>$slug];
    $a=call_lab('availability',$base);
    verify_lab(!empty($a['available']), 'available '.json_encode($a));
    verify_lab(call_lab('book',['option'=>'equipment']+$p)['code']==='equipment_unverified','equipment blocked');
    verify_lab(call_lab('book',['option'=>'no']+$p)['code']==='mapping_missing_or_ambiguous','unknown option');
    $r=call_lab('book',$p);
    verify_lab(($r['status']??'')==='confirmed','confirmed '.json_encode($r));
    verify_lab(call_lab('book',$p)['replayed']===true,'idempotent');
    verify_lab(call_lab('book',['adults'=>2]+$p)['code']==='reference_conflict','changed replay');
    verify_lab(call_lab('book',['channel'=>'getyourguide']+$p)['code']==='sold_out','second channel blocked');
    $cancel=['channel'=>'viator','reference'=>$slug];
    verify_lab(call_lab('cancel',$cancel)['status']==='cancelled_client','cancelled');
    verify_lab(call_lab('cancel',$cancel)['replayed']===true,'repeated cancellation');
    verify_lab(call_lab('book',$p)['status']==='cancelled_client','no resurrection');
    verify_lab(call_lab('availability',$base)['available'],'released');
    // The test uses a fixed local deadline and advances the stored creation time.
    add_filter('pre_option_amir_pending_expire_mins',static fn()=>15);
    $hold=['reference'=>$slug.'-hold']+$base;
    $key=['channel'=>'viator','reference'=>$hold['reference']];
    $web=static function()use($tour,$day){
        $query=new WP_REST_Request('GET','/amir/v1/availability/day');
        $query->set_query_params(['tour_id'=>$tour,'date'=>$day,'party_size'=>1]);
        $r=rest_do_request($query);
        if($r->is_error())throw new Exception('Public API unavailable');
        return $r->get_data()[0]['fits_party'];
    };
    verify_lab($web()===true,'public slot initially free');
    $held=call_lab('hold',$hold);
    verify_lab($held['status']==='pending' && $held['expires_in_seconds']>895 && $held['expires_in_seconds']<=900,'hold deadline');
    verify_lab($web()===false,'web sees channel hold');
    verify_lab(call_lab('book',['channel'=>'getyourguide']+$p)['code']==='sold_out','hold blocks other channel');
    verify_lab(call_lab('book',$hold)['code']==='confirm_required','direct booking cannot bypass confirmation');
    verify_lab(call_lab('confirm',['channel'=>'tripadvisor']+$key)['code']==='unknown_reference','channel isolation');
    verify_lab(call_lab('hold',['adults'=>2]+$hold)['code']==='reference_conflict','hold payload conflict');
    $age=static function($ref,$seconds)use($wpdb,$prefix){
        $wpdb->update($prefix.'bookings',['created_at'=>gmdate('Y-m-d H:i:s',current_time('timestamp')-$seconds)],['booking_ref'=>$ref]);
    };
    $age($held['booking_ref'],300);
    $again=call_lab('hold',$hold);
    verify_lab($again['replayed'] && $again['expires_in_seconds']<=600 && $again['expires_in_seconds']>590,'retry preserves deadline');
    $confirmed=call_lab('confirm',$key);
    verify_lab($confirmed['status']==='confirmed' && $confirmed['booking_ref']===$held['booking_ref'] && !$confirmed['replayed'],'confirm in place');
    verify_lab(call_lab('confirm',$key)['replayed'] && !$web(),'repeat confirmation');
    verify_lab(call_lab('cancel',$key)['status']==='cancelled_client' && $web(),'confirmed slot released');
    verify_lab(call_lab('confirm',$key)['code']==='hold_not_active','cannot confirm cancelled hold');
    $key['reference']=$hold['reference']=$slug.'-release';
    call_lab('hold',$hold);
    verify_lab(call_lab('cancel',$key)['status']==='cancelled_client' && $web(),'release pending hold');
    $key['reference']=$hold['reference']=$slug.'-timeout';
    $held=call_lab('hold',$hold);
    $age($held['booking_ref'],900);
    verify_lab(call_lab('availability',['channel'=>'getyourguide']+$base)['available'],'expired hold frees slot at deadline');
    verify_lab(call_lab('status',$key)['status']==='payment_expired','expired status');
    verify_lab(call_lab('hold',$hold)['status']==='payment_expired','retry cannot renew expired hold');
    $replacement=['channel'=>'getyourguide','reference'=>$slug.'-replacement'];
    verify_lab(call_lab('book',$replacement+$base)['status']==='confirmed','replacement sale');
    verify_lab(call_lab('confirm',$key)['code']==='hold_expired' && !$web(),'late confirmation refused');
    call_lab('cancel',$replacement);
    foreach ( [ ['book','book'], ['hold','book'], ['hold','hold'] ] as $ops ) {
        foreach ( [ ['getyourguide','tripadvisor'], ['getyourguide','getyourguide'] ] as $channels ) {
            $retry=$channels[0]===$channels[1];
            if ($retry && $ops[0]!==$ops[1]) continue;
            $jobs=[];
            $start=microtime(true)+1.2;
            foreach($channels as $i=>$channel) {
                $params=json_encode([$tour,$slot,['channel'=>$channel]+$p,$start,$ops[$i]]);
                $process=proc_open([PHP_BINARY,__FILE__,$params],[1=>['pipe','w']],$pipes);
                $jobs[]=[$process,$pipes[1]];
            }
            $results=[];
            foreach($jobs as [$process,$stream]) {
                $results[]=json_decode(stream_get_contents($stream),true);
                fclose($stream);
                if (proc_close($process)!==0) throw new Exception('Worker failed');
            }
            $n=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$prefix}bookings WHERE tour_id=%d AND status IN ('confirmed','pending')",$tour));
            $success=array_filter($results,fn($r)=>in_array($r['status']??'',['pending','confirmed'],true));
            $loser=array_filter($results,fn($r)=>($r['code']??'')==='sold_out');
            $replayed=array_filter($results,fn($r)=>($r['replayed']??false));
            verify_lab((int)$n===1 && count($success)===1+(int)$retry && count($loser)===(int)!$retry && count($replayed)===(int)$retry,'last place '.implode('/',$ops).' '.json_encode($results));
            $p['reference'].='-next';
            $wpdb->update($prefix.'bookings',['status'=>'cancelled_client'],['tour_id'=>$tour]);
        }
    }
    $wpdb->update($prefix.'tours',['price_model'=>'group'],['id'=>$tour]);
    $wpdb->insert($prefix.'prices',['tour_id'=>$tour,'person_type'=>'group','group_min'=>2,'group_max'=>6,'price_mxn'=>150]);
    verify_lab(call_lab('book',['adults'=>7]+$p)['code']==='no_rate','private rate limit');
    verify_lab(call_lab('book',['adults'=>5]+$p)['status']==='confirmed','private group of five');
    verify_lab(!call_lab('availability',['adults'=>2]+$base)['available'],'private slot blocked');
} finally {
    foreach(['bookings','prices','tour_schedules'] as $table) $wpdb->delete($prefix.$table,['tour_id'=>$tour]);
    $wpdb->delete($prefix.'tours',['id'=>$tour]);
}
