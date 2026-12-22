# 22. TourFlow Pro Max 2: actualizar y volver atrás

## Actualizar desde Lite, Pro o Pro Max

1. Hacé un backup completo: base de datos **y** la carpeta `wp-content/plugins/amir-booking`.
2. **Plugins → Añadir → Subir plugin**, elegí `tourflow-pro-max-2-v5.13.53.zip` y confirmá **Reemplazar el actual con el subido**.
3. **Nunca borres el plugin viejo antes de subir el nuevo.** Al borrarlo, WordPress ejecuta la desinstalación, que elimina los ajustes (incluidas las claves de pago) y, si está marcada la opción de la zona de peligro, también las tablas.

La base se actualiza sola en la primera carga. Los datos existentes no se modifican.

## Módulos Pro Max

En **Configuración → Módulos**. Controla habitaciones, flujos Discovery/Explore, carrito, extras globales y venta de productos.

- Un sitio que venía de Lite o Pro queda con el interruptor **apagado**: no se publica ninguna página, no aparecen menús ni rutas nuevas y la ficha del tour sigue igual.
- Un sitio que ya usaba Pro Max, y una instalación nueva, quedan con el interruptor **prendido**.
- Al prenderlo se publica la página `/book/` (si no existe) y la ficha de cada tour pasa a usar el flujo con extras.

Aunque estén apagados, la actualización agrega lo común a todas las ediciones: la pantalla **Salidas** y la página de pago de cobros adicionales.

## Volver a una versión anterior

Se hace igual: subir el ZIP anterior y **reemplazar** (nunca borrar). La base queda en la versión 1.50.0 y las versiones anteriores la usan sin problemas; las columnas y la tabla nuevas se ignoran. Al volver a subir Pro Max 2, todo sigue guardado.

Mientras esté instalada la versión anterior:

| Qué | Consecuencia |
|---|---|
| Política de cancelación propia de un tour | Se ignora: calcula y muestra la estándar (7 días / 3 días) |
| Cupo máximo por salida | Se ignora: solo vale la capacidad por horario. Si la subiste, **bajala antes de volver** |
| Mínimo por salida | No hay avisos |
| Cobros adicionales | Los links dejan de funcionar; los pagos que lleguen no se registran; al cancelar no se reembolsan (hacerlo a mano en la pasarela) |
| Extras anulados con reembolso | La versión anterior no sabe que ya se devolvieron: revisá el importe antes de cancelar esas reservas |

Antes de volver: anulá los cobros adicionales pendientes y anotá las reservas con cobros pagados o extras reembolsados.
