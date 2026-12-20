<?php
namespace TourFlowConnect;
defined( 'ABSPATH' ) || exit;
$lots = inventory_supported() ? \AmirBooking\Core\Equipment::catalog() : [];
?>
<?php require __DIR__.'/styles.php'; ?>
<section class="tfc">
  <div class="head"><h1>Canales</h1><span class="chip warn">Laboratorio</span></div>
  <?php require __DIR__."/dashboard.php"; ?>
  <?php require __DIR__.'/viator-settings.php'; ?>
  <?php require __DIR__."/viator-panel.php"; ?>
  <?php if (Octo\active()) : ?>
    <details class="box">
      <summary><?php echo Octo\writes_enabled() ? 'OCTO · Reservas de prueba' : 'OCTO · Solo lectura'; ?></summary>
      <p>Catálogo y plazas por horario. <?php echo Octo\writes_enabled() ? 'Las reservas descuentan plazas y material. Usa datos ficticios.' : 'Las reservas por OCTO están desactivadas.'; ?></p>
      <p>Para cada producto autorizado vincula un código de opción por horario, con la misma actividad y el mismo lote.</p>
      <p>Productos · <?php echo esc_html(implode(', ', TFC_OCTO_PRODUCTS)); ?></p>
      <code><?php echo esc_html(rest_url('tourflow-octo/v1')); ?></code>
    </details>
  <?php endif; ?>
  <?php if (GYG\notify_enabled()) :
    $destination = GYG\notify_destination();
    $pause = (int)get_option(GYG\NOTIFY_PAUSE,0); ?>
    <section class="box">
      <div class="head"><h2>Cupo · GetYourGuide</h2>
      <span class="chip warn"><?php echo !$destination ? 'Sin conexión configurada' : ($pause>time() ? 'En pausa' : 'Entorno de pruebas'); ?></span></div>
      <?php foreach (TFC_GYG_PRODUCTS as $product) :
        $state = get_option(GYG\notify_key($product),[]);
        $pending = count($state['pending'] ?? []);
        $blocked = !empty($state['blocked']);
        $last = $state['result'] ?? '';
        $retry = max($pause,$state['next'] ?? 0);
        $label = ['mapping_error'=>'Revisar vínculo','configuration'=>'Falta configuración','network_error'=>'Error de red',
                  'INVALID_PRODUCT'=>'Producto rechazado','HTTP 202'=>'Aviso aceptado'][$last] ?? $last;
      ?>
        <article class="box">
          <div class="line"><strong><?php echo esc_html($product); ?></strong>
            <span class="chip <?php echo ($blocked || $pending || $last==='mapping_error')?'warn':''; ?>">
              <?php echo $blocked ? 'Bloqueado' : (int)$pending.' pendientes'; ?>
            </span>
          </div>
          <p><?php echo esc_html(isset($state['checked']) ? 'Última revisión · '.wp_date('d/m H:i',$state['checked']) : 'Pendiente de primera revisión'); ?></p>
          <?php if ($label) : ?><p><?php echo esc_html($label); ?></p><?php endif; ?>
          <?php if (!empty($state['accepted'])) : ?><p>Última aceptación · <?php echo esc_html(wp_date('d/m H:i',$state['accepted'])); ?></p><?php endif; ?>
          <?php if (!$blocked && $pending && $retry>time()) : ?><p>Reintento a partir de <?php echo esc_html(wp_date('d/m H:i',$retry)); ?></p><?php endif; ?>
          <?php if ($blocked && current_user_can('manage_options')) : ?>
            <form method="post" class="actions">
              <input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('tfc-resume-'.$product)); ?>">
              <button name="resume_gyg" value="<?php echo esc_attr($product); ?>">Reanudar tras corregir</button>
            </form>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </section>
  <?php endif; ?>
  <?php if (defined('TFC_GYG_TEST') && TFC_GYG_TEST === true) : ?>
    <details class="box">
      <summary>GetYourGuide · Pruebas de esta instalación</summary>
      <p>Usa el mismo producto para todos los horarios de una opción. Elige un código de opción distinto por hora y conserva la misma actividad y el mismo lote.</p>
      <p>La consulta requiere HTTPS, credenciales de prueba y un producto autorizado. <?php echo GYG\holds_enabled() ? 'Carrito activo. Las retenciones descuentan plazas y material durante 60 minutos.' : 'Solo lectura. El carrito está desactivado.'; ?></p>
      <p><?php echo GYG\bookings_enabled() ? 'Confirmación y cancelación de compras activas. Usa solo viajeros ficticios.' : 'Confirmación de compras desactivada.'; ?></p>
      <?php foreach (array_merge(['get-availabilities'], GYG\holds_enabled() ? ['reserve','cancel-reservation'] : [], GYG\bookings_enabled() ? ['book','cancel-booking'] : []) as $endpoint) : ?>
        <p><code><?php echo esc_html(rest_url("tourflow-gyg/1/$endpoint/")); ?></code></p>
      <?php endforeach; ?>
    </details>
  <?php endif; ?>
  <?php if ($error) : ?><p role="alert" class="box warn"><?php echo esc_html($error); ?></p>
  <?php elseif (isset($_GET['saved'])) : ?><p role="status" class="box">Cambios guardados.</p><?php endif; ?>
  <form class="box" id="tfc-form" method="post" action="<?php echo esc_url(add_query_arg(array_filter(['edit'=>$edit,'departure'=>$selectedKey]),$url).'#tfc-form'); ?>">
    <h2><?php echo $editing ? 'Editar vínculo' : 'Nuevo vínculo'; ?></h2>
    <?php $fields($editing ? $edit : ''); ?>
    <?php
    $choices=$slots;
    if ($departure) {
        $choices=Viator\has_start($catalog,$departure)
            ? array_filter($slots,static fn($s)=>$s['start']===$departure['start_time'].':00') : [];
        $entry=$catalog['items'][$departure['product'].'/'.$departure['option']]??[];
        ?>
        <p><strong><?php echo esc_html($entry['name']??'Opción retirada del catálogo'); ?></strong></p>
        <p><?php echo esc_html('Viator · '.$departure['product'].' / '.$departure['option'].' · '.$departure['start_time'].' · '.wp_timezone_string()); ?></p>
        <?php foreach (['channel','product','option','supplier','start_time'] as $field) : ?>
          <input type="hidden" name="<?php echo esc_attr($field); ?>" value="<?php echo esc_attr($departure[$field]); ?>">
        <?php endforeach; ?>
        <input type="hidden" name="catalog_revision" value="<?php echo esc_attr(revision($catalog)); ?>">
        <?php if ($editing && !isset($editing['start_time'])) : ?><p>El vínculo anterior pasará a exigir esta hora en las consultas y reservas nuevas.</p><?php endif; ?>
    <?php } ?>
    <?php if ($choices) : ?>
    <div class="grid">
      <?php if (!$departure) : ?>
      <label>Canal<select name="channel" required>
        <?php foreach (CHANNELS as $key=>$name) : ?><option value="<?php echo esc_attr($key); ?>" <?php selected($editing['channel']??'', $key); ?>><?php echo esc_html($name); ?></option><?php endforeach; ?>
      </select></label>
      <label>Código de producto<input name="product" required maxlength="80" pattern="[A-Za-z0-9._:\-]+" autocapitalize="off" placeholder="Ej. RUTA-12" value="<?php echo esc_attr($editing['product']??''); ?>"></label>
      <label>Código de opción<input name="option" required maxlength="80" pattern="[A-Za-z0-9._:\-]+" autocapitalize="off" placeholder="Ej. AM" value="<?php echo esc_attr($editing['option']??''); ?>"></label>
      <?php endif; ?>
      <label class="wide">Actividad y horario<select name="slot" required>
        <option value="">Selecciona una salida</option>
        <?php foreach ($choices as $key=>$slot) : ?><option value="<?php echo (int)$key; ?>" <?php selected($editing['schedule_id']??'', $key); ?>><?php echo esc_html($slot['label']); ?></option><?php endforeach; ?>
      </select></label>
      <label class="wide">Material<select name="equipment">
        <option value="required">Requiere material o está por verificar</option>
        <option value="none" <?php selected(($editing['requires_equipment']??true)===false); ?>>No necesita material</option>
        <?php foreach ($lots as $lotId=>$lot) : ?>
          <option value="lot:<?php echo esc_attr($lotId); ?>" <?php selected($editing['inventory']['lot']??'', $lotId); ?>><?php echo esc_html($lot['name'].' · '.$lot['seats'].' plazas/unidad · '.substr($lotId,0,6)); ?></option>
        <?php endforeach; ?>
      </select></label>
    </div>
    <p>Elige un lote vinculado a la actividad. Si hay alternativas, selecciona la que vende esta opción. Se aplican también los lotes obligatorios.</p>
    <div class="actions"><button class="primary" name="action" value="save"><?php echo $editing ? 'Guardar cambios' : 'Crear vínculo'; ?></button>
    <?php if ($editing || $departure) : ?><a href="<?php echo esc_url($url); ?>">Cancelar</a><?php endif; ?></div>
    <?php else : ?><p>Sin horarios compatibles. Activa un horario de una actividad propia con reserva directa.</p><?php endif; ?>
  </form>
  <h2>Vínculos (<?php echo count($rows)+count($code); ?>)</h2>
  <?php if ($rows || $code) : ?>
  <input type="search" aria-label="Buscar vínculos" placeholder="Buscar canal, código o actividad" id="tfc-search">
  <p id="tfc-empty" role="status" hidden>Sin coincidencias.</p>
  <?php else : ?><p>Aún no hay vínculos.</p><?php endif; ?>
  <?php foreach (array_merge($rows,$code) as $id=>$row) :
      $managed = is_string($id);
      $slot = $slots[$row['schedule_id']??0] ?? null;
      $valid = $slot && $slot['tour_id']===(int)($row['tour_id']??0);
      if (isset($row['start_time'])) {
          $valid=$valid && $slot['start']===$row['start_time'].':00' && Viator\has_start($catalog,$row);
      }
      $lotId = $row['inventory']['lot'] ?? '';
      $bound = $valid && $lotId && inventory_binding($lots, $slot['tour_id'], $lotId) === $row['inventory'];
      $state = !empty($row['paused']) ? 'En pausa' : (!$valid ? 'Revisar horario' :
          (!$bound && (($row['requires_equipment']??true)!==false || (class_exists(\AmirBooking\Core\Equipment::class) && \AmirBooking\Core\Equipment::linked((int)$row['tour_id']))) ? 'Material sin verificar' : 'Listo para pruebas'));
      ?>
    <article class="box tfc-link">
      <div class="line"><h3><?php echo esc_html(CHANNELS[$row['channel']??'']??'Canal externo'); ?></h3>
        <span class="chip <?php echo $state==='Listo para pruebas'?'':'warn'; ?>"><?php echo esc_html($state); ?></span>
      </div>
      <?php if ($bound) : ?><p>Material · <?php echo esc_html($lots[$lotId]['name']); ?></p><?php endif; ?>
      <p>Producto <code><?php echo esc_html($row['product']??''); ?></code> · Opción <code><?php echo esc_html(($row['option']??'').(isset($row['start_time'])?' · '.$row['start_time']:'')); ?></code></p>
      <strong><?php echo esc_html($valid ? $slot['label'] : 'Horario no disponible'); ?></strong>
      <?php if ($managed) : ?>
      <form class="actions" method="post" action="<?php echo esc_url($url); ?>">
        <?php $fields($id); ?>
        <a href="<?php echo esc_url(add_query_arg('edit',$id,$url).'#tfc-form'); ?>">Editar</a>
        <button name="action" value="toggle"><?php echo $row['paused']?'Reanudar':'Pausar'; ?></button>
        <button class="remove" name="action" value="delete" onclick="return confirm('¿Eliminar este vínculo? Las reservas existentes se conservan.')">Eliminar</button>
      </form>
      <?php else : ?><p>Definido por código · Solo lectura</p><?php endif; ?>
    </article>
  <?php endforeach; ?>
</section>
<script>
document.getElementById('tfc-search')?.addEventListener('input',function(){
  const term=this.value.trim().toLowerCase();
  const items=document.querySelectorAll('.tfc .tfc-link');
  items.forEach(item=>item.hidden=!item.textContent.toLowerCase().includes(term));
  document.getElementById('tfc-empty').hidden=Array.from(items).some(item=>!item.hidden);
});
</script>
