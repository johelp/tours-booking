<?php
namespace TourFlow\Panel;
use AmirBooking\Core\Equipment;
defined('ABSPATH') || exit;
$fields = static function ($id, $op) use ($token) {
    foreach (['item'=>$id,'op'=>$op,'token'=>$token] as $k=>$v) {
        echo '<input type="hidden" name="'.esc_attr($k).'" value="'.esc_attr($v).'">';
    }
};
?>
<?php require __DIR__.'/operations-styles.php'; ?>
<section class="tfe">
<h1>Material · Agenda diaria</h1>
<p>Ocupación por reservas y mantenimiento. Las horas incluyen la preparación tras cada uso.</p>
<?php if ($message): ?><p role="status"><?php echo esc_html($message); ?></p><?php endif; ?>
<div class="row"><a href="<?php echo esc_url(ManagerPanel::url('calendario',['plan_date'=>$day,'month'=>substr($day,0,7)])); ?>">← Calendario</a>
<?php if ($activity): ?><strong><?php echo esc_html($tours[$activity]->name_es); ?></strong>
<a href="<?php echo esc_url(ManagerPanel::url('tf-equipment',['day'=>$day])); ?>">Ver todo el material</a><?php endif; ?></div>
<nav style="margin:12px 0">
<a aria-label="Día anterior" href="<?php echo $url(gmdate('Y-m-d',$start-86400)); ?>">←</a>
<strong><?php echo esc_html(gmdate('d/m/Y',$start)); ?></strong>
<a aria-label="Día siguiente" href="<?php echo $url(gmdate('Y-m-d',$start+86400)); ?>">→</a>
<a href="<?php echo $url(current_time('Y-m-d')); ?>">Hoy</a>
</nav>
<form method="get" class="row" action="<?php echo esc_url(home_url('/')); ?>">
<input type="hidden" name="activity" value="<?php echo $activity; ?>">
<input type="hidden" name="<?php echo esc_attr(ManagerPanel::QUERY_VAR); ?>" value="tf-equipment">
<label style="flex:1"><input aria-label="Fecha" type="date" name="day" required value="<?php echo esc_attr($day); ?>"></label><button>Ver día</button></form>
<?php foreach ([''=>['name'=>'','stock'=>1,'seats'=>1,'buffer'=>0,'photo'=>'','provider'=>'','from'=>'','until'=>'','tours'=>[]]]+$items as $id=>$item):
if ($activity && (!$id || !in_array($activity,$item['tours'],true))) continue;
if ($id):
    $rows = Equipment::usage($item,$day);
    $peak = Equipment::peak($rows ?? [],$start,$start+86400);
    $valid = $day >= $item['from'] && (!$item['until'] || $day <= $item['until']);
    $stock = $valid ? $item['stock'] : 0;
?>
<article>
<div class="row">
<?php if ($item['photo']): ?><img loading="lazy" referrerpolicy="no-referrer" src="<?php echo esc_url($item['photo']); ?>" alt=""><?php endif; ?>
<div><h2><?php echo esc_html($item['name']); ?></h2><?php echo esc_html(($item['provider'] ?: 'Propio').' · '.$item['seats'].' pers./unidad · +'.$item['buffer'].' min'); ?></div>
</div>
<?php if ($rows === null): ?><p class="alert">No se puede calcular el cupo. Revisa horarios y reservas.</p>
<?php else: ?>
<p class="<?php echo !$valid || $peak>$stock ? 'alert':''; ?>">
<?php echo esc_html((!$valid?'Fuera de vigencia · ':'')."Pico de ocupación $peak / $stock · ".($peak>$stock?'Faltan '.($peak-$stock):'Mínimo libre '.($stock-$peak))); ?></p>
<progress max="<?php echo max(1,$stock); ?>" value="<?php echo min($stock,$peak); ?>"></progress>
<?php uasort($rows,static fn($a,$b)=>$a['start']<=>$b['start']);
foreach ($rows as $key=>$r):
    if ($r['end']<=$start || $r['start']>=$start+86400) continue; ?>
<div class="row event">
<strong><?php echo esc_html(($r['start']<$start?'00:00':gmdate('H:i',$r['start'])).' – '.($r['end']>=$start+86400?'24:00':gmdate('H:i',$r['end']))); ?></strong>
<span><?php echo esc_html($r['label'].' × '.$r['units']); ?></span>
<?php if (($r['status'] ?? '')==='confirmed' && $day===current_time('Y-m-d') && current_time('timestamp')<$r['end']-$item['buffer']*60): ?>
<form method="post"><?php $fields($id,'issue'); ?><button name="booking" value="<?php echo (int)$r['booking']; ?>">Entregar × <?php echo (int)$r['units']; ?></button></form>
<?php endif; ?>
<?php if (isset($item['blocks'][$key])): ?>
<form method="post"><?php $fields($id,'release'); ?><button name="block" value="<?php echo esc_attr($key); ?>">Quitar bloqueo</button></form>
<?php endif; ?></div>
<?php endforeach; endif; ?>
<?php foreach ($item['loans'] ?? [] as $booking=>$loan):
    if (!$loan['out']) continue; ?>
<details open><summary><?php echo esc_html($loan['label'].' · Pendientes '.$loan['out']); ?></summary>
<p class="<?php echo current_time('timestamp') >= $loan['due'] ? 'alert':''; ?>">Devolución prevista · <?php echo esc_html(gmdate('d/m H:i',$loan['due'])); ?></p>
<form method="post"><?php $fields($id,'return'); ?>
<input type="hidden" name="booking" value="<?php echo (int)$booking; ?>">
<label>Unidades devueltas<input name="qty" type="number" min="1" max="<?php echo (int)$loan['out']; ?>" value="<?php echo (int)$loan['out']; ?>" required></label>
<div class="grid"><label>De ellas, dañadas<input type="number" name="damage" min="0" max="<?php echo (int)$loan['out']; ?>" value="0" required></label>
<label>Incidencia<input name="note" maxlength="160" placeholder="Ej. remo roto"></label></div>
<button class="save">Registrar devolución</button>
</form></details>
<?php endforeach; ?>
<?php foreach ($item['loans'] ?? [] as $booking=>$loan):
    foreach ($loan['returns'] as $idx=>$entry):
        if (!$entry['damage'] || isset($entry['repaired'])) continue; ?>
<form method="post"><?php $fields($id,'repair'); ?>
<input type="hidden" name="booking" value="<?php echo (int)$booking; ?>">
<p class="alert"><?php echo esc_html($loan['label'].' · En reparación × '.$entry['damage'].' · '.$entry['note']); ?></p>
<button name="entry" value="<?php echo (int)$idx; ?>">Marcar como reparado</button></form>
<?php endforeach; endforeach; ?>
<?php if (!empty($item['loans'])): ?>
<details><summary>Historial de entregas</summary>
<?php foreach (array_reverse($item['loans']) as $loan): ?>
<p><strong><?php echo esc_html($loan['label'].' · '.gmdate('d/m/Y H:i',$loan['issued'])); ?></strong></p>
<?php foreach ($loan['returns'] as $entry): ?>
<p><?php echo esc_html(gmdate('d/m H:i',$entry['at']).' · Devueltas '.$entry['units'].($entry['damage']?' · '.$entry['note'].(isset($entry['repaired'])?' · Reparado':' · En reparación'):'')); ?></p>
<?php endforeach; endforeach; ?></details>
<?php endif; ?>
<details><summary>Bloquear unidades</summary>
<form method="post"><?php $fields($id,'block'); ?>
<div class="grid">
<label>Desde<input type="datetime-local" name="start" required value="<?php echo esc_attr($day); ?>T08:00"></label>
<label>Hasta<input type="datetime-local" name="end" required value="<?php echo esc_attr($day); ?>T12:00"></label>
<label>Unidades<input type="number" min="1" max="<?php echo (int)$item['stock']; ?>" name="units" required value="1"></label>
<label>Motivo<input name="label" placeholder="Mantenimiento"></label></div>
<p>El bloqueo no cancela reservas existentes. Revisa si faltan unidades.</p>
<button class="save">Aplicar bloqueo</button></form></details>
<?php endif; ?>
<details><summary><?php echo $id?'Editar material y actividades':'+ Añadir material'; ?></summary>
<form method="post"><?php $fields($id,'save'); ?>
<div class="grid">
<?php foreach (['name'=>'Nombre','provider'=>'Proveedor · vacío si es propio','photo'=>'Foto · URL HTTPS','stock'=>'Unidades','seats'=>'Personas por unidad','buffer'=>'Preparación posterior (min)','from'=>'Disponible desde','until'=>'Último día disponible'] as $k=>$name):
$type = match($k){'stock','seats','buffer'=>'number','photo'=>'url','from','until'=>'date',default=>'text'}; ?>
<label><?php echo esc_html($name); ?><input name="<?php echo $k; ?>" type="<?php echo $type; ?>" value="<?php echo esc_attr($item[$k]); ?>" <?php if ($type==='number'): ?>required min="<?php echo (int)($k==='seats'); ?>" max="<?php echo ['buffer'=>720,'seats'=>100,'stock'=>9999][$k]; ?>"<?php elseif ($k==='name'): ?>required<?php endif; ?>></label>
<?php endforeach; ?></div>
<div class="links"><label><input type="checkbox" name="variant" value="yes" <?php checked(!empty($item['variant'])); ?>>Opción a elegir en la reserva</label></div>
<p>Marca solo alternativas entre sí, como kayak individual y doble. Su nombre y cupo se mostrarán al cliente. Deja sin marcar los equipos obligatorios. Solo hay un conjunto de alternativas por actividad.</p>
<strong>Actividades que comparten estas unidades</strong>
<p>Se redondea hacia arriba por reserva. Los cambios recalculan también reservas existentes. Usa horarios con inicio y fin.</p>
<div class="links">
<?php foreach ($tours as $tour): ?>
<label><input name="tours[]" type="checkbox" value="<?php echo (int)$tour->id; ?>" <?php checked(in_array((int)$tour->id,$item['tours'],true)); ?>><?php echo esc_html($tour->name_es.' · #'.$tour->id); ?></label>
<?php endforeach; ?></div>
<button class="save">Guardar material</button></form></details>
<?php if ($id) echo '</article>'; endforeach; ?>
</section>
