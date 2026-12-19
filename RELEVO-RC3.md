# TourFlow · Relevo RC3

**Entregable independiente de la web.** Versión de pruebas 5.13.66.1-rc3 Pro Max, DB 1.47.0. El [contrato para aplicaciones](API-RESERVAS-RC3.md) puede compartirse con el agente de cada sitio. No se modificaron webs externas. El plugin raíz y Connect siguen en la línea experimental de operaciones. Sin cambios en producción ni main.

## Cambios desde RC2

- El plazo de transferencia es el menor entre el plazo de configuración y el comienzo de la salida en la zona de WordPress. Se rechazan horarios ajenos, inactivos o pasados. Sin horario se usa medianoche. Las reservas existentes conservan el plazo registrado.
- La API de creación por transferencia y la consulta de reserva indican caché privada y no-store. La descarga de transferencias exige autorización y estado confirmed o completed. El generador también impide emitir el voucher de una transferencia pendiente o cancelada.
- El QR del voucher utiliza la matriz local de Endroid incluida en el ZIP y genera PNG sin GD. Se eliminó el envío de la URL privada al servicio externo de respaldo. El cambio cubre el generador de vouchers compartido. Revisar por separado los QR promocionales de partners. Si falla el generador local, no se delega el token.
- Cada ingreso emite un recibo. La señal dispara la confirmación y el saldo conserva el evento amir_booking_balance_paid sin el segundo correo del núcleo. Las plantillas y satélites de cada cliente requieren validación propia.

## Reproducción

Usar la [preparación de RC2](RELEVO-RC2.md) desde la rama actual. tools/rc66/build.sh ahora crea RC3 desde el original 5.13.66. Para reproducir RC2 usar el árbol completo de bd67f66. No encadenar parches. SHA-256 del ZIP RC3 de esta entrega `5bc1ef5ab6aec072b9262b3bd3772e47b4313d75c768085684499dd477ea2c5d`. Reconstrucción comprobada archivo a archivo. Sin release comercial.

En el WordPress local desechable descrito en RC2, con pdftoppm de Poppler disponible, ejecutar también la lectura independiente del QR. Usar un entorno Python aislado.

```bash
python -m pip install Pillow==13.0.0 zxing-cpp==3.2.2
TF_CHECK_QR=yes TF_TEST_DISPOSABLE=yes WP_ROOT=/ruta/al/wordpress-local php8.4 tests/bank-transfers-66.php
```

Pasaron 169 pruebas PHPUnit con 345 aserciones y 64 comprobaciones WordPress (12 de variantes, 9 de módulos y 43 del circuito de transferencia con el lector activado). PHP 8.4, WordPress 6.8.3 y MariaDB 11.8.9. Verificado en local el cuerpo de los mensajes interceptados, la generación y descarga de PDF, la lectura del token en PNG y PDF renderizado y la concurrencia por la última variante. No hubo envíos SMTP, movimientos bancarios ni reservas reales. Falta validar en hosting cron, SMTP, plantillas, permisos, carga, Redsys y actualización con historial. Reintegros manuales. Estas pruebas no certifican otros productos ni marketplaces.

## Siguiente trabajo

Continuar el [plan de canales](ROADMAP.md) sin depender de un frontend concreto. Priorizar en el satélite el control compartido de plazas y equipos entre alquiler y salida guiada, los reintentos idempotentes, y las pruebas oficiales de Viator y GetYourGuide. Confirmar la distribución de Tripadvisor. Connect 0.7.1 continúa en laboratorio y separado de la candidata. Los eventos locales de transferencia no representan sincronización comercial.
