# Validación de reservas de marketplaces · Connect 0.20.0

[Configurar el proveedor de Viator por instalación](https://github.com/johelp/tours-booking/blob/tourflow/operaciones/RELEVO-VIATOR-0200.md). En staging se empieza en revisión. Para simular reservas activar el perfil de pruebas.

[Vincular cada hora de Viator a una salida local](https://github.com/johelp/tours-booking/blob/tourflow/operaciones/RELEVO-VIATOR-0190.md). Consultas de laboratorio por hora con start_time.

[Guía del catálogo CSV de Viator](https://github.com/johelp/tours-booking/blob/tourflow/operaciones/RELEVO-VIATOR-0180.md). Solo referencia local, sin sincronización con el proveedor.

[Cambios OCTO, grupos privados, horario abierto y diagnóstico móvil](https://github.com/johelp/tours-booking/blob/tourflow/operaciones/RELEVO-CONNECT-0170.md). Las modalidades se activan por producto.
Para probar la consulta, el carrito y los avisos de GetYourGuide consulta [la configuración adicional](PLATAFORMAS.md). El resto de esta guía describe el laboratorio interno.
## 1. Preparar WordPress

Instala TourFlow 5.13.31 y después Connect 0.20.0 en un WordPress desechable con PHP 8.1 o superior e InnoDB. Usa HTTPS, datos ficticios y zona Europe/Madrid para La Herradura. Aísla correos, pagos, mensajes, tareas programadas y conexiones externas. Toma una instantánea inicial. El laboratorio consume plazas y escribe reservas en esa instalación.

En wp-config.php, antes de cargar wp-settings.php, ajusta las constantes existentes o añádelas una sola vez. Nunca reclasifiques producción como staging.

```php
define('WP_ENVIRONMENT_TYPE', 'staging');
define('TOURFLOW_CONNECT_LAB', true);
```

En **Herramientas → TourFlow Connect** revisa entorno, versiones, esquema, motor y HTTPS. El diagnóstico no verifica el aislamiento de la red. El registro y los vínculos pueden aparecer pendientes hasta que abras el monitor y configures una opción.

## 2. Ensayo local desde el móvil

1. Crea una visita guiada ficticia sin material, con tarifa individual, 10 plazas y una salida futura a las 08:00. Las actividades con material sin verificar se bloquean. No desactives esa protección para vender kayaks.
2. En **/gestor → Canales** vincula Viator y GetYourGuide al mismo horario usando producto DEMO y opción AM en cada canal. Son etiquetas internas.
3. En **Monitor de canales** consulta para dos adultos. Introduce 10 como cupo observado y después 9. Verifica coincidencia y diferencia respectivamente. Repetir la consulta conserva la observación anterior. Actualízala si cambió el dato externo.
4. Con un administrador, sigue el [contrato interno](README.md) usando esos códigos y la fecha elegida. Haz hold para dos adultos en Viator. Deben quedar 8 en ambas opciones y en la web. Confirma dos veces la misma referencia. Debe haber una sola reserva confirmada. Cancela y verifica que quedan 10. El monitor solo permite consultar, no genera ventas.
5. Comprueba el vencimiento de otra retención y el rechazo de la confirmación tardía. Al terminar restaura la instantánea. Desactivar el laboratorio no borra los datos.

## 3. Material compartido · Ensayo local

Con DB 1.50.0 y sin vínculos ni material previos, ejecutar desde la raíz de operaciones en una instalación local desechable con ambos plugins activos y administrador ID 1.

```sh
WP_ROOT=/ruta/a/wp TF_TEST_DISPOSABLE=yes php tests/connect-inventory.php
```

Para repetir manualmente, crear salida de 07 a 10 y alquiler de 09 a 11 con diez plazas. Vincular a ambas actividades cuatro dobles y seis individuales como alternativas, con 30 minutos de preparación, y chalecos obligatorios. En Canales crear una opción de dobles por actividad, una para Viator y otra para GetYourGuide. Crear otra de individuales para el alquiler. Retener cinco pasajeros de la salida. El alquiler mostrará dos plazas en dobles y seis en individuales. Una franja que empieza a las 10:15 seguirá limitada. A las 10:30 los cuatro dobles vuelven a estar libres si no hay otros consumos. Confirmar y cancelar por referencia. Verificar que repetir cada acción conserva el resultado.

## 4. Prueba oficial pendiente por proveedor

Consultar la [matriz de documentación y diferencias por canal](PLATAFORMAS.md).

Consultar [Viator Supplier API](https://docs.viator.com/supplier-api/technical/) y [GetYourGuide Connectivity](https://getyourguide.supply/connectivity). Confirmar acceso como sistema de reservas del proveedor, requisitos de admisión, disponibilidad de entorno o simulador oficial y procedimiento de certificación. Averiguar si las ventas de Tripadvisor llegan por Viator antes de crear un segundo origen.

Solicitar contrato vigente, ejemplos anonimizados, autenticación, identificadores de prueba, límites, zona horaria, divisa, categorías de asistentes, tarifas, corte de venta, expiración, modificaciones, cancelaciones y política de reintentos. Confirmar si el canal consulta el cupo o requiere avisos de cambio. Guardar credenciales de prueba fuera del repositorio y del chat.

Implementar y validar el adaptador de cada proveedor antes de aceptar tráfico. Nunca entregar las rutas /lab ni credenciales de administrador al canal. La prueba válida debe iniciarse desde el sistema del proveedor con su autenticación y datos ficticios, sin cobro real.

| Prueba oficial | Criterio de aceptación |
|---|---|
| Venta de dos plazas desde el canal | Una reserva con origen correcto y cupo 10 → 8 en TourFlow, web y canales vinculados dentro del plazo acordado |
| Reenvío tras pérdida de respuesta | Misma reserva, sin segundo descuento ni segundo cobro |
| Última plaza solicitada en paralelo desde web y canal | Una sola confirmación y ninguna sobreventa |
| Cancelación repetida | Cupo 8 → 10 una sola vez, sin devolución local de un cobro externo |
| Cancelación anterior al alta | Incidencia conciliada sin reactivar la venta por error |
| Cierre local, cambio de hora y reapertura | Franja y disponibilidad correctas en el proveedor, también en cambio de horario estacional |
| Autenticación incorrecta o vínculo desconocido | Sin nueva reserva, respuesta conforme al contrato |
| Interrupción y recuperación | Comparación de reservas y cupos con el proveedor sin duplicados |

Registrar por caso proveedor, entorno, versión del contrato, fecha y hora UTC, referencia enmascarada, referencia local, opción, cupos antes y después, latencia, resultado del canal y evidencia anonimizada. Una respuesta local correcta no acredita recepción externa. Mantener el canal fuera de producción hasta resolver discrepancias y cumplir las condiciones del proveedor.
