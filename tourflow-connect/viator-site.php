<?php
namespace TourFlowConnect\Viator;

use function TourFlowConnect\{can_manage,revision,inventory_transactional};
defined('ABSPATH') || exit;

const PROFILE='tfc_viator_site';

function site_identity(): array {
    return ['site'=>untrailingslashit(get_option('home')), 'blog'=>get_current_blog_id(),
        'zone'=>wp_timezone_string(), 'environment'=>wp_get_environment_type()];
}

// Local CLI fixtures use the original lab until a profile is set. Staging always requires approval.
function site_mode(array $profile,array $catalog): string {
    if (!$profile) return PHP_SAPI==='cli' && getenv('TF_TEST_DISPOSABLE')==='yes' && wp_get_environment_type()==='local'?'local':'review';
    if (($profile['identity']??null)!==site_identity()
        || ($catalog && $profile['supplier']!==$catalog['supplier']) || (!$catalog && $profile['mode']==='test')) return 'changed';
    return ($profile['mode']??'')==='test'?'test':'review';
}

function site_form_key(array $profile,array $catalog): string {
    return revision([$profile,$catalog['supplier']??'',site_identity()]);
}

function save_profile(array $input) {
    global $wpdb;
    if (!can_manage() || !current_user_can('manage_options') || !is_string($input['nonce']??null)
        || !wp_verify_nonce($input['nonce'],'tfc-viator-site')) return problem('Se requiere una sesión de administrador válida.');
    $mode=$input['mode']??'';
    $supplier=$input['supplier']??null;
    if (!in_array($mode,['review','test'],true) || !is_string($supplier)
        || !preg_match('/^[a-zA-Z0-9._:-]{1,80}$/D',$supplier)) return problem('Revisa el proveedor y el modo.');
    $lock='tfclab_'.md5(DB_NAME.'/'.$wpdb->prefix.'amir_bookings');
    if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,5)',$lock))!==1) return problem('Hay otra operación en curso.');
    try {
        foreach ([PROFILE,CATALOG,'home','timezone_string','gmt_offset'] as $name) wp_cache_delete($name,'options');
        wp_cache_delete('notoptions','options');
        wp_cache_delete('alloptions','options');
        $profile=get_option(PROFILE,[]);
        $catalog=get_option(CATALOG,[]);
        if (($input['revision']??null)!==site_form_key($profile,$catalog)) return problem('La configuración cambió. Recarga el panel.');
        if (($catalog && $catalog['supplier']!==$supplier) || ($profile && $profile['supplier']!==$supplier)) {
            return problem('El proveedor no coincide con esta instalación.');
        }
        if ($mode==='test' && (!$catalog || !inventory_transactional()
            || !in_array(wp_timezone_string(),timezone_identifiers_list(),true)
            || wp_parse_url(get_option('home'),PHP_URL_SCHEME)!=='https'
            || ($input['verified']??'')!=='yes')) {
            return problem('Para reservar en pruebas confirma el aislamiento, importa el catálogo y comprueba HTTPS, zona geográfica e InnoDB.');
        }
        $next=compact('mode','supplier')+['identity'=>site_identity()];
        if ($next!==$profile && !update_option(PROFILE,$next,false)) return problem('No se pudo guardar el perfil.');
        return true;
    } finally {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));
    }
}

function accepts_supplier(string $supplier): bool {
    $profile=get_option(PROFILE,[]);
    return !$profile || $profile['supplier']===$supplier;
}
