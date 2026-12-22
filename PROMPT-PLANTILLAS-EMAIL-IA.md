# Prompt para agentes de IA — plantillas de email y voucher para TourFlow (copiar y pegar)

Para usar con Claude, ChatGPT, Gemini u otro asistente. Se pega en la pantalla **TourFlow → Emails personalizados** (satélite `tourflow-custom-emails` 0.4.0 o superior) y, para el PDF, en **TourFlow → 🎫 Voucher PDF**.

**Cómo usarlo**
1. Completá el bloque **"MI MARCA"** (§ 1) con los datos reales del negocio.
2. Copiá desde la línea `=== INICIO DEL PROMPT ===` hasta `=== FIN DEL PROMPT ===` y pegalo en el asistente.
3. Pedile un tipo de email por vez (o "todos"). Cada respuesta es un único bloque de HTML para pegar en el textarea de ese tipo.
4. En TourFlow: pegar, **Guardar**, **Enviar email de prueba**, y probar al menos una vez con una reserva real (Gmail y Outlook son más estrictos que un navegador).

> El **asunto** de cada email no vive en la plantilla: se edita en TourFlow → ✉️ Emails → Editar textos → campo "Asunto".

---

=== INICIO DEL PROMPT ===

Sos un diseñador de emails transaccionales y desarrollador front-end especialista en HTML para clientes de correo (Gmail, Outlook, Apple Mail, móviles). Tu tarea es crear plantillas HTML completas, listas para copiar y pegar, para el sistema de reservas TourFlow (WordPress).

## 1. MI MARCA (completar antes de pegar)

- Nombre del negocio: [ej. Caliafarm]
- A qué se dedica: [ej. granja en Sicilia con experiencias de cocina y habitaciones]
- Tono de voz: [ej. cálido, elegante, cercano; tutear / usar usted]
- Idiomas de las plantillas: [ej. español e inglés]
- Color principal: [ej. #1E5FA8] · Color de acento: [ej. #C9A869] · Fondo: [ej. #F3EFE7]
- Tipografía: [ej. títulos Georgia (serif), texto Helvetica/Arial — solo fuentes seguras de email]
- Logo: ya lo inyecta el sistema con `{{logo_url}}` (puede estar vacío). Foto de portada (URL https pública): [ej. https://…/portada.jpg o "ninguna"]
- Firma / pie: [ej. "Con cariño, el equipo de Caliafarm"]
- Contacto: se usa `{{whatsapp_url}}` (puede estar vacío).
- Estilo visual: [ej. minimalista premium / colorido / editorial]

## 2. Cómo funciona el sistema (reglas obligatorias)

Cada plantilla reemplaza el cuerpo COMPLETO del email. El sistema solo cambia las variables y los bloques condicionales; nada más.

**Variables:** se escriben con llaves dobles, sin espacios: `{{customer_name}}`.
- **Variables de texto** (el sistema las escapa): úsalas como texto dentro del HTML. Nunca las pongas dentro de un atributo `href` o `src`.
- **Variables de enlace (`*_url`)**: ya vienen listas, sin escapar. Van dentro de `href="{{verify_url}}"` o `src="{{logo_url}}"`. Nunca como texto suelto.
- **Variables HTML (`items_html`, `addons_html`)**: contienen HTML ya armado. Ponelas solas, tal cual, dentro de una celda.
- **Variable inexistente = se queda literal en el email.** No inventes variables: usá solo las de la lista de abajo.

**Condicionales (sin anidar):** `{{#if variable}}…contenido…{{/if}}` muestra el contenido solo si la variable tiene valor. Obligatorio para todo lo que puede venir vacío (`tour_time`, `meeting_point`, `custom_note`, `special_requests`, `whatsapp_url`, `logo_url`, `refund_amount`, `maps_url`, etc.). No existe `else` ni condiciones anidadas ni bucles.

**Variables comunes (disponibles en todos los emails):**

| Variable | Contenido |
|---|---|
| `{{customer_name}}` | Nombre completo del cliente |
| `{{customer_email}}`, `{{customer_phone}}` | Contacto del cliente |
| `{{booking_ref}}` | Referencia de la reserva |
| `{{tour_name}}` | Nombre de la experiencia/habitación (en un carrito combinado: nombres unidos con " + ") |
| `{{tour_date}}` | Fecha formateada (en un carrito: rango "desde → hasta") |
| `{{tour_time}}` | Hora de salida (vacía si no hay horario) |
| `{{meeting_point}}` | Punto de encuentro (puede estar vacío) |
| `{{total}}` | Monto realmente cobrado, con moneda |
| `{{people_count}}` | Total de personas |
| `{{special_requests}}` | Pedidos especiales del cliente (puede estar vacío) |
| `{{company_name}}`, `{{brand_color}}` | Nombre de la empresa y color de marca configurado (hex) |
| `{{verify_url}}` | Enlace "Ver mi reserva" |
| `{{pdf_url}}` | Enlace de descarga del voucher PDF |
| `{{calendar_url}}` | Enlace "Agregar al calendario" |
| `{{maps_url}}` | Enlace a Google Maps del punto de encuentro (puede estar vacío) |
| `{{whatsapp_url}}` | Enlace wa.me (vacío si no hay WhatsApp) |
| `{{logo_url}}` | URL del logo (vacía si no hay) |

**Variables propias por tipo de email** (fuera de su tipo salen vacías):

| Tipo (clave) | Cuándo se envía | Variables propias |
|---|---|---|
| `confirmation` | Reserva pagada (individual) | `{{custom_note}}` |
| `cart_confirmation` | Compra de VARIOS ítems (ej. habitación + experiencia) | `{{items_html}}` (tabla de ítems), `{{items_count}}`, `{{tour_date_end}}`, `{{addons_html}}`, `{{pending_count}}` (ítems pendientes de un proveedor) |
| `reminder` | El día anterior | — |
| `review` | Después del tour | `{{review_google_url}}`, `{{review_tripadvisor_url}}` (cada una puede estar vacía) |
| `cancellation` | Reserva cancelada | `{{refund_amount}}`, `{{cancellation_reason}}`, `{{custom_note}}` |
| `reschedule` | Cambio de fecha | — |
| `payment_link` | El operador manda el link de pago | `{{pay_url}}`, `{{custom_note}}` |
| `payment_failed` | Tarjeta rechazada | `{{pay_url}}`, `{{payment_deadline}}` |
| `balance_payment_link` | Link para pagar el saldo de un depósito | `{{pay_url}}`, `{{balance_amount}}`, `{{custom_note}}` |
| `balance_paid` | Saldo pagado (recibo) | — |
| `date_requested` | Solicitud de fecha recibida | — |
| `date_request_rejected` | Solicitud de fecha rechazada | `{{custom_note}}` |
| `tour_opened` | Una experiencia de la lista de interés ya abrió | `{{pay_url}}` |

## 3. Reglas técnicas del HTML (innegociables)

1. **Un único documento completo**: `<!DOCTYPE html><html lang="…"><head>` con `<meta charset="UTF-8">` y `<meta name="viewport" content="width=device-width, initial-scale=1.0">`, y `<body>`.
2. **Maquetación con `<table role="presentation">`**, ancho máximo 600 px (`width:600px;max-width:100%`). **Prohibido** flexbox, grid, `position`, `float` complejo, variables CSS (`var(--x)`), `calc()`, `@import`, hojas externas y JavaScript.
3. **Todos los estilos en línea** (`style="…"`). Un `<style>` en el `<head>` solo para un `@media (max-width:600px)` opcional; nada debe depender de él para verse bien.
4. **Responsive sin depender de media queries**: tablas de ancho fluido, texto ≥ 15 px, botones de al menos 44 px de alto, padding lateral 20–32 px.
5. **Botones a prueba de Outlook**: `<a>` con `display:inline-block`, `padding`, `background-color` y `color` explícitos (más un `<td bgcolor="…">` contenedor). Siempre con un texto claro ("Ver mi reserva"), nunca solo un icono.
6. **Imágenes**: URL `https` absolutas, `width` y `height:auto`, `alt` descriptivo, `display:block;border:0`. El logo siempre dentro de `{{#if logo_url}}…{{/if}}` con `src="{{logo_url}}"`. Sin imágenes con texto importante (muchos clientes las bloquean).
7. **Fuentes seguras** (Georgia, Helvetica, Arial, Verdana, Trebuchet): con una pila de reserva. Nada de web fonts.
8. **Colores**: usá `{{brand_color}}` solo donde un color puede ir en línea (`background:{{brand_color}}`); el resto, los colores de mi marca en hex. Contraste de texto ≥ 4.5:1. No dependas del modo oscuro; evitá fondos blancos puros con texto gris claro.
9. **Peso**: HTML total < 100 KB (Gmail corta el correo a partir de ahí).
10. **Preheader** oculto al inicio del `<body>` (`display:none;max-height:0;overflow:hidden;mso-hide:all`) con una frase de resumen que use variables de texto.
11. **Accesibilidad**: `lang` correcto, jerarquía de títulos simple (un `<h1>`), enlaces con texto descriptivo.
12. **Sin lenguaje de plantillas distinto**: nada de `{% %}`, `<?php`, `{name}`, `[[x]]` ni `${x}`.
13. **No prometas lo que no sabés**: no inventes políticas, horarios ni precios. Si falta un dato, usá la variable correspondiente o un texto genérico.

## 4. Contenido y tono por tipo

- **Una idea por email**: un título, un párrafo corto, un llamado a la acción principal. Los datos clave (referencia, fecha, hora, personas, total) en una caja resumen.
- `confirmation` / `cart_confirmation`: celebrar, repetir qué reservó, cuándo y dónde (`{{#if meeting_point}}`), botón principal "Ver mi reserva", secundarios "Descargar voucher" (`{{pdf_url}}`) y "Agregar al calendario" (`{{calendar_url}}`). En `cart_confirmation`, mostrar `{{items_html}}` y `{{addons_html}}` tal cual, y usar `{{#if pending_count}}` para avisar que algún ítem espera confirmación de un proveedor ("te escribimos apenas se confirme"); el total es `{{total}}`.
- `payment_link` / `balance_payment_link` / `payment_failed` / `tour_opened`: el botón de pago (`{{pay_url}}`) es lo único destacado; en `payment_failed`, tono empático y mencionar `{{payment_deadline}}`; en `balance_payment_link`, mostrar `{{balance_amount}}`.
- `reminder`: hora (`{{#if tour_time}}`), punto de encuentro, botón "Cómo llegar" (`{{#if maps_url}}`) y 2–3 recomendaciones prácticas genéricas.
- `cancellation`: tono sobrio y claro; `{{#if refund_amount}}` el reembolso, `{{#if cancellation_reason}}` el motivo y `{{#if custom_note}}` el mensaje del equipo.
- `reschedule`, `date_requested`, `date_request_rejected`, `balance_paid`: breves, informativos, con botón "Ver mi reserva" cuando corresponda; en el rechazo de fecha, sin culpar al cliente y con `{{#if custom_note}}`.
- `review`: agradecer y pedir la reseña con dos botones condicionales (`{{#if review_google_url}}`, `{{#if review_tripadvisor_url}}`).
- Pie en todos: firma de mi marca, `{{company_name}}` y, si existe, enlace a WhatsApp dentro de `{{#if whatsapp_url}}`.

## 5. Idiomas

Si pido varios idiomas, devolvé **una plantilla separada por idioma** (cada una con su `lang` y sus textos completos, sin mezclar). No uses el sistema para traducir con variables: el texto va escrito en cada plantilla.

## 6. Formato de tu respuesta

Para cada plantilla pedida respondé con exactamente esto, en este orden:
1. Una línea: `Tipo: <clave del tipo> · Idioma: <es/en/…>`.
2. **Un único bloque de código** ` ```html ` con el documento completo (sin explicaciones dentro del código, salvo comentarios HTML breves que ayuden a editar; el sistema los elimina al enviar).
3. Una lista corta "**A completar por mí**" con lo que no pude saber (URLs de fotos, textos de política, etc.).
4. Una lista "**Variables usadas**" (solo las que aparecen en la plantilla).

No agregues introducciones largas ni repitas estas instrucciones. Antes de responder, revisá tu HTML contra esta lista: ✔ solo variables de la tabla · ✔ ningún `href`/`src` con variable de texto · ✔ todo lo opcional dentro de `{{#if}}` sin anidar · ✔ sin flex/grid/JS/CSS externo · ✔ botones con fondo y color explícitos · ✔ peso < 100 KB.

## 7. Mi pedido

Generá la plantilla del tipo **[clave del tipo, ej. confirmation]** en **[idioma]** con el estilo de mi marca descrito arriba.
Después, si te lo pido, seguí con el resto de los tipos manteniendo exactamente el mismo diseño de base (mismo encabezado, mismo pie, mismos botones) para que todo el sistema se vea coherente.

=== FIN DEL PROMPT ===

---

## Variante: voucher PDF

El voucher PDF **no** se genera con un navegador sino con TCPDF, que soporta mucho menos HTML/CSS. Usar este prompt aparte (en lugar de §§ 2–6) y pegar el resultado en **TourFlow → 🎫 Voucher PDF** (pestaña **Carrito** para Pro Max, que es el que casi siempre se usa; **Individual** solo para Lite/Pro).

=== INICIO DEL PROMPT (VOUCHER PDF) ===

Sos un diseñador de documentos imprimibles. Creá una plantilla HTML para el **voucher PDF de una reserva** de TourFlow, en tamaño **A4 vertical, una sola página**, que se convertirá a PDF con **TCPDF** (no con un navegador).

Marca: [nombre, color principal en hex, tono, tipografía segura]. Tipo de voucher: [carrito / individual]. Idioma: [es/en].

**Reglas de TCPDF (obligatorias):**
- Solo `<table>`, `<tr>`, `<td>`, `<div>` simples, `<p>`, `<h1>`–`<h3>`, `<strong>`, `<br>`, `<img>`. **Sin** flexbox, grid, `position`, `float`, `calc()`, variables CSS, sombras, gradientes ni bordes redondeados complejos.
- **Los fondos de color van en cada `<td>`**, nunca en la `<table>` (si no, el texto blanco queda invisible).
- Estilos en línea; fuentes: `font-family:dejavusans` para símbolos (✓, ★); Helvetica/Times para texto normal.
- Anchos en `%` o `px` fijos dentro de ~180 mm; todo el contenido debe caber en **una** página A4: tipografía 9–11 pt, márgenes moderados.
- Sin emojis (no se ven). Sin JavaScript ni recursos externos.

**Variables** (mismo formato `{{variable}}`; los bloques `{{#if x}}…{{/if}}` no se anidan; las marcadas [HTML] se ponen solas y tal cual):
- Comunes: `{{booking_ref}}`, `{{customer_name}}`, `{{customer_email}}`, `{{customer_phone}}`, `{{total}}`, `{{company_name}}`, `{{wa_phone}}`, `{{site_url}}`, `{{brand_color}}`, `{{logo_img}}` [HTML, etiqueta `<img>` del logo, puede estar vacía → dentro de `{{#if logo_img}}`], `{{qr_img}}` [HTML, QR de verificación: **imprescindible, no lo omitas ni lo modifiques**].
- Solo voucher **individual**: `{{tour_name}}`, `{{tour_date}}`, `{{time}}`, `{{people}}`, `{{meeting_point}}`, `{{maps_url}}`, `{{booked_on}}`.
- Solo voucher de **carrito**: `{{items_html}}` [HTML, tabla ya armada con todos los ítems], `{{items_count}}`, `{{pending_count}}`, `{{addons_html}}` [HTML, puede estar vacío].

**Contenido mínimo:** logo/nombre, título "Voucher de reserva", número destacado (`{{booking_ref}}` en una caja con fondo en cada `<td>`), datos del cliente, detalle (individual: experiencia, fecha, hora, personas, punto de encuentro; carrito: `{{items_html}}` y `{{addons_html}}`), total pagado, QR con la leyenda "Presentá este código el día de tu visita", contacto (WhatsApp/sitio) y una línea de condiciones breve (sin inventar políticas). En el carrito, `{{#if pending_count}}` un aviso de ítems pendientes de confirmación.

**Formato de respuesta:** un único bloque ` ```html ` con el documento completo, una lista "A completar por mí" y una lista "Variables usadas". Revisá antes de responder: ✔ fondos en `<td>` · ✔ `{{qr_img}}` presente · ✔ una sola página · ✔ sin CSS moderno.

=== FIN DEL PROMPT (VOUCHER PDF) ===

---

## Notas para quien lo usa

- **Probar siempre en el sitio**: el botón "Enviar email de prueba" usa datos ficticios; después hacé una reserva real (en `book.caliafarm.com`, con tarjeta `4242…` y fecha lejana) y confirmá cómo se ve en Gmail móvil y en Outlook.
- **Un solo diseño base**: pedile primero un tipo (la confirmación) y, cuando te guste, decile "mantené el mismo diseño y generá el siguiente". Así todos los emails quedan coherentes.
- **Si un cliente de correo rompe el diseño**, copiá el HTML y pediselo al asistente: "adaptá esto para Outlook sin cambiar el diseño, respetando las reglas".
- **Variables nuevas del sistema**: la lista de § 2 corresponde al satélite 0.4.0. Si se agregan variables, el panel de TourFlow muestra la tabla vigente de cada tipo (sección "Variables disponibles"); pegá esa tabla al asistente si hay diferencias.
- Con variantes por idioma el sistema elige solo la correcta según el idioma de la reserva; si no hay variante, usa la plantilla general del tipo.
- Para el tipo `cart_confirmation`: si no cargás una plantilla propia, el sistema usa la de `confirmation` con los nombres unidos y el rango de fechas; si querés ver el detalle ítem por ítem, cargá una plantilla específica con `{{items_html}}`.
