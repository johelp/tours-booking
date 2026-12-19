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
        if (class_exists(\TourFlow\Panel\TeamSection::class) && \TourFlow\Panel\TeamSection::ratio($tour)>0) return true;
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
        // Once issued, physical custody replaces the reservation, even after cancellation.
        $now = current_time('timestamp');
        foreach ($item['loans'] ?? [] as $loan) {
            if ($loan['out']) {
                $rows[] = [
                    'start'=>$loan['start'], 'end'=>$now >= $loan['due'] ? PHP_INT_MAX : $loan['end'],
                    'units'=>$loan['out'], 'label'=>$loan['label'].' · '.($now >= $loan['due'] ? 'Retraso' : 'Entregado'),
                ];
            }
            foreach ($loan['returns'] as $entry) {
                $rows[] = ['start'=>$loan['start'],'end'=>$entry['end'],'units'=>$entry['units'],
                    'label'=>$loan['label'].' · Devuelto'];
                if (!empty($entry['damage']) && ($entry['repaired'] ?? PHP_INT_MAX)>$entry['end']) {
                    $rows[]=['start'=>$entry['end'],'end'=>$entry['repaired'] ?? PHP_INT_MAX,
                        'units'=>$entry['damage'],'label'=>'En reparación · '.$loan['label']];
                }
            }
        }
        if (!$item['tours']) return $rows;
        $ids = implode(',', array_map('intval', $item['tours']));
        // Trips last under 24 hours with at most 12 hours of turnaround.
        $sql = $wpdb->prepare(
            "SELECT b.id,b.status,b.tour_date, b.booking_ref, b.equipment_selection, b.adults+b.children+b.babies AS pax,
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
            if (isset($item['loans'][$b->id])) continue;
            $explicit = null;
            if (!empty($b->equipment_selection) && isset($item['id'])) {
                $saved = json_decode($b->equipment_selection,true);
                if (!is_array($saved)) return null;
                $explicit = $saved[$item['id']] ?? null;
                if ($explicit === 0) continue;
            }
            $interval = self::interval($b->tour_date, $b->time_start, $b->time_end, $item['buffer']);
            if (!$interval) return null;
            $rows[] = [
                'start'=>$interval[0], 'end'=>$interval[1], 'label'=>$b->booking_ref,
                'booking'=>(int)$b->id, 'status'=>$b->status,
                'units'=>$explicit ?? max(1, (int)ceil($b->pax / $item['seats'])),
            ];
        }
        return $rows;
    }

    /** Signed balance distinguishes a full lot from a shortage after a stock reduction. */
    public static function balance(array $item, string $day, object $slot, ?array $rows): ?int {
        $range = self::interval($day, $slot->time_start, $slot->time_end, $item['buffer']);
        if (!$range || $rows === null) return null;
        [$start,$end] = $range;
        if (($item['from'] && $day < $item['from']) ||
            ($item['until'] && gmdate('Y-m-d', $end-1) > $item['until'])) return null;
        return $item['stock'] - self::peak($rows,$start,$end);
    }

    public static function choices(int $tour, string $day, int $slot): array {
        global $wpdb;
        $choices = [];
        foreach (self::catalog() as $id=>$item) {
            if (empty($item['variant']) || !in_array($tour,$item['tours'],true)) continue;
            $s ??= $wpdb->get_row($wpdb->prepare(
                "SELECT time_start,time_end FROM {$wpdb->prefix}amir_tour_schedules WHERE tour_id=%d AND id=%d AND active=1",
                $tour,$slot
            ));
            if (!$s) break;
            $free = self::balance($item,$day,$s,self::usage($item,$day));
            $choices[] = ['id'=>$id,'name'=>$item['name'],'seats'=>$item['seats'],'free'=>max(0,$free ?? 0)];
        }
        return $choices;
    }

    /** Call with lock=true inside the booking transaction before reading slot capacity. */
    public static function limit(int $tour, string $day, int $slot, bool $lock = false, int $exclude = 0,
        int $pax = 0, mixed $requested = [], ?array &$allocation = null): int {
        global $wpdb;
        if (!is_array($requested)) return 0;
        if ($lock) {
            // First read after START TRANSACTION must be locking. A prior get_option()
            // can establish a repeatable-read snapshot before a competing sale commits.
            // Different tours can have no bookings yet. Lock the shared catalogue first.
            $raw = $wpdb->get_var($wpdb->prepare(
                "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s FOR UPDATE", self::KEY
            ));
            if ($wpdb->last_error) return 0;
            $items = $raw===null ? [] : maybe_unserialize($raw);
            if (!is_array($items)) return 0;
        } else {
            $items = self::catalog();
        }
        if ($lock && $exclude) {
            foreach ($items as $item) {
                if (isset($item['loans'][$exclude])) return 0;
            }
        }
        $limit = class_exists(\TourFlow\Panel\TeamSection::class)
            ? max(0,\TourFlow\Panel\TeamSection::remaining($tour,$day,$slot,$lock,$exclude)) : PHP_INT_MAX;
        $choices = [];
        foreach ($items as $id=>$item) {
            if (!in_array($tour, $item['tours'], true)) continue;
            $s = $wpdb->get_row($wpdb->prepare(
                "SELECT time_start,time_end FROM {$wpdb->prefix}amir_tour_schedules WHERE tour_id=%d AND id=%d AND active=1",
                $tour, $slot
            ));
            if (!$s) return 0;
            $free = max(0,self::balance($item,$day,$s,self::usage($item,$day,$exclude)) ?? 0);
            if (!empty($item['variant'])) {
                $choices[$id] = ['free'=>$free,'seats'=>$item['seats']];
            } else {
                $limit = min($limit, $free * $item['seats']);
            }
        }
        if (array_diff_key($requested,$choices)) return 0;
        if (!$choices) return $limit;
        // Without a preference, fill larger units first. Persist zeros so that an
        // unchosen alternative never falls back to the legacy per-party calculation.
        uasort($choices, static fn($a,$b)=>$b['seats'] <=> $a['seats']);
        $allocation = [];
        $places = $units = 0;
        foreach ($choices as $id=>$choice) {
            $count = $requested ? ($requested[$id] ?? 0) :
                ($pax ? min($choice['free'],(int)ceil(max(0,$pax-$places)/$choice['seats'])) : $choice['free']);
            if (!(is_int($count) || (is_string($count) && preg_match('/^[0-9]{1,4}$/D',$count)))
                || $count < 0 || $count > $choice['free']) return 0;
            $allocation[$id] = (int)$count;
            $units += (int)$count;
            $places += (int)$count * $choice['seats'];
        }
        if ($pax && $units > $pax) return 0;
        return min($limit,$places);
    }
}
