<?php
namespace TourFlowConnect;

use AmirBooking\Core\Equipment;

defined('ABSPATH') || exit;

function inventory_supported(): bool {
    return class_exists(Equipment::class) && method_exists(Equipment::class, 'choices')
        && version_compare(get_option('amir_db_version', '0'), '1.48.0', '>=');
}

function inventory_transactional(): bool {
    global $wpdb;
    return 2 === (int)$wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (%s,%s) AND ENGINE='InnoDB'",
        $wpdb->options, $wpdb->prefix.'amir_bookings'
    ));
}

// First locking read, before any snapshot can be taken. Same mutex as the storefront.
function locked_inventory(): ?array {
    global $wpdb;
    if (!class_exists(Equipment::class)) return [];
    $raw = $wpdb->get_var($wpdb->prepare(
        "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s FOR UPDATE", Equipment::KEY
    ));
    if ($wpdb->last_error) return null;
    $items = $raw === null ? [] : maybe_unserialize($raw);
    return is_array($items) ? $items : null;
}

// A mandatory lot is sufficient only if there are no alternatives to choose from.
function inventory_binding(array $items, int $tour, string $lot): ?array {
    $variants = $required = [];
    foreach ($items as $id => $item) {
        if (!in_array($tour, $item['tours'], true)) continue;
        if (($item['id'] ?? '') !== $id || (int)$item['seats'] < 1) return null;
        if (!empty($item['variant'])) $variants[$id] = (int)$item['seats'];
        else $required[$id] = (int)$item['seats'];
    }
    if (!isset(($variants ?: $required)[$lot])) return null;
    ksort($required);
    return ['lot'=>$lot, 'seats'=>(int)$items[$lot]['seats'], 'variant'=>(bool)$variants, 'required'=>$required];
}

/** Return the absolute passenger ceiling and the exact variant allocation for this party. */
function inventory_capacity(array $map, array $items, int $tour, int $slot, string $day, int $size) {
    $binding = $map['inventory'] ?? null;
    if ($binding === null) {
        if (($map['requires_equipment'] ?? true) !== false) return failure('equipment_unverified');
        foreach ($items as $item) {
            if (in_array($tour, $item['tours'], true)) return failure('equipment_unverified');
        }
        if (class_exists(Equipment::class) && Equipment::linked($tour)) return failure('equipment_unverified');
        return [PHP_INT_MAX, null];
    }
    if (!inventory_supported() || !inventory_transactional() || !is_array($binding) || !is_string($binding['lot'] ?? null)
        || inventory_binding($items, $tour, $binding['lot']) !== $binding) {
        return failure('equipment_unverified');
    }
    $limit = Equipment::limit($tour, $day, $slot, true);
    if (!$binding['variant']) return [$limit, null];

    // Limit this external option to its own lot, even when other boats are free.
    global $wpdb;
    $schedule = $wpdb->get_row($wpdb->prepare(
        "SELECT time_start,time_end FROM {$wpdb->prefix}amir_tour_schedules WHERE tour_id=%d AND id=%d AND active=1",
        $tour, $slot
    ));
    if (!$schedule) return failure('unsupported_tour');
    $lot = $binding['lot'];
    $free = Equipment::balance($items[$lot], $day, $schedule, Equipment::usage($items[$lot], $day));
    $limit = min($limit, max(0, $free ?? 0) * $binding['seats']);
    if ($size > $limit) return [$limit, null];
    $request = [$lot => (int)ceil($size / $binding['seats'])];
    $allocated = Equipment::limit($tour, $day, $slot, true, 0, $size, $request, $selection);
    if ($allocated < $size || !$selection) return failure('equipment_unverified');
    return [$limit, wp_json_encode($selection)];
}
