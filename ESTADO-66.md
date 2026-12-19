# TourFlow · Estado sobre 5.13.66

**[RC3 · Estado y pruebas del plugin](RELEVO-RC3.md)** · [Contrato de reservas para webs y aplicaciones](API-RESERVAS-RC3.md). La guía de RC2 se conserva como historial.


**[Relevo RC2 · Travel Motion y siguiente prioridad de marketplaces](RELEVO-RC2.md)** · Candidata aislada para pruebas. El desarrollo de la candidata no autoriza cambios en producción.


Se recuperó la [release privada 5.13.66 Pro Max](https://github.com/johelp/tourflow-builds/releases/tag/v5.13.66-pro_max). SHA-256 del original `9c6825a51e52bc7a1a72d32a57799f2389a16434aee75977f72b81e4dc340818`. La base comercial declara DB 1.47.0 y contiene fixed_options. Operaciones mantiene su núcleo 5.13.28, DB 1.48.0. No hay fusión entre las líneas. El parche para el ZIP se mantiene separado del plugin raíz. No instalar una línea encima de la otra.

## Qué se comprobó

El original pasó las 169 pruebas de e8148e2 (345 aserciones) y ya serializa los campos del formulario correcto. Con el ID de la variante, guardar mantuvo la referencia y el recuento. Sin JSON se preservó el precio. Con una lista vacía se borró la opción vendida. En instalación limpia se observaron 17 errores SQL al procesar el ENUM multilínea. POST /bookings omitía los nombres suministrados.

La candidata **5.13.66.1-rc1 Pro Max** conserva DB 1.47.0. Usa el ENUM en una línea, protege las opciones bajo transacción y compara su revisión. Restringe los cambios a las tarifas generales del tour y exige conservar una variante ya reservada. Para retirarla de la venta mantén su fila con cupo cero. POST /bookings admite participant_names como lista de nombres. Un ensayo de reserva por solicitud guardó ambos nombres. No se realizaron cobros.

WordPress 6.8.3, MariaDB 11.8.9, PHP 8.4.28. Instalación limpia sin errores SQL, 169 pruebas y 345 aserciones con el cargador de pruebas adaptado para incluir ManagerModules. Pasaron 12 comprobaciones de variantes y nombres y 9 de módulos en WordPress local. Se comprobó el ancho de la pantalla en Chromium a 320, 390, 768, 1024 y 1280 píxeles. ZIP de prueba generado localmente con SHA-256 `e7674e65756c223923285607135fd11cc9490df2f28a9de6f9e573312b912156`.

## Configuración

Administrador → /gestor → Módulos. Cada sitio conserva de inicio los módulos de su edición. Se puede cerrar el acceso del equipo a Modo campo, Partners y liquidaciones, y Habitaciones y disponibilidad. Las preferencias de interfaz no eliminan datos. En Pro Max existe otro control para cerrar nuevas ventas de Rooms por API y carrito. No cancela reservas existentes. Revisar también las páginas personalizadas y cachés del sitio. El gestor de operaciones admite además secciones opcionales registradas por extensiones.

Para Travel Motion desactivar Habitaciones y la venta de Rooms si se usa Pro Max. El hotel es contenido de la salida y las opciones doble y cuádruple son paquetes de viaje. En Caliafarm mantener Rooms según su operación. No se cambió la configuración de ningún cliente.

## Reproducir la candidata histórica RC1

Desde la rama tourflow/operaciones con acceso al repositorio de builds, usar una carpeta temporal vacía. El parche contiene las modificaciones completas de la candidata, incluidos los archivos nuevos.

```sh
dir=$(mktemp -d)
gh release download v5.13.66-pro_max -R johelp/tourflow-builds -p 'tourflow-v5.13.66-pro_max.zip' -D "$dir"
echo "9c6825a51e52bc7a1a72d32a57799f2389a16434aee75977f72b81e4dc340818  $dir/tourflow-v5.13.66-pro_max.zip" | sha256sum -c - || exit 1
unzip -q "$dir/tourflow-v5.13.66-pro_max.zip" -d "$dir"
git show fbaf401:tools/rc66/changes.diff | patch -d "$dir/amir-booking" -p1 || exit 1
(cd "$dir" && zip -qr tourflow-v5.13.66.1-rc1-pro_max.zip amir-booking)
```

La reconstrucción se cotejó archivo a archivo. Los tiempos internos pueden cambiar la huella de un ZIP nuevo. Para pruebas con datos ficticios usar un sitio local desechable y el núcleo candidato activo. Ejecutar con WP_ROOT apuntando a la instalación y TF_TEST_DISPOSABLE=yes los scripts tests/price-options-60.php y tests/manager-modules.php.

## Pendiente antes de publicar

Ensayar edición completa y concurrente con sesiones distintas, cambios de modelo de precio, restauración de copias y migración de un sitio con historial. Los IDs ya perdidos no se reparan automáticamente. Probar las restricciones de acceso con los roles reales y las plantillas públicas. Faltan flujo de transferencia y conciliación, pruebas externas de Redsys y marketplaces. No se han certificado los satélites de la entrega 5.13.60 con esta candidata. No se generaron versiones 5.13.66 Lite ni Pro.
