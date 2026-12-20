<?php
namespace TourFlowConnect;
defined('ABSPATH') || exit;
$admin=current_user_can('manage_options');
$display=$preview['data']??$catalog;
$saved=($_GET['catalog']??'')==='saved' && !$preview && !$viatorError;
if (!$admin && !$display) return;
$assigned=[];
$orphaned=0;
foreach (array_merge($rows,$code) as $linkId=>$link) {
    if (($link['channel']??'')!=='viator') continue;
    if (isset($link['start_time']) && !Viator\has_start($display,$link)) ++$orphaned;
    $assigned[$link['product'].'/'.$link['option']][$link['start_time']??'legacy']=$linkId;
}

?>
<details class="box" id="tfc-viator" <?php echo ($preview || $viatorError || $saved || isset($_GET['linked']))?'open':''; ?>>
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
    <p>Productos · <?php echo count(array_unique(array_column($entries,'product'))); ?> &nbsp; Opciones · <?php echo count($entries); ?>
      &nbsp; Horarios · <?php echo array_sum(array_map('count',array_column($entries,'times'))); ?></p>
    <p>Sin horario · <?php echo $missing; ?> &nbsp; API según CSV · <?php echo $enabledCount; ?> de <?php echo count($entries); ?></p>
    <?php if ($orphaned) : ?>
      <p class="chip warn"><?php echo $preview?'Vínculos que quedarían sin hora en el catálogo':'Vínculos sin hora en el catálogo'; ?> · <?php echo $orphaned; ?>. Revisa la lista de vínculos.</p>
    <?php endif; ?>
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
        <?php foreach ($entry['times'] as $time) :
            if ($preview) { echo '<span class="chip">'.esc_html($time).'</span> '; continue; }
            $pair=$entry['product'].'/'.$entry['option'];
            $existing=$assigned[$pair]??[];
            $linkId=$existing[$time]??$existing['legacy']??null;
            $link=$rows[$linkId]??$code[$linkId]??null;
            $local=$slots[$link['schedule_id']??0]??null;
            $legacy=$link && !isset($link['start_time']);
            $args=['departure'=>$pair.'/'.$time];
            if (is_string($linkId)) $args['edit']=$linkId;
        ?>
          <div class="tfc-departure">
            <div class="line"><strong><?php echo esc_html($time); ?></strong>
            <?php if (is_int($linkId)) : ?><small>Por código</small>
            <?php else : ?>
              <a href="<?php echo esc_url(add_query_arg($args,$url).'#tfc-form'); ?>"><?php
                echo $legacy?'Asignar hora':($link?'Editar':'Vincular'); ?></a>
            <?php endif; ?></div>
            <?php if ($link) : ?><small><?php
                echo esc_html(($legacy?'Sin hora · ':'').(!empty($link['paused'])?'En pausa · ':'').
                    ($local && $local['start']===$time.':00' && $local['tour_id']===(int)$link['tour_id']
                        ? $local['label']:'Revisar salida local')); ?></small><?php endif; ?>
          </div>
        <?php endforeach; ?>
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
