<?php
namespace TourFlow\Panel;
defined('ABSPATH') || exit;

final class TeamSection {
    public const KEY = 'tf_team_v1';

    public static function register(array $sections): array {
        $sections['tf-team']=['label'=>'Monitores','icon'=>'◎','render'=>[self::class,'render']];
        return $sections;
    }

    public static function roster(): array {
        return get_option(self::KEY,[]);
    }

    public static function date(string $value): bool {
        return preg_match('/^[1-9]\d{3}-\d\d-\d\d$/D',$value)
            && gmdate('Y-m-d',strtotime($value.' UTC'))===$value;
    }

    public static function shifts(string $day): array {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT s.id,s.time_start,s.time_end,t.id AS tour_id,t.name_es
             FROM {$wpdb->prefix}amir_tour_schedules s
             JOIN {$wpdb->prefix}amir_tours t ON s.tour_id=t.id
             WHERE t.status='active' AND s.active=1 AND (t.fixed_date IS NULL OR t.fixed_date=%s)
             ORDER BY s.time_start,t.name_es",$day
        ),OBJECT_K) ?? [];
    }

    public static function bounds(object $slot,string $day,int $buffer): ?array {
        if (!$slot->time_start || !$slot->time_end || $slot->time_start===$slot->time_end) return null;
        $a=strtotime($day.' '.$slot->time_start.' UTC');
        $b=strtotime($day.' '.$slot->time_end.' UTC');
        return [$a,$b+($b<$a?DAY_IN_SECONDS:0)+60*$buffer];
    }

    public static function conflict(array $person,object $slot,string $day): string {
        if (!in_array((int)$slot->tour_id,$person['tours'],true)) return 'Actividad no habilitada';
        $range=self::bounds($slot,$day,$person['buffer']);
        if (!$range) return 'Falta el horario';
        [$start,$end]=$range;
        if ($person['until'] && $person['until']<gmdate('Y-m-d',$end-1)) return 'Titulación vencida';
        foreach ($person['away'] as $absence) {
            if ($start<$absence['end'] && $end>$absence['start']) return 'Ausencia';
        }
        foreach ($person['jobs'] as $key=>$job) {
            if ($key!==$day.'-'.$slot->id && $start<$job['end'] && $end>$job['start']) return 'Solape con '.$job['name'];
        }
        return '';
    }

    public static function assigned(array $team,object $slot,string $day): array {
        $names=[];
        foreach ($team as $id=>$person) {
            $job=$person['jobs'][$day.'-'.$slot->id] ?? null;
            if (!$job) continue;
            $changed=self::bounds($slot,$day,$person['buffer'])!==[$job['start'],$job['end']]
                || (int)$slot->tour_id!==$job['tour'];
            $names[$id]=$person['name'].($changed || self::conflict($person,$slot,$day) ? ' · Revisar':'');
        }
        return $names;
    }

    private static function save(array $team,array $tours,array $slots,string $day): string {
        global $wpdb;
        $post=wp_unslash($_POST);
        $p=array_filter($post,'is_string');
        if (!wp_verify_nonce($p['token'] ?? '',self::action($team,$day))) return 'Datos desactualizados. Recarga la agenda.';
        $before=$team;
        $id=$p['person'] ?? '';
        $op=$p['act'] ?? '';
        if (($id!=='' && !isset($team[$id])) || ($id==='' && $op!=='profile')) return 'Monitor desconocido.';
        $slot=$slots[$p['slot'] ?? ''] ?? null;
        if ($op==='profile') {
            $name=sanitize_text_field($p['name'] ?? '');
            $until=$p['until'] ?? '';
            if (!$name || ($until && !self::date($until)) || !ctype_digit($p['buffer'] ?? '') || $p['buffer']>720) return 'Revisa nombre, vigencia y traslado.';
            $links=[];
            foreach ((array)($post['tours'] ?? []) as $t) {
                if (!is_string($t) || !isset($tours[$t])) return 'Actividad desconocida.';
                $links[]=(int)$t;
            }
            $id=$id ?: wp_generate_uuid4();
            $team[$id]=[
                'name'=>$name,'external'=>isset($p['external']),'languages'=>sanitize_text_field($p['languages'] ?? ''),
                'qualification'=>sanitize_text_field($p['qualification'] ?? ''),'until'=>$until,
                'buffer'=>(int)$p['buffer'],'tours'=>$links,'jobs'=>$team[$id]['jobs'] ?? [],'away'=>$team[$id]['away'] ?? [],
            ];
            foreach ($team[$id]['jobs'] as $job) {
                if ($job['end']<current_time('timestamp')) continue;
                if ($before[$id]['buffer']!==$team[$id]['buffer'] || !in_array($job['tour'],$links,true)
                    || ($until && $until<gmdate('Y-m-d',$job['end']-1))) return 'Reasigna las salidas afectadas antes de editar la ficha.';
            }
        } elseif ($op==='assign' && $slot) {
            // Do not schedule against obsolete times after a timetable edit.
            $current=[$day=>$slots];
            foreach ($team[$id]['jobs'] as $jobKey=>$existing) {
                $date=substr($jobKey,0,10);
                if (abs(strtotime($date)-strtotime($day))>2*DAY_IN_SECONDS) continue;
                $current[$date] ??= self::shifts($date);
                $live=$current[$date][substr($jobKey,11)] ?? null;
                if (!$live || (int)$live->tour_id!==$existing['tour'] ||
                    self::bounds($live,$date,$team[$id]['buffer'])!==[$existing['start'],$existing['end']]) {
                    return 'Revisa la asignación del '.$date.' antes de añadir otra.';
                }
            }
            $reason=self::conflict($team[$id],$slot,$day);
            if ($reason) return $reason;
            [$start,$end]=self::bounds($slot,$day,$team[$id]['buffer']);
            $key=$day.'-'.$slot->id;
            if (isset($team[$id]['jobs'][$key])) return 'Ya está asignado.';
            if ($end<=current_time('timestamp')) return 'Salida finalizada.';
            $team[$id]['jobs'][$key]=['name'=>$slot->name_es,'tour'=>(int)$slot->tour_id,'start'=>$start,'end'=>$end];
        } elseif ($op==='away') {
            foreach (['from','to'] as $field) {
                $v=$p[$field] ?? '';
                if (!preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d$/D',$v) || gmdate('Y-m-d\TH:i',strtotime($v.' UTC'))!==$v) return 'Revisa las fechas.';
            }
            $start=strtotime($p['from'].' UTC');
            $end=strtotime($p['to'].' UTC');
            if ($start>=$end) return 'Intervalo no válido.';
            foreach ($team[$id]['jobs'] as $job) {
                if ($start<$job['end'] && $end>$job['start']) return 'Reasigna antes la salida '.$job['name'];
            }
            $team[$id]['away'][wp_generate_uuid4()]=compact('start','end');
        } elseif (in_array($op,['jobs','away_remove'],true)) {
            $list=$op==='jobs'?'jobs':'away';
            $key=$p['key'] ?? '';
            if (!isset($team[$id][$list][$key])) return 'Registro desconocido.';
            unset($team[$id][$list][$key]);
        } else return 'Operación no válida.';
        if ($team===$before) return 'Sin cambios.';
        if (!$before) {
            $ok=add_option(self::KEY,$team,'',false);
        } else {
            $ok=$wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND BINARY option_value=%s",
                maybe_serialize($team),self::KEY,maybe_serialize($before)
            ));
            wp_cache_delete(self::KEY,'options');
        }
        return $ok?'Equipo actualizado.':'Hay cambios de otro gestor. Recarga la agenda.';
    }

    public static function token(array $team,string $day): string {
        return wp_create_nonce(self::action($team,$day));
    }

    private static function action(array $team,string $day): string {
        return 'tf-team-'.$day.'-'.md5(serialize($team));
    }

    public static function render(): void {
        global $wpdb;
        if (!current_user_can('manage_amir_booking') && !current_user_can('manage_options')) wp_die('Acceso restringido.');
        $day=is_string($_GET['day'] ?? null) && self::date($_GET['day']) ? $_GET['day'] : current_time('Y-m-d');
        $slots=self::shifts($day);
        $tours=$wpdb->get_results("SELECT id,name_es FROM {$wpdb->prefix}amir_tours ORDER BY name_es",OBJECT_K);
        $team=self::roster();
        $message='';
        if (($_SERVER['REQUEST_METHOD'] ?? '')==='POST') {
            $message=self::save($team,$tours,$slots,$day);
            $team=self::roster();
        }
        $token=self::token($team,$day);
        require __DIR__.'/team-view.php';
    }
}
