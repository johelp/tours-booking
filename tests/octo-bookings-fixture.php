<?php
defined('ABSPATH') || exit;
$uuid=wp_generate_uuid4();
$create=$base+['uuid'=>$uuid,'availabilityId'=>$starts[0]['id'],'unitItems'=>array_fill(0,5,['unitId'=>'adult'])];
$path="bookings/$uuid";
$confirm=['contact'=>['firstName'=>'José','lastName'=>'Prueba','emailAddress'=>'demo@example.invalid'],'resellerReference'=>'demo'];
octo_call('bookings',$create,401,false);
octo_call('bookings',['unitItems'=>[['unitId'=>'child']]]+$create,400);
$held=octo_call('bookings',$create);
stock_check($held['status']==='ON_HOLD' && count($held['unitItems'])===5 && $held['testMode'],'five OCTO units');
stock_check(octo_call('bookings',$create)==$held && $read(0)['remaining']===2,'retry preserves UUID and stock');
stock_check(vacancies_for('KAYAK-DOBLE',$day)===[2,2,2],'other channel sees OCTO hold');
octo_call('bookings',['uuid'=>wp_generate_uuid4()]+$create,400);
octo_call('bookings',['expirationMinutes'=>20]+$create,400);
octo_call($path.'/confirm',[],400);
$paid=octo_call($path.'/confirm',$confirm);
stock_check($paid['status']==='CONFIRMED' && $paid['utcExpiresAt']===null && $paid['contact']['fullName']==='José Prueba','confirmation records lead traveler');
stock_check(octo_call($path)==$paid && octo_call($path.'/confirm',$confirm)==$paid && $read(0)['remaining']===2,'confirmation retry and lookup');
octo_call($path.'/confirm',['resellerReference'=>'conflict']+$confirm,400);
$match=['booking_ref'=>$held['id']];
$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$p}bookings WHERE booking_ref=%s",$held['id']));
stock_check($row->booking_source==='octo' && (float)$row->total_mxn===150.0 && json_decode($row->equipment_selection,true)[$double]===3,'source price and lot');
$wpdb->update($p.'bookings',['checked_in_at'=>current_time('mysql')],$match);
octo_call($path.'/cancel',['force'=>true],400);
$wpdb->update($p.'bookings',['checked_in_at'=>null],$match);
$cancelled=octo_call($path.'/cancel',['reason'=>'Weather']);
stock_check($cancelled['status']==='CANCELLED' && octo_call($path.'/cancel',[])==$cancelled && $read(0)['remaining']===8,'cancel once');
octo_call($path.'/confirm',$confirm,400);
$next=octo_call('bookings',['uuid'=>wp_generate_uuid4()]+$create);
$wpdb->update($p.'bookings',['hold_until_utc'=>time()-1],['booking_ref'=>$next['id']]);
octo_call('bookings/'.$next['uuid'].'/confirm',$confirm,400);
stock_check(octo_call('bookings/'.$next['uuid'])['status']==='EXPIRED' && $read(0)['remaining']===8,'late confirmation releases stock');
octo_call('bookings/'.wp_generate_uuid4(),null,400);
$reject=static fn($sql)=>str_starts_with($sql,"INSERT INTO `{$wpdb->prefix}tfc_octo_bookings`")
    ? "UPDATE {$p}bookings SET id=id WHERE 0" : $sql;
add_filter('query',$reject);
octo_call('bookings',['uuid'=>wp_generate_uuid4()]+$create,503);
remove_filter('query',$reject);
stock_check($read(0)['remaining']===8,'failed metadata write rolls back stock');
function octo_race(array $payloads): array {
    foreach ($payloads as $i=>$payload) {
        $jobs[$i]=proc_open([PHP_BINARY,__DIR__.'/connect-inventory.php','octo'],[['pipe','r'],['pipe','w'],STDERR],$io[$i]);
    }
    foreach ($io as $pair) if (trim(fgets($pair[1]))!=='ready') throw new Exception('OCTO worker unavailable');
    foreach ($io as $i=>$pair) {
        fwrite($pair[0],wp_json_encode($payloads[$i])."\n");
        fclose($pair[0]);
    }
    foreach ($io as $i=>$pair) {
        $json=stream_get_contents($pair[1]);
        fclose($pair[1]);
        if (proc_close($jobs[$i])!==0) throw new Exception('OCTO worker failed');
        $answers[]=json_decode($json,true,512,JSON_THROW_ON_ERROR);
        echo $json."\n";
    }
    return $answers;
}
$race=['uuid'=>wp_generate_uuid4()]+$create;
$answers=octo_race([$race,$race]);
stock_check($answers[0][1]===200 && $answers[0]===$answers[1] && $read(0)['remaining']===2,'concurrent identical UUID single allocation');
octo_call('bookings/'.$race['uuid'].'/cancel',[]);
$answers=octo_race([['uuid'=>wp_generate_uuid4()]+$create,['uuid'=>wp_generate_uuid4()]+$create]);
$wins=array_values(array_filter($answers,static fn($a)=>$a[1]===200));
stock_check(count($wins)===1 && $read(0)['remaining']===2,'two competing parties cannot oversell');
octo_call('bookings/'.$wins[0][2]['uuid'].'/cancel',[]);
stock_check($read(0)['remaining']===8,'all material restored');
$edit=octo_call('bookings',['uuid'=>wp_generate_uuid4()]+$create);
$path='bookings/'.$edit['uuid'];
$long=octo_call($path.'/extend',['expirationMinutes'=>40]);
stock_check(strtotime($long['utcExpiresAt'])>strtotime($edit['utcExpiresAt']),'extended hold');
octo_call($path.'/extend',['expirationMinutes'=>61],400);
$new=octo_call('PATCH '.$path,['unitItems'=>array_fill(0,8,['unitId'=>'adult'])]);
stock_check($read(0)['remaining']===0 && count($new['unitItems'])===8,'resize excludes own inventory');
octo_call('PATCH '.$path,['unitItems'=>array_fill(0,9,['unitId'=>'adult'])],400);
stock_check(octo_call($path)==$new && $read(0)['remaining']===0,'failed resize preserves original');
octo_call($path.'/confirm',$confirm);
octo_call($path.'/extend',[],400);
$moved=octo_call('PATCH '.$path,['availabilityId'=>$starts[2]['id'],'unitItems'=>[['unitId'=>'adult'],['unitId'=>'adult']],'contact'=>['phoneNumber'=>'111']]);
stock_check($read(0)['remaining']===8 && $moved['contact']['phoneNumber']==='111' && $moved['status']==='CONFIRMED','move confirmed and free former slot');
octo_call($path.'/cancel',[]);
octo_call('PATCH '.$path,['notes'=>'late'],400);
