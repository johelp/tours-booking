# Connect 0.12.0 · Disponibilidad saliente de GetYourGuide

Código fuente en tourflow/operaciones. Núcleo de ensayo 5.13.29 DB 1.49.0 sin cambios. Mantener separado de la candidata comercial y de producción. Entrega sin ZIP. [Configuración del piloto](tourflow-connect/PLATAFORMAS.md) · [Compras y tickets](RELEVO-GYG-0110.md).

## Resultado del ensayo

Una reserva manual de ocho viajeros en la salida de 07:00 a 10:00 utiliza cuatro dobles con media hora de preparación posterior. El siguiente ciclo detecta cero plazas a las 09:00 y 10:15. Las 10:30 no cambian. Una cancelación meteorológica devuelve ocho plazas a las dos primeras horas. El ensayo intercepta HTTP en WordPress y valida las solicitudes con el contrato de GetYourGuide. No se usaron credenciales reales ni se contactó al marketplace para enviar datos.

- La tarea vuelve a consultar el motor compartido. Detecta ventas de otros canales, cambios manuales, pausas, mantenimiento, cancelaciones y vencimientos que alteren el cupo observado. Para retirar una salida, pausarla y comprobar el aviso antes de borrar el vínculo. Una configuración incompleta muestra un error en lugar de publicar un cero erróneo.
- La cola guarda el último valor absoluto por producto y horario en opciones locales sin carga automática. Se guarda antes de enviar y se limpia al recibir 202. Los reintentos recalculan el cupo. Un bloqueo de base de datos evita ciclos simultáneos en un sitio.
- Se procesan hasta diez productos por ciclo en rotación con un presupuesto de 15 segundos comprobado entre productos. El tiempo de un producto puede superar el presupuesto. Medir carga antes de aumentar la ventana o el catálogo.
- Los fallos de red y servidor aplican una espera creciente hasta una hora. Un 429 pausa el sitio al menos diez minutos y respeta Retry-After si es superior. Otros rechazos permanentes bloquean ese producto para revisión. Tope local de 900 intentos en diez minutos. El límite oficial es de 1000 por integrador, por lo que varios sitios con credenciales comunes requerirían coordinación.
- Modelos de salida regenerables con tools/gyg/export-models.sh tras generate.sh. El transporte usa la API HTTP segura de WordPress con redirecciones deshabilitadas. Los datos enviados incluyen solo identificador de producto, inicio y plazas. El panel del gestor evita mostrar credenciales.

## Verificación reproducible

En el WordPress local desechable del [ensayo del carrito](RELEVO-GYG-0100.md), enlazar el código fuente del núcleo y satélite como plugins activos. Usar una base vacía de vínculos, material y estado de la cola. Ejecutar las comprobaciones anteriores y añadir esta prueba con Python y jsonschema.

```bash
set -eo pipefail
export TF_TEST_DISPOSABLE=yes
export WP_ROOT="${WP_ROOT:?Indica un WordPress local desechable}"
TF_TEST_NOTIFY=yes php8.4 tests/connect-inventory.php | python tests/check-gyg-notify.py
```

Resultados sobre código fuente. 243 comprobaciones WordPress sumando disponibilidad 19, inventario y compras 94, ejecución de avisos 35 (incluye preparación compartida), migración 9, vínculos 18, monitor 28 y laboratorio 40. PHPUnit 162 pruebas y 327 aserciones. Se validaron diez solicitudes salientes y ocho ejemplos oficiales, además de las 65 respuestas y 22 ejemplos de entrada con las salvedades de esquema indicadas en 0.11.0. Panel sin desbordamiento horizontal en Chromium a 320, 390, 768, 1024 y 1280 px.

## Revisión antes del portal

Las seis operaciones obligatorias tienen cobertura local para el piloto individual a horario fijo. No hay certificación externa. Para un sistema que sirve a varios operadores aún se requieren precios por grupo y productos por periodo de apertura. Confirmar con GetYourGuide cómo registrar cada instalación y su dominio. Los secretos técnicos de integrador son distintos de las cuentas comerciales de cada operador.

Pendientes de verificación en hosting la disponibilidad mensual del 99,8 %, las pruebas de carga, TLS, cron, monitorización de errores y los casos de autoservicio del portal. Objetivos del percentil 95 en segundos según la guía consultada.

| Operación | p95 | Máximo |
|---|---:|---:|
| Consulta de un día | 3 | 6 |
| Consulta de 30 días o más | 10 | 15 |
| Retención | 3 | 10 |
| Liberación del carrito | 2 | 4 |
| Compra | 4 | 10 |
| Cancelación de compra | 4 | 6 |

Fuentes oficiales de [requisitos](https://integrator.getyourguide.com/documentation/overview), [reglas de envío](https://integrator.getyourguide.com/documentation/gyg_endpoints/notify-availability.md) y [contrato saliente](https://integrator.getyourguide.com/documentation/gyg_endpoints/notify-availability/post-notify-availability-update.md).
