# Connect 0.20.0 · Preparar un sandbox por operador

Rama `tourflow/operaciones`. Instalar TourFlow 5.13.31 DB 1.50.0 y Connect 0.20.0 en un WordPress aislado con PHP 8.1 o superior, InnoDB y HTTPS. Esta pareja corresponde a operaciones. No instalar el núcleo sobre la rama de producción ni sobre la candidata comercial 5.13.66.1. Si existe otro núcleo, identificar su versión, realizar copia de seguridad y preparar un sitio independiente.

## Despliegue de prueba

1. Confirmar la URL del sandbox, base de datos propia y acceso restringido. Desactivar pagos y bloquear correo, WhatsApp y tráfico externo por separado. Usar solo clientes ficticios. El perfil de Viator no bloquea esas comunicaciones de otros módulos.
2. En wp-config.php, antes de wp-settings.php, establecer las dos constantes una sola vez. No cambiar el entorno de una web de producción.

```php
define('WP_ENVIRONMENT_TYPE', 'staging');
define('TOURFLOW_CONNECT_LAB', true);
```

3. Instalar el núcleo con sus dependencias Composer de producción y activar después el satélite. La receta para empaquetar ambos desde la rama limpia es `tools/build-connect-lab.sh` con una carpeta nueva de destino. No instalar los dos plugins dentro de una misma carpeta.
4. Ajustar la zona geográfica en Ajustes → Generales. Comprobar la hora local del operador y guardar los enlaces permanentes. Usar una zona IANA con nombre, por ejemplo America/Cancun para Bacalar.
5. Con un administrador ir a **/gestor → Canales → Viator · Revisión**. Comprobar URL y zona. Cotejar Supplier Code con el CSV original antes de guardar. El proveedor queda fijado al perfil o catálogo inicial. Para otro operador usar un sitio limpio. No copiar datos reales entre clientes.
6. [Revisar el catálogo CSV](RELEVO-VIATOR-0180.md) y confirmar solo después de comprobar el proveedor. [Vincular las horas](RELEVO-VIATOR-0190.md) a salidas con capacidad, tarifas y material definidos. Una hora ausente requiere revisión.
7. Probar la disponibilidad desde Monitor de canales. Para simular reservas, elegir **Reservas de prueba**, confirmar aislamiento y guardar. Se exigen catálogo, HTTPS en la URL de inicio, tablas transaccionales y zona geográfica. Las nuevas operaciones book y hold requieren start_time y un vínculo por hora. La API de laboratorio queda limitada a administradores.
8. Probar con dos salidas ficticias. Retener dos plazas en la primera, comprobar cupos, repetir la misma referencia y cancelar. Volver a **Revisión** al terminar. Mantener sin activar las credenciales de los otros protocolos durante esta prueba.

## Límites y reversión

- El perfil es una opción por sitio, tfc_viator_site. Se compara proveedor, URL de inicio, ID del sitio, entorno y zona horaria. Ante diferencias se bloquean nuevas reservas, retenciones y confirmaciones de Viator. El cambio no cancela reservas previas. En revisión se puede consultar disponibilidad y cancelar por referencia. El inventario del WordPress de pruebas es real para ese sitio.
- Sin perfil se comienza en revisión. Solo los scripts CLI locales con TF_TEST_DISPOSABLE=yes conservan el ensayo anterior sin perfil. Los perfiles configurados también se respetan en CLI.
- Para detener el laboratorio volver a revisión, cancelar pruebas pendientes y desactivar Connect o definir TOURFLOW_CONNECT_LAB en false. Restaurar la instantánea si se necesita deshacer datos. No hay migración nueva del núcleo.
- El modo de prueba local no acredita acceso a Viator. Faltan el contrato técnico confirmado, el adaptador y la validación externa. No introducir contraseñas de Viator en este panel.

## Comprobaciones

Usar un WordPress desechable local con WP_ROOT y TF_TEST_DISPOSABLE=yes. Ejecutar `php tests/connect-mappings.php` para comprobar permisos, proveedor, revisión, activación, cambios de dominio y zona, retención, bloqueo de confirmación y cancelación. Repetir el ensayo en staging y comprobar que la sección y las rutas de laboratorio desaparecen en una instalación de prueba configurada como producción.
