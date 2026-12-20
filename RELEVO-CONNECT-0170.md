# Connect 0.17.0 · Operaciones y diagnóstico

Usar la rama `tourflow/operaciones`, núcleo 5.13.31 y DB 1.50.0. Laboratorio en WordPress desechable por operador. Este trabajo sigue separado de producción. No hay certificación de distribuidores ni conexión directa con Viator o Tripadvisor.

Seguir [la configuración de entrada y salida](tourflow-connect/PLATAFORMAS.md) y [el piloto OCTO](RELEVO-OCTO-0140.md). Mantener HTTPS, zona del operador, tablas InnoDB y datos ficticios. Cancelar o dejar vencer carritos pendientes antes de cambiar modalidades. Al preparar la tabla del satélite `tfc_gyg_sales` se comprueba y añade la columna nullable `profile` si falta. Permitir ALTER en el laboratorio.

## 0.15.0 · Actualización OCTO

Con escritura habilitada en `/wp-json/tourflow-octo/v1` se añaden estas operaciones.

- `POST /bookings/{uuid}/extend` con `{"expirationMinutes":40}` asegura ese tiempo desde la petición sin acortar la retención vigente. Admite de 1 a 60 minutos, 15 por defecto, con límite en la hora de corte. Solo para retenciones vivas.
- `PATCH /bookings/{uuid}` acepta un nuevo `availabilityId` del mismo producto y opción o la lista completa de `unitItems`. Las confirmadas también permiten actualizar el contacto. El servidor comprueba plazas y material dentro de la transacción y recalcula la tarifa local al reasignar. Si la nueva cantidad supera el cupo, conserva la original. No se procesan cobros ni diferencias de precio.
- El núcleo comprueba el vencimiento de las retenciones al liberarlas para respetar las ampliaciones concurrentes. No mezclar con el núcleo anterior.

## 0.16.0 · Modalidades opcionales

Por defecto se conserva el piloto individual con hora fija. Ejemplo en wp-config.php para una actividad privada con entrada flexible, ya autorizada en la lista de productos de cada canal.

```php
define('TFC_GYG_GROUPS', ['AMANECER' => [2, 6]]);
define('TFC_OCTO_GROUPS', ['AMANECER' => 5]);
define('TFC_GYG_OPEN', ['AMANECER']);
define('TFC_OCTO_OPEN', ['AMANECER']);
```

- Para grupos con salida fija omitir OPEN. Para entrada individual abierta omitir GROUPS. Configurar el mismo tour y lote en los vínculos de ambos canales. La tarifa y la capacidad del tour deben cubrir el rango declarado.
- En modalidad privada se vende un grupo por salida. GetYourGuide recibe un ítem GROUP de cantidad uno con groupSize y emite un ticket. La consulta de cupo exige material para el máximo configurado, por lo que puede ocultar grupos pequeños. OCTO usa una unidad group de tamaño fijo con paxCount. Cinco personas consumen tres kayaks dobles.
- El horario abierto admite una ventana por producto y día, sin cruzar medianoche. Se comunica la fecha a medianoche local y las horas de apertura por separado. El corte es el cierre. El material queda comprometido durante toda la ventana más la preparación configurada. No se estima la hora de llegada ni se reutiliza el lote dentro de la ventana.

## 0.17.0 · /gestor → Canales

El panel comprueba los vínculos, las credenciales configuradas, HTTPS, InnoDB y el estado de los avisos de cupo. Los recuentos de productos indican vínculos coherentes, sin garantizar que tengan plazas ni que un distribuidor pueda acceder. El monitor permite consultar actividad del laboratorio.

Se guarda temporalmente la última incidencia de cada protocolo, con categoría, operación y hora. No se copian solicitudes, identificadores, cabeceras ni datos de contacto. Una respuesta correcta de la misma operación la borra, incluso si corresponde a otro producto. Caduca como máximo en 24 horas. Revisar también el detalle de avisos de GetYourGuide para reintentos o bloqueos de salida.

## Reproducción local

Con PHP 8.4, WordPress de ensayo, WP_ROOT y TF_TEST_DISPOSABLE=yes según [la guía](tourflow-connect/SANDBOX.md), usar la especificación OCTO fijada en [0.14.0](RELEVO-OCTO-0140.md) en la variable spec. Requiere Python con jsonschema y PyYAML.

```sh
set -e
out=$(mktemp -d)
TF_TEST_OCTO=yes TF_OCTO_WRITE=yes php tests/connect-inventory.php > "$out/write"
python tests/check-octo-contract.py "$spec" --bookings < "$out/write"
for mode in group open both; do
    TF_TEST_MODES=$mode php tests/connect-inventory.php > "$out/$mode"
    flag=--group
    if [ "$mode" = open ]; then flag=; fi
    python tests/check-gyg-contract.py --modes $flag < "$out/$mode"
    python tests/check-octo-contract.py "$spec" --modes < "$out/$mode"
done
php vendor/bin/phpunit --fail-on-warning
```

Pasaron 162 pruebas PHPUnit con 327 aserciones y 481 comprobaciones de los scripts de integración, contando las comprobaciones repetidas entre escenarios. Se validaron 48 respuestas OCTO en el flujo con escritura y otras 34 respuestas de ambos protocolos en las tres modalidades. El ejemplo oficial de error de tamaño de grupo de GetYourGuide coincide con dos variantes del esquema y se comprueba por su rama de grupo. Las respuestas generadas mantienen la validación estricta.

La comprobación de diseño usó Chromium con el HTML de ensayo a 320, 390, 768, 1024 y 1280 píxeles. Queda validar el acceso externo, las operaciones y los avisos con el proveedor antes de habilitar ventas reales.
