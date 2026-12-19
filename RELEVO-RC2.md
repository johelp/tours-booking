# TourFlow · Relevo de desarrollo y pruebas

**[RC3 · Estado y pruebas del plugin](RELEVO-RC3.md)** · [Contrato de reservas para webs y aplicaciones](API-RESERVAS-RC3.md). La guía de RC2 se conserva como historial.


**Rama tourflow/operaciones. Solo sandbox.** La candidata 5.13.66.1-rc2 Pro Max deriva del ZIP comercial 5.13.66 con DB 1.47.0. Incluye los [arreglos de RC1](ESTADO-66.md). En Git se mantiene el parche acumulado en tools/rc66. El PHP de la raíz sigue siendo el laboratorio 5.13.28, DB 1.48.0. Conservar ambas líneas separadas. No aplicar el parche sobre main, producción, RC1 o un sitio en marcha.

## Cómo reconstruir

Desde la raíz, en Linux con acceso de lectura al repositorio privado de builds y PHP 8.4, zip, unzip y patch instalados.

```bash
dir=$(mktemp -d)
gh release download v5.13.66-pro_max -R johelp/tourflow-builds -p 'tourflow-v5.13.66-pro_max.zip' -D "$dir"
PHP_BIN=php8.4 tools/rc66/build.sh "$dir/tourflow-v5.13.66-pro_max.zip" "$dir/rc2"
```

El script comprueba la huella de entrada, exige una carpeta nueva, aplica cambios sin tolerancia de contexto, comprueba PHP y valida el ZIP. La copia de prueba de esta entrega tiene SHA-256 `5c87b95e5067dbb3ce83e68735289dd115721ca317404523c3969cf4ebd940db`. Las fechas internas del ZIP pueden variar al reconstruir. Comparar los directorios extraídos con diff -qr. No se publicó una release.

## Travel Motion · Paso 4

1. En un WordPress desechable configura EUR, una salida directa activa, variantes con stock y depósito del 30 %. Hotel editorial en Astro. En /gestor → Módulos oculta Habitaciones y desactiva la venta de Rooms para este sitio. Mantén Rooms para Caliafarm.
2. En /gestor/transferencias un administrador con manage_options elige titular, banco, IBAN, tours y plazo de 1 a 30 días de 24 horas desde el alta. Usa datos de prueba y salida de correo interceptada. La cuenta se almacena en la opción tf_bank_settings, sin autoload. Activar crea las tablas locales InnoDB tf_transfers y tf_receipts con el prefijo del sitio. La moneda del piloto es siempre EUR. Mantenerla durante la vida de las reservas. Al desactivar, se conservan los abonos, la conciliación y los vencimientos.
3. En /wp-json/amir/v1, GET /tours/{id} incluye bank_transfer_available. POST /bookings conserva los campos del [brief](TRAVEL-MOTION-AUDITORIA.md). Enviar payment_method igual a bank_transfer únicamente cuando se elija esa modalidad. Omitirlo mantiene el flujo habitual. Solo para venta directa de pago, sin proveedor, partner, presupuesto ni solicitud de fecha. El servidor recalcula el importe. Ante 422, mostrar el error y actualizar la disponibilidad.
4. En Astro, tratar primero payment_method. Un 201 con status pending, requires_payment true y payment_status unpaid requiere mostrar amount_due_now, currency, transfer.holder, bank, iban, reference y expires_at con zona horaria. El campo total_mxn expresa la moneda base. No iniciar tarjeta. instructions_sent indica la aceptación por wp_mail. Conservar las instrucciones en pantalla aunque falle el envío. El IBAN queda visible para quien complete una reserva válida. Excluir estas respuestas de cachés y registros públicos. Evitar reenvíos automáticos del POST de alta ante cortes de red.
5. GET /bookings/{ref} con la autorización habitual por token o correo devuelve payment_status (unpaid, partial o paid) y balance_due. Distinguir el estado de reserva del de pago. Solo manage_options o manage_amir_booking pueden conciliar desde el panel con nonce. Verificar el extracto antes de introducir importe, fecha, referencia bancaria única por sitio y nota. El sistema guarda usuario y hora. Buscar por referencia de reserva para consultar operaciones cerradas.
6. Los abonos se acumulan en céntimos bajo bloqueo. Se confirma al alcanzar la señal y se dispara el flujo de confirmación y voucher una vez. Al completar el total se marca el saldo. El plazo ordinario de tarjeta y el reintento de carrito quedan excluidos. El vencimiento sin abonos libera cupo y cupón. Un abono insuficiente conserva el cupo y exige revisión. La cancelación calcula la devolución sobre el importe recibido. El reintegro bancario es manual.

## Pruebas que puede repetir el siguiente agente

WordPress 6.8.3 local desechable de un solo sitio, sin configuración de transferencias previa, administrador ID 1, MariaDB 11.8.9, PHP 8.4 con proc_open, candidata activa y red externa bloqueada. Los ensayos crean datos y pueden ejecutar procesos de vencimiento. Nunca ejecutarlos en un sitio de clientes.

```bash
export WP_ROOT=/ruta/al/wordpress-local TF_TEST_DISPOSABLE=yes
php8.4 tests/price-options-60.php
php8.4 tests/manager-modules.php
php8.4 tests/bank-transfers-66.php
```

Pasaron 12 comprobaciones de variantes, 9 de módulos y 27 de transferencias. Dos procesos PHP independientes compitieron por la última variante y obtuvieron 201 y 422. Con extras, 100 + 390,80 confirmaron una vez sobre 1.636 EUR, luego 1.145,20 completaron el saldo. Una cancelación meteorológica tras 35,45 EUR calculó 35,45 de devolución. Se comprobó el ancho de la pantalla de transferencias y ambas páginas de venta en Chromium a 320, 390, 768, 1024 y 1280 píxeles.

PHPUnit 10.5.64 pasó 169 pruebas y 345 aserciones sin avisos. Repetir fuera del directorio de distribución con el ejecutable de PHPUnit en PATH y el historial de e8148e2 disponible.

```bash
cp -a "$dir/rc2/amir-booking" "$dir/unit"
git archive e8148e2 tests phpunit.xml | tar -x -C "$dir/unit"
sed -i "/class-room-booking-manager.php/i require_once __DIR__ . '/../includes/panel/class-manager-modules.php';" "$dir/unit/tests/bootstrap.php"
(cd "$dir/unit" && phpunit --fail-on-warning)
```

## Antes de ofrecerlo

- Completar el recorrido de Astro con booking.ts y BookingPanel.tsx, CORS y orígenes permitidos, cron fiable, plazos que no sobrepasen la salida, pruebas de correo, voucher PDF, reintentos y roles reales. Los ensayos interceptaron correo y HTTP y omitieron la generación PDF al cierre. Validar Redsys y los satélites por separado. Faltan devoluciones conciliadas, rectificaciones de abonos y pruebas de carga. El bloqueo de la fila del tour serializa altas del mismo tour incluso entre distintas fechas. Medirlo antes de aumentar volumen.
- Las páginas de venta y la presentación incluyen cuatro escenarios ilustrativos. Verificar nombres comerciales y permiso de publicación antes de difundirlos como referencias de clientes. El caso de La Herradura sigue siendo una hipótesis de trabajo.
- Mantener la pausa de despliegue. Antes de volver a una versión anterior, cerrar o exportar transferencias abiertas y restaurar una copia coherente. Un núcleo anterior podría aplicar el vencimiento ordinario a las transferencias.

## Siguiente prioridad · Kayak y marketplaces

Al cerrar el brief de Travel Motion, retomar [Connect](tourflow-connect/SANDBOX.md) como satélite. Empezar por Viator y GetYourGuide. Verificar si Tripadvisor distribuye la misma venta de Viator antes de crear otro origen. Evaluar Civitatis y RocRoi según acceso. Mantener Bókun opcional.

RC2 emite tourflow_inventory_changed para transfer_pending, transfer_confirmed, transfer_expired y transfer_cancelled con tour_id, schedule_id, date, booking_id y reason. El aviso local invalida el mes y permite solicitar un recálculo. No es una cola persistente ni cubre todavía los demás métodos de pago. Connect 0.7.1 continúa aislado de RC2 y de la venta de material en canales externos.

1. Unificar el cálculo por producto, opción, hora local, plazas y lotes compartidos. Impedir venta externa cuando falte el mapeo o el control de recursos. Probar una salida de diez plazas y tres dobles ocupados durante tres horas con un alquiler solapado. Verificar restitución tras cancelación y margen de preparación.
2. Registrar cambios de todos los orígenes en una cola transaccional con reintentos. Recalcular cupo absoluto. Confirmar una retención no debe restar dos veces. Identificar cada reserva por canal y referencia externa. Preservar el origen visible en /gestor y separar cobros de canal.
3. Contrastar contratos oficiales, obtener credenciales de pruebas por proveedor y validar consulta, retención, alta, cambio, cancelación, duplicados, desconexión y conciliación. Documentar evidencias por canal antes de anunciar sincronización comercial.
