<?php
namespace TourFlowConnect;

use TourFlow\Panel\ManagerPanel;

defined( 'ABSPATH' ) || exit;

const MAPS = 'tourflow_connect_lab_links';
const CHANNELS = [ 'viator' => 'Viator', 'getyourguide' => 'GetYourGuide', 'tripadvisor' => 'Tripadvisor', 'octo' => 'OCTO' ];

function can_manage(): bool {
    return enabled() && ( current_user_can('manage_amir_booking') || current_user_can('manage_options') );
}

add_filter( 'tourflow_manager_sections', static function ( $sections ) {
    if ( can_manage() ) {
        $sections['tf-monitor'] = [ 'label' => 'Monitor de canales', 'icon' => '◷', 'render' => __NAMESPACE__ . '\\monitor' ];
        $sections['tf-connect'] = [ 'label' => 'Canales', 'icon' => '⇄', 'render' => __NAMESPACE__ . '\\panel' ];
    }
    return $sections;
} );

function code_mappings(): array {
    return array_values( array_filter( (array) apply_filters('tourflow_connect_lab_mappings', []), 'is_array' ) );
}

function all_mappings(): array {
    return array_merge( code_mappings(), array_values( get_option( MAPS, [] ) ) );
}

function schedules(): array {
    global $wpdb;
    $rows = $wpdb->get_results(
        "SELECT s.id, s.tour_id, s.time_start, s.time_end, s.label_es, t.name_es
         FROM {$wpdb->prefix}amir_tour_schedules s JOIN {$wpdb->prefix}amir_tours t ON s.tour_id=t.id
         WHERE s.active=1 AND t.status='active' AND t.request_only=0 AND t.custom_quote=0
           AND COALESCE(t.provider_id,0)=0 ORDER BY t.name_es,s.time_start,s.id"
    );
    $result = [];
    foreach ( $rows ?? [] as $s ) {
        $result[$s->id] = [
            'tour_id' => (int)$s->tour_id, 'start' => $s->time_start,
            'label' => sprintf( '%s · %s–%s %s (#%d)', $s->name_es, substr($s->time_start,0,5),
                substr($s->time_end,0,5), $s->label_es, $s->id ),
        ];
    }
    return $result;
}

function revision( array $rows ): string {
    return hash( 'sha256', wp_json_encode( $rows ) );
}

function save_mapping( array $input ) {
    global $wpdb;
    if ( ! can_manage() || ! wp_verify_nonce( $input['nonce'] ?? '', 'tf-connect-edit' ) ) {
        return failure( 'forbidden', 403 );
    }
    $lock = 'tfclab_' . md5( DB_NAME . '/' . $wpdb->prefix . 'amir_bookings' );
    if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,5)', $lock ) ) ) {
        return failure('retry',503);
    }
    try {
        wp_cache_delete( MAPS, 'options' );
        wp_cache_delete( 'notoptions', 'options' );
        $rows = get_option( MAPS, [] );
        if ( ($input['revision'] ?? '') !== revision($rows) ) return failure('stale');
        $id = $input['id'] ?? '';
        if ( ! is_string($id) || ( $id !== '' && ! isset($rows[$id]) ) ) return failure('stale');
        $action = $input['action'] ?? '';
        if ( $action === 'delete' && $id !== '' ) {
            unset( $rows[$id] );
        } elseif ( $action === 'toggle' && $id !== '' ) {
            $rows[$id]['paused'] = ! $rows[$id]['paused'];
        } elseif ( $action === 'save' ) {
            foreach ( ['channel','product','option','slot'] as $field ) {
                if ( ! is_string($input[$field] ?? null) || ! preg_match('/^[a-zA-Z0-9._:-]{1,80}$/D',$input[$field]) ) {
                    return failure('invalid');
                }
            }
            $channel = $input['channel'];
            $product = $input['product'];
            $option = $input['option'];
            $slot = $input['slot'];
            $schedule = schedules()[$slot] ?? null;
            if ( ! isset(CHANNELS[$channel]) || ! $schedule ) return failure('invalid');
            $extra=[];
            $old=$rows[$id]??[];
            if (isset($old['start_time']) || array_key_exists('start_time',$input) || isset($input['supplier'])) {
                wp_cache_delete(Viator\CATALOG,'options');
                $catalog=get_option(Viator\CATALOG,[]);
                $extra=['start_time'=>$input['start_time']??null,'supplier'=>$input['supplier']??null];
                if (!Viator\has_start($catalog,compact('channel','product','option')+$extra)
                    || ($input['catalog_revision']??null)!==revision($catalog)
                    || $schedule['start']!==$extra['start_time'].':00') return failure('mapping_changed');
            } elseif ($channel==='viator' && (($old['channel']??'')!=='viator' || $old['product']!==$product || $old['option']!==$option)
                && isset(get_option(Viator\CATALOG,[])['items'][$product.'/'.$option])) {
                return failure('catalog_required');
            }
            $others = $rows;
            unset( $others[$id] );
            foreach ( array_merge( code_mappings(), array_values($others) ) as $row ) {
                if ( ($row['channel'] ?? null) === $channel && ($row['product'] ?? null) === $product
                    && ($row['option'] ?? null) === $option
                    && (!$extra || !isset($row['start_time']) || $row['start_time']===$extra['start_time']) ) return failure('duplicate');
            }
            $row = compact('channel','product','option') + $extra + [
                'tour_id' => $schedule['tour_id'], 'schedule_id' => (int)$slot,
                'requires_equipment' => ($input['equipment'] ?? '') !== 'none',
                'paused' => $rows[$id]['paused'] ?? false,
            ];
            $choice = $input['equipment'] ?? '';
            if (is_string($choice) && str_starts_with($choice, 'lot:')) {
                $binding = inventory_supported() ? inventory_binding(
                    \AmirBooking\Core\Equipment::catalog(), $schedule['tour_id'], substr($choice, 4)
                ) : null;
                if (!$binding) return failure('equipment_unverified');
                $row['inventory'] = $binding;
            }
            $rows[$id ?: wp_generate_uuid4()] = $row;
        } else {
            return failure('invalid');
        }
        if ( revision($rows) !== $input['revision'] && ! update_option(MAPS,$rows,false) ) return failure('storage',503);
        return true;
    } finally {
        $wpdb->get_var( $wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock) );
    }
}

function panel(): void {
    if ( ! can_manage() ) wp_die('Acceso restringido.');
    $url = ManagerPanel::url('tf-connect');
    $error = '';
    $preview=null;
    $viatorError='';
    $catalog=get_option(Viator\CATALOG,[]);
    $post=($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
    $siteError='';
    if ($post && isset($_POST['viator_site'])) {
        $result=Viator\save_profile(wp_unslash($_POST));
        if ($result===true) {
            wp_safe_redirect(add_query_arg('site_saved','1',$url).'#tfc-site',303);
            exit;
        }
        $siteError=$result->get_error_message();
    } elseif ($post && isset($_POST['viator'])) {
        $result=Viator\handle(wp_unslash($_POST),$_FILES['catalog']??[]);
        if ($result===true) {
            wp_safe_redirect(add_query_arg('catalog','saved',$url).'#tfc-viator',303);
            exit;
        }
        if (is_wp_error($result)) $viatorError=$result->get_error_message();
        else $preview=$result;
    } elseif ($post) {
        $input = wp_unslash($_POST);
        $result = isset($input['resume_gyg']) ? GYG\resume_notification($input) : save_mapping($input);
        if ( ! is_wp_error($result) ) {
            $target=add_query_arg('saved','1',$url);
            if (isset($input['start_time'])) $target=add_query_arg('linked','1',$target).'#tfc-viator';
            wp_safe_redirect($target,303);
            exit;
        }
        $error = [
            'equipment_unverified' => 'Elige un lote de esta actividad. Si tiene alternativas, indica cuál se vende.',
            'duplicate' => 'Ya existe un vínculo para esa opción y hora o un vínculo sin hora.',
            'mapping_changed' => 'El catálogo o la hora local cambió. Vuelve a elegir la salida en Viator.',
            'catalog_required' => 'Selecciona la salida en el catálogo de Viator. Si falta la hora, revisa el CSV.',
            'stale' => 'Otra persona modificó la lista. Revisa los cambios antes de guardar.',
            'invalid' => 'Revisa los códigos y selecciona un horario activo.',
            'forbidden' => 'Sesión caducada. Recarga la página.',
        ][$result->get_error_code()] ?? 'No se pudo guardar. Inténtalo de nuevo.';
    }
    $rows = get_option(MAPS,[]);
    $slots = schedules();
    $code = code_mappings();
    $edit = sanitize_key( (string) ($_GET['edit'] ?? '') );
    $editing = $rows[$edit] ?? [];
    $selectedKey=is_string($_GET['departure']??null)?wp_unslash($_GET['departure']):'';
    $departure=Viator\departure($catalog,$selectedKey);
    if ($editing && isset($editing['start_time'])) $departure=$editing;
    if ($departure && $editing && ($editing['channel']!=='viator'
        || $editing['product']!==$departure['product'] || $editing['option']!==$departure['option'])) $departure=null;
    $fields = static function (string $id) use ($rows) {
        echo '<input type="hidden" name="nonce" value="'.esc_attr(wp_create_nonce('tf-connect-edit')).'">';
        echo '<input type="hidden" name="revision" value="'.esc_attr(revision($rows)).'">';
        echo '<input type="hidden" name="id" value="'.esc_attr($id).'">';
    };
    require __DIR__.'/panel.php';
}
