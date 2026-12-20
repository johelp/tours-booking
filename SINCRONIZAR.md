# Continuar TourFlow desde otro equipo

**[TourFlow 5.13.32 · Operaciones en wp-admin y /gestor](RELEVO-ADMIN-51332.md)** · Laboratorio DB 1.50.0 con Connect 0.20.0.

**[Connect 0.20.0 · Perfil Viator por instalación y guía de sandbox](RELEVO-VIATOR-0200.md)** · TourFlow 5.13.31 DB 1.50.0. Pruebas internas, sin conexión externa con Viator.

**[Connect 0.19.0 · Vínculos Viator por salida](RELEVO-VIATOR-0190.md)** · [Catálogo CSV](RELEVO-VIATOR-0180.md). Laboratorio local. API de Viator pendiente.

**[Connect 0.17.0 · Modificaciones OCTO, grupos, horarios abiertos y diagnóstico](RELEVO-CONNECT-0170.md)** · [Reservas OCTO](RELEVO-OCTO-0140.md) · [GetYourGuide](RELEVO-GYG-0120.md). Laboratorio con TourFlow 5.13.31 DB 1.50.0.


La entrega 5.13.31 está en la rama `tourflow/operaciones` de [johelp/tours-booking](https://github.com/johelp/tours-booking/tree/tourflow/operaciones). Usa una cuenta con acceso al repositorio.

## Primera copia para desarrollo

Instala Git, PHP 8.1 o superior y Composer 2. Ejecuta en la carpeta donde quieras guardar el proyecto.

```sh
git clone --branch tourflow/operaciones https://github.com/johelp/tours-booking.git
cd tours-booking
composer install --optimize-autoloader
git status -sb
git log -1 --oneline
```

El widget compilado está en Git. Para ejecutar PHPUnit usa `php vendor/bin/phpunit`. Para una instalación sin herramientas de desarrollo usa `composer install --no-dev --optimize-autoloader`.

## Copia existente

Primero comprueba con `git status` que tus cambios locales estén guardados. Desde el repositorio ejecuta lo siguiente.

```sh
git fetch origin
git switch tourflow/operaciones
git pull --ff-only origin tourflow/operaciones
composer install --optimize-autoloader
```

Si tu clon solo descarga main, añade antes la rama con `git remote set-branches --add origin tourflow/operaciones` y repite desde el fetch. Si Git informa de una divergencia, revisa los commits de ambos equipos antes de fusionar.

## WordPress de pruebas

Para instalar desde el panel usa el ZIP de una sola edición del núcleo y activa después los ZIP de los satélites por separado. El ZIP de código de GitHub carece de las dependencias de Composer. Para probar Bot Connector 0.4.0 usa WordPress 6.5 o superior y conserva el directorio del núcleo como `amir-booking`.

Git sincroniza código y documentación. Para reproducir un sitio también necesitas una copia protegida de su base de datos, subidas y configuración. Mantén fuera de Git las claves, los datos de clientes y wp-config.php. En un entorno de ensayo desactiva los cobros y envíos reales. Consulta [operaciones](OPERACIONES.md) y el [roadmap](ROADMAP.md).
