# TourFlow Connect 0.8.0 · Relevo de operaciones

Usar solo en WordPress desechable y aislado. Esta rama de laboratorio permite simular canales con material. La versión comercial de pruebas RC3 mantiene su propio núcleo y esquema. No instalar una línea encima de otra. No hay adaptadores oficiales activos, publicación externa ni credenciales de proveedores.

## Paquetes del ensayo

| Paquete | SHA-256 de la entrega |
|---|---|
| tourflow-lab-5.13.28-db1.48.0.zip | `83bf9fd8019734b2c875cfdb6080c7b150efed3c85778f7c1746a699867564b0` |
| tourflow-connect-0.8.0-lab.zip | `1744e5b593632c7452eeebbb8e4b163ec9cf130f1de4ec0d35999caf91cfab0f` |

El ZIP antiguo de operaciones 5.13.28 usa DB 1.47.0 y no sirve para este ensayo. El nuevo paquete se construye con el núcleo raíz corregido de tourflow/operaciones y la edición por defecto Pro. El satélite requiere la clase Equipment y DB 1.48.0. No usar la numeración para sustituir la versión de un sitio con datos.

Desde un checkout limpio con Git, PHP 8.4, Composer, zip y unzip, ejecutar el siguiente ejemplo. El script extrae el núcleo de HEAD y toma la carpeta de Connect del directorio de trabajo. Las fechas internas del ZIP pueden cambiar la huella al reconstruir.

```bash
dir=$(mktemp -d)
PHP_BIN=php8.4 COMPOSER_PHAR=/ruta/a/composer.phar tools/build-connect-lab.sh "$dir/dist"
```

Instalar primero el núcleo y después el satélite. Seguir la [guía del laboratorio](tourflow-connect/SANDBOX.md). Para repetir las pruebas automatizadas se requiere WP_ENVIRONMENT_TYPE local con usuario administrador 1, sin configuraciones previas de lotes ni vínculos. La prueba concurrente usa proc_open. Los ensayos crean datos y registros en el sitio de prueba.

```bash
export WP_ROOT=/ruta/al/wp-local TF_TEST_DISPOSABLE=yes
for test in connect-inventory connect-mappings connect-monitor connect-lab; do
  php8.4 "tests/$test.php" || exit 1
done
```

## Evidencia

Sobre ambos paquetes extraídos en WordPress local pasaron 26 comprobaciones de inventario entre canales, 18 de vínculos, 28 de monitor y 39 del ciclo de reservas. La prueba de inventario usa dos procesos PHP con conexiones independientes y comprueba que la última unidad solo se vende una vez entre el gestor y el canal. Sobre el checkout pasaron también las pruebas de material y PHPUnit con 162 pruebas y 327 aserciones. Se comprobó el ancho de Canales en Chromium a 320, 390, 768, 1024 y 1280 píxeles. Sin tráfico comercial.

En /gestor → Canales, la opción externa se fija a un lote y se controla junto con los recursos obligatorios. El cálculo usa personas por unidad y redondea hacia arriba por reserva. Cuatro dobles admiten como máximo ocho personas aunque la salida tenga diez plazas. Si reservan cinco, consumen tres dobles. Quedan dos plazas de dobles para otra reserva solapada. El monitor compara plazas disponibles, sin mezclar el dato con unidades físicas.

## Próxima intervención

Usar la [matriz de proveedores](tourflow-connect/PLATAFORMAS.md). Priorizar el contrato de conectividad de GetYourGuide y los requisitos de Viator. El método interno confirm convierte una retención, mientras que book crea una venta sin retención previa. Mantener el laboratorio privado. Diseñar la cola transaccional de cambios de cupo e incluir las demás actividades afectadas por un mismo lote. Antes de pasar capacidades a la línea comercial, validar compatibilidad de esquema y rendimiento. El bloqueo actual serializa las llamadas de laboratorio por sitio y comparte el bloqueo del catálogo con las ventas locales.
