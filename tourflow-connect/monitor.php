<?php
namespace TourFlowConnect;
defined('ABSPATH') || exit;
require __DIR__.'/styles.php';
?>
<style>
.tfc .summary h2{color:#fff}
.tfc .summary{padding:15px;border-radius:14px;background:#113638;color:#fff;display:grid;gap:12px}
.tfc .summary small,.tfc .summary a{color:#d2ede6}
.tfc .summary b{font-size:28px;display:block;font-variant-numeric:tabular-nums}
.tfc .summary a,.tfc summary{display:flex;align-items:center;min-height:44px;font-weight:650;cursor:pointer}
.tfc .summary a{border-top:1px solid #ffffff36}
.tfc .summary .line{justify-content:flex-start;gap:24px}
.tfc .log{padding:14px 0;border-top:1px solid #d5e5e2}
.tfc .log p{margin:6px 0}
.tfc .actions [aria-current=true]{background:#075b4c;color:white}
.tfc .summary .alert{color:#ffdc95}
.tfc details.box{padding-block:6px}
.tfc .check{padding:10px 0}
</style>
<section class="tfc">
  <div class="head"><h1>Monitor de canales</h1><span class="chip warn">Laboratorio</span></div>
  <p>Actividad local de las últimas 24 horas. Sin sincronización externa.</p>
  <div class="actions">
    <a href="<?php echo esc_url(\TourFlow\Panel\ManagerPanel::url('tf-connect')); ?>">Vínculos</a>
    <a href="#probe">Comprobar cupo</a>
    <a href="#history">Historial</a>
  </div>
  <?php if (!$summary) : ?><p role="alert">No se pudo iniciar el registro. Revisa los permisos de la base de datos.</p><?php endif; ?>
  <div class="grid">
  <?php foreach ($summary as $key=>$data) : ?>
    <div class="summary">
      <h2><?php echo esc_html(CHANNELS[$key]); ?></h2>
      <div class="line"><?php foreach (['received'=>'Altas','replays'=>'Repetidas','issues'=>'Incidencias'] as $field=>$title) : ?>
        <small class="<?php echo $field==='issues' && $data[$field] ? 'alert' : ''; ?>"><b><?php echo (int)$data[$field]; ?></b><?php echo esc_html($title); ?></small>
      <?php endforeach; ?></div>
      <small><?php echo esc_html($data['last_success'] ? 'Última respuesta válida · '.wp_date('d/m H:i',$data['last_success']) : 'Sin respuestas válidas en 24 h'); ?></small>
      <small>Desde hoy · <?php echo (int)$data['confirmed']; ?> confirmadas · <?php echo (int)$data['pending']; ?> pendientes</small>
      <a href="<?php echo esc_url(add_query_arg('channel',$key,$url).'#history'); ?>">Ver actividad →</a>
    </div>
  <?php endforeach; ?>
  </div>
  <details class="box"><summary>Comprobaciones del entorno</summary>
    <?php foreach ($health as $label=>$ok) : ?><div class="line check"><?php echo esc_html($label); ?><span class="chip <?php echo $ok?'':'warn'; ?>"><?php echo $ok?'Correcto':'Revisar'; ?></span></div><?php endforeach; ?>
    <p>Verifica aparte el bloqueo del correo saliente y de los pagos reales. HTTPS no acredita que el proveedor pueda acceder al sitio.</p>
  </details>
  <form class="box" method="post" id="probe" action="<?php echo esc_url($url.'#probe'); ?>" style="scroll-margin-top:68px">
    <h2>Comprobar cupo</h2>
    <p>Indica el cupo que has visto para compararlo con TourFlow. Puedes dejarlo vacío si solo quieres consultar el horario.</p>
    <?php if ($response!==null) : ?>
      <div class="box" role="status">
      <?php if (is_wp_error($response)) : ?>
        <strong><?php echo esc_html(event_label($response->get_error_code())); ?></strong>
      <?php else : ?>
        <strong><?php echo esc_html($response['available']?'El grupo tiene cupo':'El grupo no tiene cupo'); ?></strong>
        <p><?php echo esc_html('TourFlow · '.($response['remaining']===null?'sin límite':$response['remaining'].($response['capacity_unit']==='group'?' salidas privadas':' plazas'))); ?></p>
        <span class="chip <?php echo $response['comparison']==='match'?'':'warn'; ?>"><?php echo esc_html(['unknown'=>'Sin comparación','match'=>'El cupo coincide','mismatch'=>'Diferencia de cupo'][$response['comparison']]); ?></span>
      <?php endif; ?></div>
    <?php endif; ?>
    <?php if (!$links) : ?><p>Crea un vínculo para consultar cupo.</p><?php else : ?>
    <input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('tfc-probe')); ?>">
    <div class="grid">
      <label class="wide">Vínculo<select name="link" required>
        <?php foreach ($links as $hash=>$m) : ?>
          <option value="<?php echo esc_attr($hash); ?>" <?php selected($form['link']??'',$hash); ?>><?php echo esc_html(CHANNELS[$m['channel']].' · '.$m['product'].' / '.$m['option'].(isset($m['start_time'])?' · '.$m['start_time']:'').' · '.($slots[$m['schedule_id']??0]['label']??'Revisar horario')); ?></option>
        <?php endforeach; ?>
      </select></label>
      <label>Fecha local<input type="date" name="date" required value="<?php echo esc_attr($form['date']??current_time('Y-m-d')); ?>"></label>
      <?php foreach (['adults'=>'Adultos','children'=>'Niños','babies'=>'Bebés'] as $key=>$title) : ?>
        <label><?php echo esc_html($title); ?><input type="number" inputmode="numeric" name="<?php echo esc_attr($key); ?>" required min="<?php echo (int)($key==='adults'); ?>" max="255" value="<?php echo esc_attr($form[$key]??(int)($key==='adults')); ?>"></label>
      <?php endforeach; ?>
      <label>Cupo observado<input type="number" inputmode="numeric" name="observed_remaining" min="0" max="65535" placeholder="Opcional" value="<?php echo esc_attr($form['observed_remaining']??''); ?>"></label>
    </div>
    <p>Para salidas privadas indica 0 o 1. Esta consulta no crea reservas.</p>
    <div class="actions"><button class="primary">Consultar cupo local</button></div>
    <?php endif; ?>
  </form>
  <section class="box" id="history" style="scroll-margin-top:68px">
    <h2>Historial de pruebas</h2>
    <p>Hasta 40 operaciones recientes · <?php echo esc_html(wp_timezone_string()); ?></p>
    <nav class="actions">
    <?php foreach ([''=>'Todos']+CHANNELS as $key=>$name) : ?>
      <a aria-current="<?php echo $selected===$key?'true':'false'; ?>" href="<?php echo esc_url(add_query_arg(['channel'=>$key,'issues'=>(int)$issues],$url).'#history'); ?>"><?php echo esc_html($name); ?></a>
    <?php endforeach; ?>
    <a aria-current="<?php echo $issues?'true':'false'; ?>" href="<?php echo esc_url(add_query_arg(['channel'=>$selected,'issues'=>(int)!$issues],$url).'#history'); ?>">Solo incidencias</a></nav>
    <?php if (!$events) : ?><p>Sin operaciones para este filtro.</p><?php endif; ?>
    <?php foreach ($events as $e) :
        $m=$links[$e['mapping_key']]??null;
        $issue=$e['http_status']>=400 || $e['result']==='mismatch';
        ?>
      <div class="log">
        <small><?php echo esc_html(wp_date('d/m H:i:s',(int)$e['happened']).' · '.CHANNELS[$e['channel']]); ?></small>
        <div class="line"><strong><?php echo esc_html(OPERATIONS[$e['operation']]); ?></strong>
        <span class="chip <?php echo $issue?'warn':''; ?>"><?php echo esc_html(event_label($e['result']).($e['replayed']?' · Repetida':'')); ?></span></div>
        <p><?php echo esc_html(implode(' · ',array_filter([$e['service_date'],$m ? $m['product'].' / '.$m['option'].(isset($m['start_time'])?' · '.$m['start_time']:''):'',$e['booking_ref']]))); ?></p>
        <?php if ($e['remaining']!==null) : ?><p>TourFlow <?php echo (int)$e['remaining']; ?> · Observado <?php echo $e['observed']===null?'—':(int)$e['observed']; ?></p><?php endif; ?>
        <?php if ($m && $e['operation']==='availability' && $e['party']) : ?>
          <form method="post" class="actions" action="<?php echo esc_url($url.'#probe'); ?>">
            <?php $repeat=array_combine(['adults','children','babies'],explode(',',$e['party']))+[
                'link'=>$e['mapping_key'],'date'=>$e['service_date'],'observed_remaining'=>$e['observed'],'nonce'=>wp_create_nonce('tfc-probe')];
            foreach ($repeat as $key=>$value) : ?>
              <input type="hidden" name="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($value??''); ?>">
            <?php endforeach; ?>
            <button>Repetir consulta local</button>
          </form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </section>
</section>
