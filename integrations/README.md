# Integraciones experimentales

Este paquete contiene código para desarrollo, no un plugin de WordPress. No incluye secretos.

## Disponibilidad por canal

channel-availability.mjs recibe la base HTTPS de /wp-json/amir/v1, una lista de correspondencias y una consulta. Cada correspondencia contiene channel, product, option, tour_id, schedule_id y requires_equipment. Consulta solo el sitio de TourFlow. No expone un endpoint de proveedor. Las etiquetas viator, getyourguide y tripadvisor son ejemplos locales. Los estados capacity_only y equipment_unverified no autorizan la venta.

## WhatsApp Cloud API

Worker independiente en tourflow-bot-connector/whatsapp/index.mjs con ruta /webhook. Elige un número de pruebas y una versión de Graph API vigente. Configura los secretos APP_SECRET, VERIFY_TOKEN y TFBC_API_KEY, además de PHONE_ID y TFBC_BASE_URL con HTTPS y sufijo /wp-json/tfbc/v1. Deja SEND_ENABLED desactivado durante las pruebas. Comprueba el desafío GET y la firma de las notificaciones POST. El comando PLAZAS 12 2027-06-15 4 consulta cuatro personas para la actividad 12. El modo de prueba puede consultar TourFlow, pero no llama a Meta para responder.

Para un ensayo de envío autorizado se requiere además el secreto ACCESS_TOKEN, GRAPH_VERSION, base D1 vinculada como DB con schema.sql aplicado y SEND_ENABLED=true. No activar en producción. La deduplicación guarda un hash del identificador antes de enviar. Una entrega incierta necesita conciliación manual. Se ignoran mensajes de más de una hora. La limpieza se ejecuta al procesar nuevos envíos. Faltan límites por remitente, gestión de errores de entrega y validación de privacidad.

## MCP

El Worker MCP se despliega por separado desde tourflow-bot-connector/mcp-server. Requiere TFBC_BASE_URL, TFBC_API_KEY y MCP_TOKEN. Mantener los secretos fuera del navegador. Las pruebas Node usan dobles de red y no necesitan credenciales.
