<?php
namespace TourFlowConnect;
defined( 'ABSPATH' ) || exit;
?>
<style>
.tfc{max-width:980px;margin:auto;color:#163536;overflow-wrap:anywhere}
.tfc *{box-sizing:border-box}
.tfc h1,.tfc h2,.tfc p{margin:0;line-height:1.4}
.tfc h1{font-size:28px;letter-spacing:-.6px}
.tfc h2{font-size:18px}
.tfc p,.tfc small{color:#516565;font-size:14px}
.tfc .head,.tfc .line{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}
.tfc .box{padding:18px;margin:14px 0;border-radius:16px;background:white;border:1px solid #d5e5e2}
.tfc .chip{display:inline-block;font-size:12px;font-weight:700;border-radius:10px;padding:6px 10px;background:#d7f6e8;color:#10563f}
.tfc .warn{background:#fff0d9;color:#794115}
.tfc .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,240px),1fr));gap:14px;margin:14px 0}
.tfc .grid label{display:grid;gap:6px;min-width:0;font-size:14px;font-weight:600}
.tfc .grid .wide{grid-column:1/-1}
.tfc .grid :is(input,select),.tfc input[type=search]{border:1px solid #bacfcd;border-radius:9px;font-size:16px;min-height:46px;padding:8px 10px;width:100%;max-width:100%;min-width:0;background-color:white;color:inherit}
.tfc input[type=search]{margin:12px 0 0}
.tfc .actions{display:flex;align-items:center;flex-wrap:wrap;gap:8px;margin:12px 0 0}
.tfc .actions :is(button,a){display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:8px 12px;border:1px solid #b6d6d1;color:#075b4c;background:white;text-decoration:none;border-radius:10px;font-size:14px;font-weight:650;cursor:pointer}
.tfc .actions .primary{background:#075b4c;color:white;border-color:#075b4c}
.tfc .actions .remove{color:#9e342b}
.tfc article h3{margin:0;font-size:17px}
.tfc article p{margin:10px 0}
.tfc article code{white-space:normal;font-size:14px;background:#eef5f4;border-radius:5px;padding:2px 4px}
.tfc #tfc-form{scroll-margin-top:70px}
.tfc article[hidden]{display:none}
@media(max-width:520px){.tfc .box{padding:14px}.tfc .actions>*{flex:1}.tfc .actions .primary{flex-basis:100%}}
</style>
<section class="tfc">
  <div class="head"><h1>Canales</h1><span class="chip warn">Laboratorio</span></div>
  <p>Vincula cada opción externa a una salida de TourFlow. Las pruebas usan el cupo local y no se envían a los marketplaces.</p>
  <?php if ($error) : ?><p role="alert" class="box warn"><?php echo esc_html($error); ?></p>
  <?php elseif (isset($_GET['saved'])) : ?><p role="status" class="box">Cambios guardados.</p><?php endif; ?>
  <form class="box" id="tfc-form" method="post" action="<?php echo esc_url($url); ?>">
    <h2><?php echo $editing ? 'Editar vínculo' : 'Nuevo vínculo'; ?></h2>
    <?php $fields($editing ? $edit : ''); ?>
    <?php if ($slots) : ?>
    <div class="grid">
      <label>Canal<select name="channel" required>
        <?php foreach (CHANNELS as $key=>$name) : ?><option value="<?php echo esc_attr($key); ?>" <?php selected($editing['channel']??'', $key); ?>><?php echo esc_html($name); ?></option><?php endforeach; ?>
      </select></label>
      <label>Código de producto<input name="product" required maxlength="80" pattern="[A-Za-z0-9._:\-]+" autocapitalize="off" placeholder="Ej. RUTA-12" value="<?php echo esc_attr($editing['product']??''); ?>"></label>
      <label>Código de opción<input name="option" required maxlength="80" pattern="[A-Za-z0-9._:\-]+" autocapitalize="off" placeholder="Ej. AM" value="<?php echo esc_attr($editing['option']??''); ?>"></label>
      <label class="wide">Actividad y horario<select name="slot" required>
        <option value="">Selecciona una salida</option>
        <?php foreach ($slots as $key=>$slot) : ?><option value="<?php echo (int)$key; ?>" <?php selected($editing['schedule_id']??'', $key); ?>><?php echo esc_html($slot['label']); ?></option><?php endforeach; ?>
      </select></label>
      <label class="wide">Material<select name="equipment">
        <option value="required">Requiere material o está por verificar</option>
        <option value="none" <?php selected(($editing['requires_equipment']??true)===false); ?>>No necesita material</option>
      </select></label>
    </div>
    <p>Si la salida necesita material, las reservas de prueba quedan bloqueadas hasta verificar el inventario.</p>
    <div class="actions"><button class="primary" name="action" value="save"><?php echo $editing ? 'Guardar cambios' : 'Crear vínculo'; ?></button>
    <?php if ($editing) : ?><a href="<?php echo esc_url($url); ?>">Cancelar</a><?php endif; ?></div>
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
      $state = !empty($row['paused']) ? 'En pausa' : (!$valid ? 'Revisar horario' :
          (($row['requires_equipment']??true)!==false ? 'Material sin verificar' : 'Listo para pruebas'));
      ?>
    <article class="box">
      <div class="line"><h3><?php echo esc_html(CHANNELS[$row['channel']??'']??'Canal externo'); ?></h3>
        <span class="chip <?php echo $state==='Listo para pruebas'?'':'warn'; ?>"><?php echo esc_html($state); ?></span>
      </div>
      <p>Producto <code><?php echo esc_html($row['product']??''); ?></code> · Opción <code><?php echo esc_html($row['option']??''); ?></code></p>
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
  const items=document.querySelectorAll('.tfc article');
  items.forEach(item=>item.hidden=!item.textContent.toLowerCase().includes(term));
  document.getElementById('tfc-empty').hidden=Array.from(items).some(item=>!item.hidden);
});
</script>
