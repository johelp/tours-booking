<?php
namespace AmirBooking\Admin;
defined('ABSPATH') || exit;
$variants = array_filter(\AmirBooking\Core\Equipment::catalog(),static fn($item)=>!empty($item['variant']));
if (!$variants) return;
?>
<fieldset hidden style="min-width:0;margin:16px 0;padding:16px;border:1px solid #b5d7cf;border-radius:12px">
<legend><?php echo esc_html($this->tt('Elegir material','Choose equipment')); ?></legend>
<p><?php echo esc_html($this->tt('Deja todo a cero para asignar automáticamente. Se verifica el stock al guardar.', 'Leave all quantities at zero for automatic allocation. Stock is checked on save.')); ?></p>
<?php foreach ($variants as $id=>$item): ?>
<label hidden data-seats="<?php echo (int)$item['seats']; ?>" data-tours="<?php echo esc_attr(implode(',',$item['tours'])); ?>">
<span><?php echo esc_html($item['name'].' · '.$item['seats'].' '.$this->tt('pers./unidad','people/unit')); ?></span>
<input disabled type="number" inputmode="numeric" min="0" max="<?php echo (int)$item['stock']; ?>" value="0" name="equipment[<?php echo esc_attr($id); ?>]" style="width:82px;min-height:44px;font-size:16px">
</label>
<?php endforeach; ?>
<output aria-live="polite"></output>
</fieldset>
<script>
(()=>{
 const box=document.currentScript.previousElementSibling, form=box.closest('form');
 const tour=form.elements.tour_id, rows=Array.from(box.querySelectorAll('label[data-tours]'));
 const update=()=>{
   let places=0, units=0;
   for (const row of rows) {
     const input=row.querySelector('input');
     if (input.disabled) continue;
     units+=Number(input.value);
     places+=Number(input.value)*Number(row.dataset.seats);
   }
   box.querySelector('output').textContent=units ? units+' <?php echo esc_js($this->tt('unidades','units')); ?> · '+places+' <?php echo esc_js($this->tt('plazas','seats')); ?>' : '';
 };
 const reset=()=>{
   box.hidden=true;
   for (const row of rows) {
     const show=!!tour.value && row.dataset.tours.split(',').includes(tour.value);
     row.hidden=!show;
     row.style.cssText='display:'+(show?'flex':'none')+';gap:12px;align-items:center;justify-content:space-between;margin:8px 0';
     const input=row.querySelector('input');
     input.disabled=!show;
     input.value='0';
     if(show) box.hidden=false;
   }
   update();
 };
 box.addEventListener('input',update);
 tour.addEventListener('change',reset);
 reset();
})();
</script>
