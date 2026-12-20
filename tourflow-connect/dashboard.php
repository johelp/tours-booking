<?php
namespace TourFlowConnect;
defined('ABSPATH') || exit;
?>
<section aria-label="Conexiones" class="tfc-status">
  <div class="head">
    <h2>Conexiones</h2>
    <a href="<?php echo esc_url(\TourFlow\Panel\ManagerPanel::url('tf-monitor')); ?>">Actividad de canales →</a>
  </div>
  <p>Diagnóstico local · No verifica el acceso externo.</p>
  <?php if (!is_ssl() || wp_parse_url(home_url(),PHP_URL_SCHEME)!=='https') : ?>
    <p class="chip warn">Revisa HTTPS en WordPress y en el servidor.</p>
  <?php endif; ?>
  <?php if (!inventory_transactional()) : ?>
    <p class="chip warn">Revisa InnoDB en las tablas de opciones y reservas.</p>
  <?php endif; ?>
  <div class="grid">
  <?php foreach (['gyg'=>'GetYourGuide','octo'=>'OCTO'] as $channel=>$name) :
      $report=connection_report($channel);
      $incident=get_transient('tfc_incident_'.$channel);
      $issues=$report['issues'];
      if ($incident && isset(INCIDENTS[$incident['reason']])) {
          array_unshift($issues,wp_date('d/m H:i',$incident['time']).' · '.$incident['operation'].' · '.INCIDENTS[$incident['reason']]);
      }
  ?>
    <article class="box">
      <div class="line"><strong><?php echo esc_html($name); ?></strong>
        <span class="chip <?php echo $issues?'warn':''; ?>"><?php echo $issues?'Revisar':esc_html($report['mode']); ?></span>
      </div>
      <?php if ($report['mode']!=='Desactivado') : ?>
        <p><?php echo esc_html(($issues?$report['mode'].' · ':'').$report['valid'].' de '.$report['total'].' productos vinculados'); ?></p>
      <?php endif; ?>
      <?php if ($issues) : ?>
        <details open><summary>Incidencias (<?php echo count($issues); ?>)</summary>
          <ul><?php foreach ($issues as $issue) : ?><li><?php echo esc_html($issue); ?></li><?php endforeach; ?></ul>
        </details>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>
  </div>
  <p>Viator y Tripadvisor · Solo vínculos internos. Sin sincronización directa.</p>
</section>
