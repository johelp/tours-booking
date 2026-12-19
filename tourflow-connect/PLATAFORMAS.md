# Conexiones de proveedor · Estado técnico 0.8.0

Objetivo de TourFlow como sistema de reservas del operador. Cada opción de un canal se vincula a una salida y, cuando corresponda, al lote que utiliza. El núcleo calcula el cupo que comparten venta directa, alquiler y canales. El satélite traduce solicitudes y mantiene referencias. Solo hay pruebas internas con etiquetas de canal. Nunca proporcionar una cuenta de WordPress ni las rutas de laboratorio a los proveedores.

## GetYourGuide · Primera secuencia de prueba

El resumen aportado por el usuario describe JSON sobre HTTPS, HTTP Basic, un portal de integradores y pruebas de certificación. Las rutas, autenticación, ventanas de consulta, plazos, dirección de las llamadas y requisitos obligatorios deben confirmarse contra la especificación vigente. La [Partner API pública](https://github.com/getyourguide/partner-api-spec/blob/main/spec/api.yaml) consultada en GitHub describe operaciones de catálogo, carritos y reservas para distribución. No acredita el contrato de conectividad de un proveedor.

| Operación descrita en el resumen | Equivalencia interna comprobable | Diferencia que falta resolver |
|---|---|---|
| GET /1/get-availabilities/ | availability por opción, fecha, franja y grupo | Rangos, categorías, precios, cortes, horarios y zona horaria |
| POST /1/reserve/ | hold crea pending y devuelve reserva y segundos restantes | reservationReference, formato de expiración y liberación anticipada |
| POST /1/book/ | **confirm** sobre la retención activa | Traducir referencias de retención y compra, validar cantidades y emitir tickets según contrato |
| POST /1/cancel-booking/ | cancel libera una vez | Separar anulación de retención, cancelación y modificación. Verificar límites y respuestas |
| Notify Availability Update | Consulta del cupo resultante en el monitor | Cola persistente de avisos, destinatario, reintento, reconciliación y prueba con el receptor |

Importante para el adaptador futuro. La operación interna book da de alta una venta directa de laboratorio. No se debe invocar para convertir una retención de GetYourGuide. El ejemplo de prueba usa una misma referencia interna y comprueba duplicados y expiración. El adaptador deberá almacenar la relación entre los distintos identificadores reales.

Fuentes pendientes de lectura directa por restricción de red del entorno.

- [Conectividad](https://getyourguide.supply/connectivity) y [preguntas para integradores](https://www.getyourguide.supply/connectivity/partners-faqs)
- [Operaciones esenciales](https://gygconnectivity.zendesk.com/hc/en-us/articles/30170438578461-What-Are-the-Essential-Endpoints-and-Their-Functions-for-Integrating-with-GetYourGuide)
- [Conectores de entrada y salida](https://supply.getyourguide.support/hc/en-us/articles/20309311919773-Connecting-Your-Product-to-a-Reservation-System-Inbound-Outbound-Connectors) y [precios](https://supply.getyourguide.support/hc/en-us/articles/14150365685661-Price-over-API)

## Viator y Tripadvisor

Primera lectura pendiente en [Supplier API · Prerequisites](https://docs.viator.com/supplier-api/technical/#section/Prerequisites). Conseguir requisitos de admisión para un sistema propio, contrato técnico versionado, identificadores de prueba, autenticación, disponibilidad, reservas, cambios, anulaciones, reintentos y homologación. Confirmar con el operador si Tripadvisor distribuye las mismas reservas que llegan por Viator. El laboratorio distingue etiquetas y referencias por canal. No activar dos rutas para una misma venta hasta definir la identidad canónica de origen.

## Criterio de avance

1. Registrar versión, fuente, ejemplo anonimizado de petición y respuesta para cada operación. No incluir secretos ni datos personales. Validar en un simulador local antes de exponer un adaptador independiente del laboratorio.
2. Ensayar una venta oficial de prueba, reenvío, cancelación, expiración e indisponibilidad concurrente. Documentar ID de caso y resultado anonimizado por canal. Mantener el cobro externo separado de transferencias y pasarelas directas.
3. Tras cada cambio de reserva o de material, recalcular todos los productos y franjas afectados, incluidos alquileres de otros tours y el tiempo de preparación. Publicar cupo absoluto según lo que acepte cada canal. Mantener el último estado aceptado y diferenciar una observación manual de una respuesta del proveedor.
4. Sincronizar en producción solo tras autorización y pruebas del proveedor. Bókun es opcional. RocRoi y Civitatis quedan pendientes de comprobar acceso técnico.

La red de esta instancia admite gestores de paquetes y GitHub. Las consultas a docs.viator.com y getyourguide.supply recibieron 403 del proxy. Se puede trabajar con exportaciones de la documentación o autorizar sus dominios y los centros de soporte enlazados en la configuración del entorno.
