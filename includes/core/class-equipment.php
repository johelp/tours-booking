<?php
namespace AmirBooking\Core;
defined('ABSPATH') || exit;

/** Shared equipment. Intervals use site-local wall time, end exclusive. */
final class Equipment {
    public const KEY = 'tourflow_equipment_v1';

    public static function catalog(): array {
        return get_option(self::KEY, []);
    }

    public static function linked(int $tour): bool {
        foreach (self::catalog() as $item) {
            if (in_array($tour, $item['tours'], true)) return true;
        }
        return false;
    }

    private static function interval(string $day, ?string $start, ?string $end, int $buffer): ?array {
        if (!$start || !$end || $start === $end) return null;
        $a = strtotime("$day $start UTC");
        $b = strtotime("$day $end UTC");
        if (!$a || !$b) return null;
        return [$a, $b + ($b < $a ? DAY_IN_SECONDS : 0) + $buffer * 60];
    }

    // A long rental can overlap several consecutive trips. Count the peak, not their sum.
    public static function peak(array $rows, int $start, int $end): int {
        $changes = [];
        foreach ($rows as $row) {
            $a = max($start, $row['start']);
            $b = min($end, $row['end']);
            if ($a >= $b) continue;
            $changes[$a] = ($changes[$a] ?? 0) + $row['units'];
            $changes[$b] = ($changes[$b] ?? 0) - $row['units'];
        }
        ksort($changes, SORT_NUMERIC);
        $used = $peak = 0;
        foreach ($changes as $delta) {
            $used += $delta;
            $peak = max($peak, $used);
        }
        return $peak;
    }

    public static function usage(array $item, string $day, int $exclude = 0): ?array {
        global $wpdb;
        $rows = $item['blocks'];
        if (!$item['tours']) return $rows;
        $ids = implode(',', array_map('intval', $item['tours']));
        // Trips last under 24 hours with at most 12 hours of turnaround.
        $sql = $wpdb->prepare(
            "SELECT b.tour_date, b.booking_ref, b.adults+b.children+b.babies AS pax,
                    s.time_start, s.time_end
             FROM {$wpdb->prefix}amir_bookings b
             LEFT JOIN {$wpdb->prefix}amir_tour_schedules s ON s.id=b.schedule_id AND s.tour_id=b.tour_id
             WHERE b.tour_id IN ($ids) AND b.id <> %d AND b.status IN ('awaiting_payment','pending','confirmed','cancellation_requested')
             AND b.tour_date BETWEEN DATE_SUB(%s, INTERVAL 2 DAY) AND DATE_ADD(%s, INTERVAL 2 DAY)",
            $exclude, $day, $day
        );
        $bookings = $wpdb->get_results($sql);
        if ($wpdb->last_error || !is_array($bookings)) return null;
        foreach ($bookings as $b) {
            $interval = self::interval($b->tour_date, $b->time_start, $b->time_end, $item['buffer']);
            if (!$interval) return null;
            $rows[] = [
                'start'=>$interval[0], 'end'=>$interval[1], 'label'=>$b->booking_ref,
                'units'=>max(1, (int)ceil($b->pax / $item['seats'])),
            ];
        }
        return $rows;
    }

    /** Call with lock=true inside the booking transaction before reading slot capacity. */
    public static function limit(int $tour, string $day, int $slot, bool $lock = false, int $exclude = 0): int {
        global $wpdb;
        if ($lock) {
            // First read after START TRANSACTION must be locking. A prior get_option()
            // can establish a repeatable-read snapshot before a competing sale commits.
            // Different tours can have no bookings yet. Lock the shared catalogue first.
            $raw = $wpdb->get_var($wpdb->prepare(
                "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s FOR UPDATE", self::KEY
            ));
            if ($wpdb->last_error) return 0;
            if ($raw === null) return PHP_INT_MAX;
            if (!is_array($items = maybe_unserialize($raw))) return 0;
        } else {
            $items = self::catalog();
        }
        $limit = PHP_INT_MAX;
        foreach ($items as $item) {
            if (!in_array($tour, $item['tours'], true)) continue;
            $s = $wpdb->get_row($wpdb->prepare(
                "SELECT time_start,time_end FROM {$wpdb->prefix}amir_tour_schedules WHERE tour_id=%d AND id=%d AND active=1",
                $tour, $slot
            ));
            if (!$s || !($range = self::interval($day, $s->time_start, $s->time_end, $item['buffer']))) return 0;
            [$start, $end] = $range;
            if (($item['from'] && $day < $item['from']) ||
                ($item['until'] && gmdate('Y-m-d', $end-1) > $item['until'])) return 0;
            $rows = self::usage($item, $day, $exclude);
            if ($rows === null) return 0;
            $free = max(0, $item['stock'] - self::peak($rows, $start, $end));
            $limit = min($limit, $free * $item['seats']);
        }
        return $limit;
    }
}
