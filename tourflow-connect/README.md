# TourFlow Connect 0.20.0 · Laboratorio

[Configurar el proveedor de Viator por instalación](https://github.com/johelp/tours-booking/blob/tourflow/operaciones/RELEVO-VIATOR-0200.md). En staging se empieza en revisión. Para simular reservas activar el perfil de pruebas.

[Vincular cada hora de Viator a una salida local](https://github.com/johelp/tours-booking/blob/tourflow/operaciones/RELEVO-VIATOR-0190.md). Consultas de laboratorio por hora con start_time.

[Guía del catálogo CSV de Viator](https://github.com/johelp/tours-booking/blob/tourflow/operaciones/RELEVO-VIATOR-0180.md). Solo referencia local, sin sincronización con el proveedor.

[Cambios OCTO, grupos privados, horario abierto y diagnóstico móvil](https://github.com/johelp/tours-booking/blob/tourflow/operaciones/RELEVO-CONNECT-0170.md). Las modalidades se activan por producto.
Para la prueba independiente de catálogo, disponibilidad y reservas OCTO consultar [la matriz de canales](PLATAFORMAS.md).
Plugin privado de pruebas para TourFlow 5.13.31. La consulta de cupo, el carrito y la confirmación de GetYourGuide tienen activación separada. Las retenciones escriben en el inventario de esta instalación. Ver [configuración y límites](PLATAFORMAS.md).

Los avisos automáticos de cupo están desactivados por defecto. Consulta [activación y límites de WP-Cron](PLATAFORMAS.md#avisos-de-cupo-en-el-laboratorio) antes de habilitarlos.

## Entorno

Utiliza una instalación desechable con tablas InnoDB, sin notificaciones ni integraciones de producción. Las reservas se escriben en la tabla de TourFlow y consumen cupo real de esa instalación. Aparecen en el calendario y pueden alterar informes y activar tareas en segundo plano. No lo habilites en una copia que envíe correos o publique cupos.

Instala el núcleo y este satélite. Configura WP_ENVIRONMENT_TYPE como local, development o staging y define TOURFLOW_CONNECT_LAB con el booleano true en wp-config.php. Solo se registran rutas con estas condiciones y un esquema de datos actualizado. Para las rutas internas se exige un administrador autenticado con manage_options.

## Vincular productos desde el móvil

Entra en **/gestor → Canales** con un administrador o un Tour Manager con manage_amir_booking. Las rutas REST de ensayo siguen reservadas a administradores. Si falta la sección, comprueba el tipo de entorno, la constante de laboratorio, la activación del satélite y la versión 5.13.31 del núcleo.

1. Elige Viator, GetYourGuide o Tripadvisor. Introduce los códigos del producto y de la opción de prueba. Se distinguen mayúsculas y minúsculas. Se admiten letras ASCII, números, punto, dos puntos, guion y guion bajo, hasta 80 caracteres.
2. Elige la actividad y el horario conjunto. Solo aparecen actividades directas activas, con horarios activos, sin proveedor externo, petición previa ni presupuesto a medida.
3. Si hay material, selecciona el lote vinculado a la actividad. Cuando existan alternativas, elige la que corresponde a la opción externa. Por defecto queda pendiente la verificación de material. Selecciona «No necesita material» únicamente si corresponde. Pulsa «Crear vínculo».
4. Usa el buscador por canal, producto, opción o actividad. Editar conserva la pausa. Pausar impide las nuevas consultas de cupo, altas y retenciones de esa opción. Las operaciones sobre referencias ya creadas, incluida la confirmación de una retención, siguen disponibles. Eliminar un vínculo conserva las reservas.
5. Cada combinación de canal, producto y opción debe ser única. Si cambia la lista en otro dispositivo, revisa el nuevo estado antes de guardar. «Listo para pruebas» solo indica que hay un horario vinculado sin bloqueo por material. La disponibilidad se comprueba por fecha y grupo con la API local.

## Correspondencias por código

Los vínculos de código aparecen en modo de solo lectura y no se copian al guardar desde el panel. Si una configuración externa introduce un duplicado, la API rechaza esa combinación por ambigua. Para configurar una alternativa al formulario, en un plugin local de ensayo define la correspondencia con los identificadores reales de un tour de prueba sin material y un horario suyo. Una sola correspondencia por canal, producto y opción.

```php
add_filter('tourflow_connect_lab_mappings', static function ($rows) {
    foreach (['viator', 'getyourguide', 'tripadvisor'] as $channel) {
        $rows[] = [
            'channel' => $channel, 'product' => 'route', 'option' => 'am',
            'tour_id' => 12, 'schedule_id' => 3, 'requires_equipment' => false,
        ];
    }
    return $rows;
});
```

La omisión del indicador de material bloquea la operación. Las actividades de proveedor, a medida o bajo petición quedan fuera del ensayo.

## Contrato interno

Enviar JSON autenticado por POST a /wp-json/tourflow-connect/v1/lab/ seguido de la operación. Si se usa la sesión de WordPress, adjuntar la cabecera X-WP-Nonce de REST.

| Operación | Ejemplo de cuerpo |
|---|---|
| availability | `{"channel":"viator","product":"route","option":"am","date":"2027-06-15","adults":2}` |
| hold | `{"channel":"viator","product":"route","option":"am","date":"2027-06-15","adults":2,"reference":"HOLD-001"}` |
| confirm | `{"channel":"viator","reference":"HOLD-001"}` |
| status | `{"channel":"viator","reference":"HOLD-001"}` |
| book | `{"channel":"viator","product":"route","option":"am","date":"2027-06-15","adults":2,"reference":"TEST-001"}` |
| cancel | `{"channel":"viator","reference":"TEST-001"}` |

La fecha se interpreta en la zona del sitio. children y babies son enteros opcionales. Se exige al menos un adulto. No enviar información personal. El ensayo usa datos ficticios, total cero y pasarela tfc_lab. No cubre cobro, liquidación, generación de vales ni notificaciones de producción.

La clave de reintento combina canal y referencia. Repetir una venta cancelada devuelve su estado actual. Si cambian las cantidades o la opción, se rechaza con reference_conflict. Una cancelación desconocida devuelve 404 y requiere conciliación. No cancelar automáticamente reservas ya registradas en el punto de encuentro. Ante 503, repetir con la misma referencia. El bloqueo por sitio serializa las llamadas de laboratorio y deberá medirse antes de escalar.

## Ciclo de una retención

1. Usa hold para crear una reserva pending. La respuesta incluye booking_ref y expires_in_seconds. El plazo depende de amir_pending_expire_mins, 15 minutos por defecto. No cambies ese valor durante el ensayo, ya que el núcleo recalcula el plazo. No es un plazo oficial de proveedor.
2. Comprueba el cupo con availability y en la ruta pública /wp-json/amir/v1/availability/day. Una salida privada se retiene completa. Repetir hold conserva la hora inicial.
3. Usa confirm con canal y referencia para confirmar esa misma fila. book sirve para ventas directas sin bloqueo previo. En una retención pendiente devuelve confirm_required.
4. Si el cliente abandona, usa cancel con el mismo canal y referencia. Si hay dudas sobre una respuesta, usa status antes de reintentar. No se devuelven datos personales.
5. Tras el plazo, confirm devuelve hold_expired y el estado pasa a payment_expired. Usa una referencia nueva para una venta nueva. El laboratorio comprueba el vencimiento por referencia o fecha en cada petición. Fuera del laboratorio, TourFlow libera las pendientes por cron o al consultar disponibilidad, sujeto a su frecuencia de limpieza y caché.

Estas operaciones solo usan datos ficticios. Falta validar el plazo, la respuesta y los identificadores de cada canal. La confirmación consume una retención existente sin volver a comprobar cambios de reglas posteriores a su creación.

## Verificación

Con WP_ROOT apuntando a la instalación local desechable y TF_TEST_DISPOSABLE=yes, ejecutar desde el repositorio `php tests/connect-upgrade.php` y `php tests/connect-lab.php`. El segundo crea una actividad temporal y comprueba dos solicitudes simultáneas mediante procesos PHP distintos. Los ficheros de pruebas se incluyen en el ZIP de documentación.

Pendiente de validar con los proveedores el ciclo de compra completo, distribución de Tripadvisor mediante Viator y requisitos de homologación. No entregar estas rutas a un marketplace.

Con el núcleo 5.13.31, ejecuta también `php tests/connect-mappings.php` en la copia desechable antes de crear vínculos. La prueba requiere una lista visual sin configurar y crea un usuario y un tour temporales.

## Monitor de canales

Consulta la [guía de pruebas](SANDBOX.md). En /gestor las tarjetas resumen las operaciones registradas durante 24 horas. Las altas excluyen reintentos. Las pendientes vigentes y confirmadas corresponden a fechas de servicio desde hoy. El historial muestra hasta 40 resultados. La tabla tfc_lab_events conserva hasta 2000 operaciones y purga las de más de 30 días al registrar otra operación. En periodos de alto volumen las cifras pueden ser parciales. El historial usa la referencia local. La reserva conserva la referencia externa de prueba.

Ejecuta también `php tests/connect-monitor.php` en la instalación local desechable.

Solo en `availability` se admite `observed_remaining` opcional, entero de 0 a 65535 o 0/1 para salida privada. La respuesta incluye `remaining` (null sin límite), `capacity_unit` (person o group) y `comparison` (match, mismatch o unknown). `available` indica si cabe el grupo solicitado. La observación no modifica el inventario.

## Inventario compartido en 0.8.0

Requiere el núcleo de operaciones 5.13.31 corregido con DB 1.50.0 y tablas de opciones y reservas InnoDB. Los ZIP originales DB 1.47.0 y la candidata comercial 5.13.66.1-rc3 son incompatibles. Mantener sitios de prueba separados.

Al guardar un vínculo con material, se fija el lote, las plazas por unidad y los lotes obligatorios. Un cambio incompatible obliga a revisar el vínculo. Cambios de existencias, preparación, mantenimiento y préstamos afectan al cálculo en cada consulta. Las opciones sin verificar y los vínculos antiguos sin material asociados a actividades con equipo se bloquean.

El canal de laboratorio indica personas. Una opción de dobles para cinco consume tres unidades aunque queden plazas sueltas en el último kayak. No se mezclan alternativas. El cupo restante se expresa en personas, o en grupos para productos privados. No se admiten cantidades de equipos impuestas por el llamante. Al confirmar una retención se conserva su asignación. La venta por unidad independiente de pasajeros, la asignación mixta por canal y la publicación externa siguen pendientes.

Ver [matriz de proveedores](PLATAFORMAS.md) y [prueba reproducible](SANDBOX.md).
