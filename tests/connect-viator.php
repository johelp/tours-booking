<?php
use TourFlowConnect\Viator as V;
use const TourFlowConnect\MAPS;
if (PHP_SAPI!=='cli' || getenv('TF_TEST_DISPOSABLE')!=='yes') exit(1);
define('TOURFLOW_CONNECT_LAB',true);
$_SERVER['HTTP_HOST']='example.invalid';
$_SERVER['REQUEST_METHOD']='GET';
require getenv('WP_ROOT').'/wp-load.php';
if (wp_get_environment_type()!=='local' || !TourFlowConnect\enabled()
    || get_option(V\CATALOG,null)!==null || get_option(MAPS,null)!==null) exit(2);
function check_csv($ok,$label){
    if (!$ok) throw new Exception($label);
    fwrite(STDERR,"OK $label\n");
}
$header="\xef\xbb\xbf".implode(',',V\HEADER)."\r\n";
$row='001,Demo,001P1,"Ruta, mañana",TG1,10:00 06:00,DEFAULT,,,,,,FALSE';
$file=$header.$row."\r\n".'001,Demo,001P2,Bici,DEFAULT,,,,,,,,TRUE';
$items=V\parse_catalog($file)['items'];
check_csv(count($items)===2 && $items['001P1/TG1']['label']==='DEFAULT','option code independent of label');
check_csv($items['001P1/TG1']['times']===['06:00','10:00'],'sorted starts');
check_csv(!$items['001P2/DEFAULT']['times'] && $items['001P2/DEFAULT']['api'],'missing start remains unknown');
$combined=V\parse_catalog($file."\n".str_replace('06:00','09:00',$row));
check_csv($combined['items']['001P1/TG1']['times']===['06:00','09:00','10:00'],'combine and deduplicate');
foreach (['schema'=>'a,b','empty'=>$header,'time'=>str_replace('06:00','24:01',$file),
    'mixed'=>$file."\n".str_replace('001,Demo','002,Demo',$row),'conflict'=>$file."\n".str_replace('Ruta','Tour',$row),
    'utf8'=>$file."\xff",'size'=>str_repeat('a',V\LIMIT+1),'truncated'=>$file."\n1,2"] as $label=>$bad) {
    check_csv(is_wp_error(V\parse_catalog($bad)),$label);
}
check_csv(is_wp_error(V\handle(['viator'=>'confirm'],[])),'anonymous');
wp_set_current_user(1);
if (get_transient(V\preview_key())!==false) exit(2);
register_shutdown_function(static function(){delete_option(V\CATALOG);delete_transient(V\preview_key());});
$confirm=['viator'=>'confirm','nonce'=>wp_create_nonce('tfc-viator')];
check_csv(is_wp_error(V\handle(['viator'=>'preview']+$confirm,['error'=>0,'tmp_name'=>__FILE__])),'reject non-upload');
$preview=V\stage($file);
check_csv(get_option(V\CATALOG,null)===null,'no catalog before confirmation');
check_csv(is_wp_error(V\handle(['nonce'=>'bad','token'=>$preview['token']]+$confirm,[])),'nonce');
check_csv(is_wp_error(V\handle($confirm+['token'=>'bad'],[])),'invalid preview');
check_csv(V\handle($confirm+['token'=>$preview['token']],[])===true,'confirm');
check_csv(is_wp_error(V\handle($confirm+['token'=>$preview['token']],[])),'replay');
check_csv(is_wp_error(V\stage(str_replace('001','009',$file))),'different supplier');
$again=V\stage($file);
check_csv(V\handle($confirm+['token'=>$again['token']],[])===true,'repeat import');
ob_start();
TourFlowConnect\panel();
$html=ob_get_clean();
check_csv(str_contains($html,'Ruta, mañana') && str_contains($html,'Revisar horario'),'catalog panel');
$next=V\stage($file);
update_option(V\CATALOG,V\parse_catalog($header.$row),false);
check_csv(is_wp_error(V\handle($confirm+['token'=>$next['token']],[])),'stale catalog');
check_csv(get_option(MAPS,null)===null,'links untouched');
