<?php
namespace TourFlow\Panel;
defined('ABSPATH') || exit;
require __DIR__.'/operations-styles.php';
?>
<section class="tfe">
<h1>Tarifas</h1>
<form method="get" action="<?php echo esc_url(AdminOperations::active()?admin_url('admin.php'):home_url('/')); ?>">
<input type="hidden" name="<?php echo esc_attr(AdminOperations::active()?'page':ManagerPanel::QUERY_VAR); ?>" value="tf-rates">
<label>Actividad<select name="activity" required><option value="">Elige una actividad</option>
<?php foreach ($tours as $t): ?><option value="<?php echo (int)$t->id; ?>" <?php selected($id,$t->id); ?>><?php echo esc_html($t->name_es.' · #'.$t->id); ?></option><?php endforeach; ?>
</select></label><button>Ver tarifas</button></form>
<?php if ($tour):
$hours=static function($current)use($slots) { ?>
<label>Horario<select name="slot"><option value="">General</option>
<?php foreach ($slots as $s): ?><option value="<?php echo (int)$s->id; ?>" <?php selected($current,$s->id); ?>><?php echo esc_html(substr($s->time_start,0,5).' · #'.$s->id); ?></option><?php endforeach; ?>
</select></label>
<?php }; ?>
<p>Primero se aplica el horario específico y después la temporada dentro de ese horario. Las fechas incluyen ambos días. Deja ambas vacías para todo el año.</p>
<?php if ($message): ?><p role="status"><?php echo esc_html($message); ?></p><?php endif; ?>
<details <?php echo $simulation?'open':''; ?>><summary>Simular tarifas publicadas</summary>
<form method="post"><input type="hidden" name="token" value="<?php echo esc_attr($token); ?>">
<div class="grid">
<label>Fecha<input type="date" name="date" required value="<?php echo esc_attr($p['date'] ?? current_time('Y-m-d')); ?>"></label>
<?php $hours($p['slot'] ?? ''); ?>
<label>Adultos<input type="number" min="1" max="255" name="adults" value="<?php echo esc_attr($p['adults'] ?? 1); ?>" required></label>
<label>Niños<input type="number" min="0" max="254" name="children" value="<?php echo esc_attr($p['children'] ?? 0); ?>" required></label></div>
<button name="simulate" value="1">Calcular sin reservar</button>
<p role="status"><?php echo esc_html($simulation); ?></p></form></details>
<?php foreach ([''=>null]+$rows as $key=>$r):
    $sid=$r->schedule_id ?? null;
    $name=$r ? ($types[$r->person_type] ?? $r->person_type) : '';
    if ($r && $r->person_type==='group') $name.=' '.$r->group_min.'–'.$r->group_max;
    $time=$sid ? (isset($slots[$sid]) ? substr($slots[$sid]->time_start,0,5) : 'Horario inactivo') : 'General';
    $period=$r && ($r->valid_from || $r->valid_until) ? $r->valid_from.' → '.$r->valid_until : 'Todo el año';
?>
<details><summary><?php echo $r?esc_html($name.' · '.$time.' · '.$r->price_mxn.' '.$currency.' · '.$period):'+ Nueva tarifa'; ?></summary>
<?php if (!$sid || isset($slots[$sid])): ?>
<form method="post">
<input type="hidden" name="token" value="<?php echo esc_attr($token); ?>">
<div class="grid">
<label>Modalidad<select name="type"><?php foreach ($types as $type=>$label): ?><option value="<?php echo $type; ?>" <?php selected($type,$r->person_type ?? ''); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label>
<?php $hours($sid); ?>
<?php if ($tour->price_model==='group'): ?>
<label>Grupo mínimo<input type="number" name="min" required min="1" max="255" value="<?php echo (int)($r->group_min ?? 1); ?>"></label>
<label>Grupo máximo<input type="number" name="max" required min="1" max="255" value="<?php echo (int)($r->group_max ?? 10); ?>"></label>
<?php endif; ?>
<label>Desde<input type="date" name="from" value="<?php echo esc_attr($r->valid_from ?? ''); ?>"></label>
<label>Hasta<input type="date" name="until" value="<?php echo esc_attr($r->valid_until ?? ''); ?>"></label>
<label>Venta · <?php echo esc_html($currency); ?><input name="price" inputmode="decimal" required value="<?php echo esc_attr($r->price_mxn ?? ''); ?>"></label>
<label>Coste proveedor<input name="cost" required inputmode="decimal" value="<?php echo esc_attr($r->provider_cost_mxn ?? '0'); ?>"></label>
</div>
<input type="hidden" name="publish" value="1">
<div class="row"><?php if ($r): ?><button class="save" name="edit" value="<?php echo (int)$key; ?>">Actualizar tarifa</button><?php endif; ?>
<button name="edit" value=""><?php echo $r?'Publicar copia':'Publicar tarifa'; ?></button></div>
</form><?php else: ?>Revisa este horario antes de editar.<?php endif; ?></details>
<?php endforeach; endif; ?>
</section>
