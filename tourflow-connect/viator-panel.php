<?php
namespace TourFlowConnect;
defined('ABSPATH') || exit;
$admin=current_user_can('manage_options');
$display=$preview['data']??$catalog;
$saved=($_GET['catalog']??'')==='saved' && !$preview && !$viatorError;
if (!$admin && !$display) return;
?>
<details class="box" id="tfc-viator" <?php echo ($preview || $viatorError || $saved)?'open':''; ?>>
  <summary>Viator · Catálogo CSV</summary>
  <p>Referencia local para preparar vínculos. La importación no activa la API ni modifica reservas o cupos.</p>
  <?php if ($viatorError) : ?><p role="alert" class="chip warn"><?php echo esc_html($viatorError); ?></p><?php endif; ?>
  <?php if ($saved && $catalog) : ?><p role="status" class="chip">Catálogo guardado</p><?php endif; ?>
  <?php if ($display) :
      $entries=$display['items'];
      $missing=count(array_filter($entries,static fn($item)=>!$item['times']));
      $enabledCount=count(array_filter($entries,static fn($item)=>$item['api']));
  ?>
    <h2><?php echo $preview?'Vista previa':'Catálogo local'; ?> · <?php echo esc_html($display['supplier']); ?></h2>
    <p><?php echo count(array_unique(array_column($entries,'product'))); ?> productos · <?php echo count($entries); ?> opciones ·
      <?php echo array_sum(array_map('count',array_column($entries,'times'))); ?> horarios</p>
    <p>Sin horario · <?php echo $missing; ?> · API habilitada según CSV · <?php echo $enabledCount; ?> de <?php echo count($entries); ?></p>
    <?php if ($preview && $catalog) : ?>
      <p class="chip warn">Se reemplazará el catálogo local. Opciones ausentes en el nuevo archivo · <?php echo count(array_diff_key($catalog['items'],$entries)); ?></p>
    <?php endif; ?>
    <div class="grid">
    <?php foreach ($entries as $entry) : ?>
      <article class="box">
        <h3><?php echo esc_html($entry['name']); ?></h3>
        <p><code><?php echo esc_html($entry['product']); ?></code> · <code><?php echo esc_html($entry['option']); ?></code>
        <?php echo esc_html($entry['label']); ?></p>
        <?php if (!$entry['times']) : ?><span class="chip warn">Revisar horario</span><?php endif; ?>
        <?php foreach ($entry['times'] as $time) : ?><span class="chip"><?php echo esc_html($time); ?></span> <?php endforeach; ?>
      </article>
    <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?php if ($admin) : ?>
    <form method="post" enctype="multipart/form-data" action="<?php echo esc_url($url.'#tfc-viator'); ?>">
      <input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('tfc-viator')); ?>">
      <?php if ($preview) : ?>
        <input type="hidden" name="token" value="<?php echo esc_attr($preview['token']); ?>">
        <p>Confirma en los próximos 10 minutos para guardar este catálogo en la instalación.</p>
        <div class="actions"><button class="primary" name="viator" value="confirm">Confirmar importación</button>
          <a href="<?php echo esc_url($url); ?>">Salir sin guardar</a></div>
      <?php else : ?>
        <div class="grid"><label>Listado de Viator · CSV hasta 1 MB<input type="file" name="catalog" accept=".csv,text/csv" required></label></div>
        <div class="actions"><button name="viator" value="preview">Revisar CSV</button></div>
      <?php endif; ?>
    </form>
  <?php endif; ?>
</details>
