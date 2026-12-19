# Pruebas locales sobre 5.13.60

Parche de trabajo para la carpeta amir-booking de Pro Max RC1 generada según [PAQUETES-60.md](../../PAQUETES-60.md). No aplicar sobre operaciones ni sobre otra versión. No se ha generado una release de RC2. Mantener el sitio de pruebas aislado.

1. Desde una copia descomprimida de RC1 aplicar `patch -p1 < /ruta/al/repo/tools/rc2/changes.diff`. Copiar también `includes/panel/class-manager-modules.php` de la rama operaciones a la misma ruta en la copia. Para las pruebas PHPUnit de e8148e2 cargar esa clase en tests/bootstrap.php antes del gestor de reservas de Rooms.
2. En un WordPress local desechable y sin clientes, con el plugin de prueba activo, ejecutar desde el repositorio `WP_ROOT=/ruta/wp TF_TEST_DISPOSABLE=yes php tests/price-options-60.php` y luego el mismo comando con tests/manager-modules.php. El segundo requiere que el sitio aún no tenga preferencias de módulos.
3. En /gestor → Módulos un administrador puede desactivar accesos del gestor y, por separado, las altas de Rooms. Mantener activos los accesos necesarios para atender reservas existentes. Las secciones opcionales de operaciones conservan sus reglas de cupo e inventario. No se desinstalan satélites.
4. Antes de publicar, revisar sobre 5.13.66 los guardados completos de administrador y gestor, los cambios de modelo de precio, los conflictos concurrentes y la conservación de reservas antiguas. No se reconstruyen vínculos de opciones perdidos antes de aplicar el cambio.
