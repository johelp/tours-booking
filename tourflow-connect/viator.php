<?php
namespace TourFlowConnect\Viator;

use function TourFlowConnect\{can_manage,revision};

defined('ABSPATH') || exit;

const CATALOG = 'tfc_viator_catalog';
const LIMIT = 1048576;
const HEADER = ['Supplier Code','Supplier Name','Viator Product Code','Viator Product Name',
    'Viator Product Option Code','Start Time','Product Option Name','Product Option Description',
    'API Supplier ID','System Product Code','System Option Code','Additional Options','Supplier Api Enabled'];

function problem(string $message): \WP_Error {
    return new \WP_Error('viator_catalog', $message);
}

// Preserve codes as strings and keep missing starts distinct from open admission.
function parse_catalog(string $csv): array|\WP_Error {
    if (strlen($csv)>LIMIT || str_contains($csv,"\0") || !preg_match('//u',$csv)) {
        return problem('Usa un CSV UTF-8 de hasta 1 MB.');
    }
    $stream=fopen('php://temp','w+');
    fwrite($stream,preg_replace('/^\xEF\xBB\xBF/','',$csv));
    rewind($stream);
    try {
        $header=fgetcsv($stream,0,',','"','');
        if (!$header || count($header)!==count(HEADER) || array_diff(HEADER,$header)) {
            return problem('Comprueba las 13 columnas de la lista completa de productos de Viator.');
        }
        $items=[];
        $supplier=null;
        $number=1;
        while (($fields=fgetcsv($stream,0,',','"',''))!==false) {
            if ($fields===[null]) continue;
            ++$number;
            if ($number>1001) return problem('El máximo es de 1000 opciones por catálogo.');
            if (count($fields)!==count($header)) return problem("Registro $number con columnas incompletas o adicionales.");
            $row=array_combine($header,array_map('trim',$fields));
            $code=$row['Supplier Code'];
            $product=$row['Viator Product Code'];
            $option=$row['Viator Product Option Code'];
            foreach ([$code,$product,$option] as $id) {
                if (!preg_match('/^[A-Za-z0-9._:-]{1,80}$/D',$id)) return problem("Código incorrecto en el registro $number.");
            }
            $supplier??=$code;
            if ($supplier!==$code) return problem('El CSV mezcla proveedores.');
            $name=sanitize_text_field($row['Viator Product Name']);
            $label=sanitize_text_field($row['Product Option Name']);
            $flag=strtoupper($row['Supplier Api Enabled']);
            if ($name==='' || !in_array($flag,['TRUE','FALSE'],true)) return problem("Revisa el nombre y el estado API del registro $number.");
            $times=$row['Start Time']===''?[]:preg_split('/\s+/',$row['Start Time']);
            foreach ($times as $time) {
                if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$time)) return problem("Hora incorrecta en el registro $number.");
            }
            $key=$product.'/'.$option;
            $item=compact('product','option','name','label')+['api'=>$flag==='TRUE'];
            if (isset($items[$key])) {
                $previous=$items[$key];
                if (array_intersect_key($previous,$item)!==$item || (bool)$previous['times']!==(bool)$times) {
                    return problem("Datos contradictorios para $key.");
                }
                $times=array_merge($previous['times'],$times);
            }
            $times=array_values(array_unique($times));
            sort($times,SORT_STRING);
            $items[$key]=$item+['times'=>$times];
        }
        if (!$items) return problem('El archivo no contiene productos.');
        ksort($items);
        return compact('supplier','items');
    } finally {
        fclose($stream);
    }
}

function preview_key(): string {
    return 'tfc_viator_preview_'.get_current_user_id();
}

function stage(string $csv): array|\WP_Error {
    $data=parse_catalog($csv);
    if (is_wp_error($data)) return $data;
    $old=get_option(CATALOG,[]);
    if (!accepts_supplier($data['supplier']) || ($old && $old['supplier']!==$data['supplier'])) return problem('Este sitio ya tiene otro proveedor de Viator.');
    $preview=['data'=>$data,'revision'=>revision($old),'token'=>wp_generate_uuid4()];
    if (!set_transient(preview_key(),$preview,10*MINUTE_IN_SECONDS)) return problem('No se pudo preparar la vista previa.');
    return $preview;
}

function handle(array $input,array $file): array|bool|\WP_Error {
    global $wpdb;
    if (!can_manage() || !current_user_can('manage_options') || !is_string($input['nonce']??null)
        || !wp_verify_nonce($input['nonce'],'tfc-viator')) return problem('Se requiere una sesión de administrador válida.');
    if ($input['viator']==='preview') {
        if (($file['error']??null)!==UPLOAD_ERR_OK || !is_string($file['tmp_name']??null)
            || !is_uploaded_file($file['tmp_name'])) return problem('Selecciona el CSV original de Viator de hasta 1 MB.');
        return stage((string)file_get_contents($file['tmp_name'],false,null,0,LIMIT+1));
    }
    $draft=get_transient(preview_key());
    if ($input['viator']!=='confirm' || !$draft || $draft['token']!==($input['token']??null)) {
        return problem('La vista previa caducó o cambió. Vuelve a cargar el CSV.');
    }
    $lock='tfclab_'.md5(DB_NAME.'/'.$wpdb->prefix.'amir_bookings');
    if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,5)',$lock))!==1) return problem('Hay otra importación en curso.');
    try {
        wp_cache_delete(CATALOG,'options');
        wp_cache_delete(PROFILE,'options');
        wp_cache_delete('notoptions','options');
        $old=get_option(CATALOG,[]);
        if (!accepts_supplier($draft['data']['supplier'])) return problem('El proveedor no coincide con esta instalación.');
        if (revision($old)!==$draft['revision']) return problem('El catálogo cambió. Repite la vista previa.');
        if ($old!==$draft['data'] && !update_option(CATALOG,$draft['data'],false)) return problem('No se pudo guardar el catálogo.');
        delete_transient(preview_key());
        return true;
    } finally {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));
    }
}

// The catalog is site-specific. A removed start must never fall back to another departure.
function has_start(array $catalog,array $map): bool {
    return ($map['channel']??null)==='viator' && isset($map['supplier'],$map['start_time'])
        && $map['supplier']===($catalog['supplier']??null)
        && in_array($map['start_time'],$catalog['items'][$map['product'].'/'.$map['option']]['times']??[],true);
}

function departure(array $catalog,string $key): ?array {
    if (!$catalog || substr_count($key,'/')!==2) return null;
    [$product,$option,$time]=explode('/',$key);
    $map=compact('product','option')+[
        'channel'=>'viator','supplier'=>$catalog['supplier'],'start_time'=>$time,
    ];
    return has_start($catalog,$map)?$map:null;
}
