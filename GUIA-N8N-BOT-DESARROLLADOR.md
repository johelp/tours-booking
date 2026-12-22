# TourFlow Bot Connector — guía para el desarrollador del bot y los flujos n8n

Documento autocontenido: con esto se arma el agente de reservas sin conocer TourFlow por dentro. Versión de la API: conector **0.3.1** (`tfbc/v1`). Primer sitio: **Caliafarm** (`book.caliafarm.com`).

> Lo que ya se verificó en producción: catálogo, detalle, disponibilidad, cotización, creación de reserva pendiente, envío del email con el link de pago, detección de duplicados y consulta de estado. **No** se verificó todavía: el pago completo desde el link con un agente real, ni la 0.3.1 (corrección del campo `due_now` en duplicados).

---

## 1. Qué se puede y qué no

| Se puede | No se puede (todavía) |
|---|---|
| Listar tours, habitaciones y productos | Reservar **habitaciones** o productos digitales por API |
| Ver el detalle de un ítem | Cancelar o reprogramar una reserva |
| Consultar disponibilidad (tour por fecha, habitación por rango) | Cobrar: el pago lo hace el cliente en una página del sitio |
| Cotizar un tour con el precio real | Aplicar un descuento fuera de un cupón válido |
| Crear una reserva **pendiente** de un tour + enviar el email con el link de pago | |
| Consultar el estado de una reserva | |

El agente **nunca** pide ni recibe datos de tarjeta.

## 2. Conexión

- **Base URL**: `https://book.caliafarm.com/wp-json/tfbc/v1`
- **Autenticación**: header `X-TFBC-Api-Key: <key>` en **todas** las llamadas.
- La key la entrega el operador (se genera en wp-admin → Bot Connector y se muestra una sola vez). Guardarla solo como credencial de n8n tipo *Header Auth* (nombre `X-TFBC-Api-Key`). No va en prompts, logs ni frontends.
- **Límite**: 120 requests cada 5 minutos por IP (429 si se pasa). Cachear `/catalog` unos minutos.
- Todas las respuestas traen `"site": "Caliafarm"`.
- Fechas `YYYY-MM-DD`. Idioma opcional `lang` (`es`, `en`, `it`…).
- La spec formal está en `tourflow-bot-connector/openapi.yaml` (cambiar el host de `servers`).

## 3. Endpoints

### `GET /catalog?lang=es`
Lista de ítems: `type` (`tour` | `room` | `product`), `id`, `name`, `short_description`, `from_price`, `currency`, `cover_image`, `permalink`.

Ítems actuales de Caliafarm (pueden cambiar, leer siempre del catálogo): tours 1 *Cooking and Dinner Experience*, 2 *Full Experience: Cooking Dinner & Wine Tasting*, 11 y 12 *Retiro Sicilia Mia* (junio y julio 2027); habitaciones 1 a 4. Moneda **EUR**.

### `GET /items/{type}/{id}?lang=es`
Detalle completo. Para tours, los campos que condicionan la reserva:

| Campo | Significado |
|---|---|
| `min_passengers` | Mínimo de personas por reserva (tour 1: 2) |
| `require_participant_names` | Si es `true`, hay que enviar `participant_names` |
| `allow_children`, `allow_babies` | Si es `false`, no se aceptan |
| `schedules[]` | Horarios con `id` (tour 1: `13`, 11:00–16:00) |
| `request_only`, `custom_quote`, `fixed_date` | Tour sin cobro inmediato / a cotizar / de fecha fija |
| `provider_id` | Tour de un proveedor externo: la reserva espera su aprobación |
| `meeting_point`, `duration_minutes`, `includes`, `excludes`, `faq_items` | Información para responder preguntas |

### `GET /availability`
- Tour: `?type=tour&id=1&date=2027-10-13` → lista de horarios con `available`, `slots_remaining`, `reason`.
- Habitación: `?type=room&id=1&check_in=2027-10-13&check_out=2027-10-15` → `{available: true|false}`.

### `POST /quote`
```json
{ "tour_id": 1, "date": "2027-10-13", "adults": 2, "children": 0, "babies": 0, "schedule_id": 13, "coupon_code": "", "lang": "es" }
```
Respuesta (`quote`): `valid`, `currency`, `total`, `due_now` (lo que se cobra al pagar), `due_later` (saldo), `deposit_pct`, `available` (`true`/`false`/`null`), `breakdown[]`. **La cotización no se niega por falta de cupo: mirar `available`.** Ignorar los campos con sufijo `_mxn`: son nombres históricos y la moneda real es `currency`.

### `POST /book`
```json
{
  "tour_id": 1,
  "schedule_id": 13,
  "date": "2027-10-13",
  "adults": 2,
  "children": 0,
  "babies": 0,
  "customer_name": "Ana Pérez",
  "customer_email": "ana@example.com",
  "customer_phone": "+39 333 000 0000",
  "lang": "es",
  "coupon_code": "",
  "special_requests": "",
  "participant_names": ["Ana Pérez", "Luis Gómez"],
  "send_email": true,
  "policy_accepted": true,
  "terms_accepted": true
}
```
Obligatorios: `tour_id`, `date`, `adults`, `customer_name`, `customer_email`, `policy_accepted`, `terms_accepted`.

Respuesta 201:
```json
{
  "site": "Caliafarm",
  "success": true,
  "booking_ref": "CF-2026-00003",
  "status": "pending",
  "total": 320,
  "due_now": 64,
  "currency": "EUR",
  "requires_payment": true,
  "payment_url": "https://caliafarm.com/verificar-reserva/?ref=…&token=…",
  "email_sent": true,
  "hold_minutes": 15
}
```
- `payment_url` y `email_sent`: el cliente recibe un email con el botón de pago; el agente también puede mostrar el link en el chat.
- `duplicate: true`: ya había una reserva pendiente vigente del mismo email, tour y fecha; se devuelve esa. Decirle al cliente que "ya tenía una reserva pendiente", no que se creó otra.
- `requires_payment: false`: no hay link (tour a pedido, de proveedor o a cotizar). El sitio avisa por email cuando se resuelva; el agente debe explicarlo así.
- `send_email: false` solo devuelve el link, sin mandar email.
- La reserva **retiene el cupo `hold_minutes` minutos** (hoy 15) y luego se libera sola si no se paga.

### `GET /bookings/{ref}?email=ana@example.com`
Estado: `status`, `date`, `adults`, `children`, `total`, `currency`, `payment_url` (solo si sigue pendiente de pago). Exige el email con el que se hizo; si la referencia no existe **o** el email no coincide responde el mismo `404 not_found`.

### `GET /booking-link?type=tour&id=1&date=2027-10-13`
Link a la ficha del ítem con la fecha precargada. No crea nada. Útil para "solo quiero mirar".

## 4. Estados de una reserva

`pending` (esperando pago) → `confirmed` (pagada) · `awaiting_payment`, `payment_expired`, `cancelled_client`, `pending_provider_approval`, `date_requested`. El agente solo debe tratar `confirmed` como "reserva asegurada".

## 5. Flujo de conversación recomendado

1. **Descubrir**: `GET /catalog` → mostrar 2–3 opciones → `GET /items/tour/{id}` para responder preguntas.
2. **Pedir fecha y personas** y consultar `GET /availability`. Si no hay cupo, proponer fechas cercanas (repetir la consulta).
3. **Leer del detalle** `min_passengers`, `require_participant_names`, `allow_children/babies`. Pedir lo que falte: un nombre completo por adulto y niño (los bebés no cuentan) si corresponde.
4. **Cotizar** con `POST /quote`. Si `available` es `false`, no seguir.
5. **Confirmar con el cliente** (resumen: tour, fecha, horario, personas, total, `due_now` y `due_later`).
6. **Consentimientos**: mostrar los links de política de cancelación y términos y pedir un "sí" explícito. Solo entonces enviar `policy_accepted` y `terms_accepted` en `true`. Marcarlos sin que el cliente acepte incumple la normativa (en la UE, GDPR).
7. **Reservar** con `POST /book` y entregar `payment_url`. Aclarar que queda **pendiente hasta pagar** y que el cupo se libera en `hold_minutes` minutos.
8. **Postventa**: `GET /bookings/{ref}?email=…`.

## 6. Errores

| HTTP | Causa | Qué hace el agente |
|---|---|---|
| 401 | Key incorrecta o integración pausada | Avisar al operador, no reintentar |
| 404 | Ítem o reserva inexistente (o email incorrecto) | Pedir el dato de nuevo |
| 422 | Regla del tour: sin cupo, mínimo de personas, faltan nombres, política de niños, cupón inválido, términos no aceptados | Mostrar el `error` con sus palabras y ofrecer alternativa |
| 429 | Límite de requests | Esperar unos minutos |
| 5xx | Falla del sitio | Reintentar una vez; si persiste, derivar a una persona |

Ejemplos reales: `"Este tour requiere un mínimo de 2 personas por reserva."`, `"Este tour requiere el nombre completo de cada integrante (2 necesarios)."`, `"Debes aceptar la política de cancelación para continuar."`.

## 7. Montaje en n8n

### 7.1 Opción A — AI Agent con nodos HTTP Request Tool
Un nodo **HTTP Request Tool** por herramienta, todos con la credencial Header Auth y en el nodo activar **Never Error** (para que el agente lea el cuerpo de un 422).

| Herramienta | Método y URL | Parámetros |
|---|---|---|
| `list_catalog` | GET `/catalog` | `lang` |
| `get_item` | GET `/items/{type}/{id}` | `type`, `id`, `lang` |
| `check_availability` | GET `/availability` | `type`, `id`, `date` o `check_in`/`check_out` |
| `quote_tour` | POST `/quote` | cuerpo JSON de § 3 |
| `create_pending_booking` | POST `/book` | cuerpo JSON de § 3 |
| `get_booking_status` | GET `/bookings/{ref}` | `email` |
| `get_booking_link` | GET `/booking-link` | `type`, `id`, `date`, `lang` |

Notas de montaje:
- En `create_pending_booking`, `policy_accepted`, `terms_accepted` y `send_email` deben definirse como **boolean**, no texto. Los números (`tour_id`, `adults`…) como number y `participant_names` como array de strings.
- Descripción de cada herramienta: copiar la de `openapi.yaml`.
- **Memoria de ventana** por sesión, con el id de la conversación (teléfono o chat id) como clave.
- Guardar el `booking_ref` y el email de la conversación en la memoria para la postventa.

### 7.2 Opción B — un solo nodo MCP Client Tool
Desplegar `tourflow-bot-connector/mcp-server/` (Cloudflare Worker, 7 herramientas ya definidas) y apuntar el nodo **MCP Client Tool** a su URL con header `Authorization: Bearer <MCP_TOKEN>`. La key de WordPress queda como secreto del Worker y no pasa por n8n. Comandos:
```bash
cd tourflow-bot-connector/mcp-server
npx wrangler secret put TFBC_BASE_URL   # https://book.caliafarm.com/wp-json/tfbc/v1
npx wrangler secret put TFBC_API_KEY
npx wrangler secret put MCP_TOKEN       # inventar un token largo
npx wrangler deploy
```

### 7.3 Entrada y salida
- Disparadores típicos: WhatsApp, Telegram o web chat → AI Agent → nodo de respuesta.
- Si se usa un Webhook, validar un secreto propio en un header antes de pasar el mensaje al agente.
- Flujo sin IA (botón "Reservar"): Webhook → `POST /quote` → IF `quote.valid` y `quote.available` → `POST /book` → enviar `payment_url` por el canal.

## 8. Prompt de sistema sugerido

```
Sos el asistente de reservas de Caliafarm. Respondé en el idioma del cliente.
Usá SIEMPRE las herramientas para precios, disponibilidad y reservas; nunca inventes datos.
Antes de cotizar, comprobá la disponibilidad. Si no hay cupo, ofrecé fechas cercanas.
Antes de reservar, leé el detalle del tour: respetá el mínimo de personas, pedí un nombre
completo por persona si el tour lo exige, y no ofrezcas niños o bebés si no se admiten.
Resumí tour, fecha, personas, total y cuánto se paga ahora; pedí confirmación explícita.
Pedí nombre, email y teléfono. Mostrá los links de política de cancelación y términos y pedí
que los acepte; SOLO si dice que sí enviás policy_accepted y terms_accepted en true.
Nunca pidas ni aceptes datos de tarjeta: el pago se hace en el payment_url.
Aclará que la reserva queda pendiente hasta pagar y que el cupo se libera si no se paga a tiempo.
Si una herramienta devuelve un error, explicalo con tus palabras y ofrecé una alternativa.
No hables de temas ajenos a las experiencias, habitaciones y productos de Caliafarm.
Las habitaciones solo se pueden consultar; para reservarlas, mandá el link de la ficha.
```
(Reemplazar los links de política y términos por las URLs oficiales de Caliafarm, que debe dar el operador.)

## 9. Pruebas

Producción es el único entorno: las reservas de prueba **retienen cupo real y mandan emails reales**.
- Usar un email de prueba fijo y fechas lejanas (2027, con cupo; para el tour 1 las fechas de mayo y septiembre-octubre).
- Escribir "PRUEBA TECNICA – cancelar" en `special_requests`.
- Avisar al operador para que cancele las reservas de prueba, o dejar que venzan.
- Checklist: key mala → 401; `/book` sin aceptar términos → 422; con todo → 201 y email recibido; mismo `/book` otra vez → `duplicate: true`; `/bookings/{ref}` con otro email → 404; abrir `payment_url` y pagar con `4242 4242 4242 4242`; reserva confirmada y email de confirmación.

## 10. Límites conocidos y pendientes

- El pago desde `payment_url` con un agente real no está verificado de punta a punta.
- Habitaciones sin ficha pública propia: el link cae al archivo general `/rooms/`.
- Las reservas del bot hoy figuran como "directas"; no hay un marcador para distinguirlas en reportes (propuesto al núcleo).
- Las reservas pendientes vencen a los 15 minutos por defecto; el operador puede ampliarlo en TourFlow → Configuración.
- La key de la integración debe rotarse al terminar las pruebas.
