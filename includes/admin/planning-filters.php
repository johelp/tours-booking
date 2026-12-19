<?php
namespace AmirBooking\Admin;
defined('ABSPATH') || exit;
?>
<style>
.tf-filter{background:#f2f8f6;padding:14px;border:1px solid #d3e6df;border-radius:14px;margin-bottom:12px}
.tf-filter .tf-options{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr));gap:10px}
.tf-filter label{display:grid;gap:6px;min-width:0;font-weight:600}
.tf-filter select{box-sizing:border-box;width:100%;min-width:0;max-width:100%;min-height:44px;background-color:white;font-size:16px;border:1px solid #abc7bd;border-radius:10px}
.tf-filter footer{display:flex;align-items:center;gap:12px;margin-top:12px;flex-wrap:wrap}
.tf-filter button,.tf-filter a{cursor:pointer;min-height:44px;display:inline-flex;align-items:center;padding:0 12px;color:#075b50}
.tf-filter button{background:#075b50;color:white;border:0;border-radius:10px;font-weight:600}
.tf-plan .tf-issue{color:#943b15!important;font-weight:700}
</style>
<form method="get" class="tf-filter" action="<?php echo esc_url($base.'#tf-planning'); ?>">
<?php foreach ($hidden as $key=>$value): if (!is_scalar($value)) continue; ?>
<input type="hidden" name="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($value); ?>">
<?php endforeach; ?>
<div class="tf-options">
<?php foreach ($controls as $key=>[$title,$options]):
    $selected = $filters[$key] ?? ''; ?>
<label><?php echo esc_html($title); ?>
<select name="<?php echo esc_attr($key); ?>">
<option value=""><?php echo esc_html($this->tt('Todo','All')); ?></option>
<?php if ($selected !== '' && !isset($options[$selected])) $options[$selected]=$this->tt('Sin datos hoy','No data today').' · '.$selected;
foreach ($options as $id=>$option): ?>
<option value="<?php echo esc_attr($id); ?>" <?php echo (string)$id===$selected?'selected':''; ?>><?php echo esc_html($option); ?></option>
<?php endforeach; ?>
</select></label>
<?php endforeach; ?>
</div>
<footer><button><?php echo esc_html($this->tt('Filtrar salidas','Filter departures')); ?></button>
<a href="<?php echo esc_url(add_query_arg($hidden,$base).'#tf-planning'); ?>"><?php echo esc_html($this->tt('Limpiar','Clear')); ?></a>
<strong><?php echo esc_html(count($matches).' / '.count($all).' '.$this->tt('horarios','schedules')); ?></strong></footer>
</form>
