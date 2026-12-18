# Roadmap de TourFlow para turismo activo

Punto de partida verificable en esta entrega — TourFlow 5.13.22. Las propuestas siguientes siguen pendientes de implementación o de validación. El objetivo es que la operadora gestione ventas, equipos y personas desde /gestor.

## 1. Canales y disponibilidad compartida

- Priorizar alta técnica y pruebas con Viator y GetYourGuide. Confirmar con cada operador si la distribución en Tripadvisor depende de Viator. Evitar contabilizar dos veces una venta.
- Validar producto, opción, zona horaria, fecha, franja y tarifas. Implementar bloqueo temporal con caducidad, confirmación, cancelación, idempotencia por referencia externa y conciliación. Separar pagos de canal de cobros directos.
- Mostrar por canal último éxito, antigüedad del dato, incidencias y reintento. Los orígenes manuales no deben activar indicadores de sincronización.
- Recuperar o reconstruir el inventario compartido antes de publicar cupos condicionados por equipos. Material con foto, tipo, proveedor, periodo de cesión, mantenimiento, recogida, devolución y preparación. Aplicar bloqueos fijos o por demanda sin duplicar la asignación.
- Evaluar Civitatis, RocRoi y otros distribuidores según el acceso real a sus API. Bókun queda como opción de intermediación.

## 2. Matrices de precios

El motor ya filtra por fechas y horario en PricingEngine::get_prices_for. Prioriza el horario específico y, dentro de ese nivel, las reglas con fecha de inicio. No hay un desempate completo entre reglas equivalentes.

- Añadir editor móvil de filas por temporada, horario, tipo de participante o rango de grupo. Permitir copiar, simular y publicar. Mostrar precio final y coste de proveedor por separado.
- Definir límites de vigencia inclusivos en la zona del operador, rechazar cruces ambiguos y señalar fechas sin tarifa. Antes de cambiar la precedencia, comparar cotizaciones con la versión anterior.
- Ejemplo de aceptación con valores ilustrativos. Tarifa base 30 €, verano 35 €, salida de las 07:00 en verano 40 €. La web, el bot y los adaptadores deben cotizar el mismo importe para la misma selección. Mantener el importe contratado en reservas anteriores.

## 3. Monitores en la planificación

- Ficha de monitor propio o externo con actividades habilitadas, idiomas, titulaciones y vencimiento, horarios, descansos y ausencias. Limitar los datos personales al equipo autorizado.
- Separar la plantilla propuesta de un tour de las asignaciones efectivas. Asignar uno o varios monitores a una salida fechada o a una reserva específica, por ejemplo una clase privada. Una asignación compartida de la salida se cuenta una sola vez.
- Desde móvil, mostrar salida, participantes, material, responsables y plazas. Filtrar por monitor y avisar de coberturas pendientes. Reasignar con historial y detectar solapes incluyendo traslados y preparación.
- Configurar ratio por actividad y titulación. Permitir modo de aviso o requisito obligatorio de personal. Si es obligatorio, el cupo ofertable debe respetar simultáneamente aforo, equipos compatibles y personal disponible. Con grupos privados y material doble hay que calcular combinaciones válidas antes de ofrecer plazas.
- Caso de aceptación propuesto. En una salida de 10 plazas con ratio de 5 por monitor, uno habilitado permite vender 5 y dos permiten vender 10 si hay material. Con 4 plazas vendidas y un monitor queda una. Si se retira el monitor, detener nuevas ventas y alertar sobre las cuatro existentes sin cancelarlas automáticamente.
- Revalidar y bloquear los recursos juntos al reservar, reprogramar o cancelar. Probar dos canales concurrentes solicitando la última plaza, ausencias, vencimiento de titulaciones y liberación tras una cancelación. Los canales reciben disponibilidad sin nombres ni datos de los monitores.

## 4. Facturación española

Evaluar un satélite para facturación, rectificativas y conciliación con Redsys y marketplaces. Validar requisitos de VeriFactu antes de anunciar compatibilidad.
