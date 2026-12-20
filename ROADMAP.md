# Roadmap de TourFlow para turismo activo

**[TourFlow 5.13.32 · Operaciones en wp-admin y /gestor](RELEVO-ADMIN-51332.md)** · Laboratorio DB 1.50.0 con Connect 0.20.0.

**[Connect 0.20.0 · Perfil Viator por instalación y guía de sandbox](RELEVO-VIATOR-0200.md)** · TourFlow 5.13.31 DB 1.50.0. Pruebas internas, sin conexión externa con Viator.

**[Connect 0.19.0 · Vínculos Viator por salida](RELEVO-VIATOR-0190.md)** · [Catálogo CSV](RELEVO-VIATOR-0180.md). Laboratorio local. API de Viator pendiente.

**[Connect 0.17.0 · Modificaciones OCTO, grupos, horarios abiertos y diagnóstico](RELEVO-CONNECT-0170.md)** · [Reservas OCTO](RELEVO-OCTO-0140.md) · [GetYourGuide](RELEVO-GYG-0120.md). Laboratorio con TourFlow 5.13.31 DB 1.50.0.


**[RC3 · Estado y pruebas del plugin](RELEVO-RC3.md)** · [Contrato de reservas para webs y aplicaciones](API-RESERVAS-RC3.md). La guía de RC2 se conserva como historial.


**[Relevo RC2 · Travel Motion y siguiente prioridad de marketplaces](RELEVO-RC2.md)** · Candidata aislada para pruebas. El desarrollo de la candidata no autoriza cambios en producción.


**Producción en estabilización.** Consulta el [informe de estabilización](INFORME-ESTABILIZACION.md) antes de integrar operaciones con producción.

Punto de partida verificable en esta entrega — TourFlow 5.13.28. Las propuestas siguientes siguen pendientes de implementación o de validación. El objetivo es que la operadora gestione ventas, equipos y personas desde /gestor.

## Orden actual

Primero cerrar el brief de Travel Motion en la candidata aislada, con el hotel como información. Después priorizar las conexiones de marketplaces y el inventario compartido de alquileres y salidas para La Herradura. La facturación española, WhatsApp y nuevas ampliaciones de personal quedan para etapas posteriores.

## 1. Integraciones directas · en curso

El laboratorio 0.8.0 permite vincular opciones y horarios desde /gestor y admite consultas de cupo y estado, retenciones, confirmación, alta y cancelación internas con referencias idempotentes. Terminar esta fase exige contrastar los contratos de los proveedores, probar la recepción y reconciliación con sus entornos oficiales y validar la sincronización. Se continúa en paralelo con los módulos locales mientras se obtiene acceso a los proveedores.

- Priorizar alta técnica y pruebas con Viator y GetYourGuide. Confirmar con cada operador si la distribución en Tripadvisor depende de Viator. Evitar contabilizar dos veces una venta.
- Validar producto, opción, zona horaria, fecha, franja y tarifas. Contrastar con cada proveedor el bloqueo temporal, la caducidad, la confirmación, la cancelación y los reintentos. Implementar conciliación. Separar pagos de canal de cobros directos.
El [protocolo de validación](tourflow-connect/SANDBOX.md) distingue la comparación manual ya disponible en el monitor de la conciliación externa pendiente.

- Mostrar por canal último éxito, antigüedad del dato, incidencias y reintento. Los orígenes manuales no deben activar indicadores de sincronización.

- Evaluar Civitatis y RocRoi según acceso a sus API. Bókun queda como opción futura.

## 2. Inventario compartido de material

Disponible desde 5.13.25 el [inventario por demanda](MATERIAL.md) con lotes compartidos, foto por URL, vigencia de proveedor, preparación y mantenimiento. Connect 0.8.0 permite vincular opciones de laboratorio a los lotes. La venta en canales externos sigue pendiente de validación.

5.13.26 permite elegir unidades de varios lotes alternativos en el widget individual, el alta manual y la API de reservas. Los equipos obligatorios siguen limitando el grupo.

5.13.27 añade [entrega, devolución parcial, retrasos y reparación por lote](OPERACIONES.md).

- Pendiente trazabilidad por unidad y archivo de movimientos. Combinar bloqueos fijos por salida con demanda sin descontar dos veces. Validar cambios de horario y flujos de pago externos.

## 3. Planning centralizado y sincronización

El calendario ya aplica el límite por material y enlaza con su agenda diaria filtrada por actividad. 5.13.26 muestra las unidades restantes por lote y permite filtrar por actividad, tramo de inicio, origen y alertas de stock. Pendientes el filtro por sede y la sincronización oficial. Mantener el estado de sincronización separado del origen de la reserva.

## 4. Matrices de precios

El motor ya filtra por fechas y horario en PricingEngine::get_prices_for. Prioriza el horario específico y, dentro de ese nivel, las reglas con fecha de inicio. No hay un desempate completo entre reglas equivalentes.

El editor móvil 5.13.27 permite copiar y publicar tarifas por temporada, horario, modalidad y rango de grupo. Simula las filas publicadas con coste y venta separados.
- El editor comprueba fechas inclusivas y cruces al guardar. Pendientes el diagnóstico masivo de fechas sin tarifa y la simulación antes de publicar. Antes de cambiar la precedencia, comparar cotizaciones con la versión anterior.
- Ejemplo de aceptación con valores ilustrativos. Tarifa base 30 €, verano 35 €, salida de las 07:00 en verano 40 €. La web, el bot y los adaptadores deben cotizar el mismo importe para la misma selección. Mantener el importe contratado en reservas anteriores.

## 5. Monitores en la planificación

En 5.13.27 hay fichas propias y externas, actividades habilitadas, idiomas, titulación y vigencia, ausencias, traslado, asignación a salidas y filtros de calendario. Desde 5.13.28 la cobertura puede limitar ventas por actividad.

- Ampliar a turnos recurrentes y varias titulaciones. Limitar los datos personales al equipo autorizado.
- Separar la plantilla propuesta de un tour de las asignaciones efectivas. Asignar uno o varios monitores a una salida fechada o a una reserva específica, por ejemplo una clase privada. Una asignación compartida de la salida se cuenta una sola vez.
- Desde móvil, mostrar salida, participantes, material, responsables y plazas. Reasignar con historial y detectar solapes incluyendo traslados y preparación.
- Ampliar la regla por actividad para distinguir titulaciones. Permitir modo de aviso o requisito obligatorio de personal. Si es obligatorio, el cupo ofertable debe respetar simultáneamente aforo, equipos compatibles y personal disponible. Con grupos privados y material doble hay que calcular combinaciones válidas antes de ofrecer plazas.
- Caso comprobado en WordPress local. En una salida de 10 plazas con ratio de 5 por monitor, uno habilitado permite vender 5 y dos permiten vender 10 si hay material. Con 4 plazas vendidas y un monitor queda una. Si se retira el monitor, detener nuevas ventas y alertar sobre las cuatro existentes sin cancelarlas automáticamente.
- Revalidar y bloquear los recursos juntos al reservar, reprogramar o cancelar. Probar dos canales concurrentes solicitando la última plaza, ausencias, vencimiento de titulaciones y liberación tras una cancelación. Los canales reciben disponibilidad sin nombres ni datos de los monitores.

### Pasos 41 a 46 · comprobados en local

41. Plazas por monitor combinadas con aforo y material.
42. Etiquetas QR por unidad y registro de entregas y devoluciones.
43. Resumen diario para el equipo en /gestor.
44. API privada de operaciones y selección de equipos en Bot Connector 0.4.0.
45. Ensayo local de avisos de WhatsApp, sin envío.
46. Revisión en Chromium de 320 a 1280 píxeles y lectura de QR en captura. Pendiente probar etiquetas impresas en el punto de alquiler.

Connect permite ensayar el carrito con lotes vinculados. Falta validar con el proveedor las restricciones de personal y la venta completa. Siguen pendientes las pruebas de extremo a extremo con los marketplaces.

## 6. Automatización de WhatsApp · alcance por definir

Estudiar los mismos eventos que los correos automáticos actuales, por ejemplo confirmación, recordatorio, cambio y cancelación. Definir después plantillas, consentimiento, idioma, horarios, coste y prevención de duplicados. El prototipo que responde consultas de plazas no automatiza estos envíos.

## 7. Facturación española

Evaluar un satélite para facturación, rectificativas y conciliación con Redsys y marketplaces. Validar requisitos de VeriFactu antes de anunciar compatibilidad.

## Áreas de aplicación para evaluar

Hipótesis de producto para después de las integraciones. Los ratios son configurables por actividad y normativa local.

| Área y modalidad | Qué limita la venta | Modelo de precios | Necesidad operativa |
|---|---|---|---|
| Visitas culturales a pie, abiertas o privadas | Guías habilitados, idioma y grupo | Persona o grupo por franja | Asignación por salida y punto de encuentro |
| Rutas en bicicleta y alquiler libre | Bicicletas por talla, baterías, mantenimiento | Duración, modelo y temporada | Evitar ofrecer una unidad que ya está en ruta |
| Kayak, SUP y vela | Embarcaciones, plazas, meteorología y monitores | Persona, embarcación o clase privada | Repartir la misma flota entre alquiler y salidas |
| Escalada y barranquismo | Guías, equipo por talla, permisos y transporte | Grupo mínimo y temporada | Acreditaciones vigentes y tiempo de desplazamiento |
| Escuelas de surf, esquí y buceo | Nivel, instructor habilitado, equipos y sesiones | Curso, clase, bono o sesión | Progresión, sustituciones y sesiones recurrentes |
| Excursiones con recogida y rutas náuticas | Vehículo o barco, conductor o patrón y plazas por tramo | Ruta, horario, categoría y suplemento | Coordinar recogidas y evitar duplicar vehículos |
| Parques de aventura y circuitos | Capacidad simultánea de estaciones y personal de seguridad | Entrada por franja y circuito | Escalonar entradas y controlar rotaciones |

Para los primeros pilotos conviene separar dos casos. Las visitas guiadas sin material aíslan los problemas de los canales. Un operador mixto de alquiler y rutas permite comprobar después si cada reserva descuenta correctamente personas, equipos y personal.
