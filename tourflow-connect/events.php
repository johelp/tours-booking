<?php
namespace TourFlowConnect;

defined( 'ABSPATH' ) || exit;

const OPERATIONS = [
    'availability'=>'Cupo', 'hold'=>'Retención', 'confirm'=>'Confirmación',
    'status'=>'Consulta', 'book'=>'Reserva', 'cancel'=>'Cancelación',
];

function events_table(): string {
    global $wpdb;
    return $wpdb->prefix . 'tfc_lab_events';
}

function prepare_events(): bool {
    global $wpdb;
    if ( ! enabled() ) return false;
    $table = events_table();
    if ( get_option('tfc_lab_events_version') === '1' &&
        $table === $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table))) ) return true;
    $charset = $wpdb->get_charset_collate();
    $ok = $wpdb->query("CREATE TABLE IF NOT EXISTS {$table} (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        happened bigint unsigned NOT NULL,
        channel varchar(20) NOT NULL,
        operation varchar(20) NOT NULL,
        result varchar(50) NOT NULL,
        http_status smallint unsigned NOT NULL,
        replayed tinyint unsigned NOT NULL,
        booking_ref varchar(20) NOT NULL,
        mapping_key char(64) NOT NULL,
        service_date date DEFAULT NULL,
        party varchar(16) NOT NULL,
        unit varchar(8) NOT NULL,
        remaining int unsigned DEFAULT NULL,
        observed int unsigned DEFAULT NULL,
        PRIMARY KEY (id), KEY event_time (happened), KEY channel_time (channel,happened)
    ) ENGINE=InnoDB {$charset}");
    if ( false === $ok ) return false;
    update_option('tfc_lab_events_version','1',false);
    return true;
}

function mapping_key( array $row ): string {
    return hash('sha256',wp_json_encode([
        $row['channel'] ?? '', $row['product'] ?? '', $row['option'] ?? '',
        (int)($row['tour_id'] ?? 0), (int)($row['schedule_id'] ?? 0),
        ...(isset($row['start_time']) ? [$row['supplier']??'', $row['start_time']] : []),
        ...(isset($row['inventory']) ? [$row['inventory']] : []),
    ]));
}

// Never retain external references, request bodies, request headers or customer data.
function record_event( string $operation, string $channel, $response, array $context ): void {
    global $wpdb;
    if ( ! isset(CHANNELS[$channel], OPERATIONS[$operation]) || ! prepare_events() ) return;
    $error = is_wp_error($response);
    $code = $error ? $response->get_error_code() : ($response['status'] ?? (!empty($response['available']) ? 'available' : 'unavailable'));
    if ( ! $error && ($response['comparison'] ?? '') === 'mismatch' ) $code='mismatch';
    $table = events_table();
    $written = $wpdb->insert($table,[
        'happened'=>time(), 'channel'=>$channel, 'operation'=>$operation, 'result'=>$code,
        'http_status'=>$error ? ($response->get_error_data()['status'] ?? 500) : 200,
        'replayed'=>(int)(!$error && !empty($response['replayed'])),
        'booking_ref'=>$context['ref'] ?? '', 'mapping_key'=>$context['mapping'] ?? '',
        'service_date'=>$context['day'] ?? null, 'party'=>$context['party'] ?? '',
        'unit'=>$error ? '' : ($response['capacity_unit'] ?? ''),
        'remaining'=>$error ? null : ($response['remaining'] ?? null),
        'observed'=>$context['observed'] ?? null,
    ]);
    if ( ! $written ) return;
    $id=(int)$wpdb->insert_id;
    $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE happened < %d OR id <= %d",
        time()-30*DAY_IN_SECONDS, max(0,$id-2000)));
}

function receive( \WP_REST_Request $request ) {
    $context=[];
    $response = execute_operation($request,$context);
    $channel = $request->get_json_params()['channel'] ?? '';
    if ( is_string($channel) ) {
        // Monitoring must never change a committed booking response.
        try {
            record_event($request->get_url_params()['operation'],$channel,$response,$context);
        } catch (\Throwable $e) {
            error_log('TourFlow Connect: no se pudo registrar la operación de laboratorio.');
        }
    }
    return $response;
}

function event_list( string $channel = '', bool $issues = false ): array {
    global $wpdb;
    if ( ! can_manage() || ! prepare_events() ) return [];
    $table=events_table();
    $where=$wpdb->prepare('happened >= %d',time()-30*DAY_IN_SECONDS);
    if ( isset(CHANNELS[$channel]) ) $where.=$wpdb->prepare(' AND channel=%s',$channel);
    if ($issues) $where.=" AND (http_status>=400 OR result='mismatch')";
    return $wpdb->get_results("SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT 40",ARRAY_A) ?? [];
}

function monitor_summary(): array {
    global $wpdb;
    if ( ! can_manage() || ! prepare_events() ) return [];
    $table=events_table();
    $summary=array_fill_keys(array_keys(CHANNELS),[
        'last'=>null,'last_success'=>null,'issues'=>0,'replays'=>0,'received'=>0,'pending'=>0,'confirmed'=>0,
    ]);
    $stats=$wpdb->get_results($wpdb->prepare(
        "SELECT channel, MAX(happened) AS last_seen, MAX(IF(http_status=200,happened,NULL)) AS last_success,
         SUM(http_status>=400 OR result='mismatch') AS issues, SUM(replayed) AS replays,
         SUM(operation IN ('book','confirm') AND result='confirmed' AND replayed=0) AS received
         FROM {$table} WHERE happened >= %d GROUP BY channel",time()-DAY_IN_SECONDS));
    foreach ( $stats ?? [] as $row ) {
        if ( ! isset($summary[$row->channel]) ) continue;
        $summary[$row->channel]['last']=(int)$row->last_seen;
        foreach ( ['last_success','issues','replays','received'] as $key ) $summary[$row->channel][$key]=(int)$row->$key;
    }
    $counts=$wpdb->get_results($wpdb->prepare(
        "SELECT booking_source, status, COUNT(*) AS n FROM {$wpdb->prefix}amir_bookings
         WHERE payment_gateway='tfc_lab' AND status IN ('pending','confirmed') AND tour_date >= %s
         AND (status='confirmed' OR created_at > %s)
         GROUP BY booking_source,status",current_time('Y-m-d'),
         gmdate('Y-m-d H:i:s',current_time('timestamp') - \AmirBooking\Core\PendingExpiry::expire_mins()*60)));
    foreach ( $counts ?? [] as $row ) {
        if ( isset($summary[$row->booking_source]) ) $summary[$row->booking_source][$row->status]=(int)$row->n;
    }
    return $summary;
}

function links_by_key(): array {
    $out=[];
    foreach ( all_mappings() as $row ) {
        if ( isset($row['product'],$row['option'],$row['channel'],CHANNELS[$row['channel']]) ) {
            $out[mapping_key($row)]=$row;
        }
    }
    return $out;
}

function check_link(array $input) {
    if ( !can_manage() || !wp_verify_nonce($input['nonce']??'','tfc-probe') ) return failure('forbidden',403);
    $map = links_by_key()[(string)($input['link']??'')] ?? null;
    if ( !$map ) return failure('mapping_changed');
    $payload = array_intersect_key($map,array_flip(['channel','product','option','start_time']));
    $payload['date']=$input['date']??'';
    foreach ( ['adults','children','babies','observed_remaining'] as $name ) {
        $v=$input[$name]??'';
        if ( $v==='' && $name==='observed_remaining' ) continue;
        if ( !is_string($v) || !preg_match('/^[0-9]{1,5}$/D',$v) ) return failure('invalid_quantity',400);
        $payload[$name]=(int)$v;
    }
    // Managers may only run a local read probe. Never dispatch a caller-selected operation.
    $r = new \WP_REST_Request('POST','/tourflow-connect/v1/lab/availability');
    $r->set_url_params(['operation'=>'availability']);
    $r->set_header('Content-Type','application/json');
    $r->set_body(wp_json_encode($payload));
    return receive($r);
}

function event_label(string $result): string {
    return [
        'confirmed'=>'Confirmada','cancelled_client'=>'Cancelada','pending'=>'En espera',
        'payment_expired'=>'Caducada','hold_expired'=>'Retención vencida','hold_not_active'=>'Retención inactiva',
        'mapping_missing_or_ambiguous'=>'Falta el vínculo o está duplicado','mapping_paused'=>'Vínculo en pausa',
        'equipment_unverified'=>'Material sin verificar','no_rate'=>'Sin tarifa válida','party_restricted'=>'Grupo no admitido',
        'available'=>'Grupo admitido','unavailable'=>'Grupo sin cupo','mismatch'=>'Diferencia de cupo',
        'sold_out'=>'Sin cupo para el grupo','invalid_observation'=>'Cupo observado no válido para esta modalidad',
        'invalid_date'=>'Fecha no válida','invalid_party'=>'Revisa las cantidades de participantes',
        'invalid_quantity'=>'Cantidad inválida','unknown_reference'=>'Referencia desconocida',
        'unsupported_tour'=>'Actividad u horario no disponible','reference_conflict'=>'Referencia en conflicto',
        'viator_review'=>'Revisa el perfil de Viator antes de reservar.','invalid_start_time'=>'Selecciona una hora de Viator.',
        'mapping_changed'=>'El vínculo cambió. Vuelve a seleccionarlo.','retry'=>'Servicio ocupado. Reintenta más tarde.',
        'forbidden'=>'Acceso denegado o sesión caducada.','manual_review'=>'Revisar manualmente',
    ][$result] ?? $result;
}

function monitor(): void {
    if ( !can_manage() ) wp_die('Acceso restringido.');
    $url=\TourFlow\Panel\ManagerPanel::url('tf-monitor');
    $selected=sanitize_key($_GET['channel']??'');
    $issues=!empty($_GET['issues']);
    $form=[];
    $response=null;
    if ( ($_SERVER['REQUEST_METHOD']??'')==='POST' ) {
        $form=array_filter(wp_unslash($_POST),'is_string');
        $response=check_link($form);
    }
    $links=links_by_key();
    $slots=schedules();
    $summary=monitor_summary();
    $events=event_list($selected,$issues);
    $health=sandbox_checks();
    require __DIR__.'/monitor.php';
}

function sandbox_checks(): array {
    global $wpdb;
    $table=$wpdb->prefix.'amir_bookings';
    $engine=$wpdb->get_var($wpdb->prepare(
        'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$table));
    return [
        'Laboratorio habilitado'=>enabled(),
        'Inventario compartido con bloqueo transaccional'=>inventory_supported() && inventory_transactional(),
        'Reservas con InnoDB'=>$engine==='InnoDB',
        'Registro disponible'=>events_table()===$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like(events_table()))),
        'URL del sitio con HTTPS'=>wp_parse_url(home_url(),PHP_URL_SCHEME)==='https',
        'Algún vínculo configurado'=>count(all_mappings())>0,
    ];
}

add_action('admin_menu', static function () {
    add_management_page('TourFlow Connect', 'TourFlow Connect', 'manage_options',
        'tourflow-connect', __NAMESPACE__ . '\\diagnostics');
});

// Read-only even on production and before activation of the laboratory.
function diagnostics(): void {
    if (!current_user_can('manage_options')) wp_die('Acceso restringido.');
    $environment = wp_get_environment_type();
    $checks = [
        'Entorno permitido · '.$environment => in_array($environment, ['local','development','staging'], true),
        'TOURFLOW_CONNECT_LAB activado' => defined('TOURFLOW_CONNECT_LAB') && TOURFLOW_CONNECT_LAB === true,
        'TourFlow 5.13.28 o posterior para el panel' => defined('AMIR_VERSION') && version_compare(AMIR_VERSION,'5.13.28','>='),
        'Esquema de datos 1.48.0 o posterior' => version_compare(get_option('amir_db_version','0'),'1.48.0','>='),
    ] + sandbox_checks();
    echo '<div class="wrap"><h1>TourFlow Connect · Diagnóstico</h1>';
    echo '<p>Solo pruebas locales. Ningún marketplace conectado. Comprueba por separado que estén desactivados los correos, pagos y envíos externos.</p>';
    echo '<table class="widefat striped"><thead><tr><th>Comprobación</th><th>Estado</th></tr></thead><tbody>';
    foreach ($checks as $label=>$ok) {
        echo '<tr><th scope="row">'.esc_html($label).'</th><td>'.($ok?'Correcto':'Revisar').'</td></tr>';
    }
    echo '</tbody></table><p>El registro se crea al abrir el monitor o procesar la primera operación del laboratorio. Configura los vínculos en /gestor → Canales.</p></div>';
}
