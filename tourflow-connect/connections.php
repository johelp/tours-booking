<?php
namespace TourFlowConnect;
defined('ABSPATH') || exit;

// One short-lived incident per channel. Never store payloads, headers, IDs or free text.
const INCIDENTS = [
    'auth'=>'Revisa HTTPS y las credenciales de prueba.',
    'product'=>'Comprueba el código de producto y sus vínculos.',
    'capacity'=>'Revisa plazas y material antes de repetir la reserva.',
    'limit'=>'Espera antes de reintentar. Se alcanzó el límite de peticiones.',
    'system'=>'Revisa el inventario y los registros del servidor.',
    'request'=>'Revisa los datos de la solicitud y el estado de la reserva.',
];
add_filter('rest_request_after_callbacks', __NAMESPACE__ . '\\record_incident', 10, 3);

function record_incident($response, $handler, $request) {
    if (!preg_match('~^/tourflow-(gyg/1|octo/v1)/([a-z-]+)(?:/[a-zA-Z0-9._:-]+)?(?:/(confirm|extend|cancel))?/?$~iD', $request->get_route(), $match)
        || !enabled()) return $response;
    $key='tfc_incident_'.(strtolower($match[1])==='gyg/1'?'gyg':'octo');
    $operation=strtolower($match[3]??$match[2]);
    if (!in_array($operation,['supplier','products','availability','bookings','confirm','extend','cancel',
        'get-availabilities','reserve','cancel-reservation','book','cancel-booking'],true)) return $response;
    if ($operation==='bookings') $operation=match ($request->get_method()) {
        'GET'=>'consulta', 'PATCH'=>'modificación', default=>'reserva',
    };
    $result=is_wp_error($response)?rest_convert_error_to_response($response):rest_ensure_response($response);
    $status=$result->get_status();
    $body=(array)$result->get_data();
    $error=$body['errorCode']??$body['error']??null;
    $last=get_transient($key);
    if ($status<400 && !$error) {
        if (($last['operation']??null)===$operation) delete_transient($key);
        return $response;
    }
    $reason=match (true) {
        $status===401 || $status===403 || $error==='AUTHORIZATION_FAILURE'=>'auth',
        $status===429=>'limit',
        in_array($error,['INVALID_PRODUCT','INVALID_PRODUCT_ID','INVALID_OPTION_ID'],true)=>'product',
        in_array($error,['NO_AVAILABILITY','INVALID_AVAILABILITY_ID'],true)=>'capacity',
        $status>=500 || $error==='INTERNAL_SYSTEM_FAILURE'=>'system',
        default=>'request',
    };
    $time=time();
    if (($last['operation']??null)!==$operation || ($last['reason']??null)!==$reason || $time-$last['time']>=60) {
        set_transient($key,compact('reason','operation','time'),DAY_IN_SECONDS);
    }
    return $response;
}

function connection_report(string $channel): array {
    $gyg=$channel==='gyg';
    $prefix=$gyg?'TFC_GYG_':'TFC_OCTO_';
    $test=defined($prefix.'TEST') && constant($prefix.'TEST')===true;
    $products=defined($prefix.'PRODUCTS')?constant($prefix.'PRODUCTS'):[];
    if (!is_array($products)) $products=[];
    $mode=$gyg?(GYG\bookings_enabled()?'Reservas':(GYG\holds_enabled()?'Retenciones':'Solo lectura'))
        :(Octo\writes_enabled()?'Reservas':'Solo lectura');
    $issues=[];
    $valid=0;
    $total=count($products);
    if (!$test) return ['mode'=>'Desactivado','valid'=>0,'total'=>$total,'issues'=>[]];
    if ($gyg) {
        if (!GYG\credentials_configured()) $issues[]='Configura usuario y contraseña de entrada.';
        if (GYG\notify_enabled()) {
            $next=wp_next_scheduled(GYG\NOTIFY_HOOK);
            if (!$next || $next<time()-600) $issues[]='Revisa WP-Cron para los avisos de cupo.';
            if (!GYG\notify_destination()) $issues[]='Configura el destino y las credenciales de salida.';
            if (get_option(GYG\NOTIFY_PAUSE,0)>time()) $issues[]='Envío de cupos en pausa.';
        }
    } elseif (!Octo\active()) $issues[]='Verifica proveedor, token de 32 caracteres como mínimo y productos.';
    if (!$total) $issues[]='Autoriza al menos un producto.';
    foreach ($products as $id) {
        if (!is_string($id) || $id==='') {
            $issues[]='Corrige la lista de productos.';
            continue;
        }
        $slots=product_slots($gyg?'getyourguide':'octo',$id);
        if (is_array($slots)) ++$valid;
        else $issues[]="$id · Revisa vínculo, horario, tarifa y material.";
        if ($gyg && GYG\notify_enabled() && !empty(get_option(GYG\notify_key($id),[])['blocked'])) {
            $issues[]="$id · Avisos bloqueados. Revisa la sección de cupo.";
        }
    }
    return compact('mode','valid','total','issues');
}
