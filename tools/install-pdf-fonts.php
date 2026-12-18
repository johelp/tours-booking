<?php
// TCPDF 7 no incluye las métricas. Restaurarlas tras cada instalación de Composer.
$target = ($argv[1] ?? dirname(__DIR__)) . '/vendor/tecnickcom/tc-lib-pdf-font/target/fonts';
foreach (['core', 'dejavu'] as $family) {
    $dir = "$target/$family";
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        throw new RuntimeException("No se pudo crear $dir");
    }
    foreach (glob(__DIR__ . "/pdf-fonts/$family/*") as $file) {
        if (!copy($file, $dir . '/' . basename($file))) {
            throw new RuntimeException("No se pudo copiar $file");
        }
    }
}
foreach (['core/helvetica.json', 'dejavu/dejavusans.json', 'dejavu/dejavusans.z'] as $file) {
    if (!is_readable("$target/$file")) {
        throw new RuntimeException("Falta $file");
    }
}
