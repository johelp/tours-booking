# TourFlow Connect 0.5.0 · Laboratorio

Plugin de ensayo privado para TourFlow 5.13.23. Usa el motor de disponibilidad y tarifas de WordPress. No es un webhook de proveedor. Las marcas identifican datos de prueba. No se ha verificado el contrato de producción de ningún marketplace.

## Entorno

Utiliza una instalación desechable con tablas InnoDB, sin notificaciones ni integraciones de producción. Las reservas se escriben en la tabla de TourFlow y consumen cupo real de esa instalación. Aparecen en el calendario y pueden alterar informes y activar tareas en segundo plano. No lo habilites en una copia que envíe correos o publique cupos.

Instala el núcleo y este satélite. Configura WP_ENVIRONMENT_TYPE como local, development o staging y define TOURFLOW_CONNECT_LAB con el booleano true en wp-config.php. Solo se registran rutas con estas condiciones y un esquema de datos actualizado. Se exige un administrador autenticado con manage_options.

En un plugin local de ensayo, configura la correspondencia con los identificadores reales de un tour de prueba sin material y un horario suyo. Una sola correspondencia por canal, producto y opción.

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

Pendiente de contrastar autenticación, retención temporal, identificadores, plazos, errores, reintentos, cancelaciones anticipadas, distribución de Tripadvisor mediante Viator y requisitos de homologación. No entregar estas rutas a un marketplace.
