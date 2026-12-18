# TourFlow 5.13.22 frente a 5.13.21

Referencia local de origen 03a7eab. Paquetes de prueba. Instalar una sola edición del núcleo en un entorno de ensayo con copia de seguridad. Las tres comparten carpeta amir-booking. Los satélites se instalan aparte. Se incluyen las dependencias de producción de Composer.

| Área | Cambio y alcance |
|---|---|
| /gestor | Inicio con agenda de hoy y mañana, indicadores, accesos a calendario y reservas por día, menú táctil y navegación por teclado. Fechas relativas según WordPress. |
| Reservas | Filtros que conservan la sección del gestor, acceso Hoy, tarjetas móviles, teléfono, origen con icono y saldo. El teléfono solo aparece en pantallas internas. |
| Administración | Estilo compartido de tarjetas, formularios, botones y tablas de actividad. El recordatorio manual de WhatsApp utiliza la fecha real. No se rediseñó todo el widget público. |
| Calendario | Planificación diaria, horarios activos incluso sin reservas, cupo local, estados y origen. Las cifras del mes cuentan confirmadas y solicitudes de cancelación. En la planificación también se muestran pendientes. Los enlaces por origen filtran la actividad y estado del día entero. |
| API | party_size, capacity_unit y fits_party. Una salida privada necesita un horario libre y una tarifa para el grupo. El cupo por persona incluye bebés. |
| Bot Connector 0.3.0 | Extras en cotización y reserva pendiente, OpenAPI y MCP, consulta para todo el grupo y controles de configuración y consentimiento en MCP. |
| Redsys 0.1.3 | Validación de tipos y códigos de cobros y devoluciones, comprobaciones de pedido, importe y moneda en devoluciones y filtrado por pasarela. Pendiente de TPV de pruebas. |
| WhatsApp | Prototipo de consultas de plazas mediante la API de Meta, con firma y deduplicación. Envío desactivado por defecto. Sin cuenta conectada. |
| Marketplaces | Pruebas de correspondencia de producto y opción con tour y horario. Sin recepción de reservas externas, actualización remota ni certificación. |

## Auditoría y pruebas

Plantillas de agenda, reservas y calendario renderizadas con datos simulados en Chromium a 320, 390, 768, 1024 y 1280 px. Se comprobó el ancho de las vistas, navegación del menú y despliegue por teclado. Las capturas son de demostración y omiten parte del entorno de WordPress. Quedan pendientes las pruebas de instalación, con usuarios reales, estilos de WordPress y lectores de pantalla.

PHPUnit superó 161 pruebas y 315 aserciones. Se ejecutaron además pruebas aisladas de calendario, cupos, Redsys, MCP, WhatsApp y correspondencia de canales. No se enviaron mensajes, cargos o reservas reales.

## Límites

El material compartido y el antiguo laboratorio Connect no están en esta copia. Un extra cotizado no garantiza una unidad física. Los datos de origen no demuestran una conexión con la plataforma. Los monitores, el editor de tarifas y la facturación figuran en el [roadmap](ROADMAP.md).
