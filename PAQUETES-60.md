# TourFlow 5.13.60 · Inventario de pruebas

**Actualización** · [Estado verificado sobre 5.13.66 y candidata de pruebas](ESTADO-66.md). Los resultados de la auditoría anterior se conservan como referencia histórica.

**Uso exclusivo en WordPress de pruebas.** No desplegar sobre un sitio en producción o una base de operaciones 1.48.0. No combinar ediciones. El núcleo sigue en DB 1.47.0 y no incluye el inventario, los monitores ni las migraciones de operaciones. No hay fusión entre ramas. El archivo identificado como 5.13.66 no ha sido verificado.

## Procedencia

- [Release privada v5.13.60-pro_max](https://github.com/johelp/tourflow-builds/releases/tag/v5.13.60-pro_max). SHA-256 calculado del ZIP original `ddb4f7699ed1fec286ad4d2a1a5f5cccf979afcf29b8ef60308da97263d62ad9`. Preservar el original.
- **5.13.60.1-rc1** es una etiqueta local de pruebas. El original produjo errores de SQL durante la activación en WordPress 6.8.3 y MariaDB 11.8.9. La única corrección funcional de la candidata es escribir en una línea el ENUM de amir_bookings.status para que dbDelta no lo divida. Se conservaron valores, orden y predeterminado. No corrige otros problemas de migración, guardado de variantes o cobro.
- Pro Max se deriva del ZIP. Pro y Lite son reconstrucciones de prueba con las exclusiones históricas de build-editions-5.13.21.sh. Se conservaron el widget compilado y las dependencias del ZIP. No se dispone de las fuentes completas de compilación de 5.13.60. Las tres ediciones usan amir-booking como carpeta interna.
- Los satélites se reconstruyeron desde Git. Push incluye dependencias de producción instaladas desde composer.lock. No usar simultáneamente dos versiones del mismo plugin. Un ZIP de colección debe descomprimirse antes de instalar los ZIP individuales.

| Grupo | Componentes | Evidencia |
|---|---|---|
| Núcleo candidato | Lite, Pro, Pro Max | Tres instalaciones nuevas, sin errores SQL observados. REST de tours, reservas, consultas de grupos y calendario registrado. /config solo en Pro y Pro Max |
| Referencia e8148e2 | Redsys 0.1.2, Bot Connector 0.2.1, Mercado Pago Split 0.1.3, Automations 0.1.0, Cleaner 0.1.3, Custom Emails 0.4.4, Push Notifications 0.1.1 | Activados juntos con Pro Max RC1 en sitio desechable y comprobado arranque posterior. No se ejecutó limpieza ni se enviaron avisos o pagos. Instalar solo los que se necesiten |
| Laboratorio 4d6e333 | Redsys 0.1.3, Bot Connector 0.4.0, Connect 0.7.1 | Entrega separada para operaciones. Pruebas locales de eventos Redsys, MCP y mapeo de canales. No se certifican contra 5.13.60 ni con marketplaces |

Las 169 pruebas y 345 aserciones de PHPUnit de e8148e2 pasan sobre el código del ZIP Pro Max original y sobre el candidato Pro Max, en copias aisladas con PHP 8.4.28. Se verificaron 13 archivos ZIP por CRC y se repitió la construcción con idénticos SHA-256 en el mismo entorno. La activación y las pruebas unitarias no validan por sí solas el checkout.

## Decisión por cliente

Para Travel Motion probar **Pro** con una salida fija y variantes de paquete. El hotel es solo información. Se verificaron los mismos totales en Pro sin Rooms y en Pro Max. Antes de vender hay que corregir la pérdida de identidad de las opciones al editar, la captura REST de nombres y el método de cobro elegido. Ver la [auditoría de Travel Motion](TRAVEL-MOTION-AUDITORIA.md). Mantener separada la instalación de Caliafarm, donde sí se gestiona alojamiento.

## Repetir la construcción

Desde la rama tourflow/operaciones con historial de ambas ramas, Git, Python 3, Composer 2 y gh autenticado con acceso a los repositorios privados. Usar una carpeta de salida nueva. El programa comprueba la huella del original antes de extraerlo.

```sh
git fetch origin fase1/seguridad-base-codigo2
gh release download v5.13.60-pro_max -R johelp/tourflow-builds -p 'tourflow-v5.13.60-pro_max.zip' -D /tmp/tourflow-original
python3 tools/build-60-rc1.py /tmp/tourflow-original/tourflow-v5.13.60-pro_max.zip dist-zips/rc1
(cd dist-zips/rc1 && sha256sum -c SHA256SUMS.txt)
```

El generador produce los ZIP individuales sin publicar releases ni cambiar el código del proyecto. Si llega una base distinta, repetir la auditoría y no reutilizar la corrección sin revisar el instalador.
