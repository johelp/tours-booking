# Connect 0.19.0 · Vínculos Viator por hora

Rama `tourflow/operaciones`. TourFlow 5.13.31 DB 1.50.0 y Connect 0.19.0 en WordPress de laboratorio. Sin migración del núcleo. El catálogo y el monitor trabajan localmente. La conexión real con Viator sigue pendiente.

## Desde el móvil

1. Confirmar el proveedor y la zona horaria del sitio. [Importar el catálogo CSV](RELEVO-VIATOR-0180.md) como administrador. Cada instalación conserva un proveedor.
2. En **/gestor → Canales → Viator · Catálogo CSV** elegir **Vincular** junto a la hora. Se mantienen los códigos originales y solo se ofrecen actividades propias con reserva directa y hora de inicio coincidente. Si falta la hora, consultar al operador. No se presupone entrada abierta.
3. Elegir la actividad y el material correspondiente, y guardar. Repetir para cada salida. El horario del CSV no determina fechas activas, plazas, duración ni tarifas. No se asignan actividades por similitud de nombre.
4. Si aparece **Asignar hora**, se trata de un vínculo anterior sin hora. Coordinar el cambio con el consumidor de la API local. Al guardar, la opción pasa a exigir hora para nuevas consultas, retenciones y compras. Los vínculos por código se mantienen de solo lectura.
5. En **Monitor de canales** comprobar la disponibilidad por fecha y salida. Pausar o editar desde la lista de vínculos. Un horario retirado del CSV o modificado localmente bloquea el uso de ese vínculo. Al reimportar se avisa de las horas vinculadas que desaparecerían. Los vínculos se conservan y vuelven a ser válidos si se restablece la coincidencia. Pausarlos si no deben reanudarse.

## Contrato de laboratorio

Con permisos de administrador, ejemplo para `POST /wp-json/tourflow-connect/v1/lab/availability` en una fecha activa de prueba.

```json
{"channel":"viator","product":"RUTA-12","option":"AM","start_time":"10:00","date":"2030-05-10","adults":2}
```

- Para vínculos por horario, availability, hold y book requieren start_time en HH:MM local. Para hold y book añadir reference. Repetir una referencia con otra hora devuelve reference_conflict. Para status, confirm y cancel se mantienen channel y reference sin hora.
- No se combinan vínculos visuales con y sin hora para la misma opción. Los vínculos anteriores sin hora siguen aceptando su petición original hasta la conversión. Los productos de otros protocolos mantienen sus contratos.
- El laboratorio no recibe aún reservas reales de Viator. El estado API importado es informativo. No hay publicación de cupos, activación externa ni modificación de reservas existentes por importar o vincular.

## Validación reproducible

Con WP_ROOT y TF_TEST_DISPOSABLE=yes en [WordPress local desechable](tourflow-connect/SANDBOX.md) sin vínculos ni catálogo, ejecutar por separado los scripts PHP tests/connect-mappings.php, tests/connect-viator.php, tests/connect-monitor.php, tests/connect-inventory.php, tests/connect-gyg.php y tests/connect-lab.php. Repetir connect-inventory.php con TF_TEST_OCTO=yes y TF_OCTO_WRITE=yes. El caso de bicicleta comprueba dos turnos, conversión, rechazo de duplicados, filtrado del editor, cupos independientes, reintentos, cambios de hora y cancelación tras retirar una salida. Se usan exclusivamente datos ficticios.
