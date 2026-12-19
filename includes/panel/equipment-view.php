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
<style>
.tfe{max-width:980px;margin:auto;color:#163738;overflow-wrap:anywhere}
.tfe .row,.tfe nav{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
.tfe nav{justify-content:space-between}
.tfe article,.tfe details{background:white;border:1px solid #d6e5e3;border-radius:16px;padding:14px;margin:12px 0}
.tfe summary,.tfe button,.tfe nav a{min-height:44px;display:flex;align-items:center;cursor:pointer;font-weight:650;color:#086456}
.tfe button,.tfe nav a{padding:10px 14px;border:0;border-radius:12px;background:#e3f3ec;text-decoration:none}
.tfe button.save{background:#086456;color:white}
.tfe label{display:grid;gap:5px;font-weight:600;min-width:0}
.tfe input:not([type=hidden]){min-width:0;width:100%;max-width:100%;box-sizing:border-box;font:inherit;font-size:16px;padding:8px;min-height:46px;border:1px solid #abc7bf;border-radius:9px}
.tfe .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,210px),1fr));gap:12px;margin:12px 0}
.tfe .links{max-height:220px;overflow:auto}
.tfe .links label{display:flex;align-items:center;min-height:46px}
.tfe .links input[type=checkbox]{width:22px;height:22px;min-height:22px;flex-shrink:0;accent-color:#086456}
.tfe img{width:64px;height:64px;object-fit:cover;border-radius:12px}
.tfe .event{padding:12px 0;border-top:1px solid #d6e5e3;justify-content:space-between}
.tfe .alert{color:#982f16;font-weight:bold}
.tfe progress{width:100%;accent-color:#087760;height:14px}
</style>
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
<?php if (isset($item['blocks'][$key])): ?>
<form method="post"><?php $fields($id,'release'); ?><button name="block" value="<?php echo esc_attr($key); ?>">Quitar bloqueo</button></form>
<?php endif; ?></div>
<?php endforeach; endif; ?>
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
