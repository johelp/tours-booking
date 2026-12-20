<?php
namespace TourFlow\Panel;
defined('ABSPATH') || exit;
require __DIR__.'/operations-styles.php';
$fields=static function($id,$action) use($token) {
    foreach (['act'=>$action,'person'=>$id,'token'=>$token] as $key=>$v) {
        echo '<input type="hidden" name="'.esc_attr($key).'" value="'.esc_attr($v).'">';
    }
};
$selected=(int)($_GET['slot'] ?? 0);
?>
<section class="tfe">
<h1>Monitores</h1>
<p>Asigna responsables por salida. Por defecto la cobertura es informativa. Activa un ratio para limitar las plazas a la venta.</p>
<?php if ($message): ?><p role="status"><?php echo esc_html($message); ?></p><?php endif; ?>
<nav><a href="<?php echo esc_url(ManagerPanel::url('calendario',['plan_date'=>$day,'month'=>substr($day,0,7)])); ?>">← Calendario</a>
<form method="get" class="row" action="<?php echo esc_url(AdminOperations::active()?admin_url('admin.php'):home_url('/')); ?>">
<input type="hidden" name="<?php echo esc_attr(AdminOperations::active()?'page':ManagerPanel::QUERY_VAR); ?>" value="tf-team">
<label>Fecha<input type="date" name="day" required value="<?php echo esc_attr($day); ?>"></label><button>Ver día</button></form></nav>
<details><summary>Plazas por monitor</summary>
<p>Usa 0 para solo avisar. Con un ratio positivo, una salida sin monitor válido deja de admitir ventas. No se cancelan reservas existentes.</p>
<?php $ratios=get_option(TeamSection::RATIOS,[]);
foreach ($tours as $t): ?>
<form class="row event" method="post">
<input type="hidden" name="act" value="ratio">
<input type="hidden" name="tour" value="<?php echo (int)$t->id; ?>">
<input type="hidden" name="token" value="<?php echo esc_attr(wp_create_nonce(TeamSection::ratioAction($ratios))); ?>">
<label><?php echo esc_html($t->name_es.' · #'.$t->id); ?><input name="ratio" type="number" inputmode="numeric" min="0" max="255" required value="<?php echo (int)($ratios[$t->id] ?? 0); ?>"></label><button>Guardar ratio</button></form>
<?php endforeach; ?></details>
<?php foreach ([''=>[]]+$team as $id=>$person):
if ($id): ?>
<article>
<h2><?php echo esc_html($person['name']); ?></h2>
<p><?php echo esc_html(implode(' · ',array_filter([$person['external']?'Externo':'Propio',$person['languages'],$person['qualification'],$person['until']?'Hasta '.$person['until']:'','Traslado '.$person['buffer'].' min']))); ?></p>
<?php foreach ($person['jobs'] as $key=>$job):
    if (substr($key,0,10)!==$day) continue; ?>
<form class="row event" method="post"><?php $fields($id,'jobs'); ?>
<strong><?php echo esc_html(gmdate('H:i',$job['start']).' – '.gmdate('H:i',$job['end']).' · '.$job['name']); ?></strong>
<button name="key" value="<?php echo esc_attr($key); ?>">Desasignar</button></form>
<?php endforeach; ?>
<form method="post"><?php $fields($id,'assign'); ?>
<label>Salida<select name="slot" required><option value="">Elige una salida</option>
<?php foreach ($slots as $slot):
    $reason=isset($person['jobs'][$day.'-'.$slot->id])?'Asignado':TeamSection::conflict($person,$slot,$day); ?>
<option value="<?php echo (int)$slot->id; ?>" <?php disabled((bool)$reason); selected(!$reason && (int)$slot->id===$selected); ?>><?php echo esc_html(substr($slot->time_start,0,5).' · '.$slot->name_es.($reason?' · '.$reason:'')); ?></option>
<?php endforeach; ?></select></label>
<button class="save">Asignar salida</button></form>
<details><summary>Ausencias y descansos</summary>
<?php foreach ($person['away'] as $key=>$period): ?>
<form class="row event" method="post"><?php $fields($id,'away_remove'); ?>
<span><?php echo esc_html(gmdate('d/m/Y H:i',$period['start']).' – '.gmdate('d/m/Y H:i',$period['end'])); ?></span>
<button name="key" value="<?php echo esc_attr($key); ?>">Quitar</button></form>
<?php endforeach; ?>
<form method="post"><?php $fields($id,'away'); ?>
<div class="grid"><label>Desde<input type="datetime-local" required name="from" value="<?php echo esc_attr($day); ?>T09:00"></label>
<label>Hasta<input type="datetime-local" required name="to" value="<?php echo esc_attr($day); ?>T12:00"></label></div>
<button>Registrar ausencia</button></form></details>
<?php endif; ?>
<details><summary><?php echo $id?'Editar ficha':'+ Añadir monitor'; ?></summary>
<form method="post"><?php $fields($id,'profile'); ?>
<div class="grid">
<?php foreach (['name'=>'Nombre','languages'=>'Idiomas','qualification'=>'Titulación','until'=>'Válida hasta','buffer'=>'Traslado posterior (min)'] as $key=>$label): ?>
<label><?php echo esc_html($label); ?><input name="<?php echo $key; ?>" type="<?php echo match($key){'until'=>'date','buffer'=>'number',default=>'text'}; ?>" value="<?php echo esc_attr($person[$key] ?? ($key==='buffer'?0:'')); ?>" <?php echo $key==='name'?'required':($key==='buffer'?'required min="0" max="720"':''); ?>></label>
<?php endforeach; ?></div>
<div class="links"><label><input type="checkbox" name="external" <?php checked(!empty($person['external'])); ?>>Proveedor externo</label></div>
<strong>Actividades habilitadas</strong>
<div class="links"><?php foreach ($tours as $tour): ?>
<label><input name="tours[]" type="checkbox" value="<?php echo (int)$tour->id; ?>" <?php checked(in_array((int)$tour->id,$person['tours'] ?? [],true)); ?>><?php echo esc_html($tour->name_es); ?></label>
<?php endforeach; ?></div>
<button class="save">Guardar ficha</button></form></details>
<?php if ($id) echo '</article>'; endforeach; ?>
</section>
