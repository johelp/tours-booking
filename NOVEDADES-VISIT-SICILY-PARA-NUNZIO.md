# Novedades para Visit Sicily Experiences (Nunzio) — 2026-12-07

Resumen para pasarle a Nunzio: qué se construyó pensando específicamente en su sitio, qué está listo para instalar, y qué falta antes de subirlo.

## Qué hay nuevo (pensado para Visit Sicily)

Todo esto nació de un pedido suyo (diseño aprobado antes de programar): cancelaciones, mínimos por salida y cobros adicionales — hoy el plugin no manejaba nada de esto.

1. **Política de cancelación configurable, por tour.** Hoy el reembolso es siempre 7 días 100% / 3-6 días 50% / menos sin reembolso. Con esto, cada tour puede tener su propia regla (en días o en horas exactas hasta el horario reservado), con dos atajos (7 días/48h y 14 días/7 días) o un tramo totalmente a medida. Cada reserva guarda la política vigente al momento de reservar — cambiar el tour después no afecta reservas ya hechas. El cliente la ve en el widget, el email y el voucher.

2. **Cupo máximo por salida + mínimo que solo avisa.** Una "salida" es un tour en una fecha, sumando todos sus horarios — ahora se puede topear el total (ej. 40 personas entre dos puntos de encuentro) y, si no se llega a un mínimo con cierta anticipación, le llega un aviso al admin por email (no bloquea ni cancela nada solo).

3. **Pantalla nueva "Salidas"** — ver el estado de cada fecha, cancelar una salida completa (clima, mínimo no alcanzado) o anular un extra puntual, con reembolso automático donde corresponde.

4. **Cobros adicionales** — cuando después de reservar hace falta cobrarle algo más al cliente (upgrade, extra que se agregó después), ahora hay una página de pago propia (vía Stripe, o vía Redsys/MercadoPago si usás esos satélites), con webhook y devolución automática si el cobro se anula.

5. **Bugs reales que se corrigieron de paso** (existían antes de este trabajo, no los introdujo):
   - Aprobar una cancelación solicitada por el cliente no reembolsaba, y el email decía "reembolso completo" igual.
   - El saldo de un depósito pagado online nunca quedaba registrado como cobrado.
   - Un reembolso ignoraba el saldo ya cobrado aparte.
   - Un tour con capacidad máxima = 0 rechazaba cualquier reserva (en vez de tratarlo como "sin tope").

6. **Dos hotfixes críticos ya resueltos** sobre esto mismo, encontrados probando en local:
   - El panel de gestión (`/gestor/`) se veía roto en varias pantallas en escritorio (contenido sin su columna — Tours, Habitaciones, Reservas, Salidas, Calendario, Disponibilidad, Partners, Liquidación).
   - Abrir o crear un tour (o una habitación) desde ese mismo panel tiraba "ha ocurrido un error crítico".
   - Ambos corregidos — el ZIP final ya los incluye (ver abajo).

7. De paso, el **voucher PDF ahora se puede personalizar con HTML** (incluye una plantilla nueva "Clásica" con marco y fuente script, si quisieran usarla) — esto no nació para Visit Sicily puntualmente, pero está disponible igual.

## Estado real — qué está probado y qué no

- **Nada de esto está instalado en `visitsicilyexperiences.com` todavía.** Todo vivió en un entorno de WordPress local (Docker, MySQL 8), nunca contra el sitio real.
- **205+ tests automatizados en verde**, y se probaron los flujos completos a mano en local: actualizar desde la versión que tenía antes, cancelar con cada motivo, salidas, cobros adicionales — con una pasarela **simulada**, no Stripe real.
- **Falta probar con Stripe en modo test real** antes de instalarlo en producción — es el paso que más importa confirmar antes de subirlo, porque toca dinero de verdad.
- El ZIP más reciente y ya verificado para este sitio es `dist-zips/tourflow-pro-max-2-v5.13.55.2.zip` (versión interna `5.13.55.2`, base de datos `1.50.0`) — incluye los dos hotfixes del punto 6. Confirmado recién: la edición y versión dentro del ZIP son correctas (`TourFlow Pro Max 2` / `5.13.55.2`).

## Cómo seguir — próximos pasos recomendados

1. **Backup completo primero** — base de datos y la carpeta `wp-content/plugins/amir-booking` del sitio real. Esto es no-negociable antes de tocar producción.
2. **Probar primero en un sandbox** (no directo en producción) con las claves de Stripe en modo test reales de Visit Sicily — confirmar que un cobro, una cancelación con reembolso, y un cobro adicional funcionan de punta a punta contra la pasarela de verdad, no simulada.
3. Si eso sale bien, instalar en `visitsicilyexperiences.com`: **Plugins → Añadir → Subir plugin**, elegir el ZIP, **"Reemplazar el actual con el subido"** — nunca borrar el plugin viejo antes de subir el nuevo (al desinstalarlo se pierden los ajustes, incluidas las claves de pago).
4. Revisar **Configuración → Módulos** después de actualizar — confirmar que el interruptor de Pro Max quedó en el estado esperado para este sitio.
5. Repasar `docs-manual/21-cancelaciones-salidas-cobros.md` y `docs-manual/22-pro-max-2-actualizar-y-volver.md` (ya en el repo) — tienen el paso a paso de uso y, importante, qué pasa si hace falta volver a una versión anterior más adelante (nunca se pierden datos, pero hay 5 cosas puntuales a tener en cuenta, documentadas ahí).
6. Una vez instalado y confirmado, avisar para marcarlo como "confirmado en vivo" en el registro del proyecto — hasta ahora nada de esta sesión de trabajo pasó por el sitio real.

## Lo que NO entra en esta tanda

Hay otro frente de trabajo en paralelo (para Caliafarm, el otro sitio sobre el mismo plugin) con fixes y features propias de ese sitio — no se mezcla con lo de Visit Sicily salvo en una futura sesión de fusión de ambas líneas de desarrollo, que todavía no arrancó. No afecta nada de lo descripto arriba.
