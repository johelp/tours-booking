<?php
namespace TourFlow\Panel;
use Endroid\QrCode\{QrCode,Bacon\MatrixFactory};
defined('ABSPATH') || exit;
$page=max(1,(int)($_GET['batch'] ?? 1));
$count=(int)ceil(count($item['serials'])/24);
$page=min($page,$count);
?>
<style>
.tf-tags{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:8px}
.tf-tags a{break-inside:avoid;border:1px dashed #82948c;text-align:center;padding:8px;overflow-wrap:anywhere;color:black;background:white;text-decoration:none}
.tf-tags img{display:block;width:100%;max-width:180px;margin:auto}
.tf-tag-actions>*{display:inline-block;margin:8px;padding:12px}
@media print{.tfp-sidebar,.tfp-topbar,.tf-tag-actions{display:none!important}.tfp-main{margin:0!important;padding:0!important}.tf-tags{grid-template-columns:repeat(3,1fr)}}
</style>
<nav class="tf-tag-actions"><a href="<?php echo esc_url(ManagerPanel::url('tf-equipment')); ?>">← Material</a>
<button type="button" onclick="window.print()">Imprimir página <?php echo $page.' / '.$count; ?></button>
<?php foreach ([-1,1] as $delta):
    if ($page+$delta<1 || $page+$delta>$count) continue; ?>
<a href="<?php echo esc_url(ManagerPanel::url('tf-equipment',['labels'=>$labels,'batch'=>$page+$delta])); ?>"><?php echo $delta<0?'Anterior':'Siguiente'; ?></a>
<?php endforeach; ?></nav>
<?php if (!class_exists(MatrixFactory::class)): ?>
<p>Instala las dependencias de Composer para generar los códigos QR.</p>
<?php else: ?>
<div class="tf-tags">
<?php foreach (array_slice($item['serials'],24*($page-1),24,true) as $hash=>$code):
    $link=ManagerPanel::manager_url('tf-equipment',['unit'=>$hash]);
    // Four-module quiet zone. Only integer coordinates enter the SVG.
    $matrix=(new MatrixFactory())->create(new QrCode($link));
    $size=$matrix->getBlockCount();
    $outer=$size+8;
    $path='';
    for ($y=0;$y<$size;$y++) {
        for ($x=0;$x<$size;$x++) {
            if ($matrix->getBlockValue($y,$x)) $path.='M'.($x+4).' '.($y+4).'h1v1h-1z';
        }
    }
    $image='data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$outer.' '.$outer.'" shape-rendering="crispEdges"><rect width="100%" height="100%" fill="white"/><path d="'.$path.'"/></svg>'); ?>
<a href="<?php echo esc_url($link); ?>"><img alt="QR" src="<?php echo esc_attr($image); ?>"><strong><?php echo esc_html($code); ?></strong><br><?php echo esc_html($item['name']); ?></a>
<?php endforeach; ?></div>
<?php endif; ?>
