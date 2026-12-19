# Continuar TourFlow desde otro equipo

**[Connect 0.9.0 · Disponibilidad GetYourGuide en pruebas](RELEVO-GYG-090.md)** · [Configurar el piloto](tourflow-connect/PLATAFORMAS.md).

**[Connect 0.8.0 · Laboratorio de inventario y canales](RELEVO-CONNECT-080.md)** · [Estado de las API de proveedores](tourflow-connect/PLATAFORMAS.md). Usar el núcleo de operaciones DB 1.48.0 en un sitio de pruebas independiente de RC3.


La entrega 5.13.28 está en la rama `tourflow/operaciones` de [johelp/tours-booking](https://github.com/johelp/tours-booking/tree/tourflow/operaciones). Usa una cuenta con acceso al repositorio.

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
