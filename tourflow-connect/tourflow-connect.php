<?php
/**
 * Plugin Name: TourFlow Connect · Laboratorio
 * Description: Pruebas privadas de reservas externas. Solo en entornos aislados.
 * Version: 0.20.0
 * Requires PHP: 8.1
 * Requires Plugins: amir-booking
 */
namespace TourFlowConnect;

use AmirBooking\Core\{AvailabilityEngine, BookingManager, PricingEngine, PendingExpiry};

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/inventory.php';
require_once __DIR__ . '/mappings.php';
require_once __DIR__ . '/events.php';
require_once __DIR__ . '/product-slots.php';
require_once __DIR__ . '/octo.php';
require_once __DIR__ . '/octo-bookings.php';
require_once __DIR__ . '/getyourguide.php';
require_once __DIR__ . '/gyg-reservations.php';
require_once __DIR__ . '/gyg-bookings.php';
require_once __DIR__ . '/gyg-notify.php';
require_once __DIR__ . '/connections.php';
require_once __DIR__ . '/viator.php';
require_once __DIR__ . '/viator-site.php';

function enabled(): bool {
    return in_array( wp_get_environment_type(), [ 'local', 'development', 'staging' ], true )
        && defined( 'TOURFLOW_CONNECT_LAB' ) && TOURFLOW_CONNECT_LAB === true
        && defined( 'AMIR_VERSION' ) && version_compare( AMIR_VERSION, '5.13.29', '>=' )
        && version_compare(get_option('amir_db_version','0'),'1.49.0','>=')
        && inventory_supported();
}

add_action( 'rest_api_init', static function () {
    if ( ! enabled() ) return;
    register_rest_route( 'tourflow-connect/v1', '/lab/(?P<operation>availability|hold|confirm|status|book|cancel)', [
        'methods' => 'POST',
        'permission_callback' => static fn() => enabled() && current_user_can( 'manage_options' ),
        'callback' => __NAMESPACE__ . '\\receive',
    ] );
} );

function failure( string $code, int $status = 409 ): \WP_Error {
    return new \WP_Error( $code, $code, [ 'status' => $status ] );
}

function receipt( string $ref, string $status, bool $replayed, ?string $created = null ): array {
    $result = [ 'booking_ref' => $ref, 'status' => $status, 'replayed' => $replayed ];
    if ( $status === 'pending' && $created ) {
        $deadline = strtotime( $created ) + PendingExpiry::expire_mins() * 60;
        $result['expires_in_seconds'] = max( 0, $deadline - current_time( 'timestamp' ) );
    }
    return $result;
}

function invalidate_month( int $tour, string $date ): void {
    delete_transient( sprintf( 'amir_avail_%d_%d_%d', $tour, substr($date,0,4), substr($date,5,2) ) );
}

// Expire only this lab's holds. The normal core sweep is throttled and can be late.
function expire_holds( string $table, string $condition ): bool {
    global $wpdb;
    $cutoff = gmdate( 'Y-m-d H:i:s', current_time('timestamp') - PendingExpiry::expire_mins() * 60 );
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT id, tour_id, tour_date, payment_gateway, hold_until_utc FROM {$table}
         WHERE status='pending' AND (
            (payment_gateway='tfc_lab' AND created_at <= %s AND payment_failed_at IS NULL)
            OR (payment_gateway IN ('tfc_gyg','tfc_octo') AND hold_until_utc <= %d)
         )",
        $cutoff, time()
    ) . ' AND ' . $condition );
    if ( $wpdb->last_error ) return false;
    foreach ( $rows as $row ) {
        $changed = $wpdb->update( $table, [ 'status' => 'payment_expired' ], [
            'id' => $row->id, 'status' => 'pending', 'payment_gateway'=>$row->payment_gateway, 'hold_until_utc'=>$row->hold_until_utc,
        ] );
        if ( false === $changed ) return false;
        if ( $changed ) invalidate_month( (int)$row->tour_id, $row->tour_date );
    }
    return true;
}

function execute_operation( \WP_REST_Request $request, array &$context, ?array $gyg = null, ?array $octo = null ) {
    global $wpdb;
    $op = $request->get_url_params()['operation'];
    $p = $request->get_json_params();
    if ( ! is_array( $p ) || ! is_string($p['channel'] ?? null) || !isset(CHANNELS[$p['channel']])
        || ($p['channel'] === 'octo' && $op !== 'availability' && !($octo && $op === 'hold')) ) {
        return failure( 'invalid_channel', 400 );
    }
    $by_reference = in_array( $op, [ 'cancel', 'confirm', 'status' ], true );
    $keys = $by_reference ? [ 'reference' ] : [ 'product', 'option' ];
    if ( $op === 'book' || $op === 'hold' ) $keys[] = 'reference';
    foreach ( $keys as $key ) {
        if ( ! is_string( $p[$key] ?? null ) || ! preg_match( '/^[a-zA-Z0-9._:-]{1,80}$/D', $p[$key] ) ) {
            return failure( 'invalid_' . $key, 400 );
        }
    }
    $channel = $p['channel'];
    if (!$by_reference && $channel==='viator' && array_key_exists('start_time',$p)) {
        if (!is_string($p['start_time']) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$p['start_time'])) {
            return failure('invalid_start_time',400);
        }
        $keys[]='start_time';
    }
    // Only the authenticated adapter supplies this argument, never the REST body.
    $gateway = $octo ? 'tfc_octo' : ($gyg ? 'tfc_gyg' : 'tfc_lab');
    $guard = $octo ?? $gyg;
    $ref = ($octo ? 'OCT-' : ($gyg ? 'GYG-' : 'LAB-')) . strtoupper( substr( hash( 'sha256', $channel . '/' . ( $p['reference'] ?? '' ) ), 0, 16 ) );
    if ($gyg && $by_reference) {
        $ref = $gyg['reservation'];
        if (!preg_match('/^GYG-[A-F0-9]{16}$/D',$ref)) return failure('unknown_reference');
    }
    $table = $wpdb->prefix . 'amir_bookings';
    if ( ! $by_reference ) {
        $day = $p['date'] ?? '';
        if ( ! is_string( $day ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $day )
            || ! checkdate( (int) substr($day,5,2), (int) substr($day,8), (int) substr($day,0,4) ) ) {
            return failure( 'invalid_date', 400 );
        }
        $party = [];
        foreach ( [ 'adults', 'children', 'babies' ] as $key ) {
            $n = array_key_exists( $key, $p ) ? $p[$key] : 0;
            if ( ! is_int( $n ) || $n < (int) ( $key === 'adults' ) || $n > 255 ) return failure( 'invalid_party', 400 );
            $party[$key] = $n;
        }
        $identity = [ $p['product'], $p['option'], $day, $party ];
        if (isset($p['start_time'])) $identity[]=$p['start_time'];
        if ($gyg) $identity[] = [$gyg['start'], $gyg['map']['schedule_id'], $gyg['activity'], $gyg['model'], $gyg['api_start']];
        if ($octo) $identity[] = $octo['digest'];
        $fingerprint = hash( 'sha256', wp_json_encode( $identity ) );
    }
    if ( $op === 'availability' && array_key_exists( 'observed_remaining', $p ) ) {
        $observed = $p['observed_remaining'];
        if ( ! is_int($observed) || $observed < 0 || $observed > 65535 ) return failure('invalid_observation',400);
        $keys[]='observed_remaining';
        $context['observed']=$observed;
    }
    if ( isset($p['reference']) ) $context['ref']=$ref;
    if ( ! $by_reference ) {
        $context['day']=$day;
        $context['party']=implode(',', $party);
    }
    if ( array_diff( array_keys($p), array_merge( ['channel'], $keys, $by_reference ? [] : ['date','adults','children','babies'] ) ) ) {
        return failure( 'unsupported_fields', 400 );
    }
    // Serialize lab requests per site before touching missing keys in InnoDB.
    // The booking rows are still locked against concurrent storefront writes.
    $lock = 'tfclab_' . md5( DB_NAME . '/' . $table );
    if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
        return failure( 'retry', 503 );
    }
    $committed = false;
    try {
        if ($channel==='viator' && in_array($op,['hold','book','confirm'],true)) {
            foreach ([Viator\PROFILE,Viator\CATALOG,'notoptions'] as $name) wp_cache_delete($name,'options');
            $siteMode=Viator\site_mode(get_option(Viator\PROFILE,[]),get_option(Viator\CATALOG,[]));
            if (!in_array($siteMode,['test','local'],true)) return failure('viator_review',403);
            if ($siteMode==='test' && !$by_reference && !isset($p['start_time'])) return failure('invalid_start_time',400);
        }
        $scope = $by_reference ? $wpdb->prepare( 'booking_ref=%s', $ref ) : $wpdb->prepare( 'tour_date BETWEEN DATE_SUB(%s, INTERVAL 2 DAY) AND DATE_ADD(%s, INTERVAL 2 DAY)', $day, $day );
        if ( ! expire_holds( $table, $scope ) ) return failure( 'retry', 503 );
        if ( false === $wpdb->query( 'START TRANSACTION' ) ) return failure( 'storage_error', 503 );
        $items = $by_reference ? [] : locked_inventory();
        if ($items === null) return failure('retry', 503);
        if ($gyg && !$by_reference) {
            // GYG retains its reference during changes. Lock the latest attempt
            // and allow a replacement only after confirmation or expiry.
            $last = $wpdb->get_row($wpdb->prepare(
                "SELECT booking_ref,status,gateway_charge_id FROM {$table}
                 WHERE payment_gateway='tfc_gyg' AND BINARY gateway_reference=%s
                 ORDER BY id DESC LIMIT 1 FOR UPDATE", $p['reference']
            ));
            if ($wpdb->last_error) return failure('retry',503);
            if ($last && $last->status === 'confirmed' && $last->gateway_charge_id === $fingerprint) {
                return failure('reference_conflict');
            }
            $ref = !$last || in_array($last->status,['confirmed','payment_expired'],true)
                ? 'GYG-'.strtoupper(bin2hex(random_bytes(8))) : $last->booking_ref;
            $context['ref'] = $ref;
        }
        $old = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$table} WHERE booking_ref=%s FOR UPDATE", $ref
        ) );
        if ( $wpdb->last_error ) return failure( 'retry', 503 );
        if ( $old ) {
            if ( $old->payment_gateway !== $gateway || $old->booking_source !== $channel || $old->gateway_reference !== $p['reference'] ) {
                return failure( 'reference_conflict' );
            }
            if ( ! $by_reference && $old->gateway_charge_id !== $fingerprint ) return failure( 'reference_conflict' );
            if ($gyg) {
                if ($old->status === 'confirmed') return failure('reference_conflict');
                $context['expires'] = (int)$old->hold_until_utc;
            }
            $tour = (int) $old->tour_id;
            $day = $old->tour_date;
            $context['day']=$day;
            $status = $old->status;
            if ( $status === 'pending' && current_time('timestamp') >= PendingExpiry::hold_deadline( $old ) ) {
                // A hold can cross its deadline while waiting on a database lock.
                $status = 'payment_expired';
            } elseif ( $op === 'confirm' && $status === 'pending' ) {
                $status = 'confirmed';
            } elseif ( $op === 'cancel' && in_array( $status, [ 'confirmed', 'pending' ], true ) && ! $old->checked_in_at ) {
                $status = 'cancelled_client';
            } elseif ( $op === 'confirm' && $status !== 'confirmed' ) {
                return failure( $status === 'payment_expired' ? 'hold_expired' : 'hold_not_active' );
            } elseif ( $op === 'cancel' && ! in_array( $status, [ 'cancelled_client', 'payment_expired' ], true ) ) {
                return failure( 'manual_review' );
            } elseif ( $op === 'book' && $status === 'pending' ) {
                return failure( 'confirm_required' );
            } else {
                return receipt( $ref, $status, $op !== 'status', $old->created_at );
            }
            $changes = [ 'status' => $status ];
            if ( $status === 'confirmed' ) $changes['confirmed_at'] = current_time('mysql');
            if ( 1 !== $wpdb->update( $table, $changes, [ 'id' => $old->id, 'status' => $old->status ] ) ) {
                return failure( 'retry', 503 );
            }
        } else {
            if ( $by_reference ) return failure( 'unknown_reference', 404 );
            $maps = array_values( array_filter( all_mappings(),
                static fn($m) => ($m['channel'] ?? null) === $channel && ($m['product'] ?? null) === $p['product']
                    && ($m['option'] ?? null) === $p['option']
                    && ($channel!=='viator' || ($m['start_time']??null)===($p['start_time']??null)) ) );
            if ( count($maps) !== 1 ) return failure( 'mapping_missing_or_ambiguous' );
            $map = $maps[0];
            $context['mapping']=mapping_key($map);
            $plan=slot_plan($map,$items,$day,$party,$guard,$context);
            if (is_wp_error($plan)) return $plan;
            [$tour,$slot,$t,$private,$fits,$ceiling,$selection,$used,$avail,$price]=$plan;
            if ( $op === 'availability' ) {
                if ( $private && ($observed ?? 0) > 1 ) return failure('invalid_observation',400);
                $remaining = $private ? (int)$fits : ( (int)$t->max_capacity > 0 ? max(0,(int)$t->max_capacity-(int)$used) : null );
                if (!$private && $ceiling < PHP_INT_MAX) $remaining = min($remaining ?? PHP_INT_MAX, $ceiling);
                if ( ! $avail->available ) $remaining = 0;
                $comparison = !isset($observed) || $remaining === null ? 'unknown' :
                    ($remaining === $observed ? 'match' : 'mismatch');
                return [ 'available' => $fits, 'schedule_id' => $slot, 'capacity_unit' => $private ? 'group' : 'person',
                    'remaining' => $remaining, 'comparison' => $comparison ];
            }
            if ( ! $fits ) return failure( 'sold_out' );
            $status = $op === 'hold' ? 'pending' : 'confirmed';
            $created = current_time('mysql');
            if ($selection !== null) $party['equipment_selection'] = $selection;
            if ($gyg) $party['hold_until_utc'] = $context['expires'] = time() + HOUR_IN_SECONDS;
            if ($octo) {
                $party['hold_until_utc'] = min($octo['start'],time()+60*$octo['minutes']);
                $party['total_mxn'] = $price->total_mxn;
                $party['customer_name'] = 'OCTO LAB';
                $party['customer_email'] = '';
                $party['special_requests'] = $octo['notes'];
            }
            $insert = $wpdb->insert( $table, $party + [
                'tour_id' => $tour, 'schedule_id' => $slot, 'tour_date' => $day, 'status' => $status,
                'booking_source' => $channel, 'booking_ref' => $ref, 'access_token' => BookingManager::generate_access_token(),
                'customer_name' => 'TourFlow LAB', 'customer_email' => 'test@example.invalid',
                'payment_gateway' => $gateway, 'gateway_reference' => $p['reference'], 'gateway_charge_id' => $fingerprint,
                'internal_notes' => 'LAB · ' . $channel . ' · ' . $p['reference'], 'created_at' => $created,
                'confirmed_at' => $status === 'confirmed' ? $created : null,
            ] );
            if ( ! $insert ) return failure( 'retry', 503 );
            if ($octo && !$wpdb->insert(Octo\table(),[
                'uuid'=>$p['reference'],'ref'=>$ref,'owner'=>TFC_OCTO_SUPPLIER,
                'snapshot'=>wp_json_encode($octo['snapshot']),'created'=>time(),'digest'=>$octo['digest'],
            ])) return failure('retry',503);
            if ($gyg && !$wpdb->insert(GYG\sales_table(), [
                'ref'=>$ref, 'product'=>$p['product'], 'starts'=>$gyg['start'],
                'activity'=>$gyg['activity'],
                'profile'=>$gyg['model'].'/'.($gyg['api_start']===$gyg['start'] ? 0 : $gyg['api_start']),
            ])) return failure('retry',503);
        }
        if ( false === $wpdb->query( 'COMMIT' ) ) return failure( 'retry', 503 );
        $committed = true;
        invalidate_month( $tour, $day );
        if ( $status === 'payment_expired' && $op === 'confirm' ) return failure( 'hold_expired' );
        return receipt( $ref, $status, false, $created ?? null );
    } finally {
        if ( ! $committed ) $wpdb->query( 'ROLLBACK' );
        $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
    }
}

// Caller holds the inventory lock and the transaction owning this allocation.
function slot_plan(array $map,array $items,string $day,array $party,?array $guard,array &$context) {
    global $wpdb;
    $table=$wpdb->prefix.'amir_bookings';
    if ( ! empty( $map['paused'] ) ) return failure( 'mapping_paused' );
    $tour = (int) ($map['tour_id'] ?? 0);
    $slot = (int) ($map['schedule_id'] ?? 0);
    if ($guard && $map !== $guard['map']) return failure('mapping_changed');
    $t = $wpdb->get_row( $wpdb->prepare(
        "SELECT t.*, s.time_start AS slot_start FROM {$wpdb->prefix}amir_tours t JOIN {$wpdb->prefix}amir_tour_schedules s ON s.tour_id=t.id
         WHERE t.id=%d AND s.id=%d AND t.status='active' AND s.active=1 FOR UPDATE", $tour, $slot
    ) );
    if ( $wpdb->last_error ) return failure( 'retry', 503 );
    if ( ! $t || $t->request_only || $t->custom_quote || $t->provider_id ) return failure( 'unsupported_tour' );
    if (($map['channel']??null)==='viator' && isset($map['start_time'])
        && ($t->slot_start!==$map['start_time'].':00' || !Viator\has_start(get_option(Viator\CATALOG,[]),$map))) {
        return failure('mapping_changed');
    }
    if ($guard && ($t->slot_start !== $guard['time'] || $t->price_model !== ($guard['model'] ?? 'percapita')
        || (int)$t->max_capacity < 1 || ($t->fixed_date && $day !== $t->fixed_date)
        || $guard['start'] <= time())) return failure('sold_out');
    $size = array_sum($party);
    if ($guard && ($size < $t->min_passengers || $size > $t->max_capacity)) {
        $context['limits'] = ['min'=>max(1,(int)$t->min_passengers), 'max'=>(int)$t->max_capacity];
        return failure('participant_limits');
    }
    if ( ( ! $t->allow_children && $party['children'] ) || ( ! $t->allow_babies && $party['babies'] ) ||
        $size < $t->min_passengers ) return failure( 'party_restricted' );
    $inventory = inventory_capacity($map, $items, $tour, $slot, $day, $size);
    if (is_wp_error($inventory)) return $inventory;
    [$ceiling, $selection] = $inventory;
    $used = $wpdb->get_var( $wpdb->prepare(
        "SELECT COALESCE(SUM(adults+children+babies),0) FROM {$table}
         WHERE tour_id=%d AND schedule_id=%d AND tour_date=%s AND status IN ('pending','confirmed','cancellation_requested') FOR UPDATE",
        $tour, $slot, $day
    ) );
    if ( $used === null || $wpdb->last_error ) return failure( 'retry', 503 );
    $avail = (new AvailabilityEngine())->check( $tour, $day, $slot );
    $private = $t->price_model === 'group';
    $fits = $size <= $ceiling && $avail->available && ( $private ? (int)$used === 0 :
        ( (int)$t->max_capacity === 0 || (int)$used + $size <= (int)$t->max_capacity ) );
    $price = (new PricingEngine())->quote( $tour, $slot, $day, ...array_values($party) );
    if ( ! $price->is_valid() ) return failure( 'no_rate' );
    return [$tour,$slot,$t,$private,$fits,$ceiling,$selection,$used,$avail,$price];
}
