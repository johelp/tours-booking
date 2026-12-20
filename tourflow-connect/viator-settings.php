<?php
namespace TourFlowConnect;
defined('ABSPATH') || exit;
$profile=get_option(Viator\PROFILE,[]);
$mode=Viator\site_mode($profile,$catalog);
$supplier=$profile['supplier']??$catalog['supplier']??'';
?>
<details class="box" id="tfc-site" <?php echo ($siteError || isset($_GET['site_saved']) || $mode==='changed')?'open':''; ?>>
  <summary>Viator · <?php echo esc_html(['review'=>'Revisión','test'=>'Reservas de prueba','changed'=>'Revisar instalación','local'=>'Laboratorio local'][$mode]); ?></summary>
  <p><?php echo esc_html(get_option('home').' · '.wp_timezone_string().' · '.wp_get_environment_type()); ?></p>
  <p>Solo laboratorio interno. El modo de revisión bloquea nuevas reservas, retenciones y confirmaciones de Viator. Permite consultar y cancelar pruebas existentes.</p>
  <?php if ($siteError) : ?><p role="alert" class="chip warn"><?php echo esc_html($siteError); ?></p>
  <?php elseif ($mode==='changed') : ?><p class="chip warn">Se detectó un cambio de sitio, entorno, zona o catálogo. Verifica los datos antes de reactivar las pruebas.</p>
  <?php elseif (isset($_GET['site_saved'])) : ?><p role="status" class="chip">Configuración guardada</p><?php endif; ?>
  <?php if (current_user_can('manage_options')) : ?>
  <form method="post" action="<?php echo esc_url($url.'#tfc-site'); ?>">
    <input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('tfc-viator-site')); ?>">
    <input type="hidden" name="revision" value="<?php echo esc_attr(Viator\site_form_key($profile,$catalog)); ?>">
    <div class="grid">
      <label>Código del proveedor<input name="supplier" required maxlength="80" value="<?php echo esc_attr($supplier); ?>" <?php echo $supplier!==''?'readonly':''; ?>></label>
      <label>Modo de Viator<select name="mode">
        <option value="review">Revisión</option>
        <option value="test" <?php selected($mode,'test'); ?>>Reservas de prueba</option>
      </select></label>
    </div>
    <p>El proveedor queda fijo al guardar. Comprueba el código del CSV antes de continuar.</p>
    <label class="tfc-check"><input type="checkbox" name="verified" value="yes"> He verificado el sitio, el proveedor y la zona horaria. Los pagos, correos y envíos externos están aislados.</label>
    <div class="actions"><button class="primary" name="viator_site" value="save">Guardar configuración</button></div>
  </form>
  <?php else : ?><p>Proveedor · <?php echo esc_html($supplier?:'Sin configurar'); ?></p><?php endif; ?>
</details>
