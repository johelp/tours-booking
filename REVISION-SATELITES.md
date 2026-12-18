# Revisión de satélites sobre TourFlow 5.13.21

## Redsys

La notificación debe identificar la operación. Para autorizaciones de tipo 0 se aceptan códigos numéricos de 0000 a 0099. Para devoluciones de tipo 3 se espera 0900. Una devolución rechazada no debe marcar el cobro como fallido. La búsqueda de reservas exige pasarela Redsys. La devolución síncrona exige firma, pedido, tipo, importe y moneda coincidentes.

La prueba local `php tests/redsys-events.php` simula la decodificación y comprueba ocho casos. Antes de publicar hay que contrastar los campos con el TPV de pruebas, validar firma, comercio, terminal e importe esperado en la notificación, probar duplicados, carritos, pagos tardíos y comprobar que los reintentos generan pedidos distintos. No se ha certificado el circuito bancario.

## Bot Connector

El Worker MCP requiere MCP_TOKEN y TFBC_API_KEY configurados como secretos. Usa TFBC_BASE_URL con HTTPS y la ruta definitiva, sin redirecciones. Despliega el Worker por separado de WordPress. El catálogo transmite lang. Para crear una reserva se exigen dos booleanos verdaderos tras la aceptación expresa del cliente. El asistente debe recoger dicha aceptación. El Worker no puede acreditar quién la dio.

Ejecuta `node tests/bot-worker.mjs` con Node 24. La prueba simula WordPress. No hay servicio Baileys en el repositorio. No se han enviado mensajes.

## Actualización 0.3.0

La primera implementación de WhatsApp utiliza la API de Meta en lugar de Baileys. Se han probado localmente firma, recepción por número, fecha, consulta de grupo y deduplicación con servicios simulados. Falta validar en la plataforma. Ver [integraciones](integrations/README.md).
