# TourFlow · Revisión de estabilización y esquema 1.48.0

Actualización posterior · [Paquetes derivados de 5.13.60](PAQUETES-60.md) y [auditoría de Travel Motion](TRAVEL-MOTION-AUDITORIA.md). La referencia de producción recuperada se verificó por separado.

**Recomendación de despliegue. Mantener la pausa.** El cambio afecta solo a `tourflow/operaciones` sobre `9fb922b` (5.13.28). No se preparó una versión comercial ni se hizo una fusión. Los ZIP 5.13.28 anteriores carecen de este ajuste.

## Qué contiene GitHub

| Referencia revisada | PHP del núcleo | DB declarada | Resultado |
|---|---|---|---|
| main · 03a7eab | 5.13.21 | 1.45.0 | Base de operaciones |
| fase1/seguridad-base-codigo2 · e8148e2 | 5.13.21 | 1.45.0 | Los dos archivos de entrada e instalación coinciden con main |
| tourflow/operaciones · 9fb922b | 5.13.28 | 1.47.0 | Incluye selección de material y origen Viator |
| Ajuste en operaciones | 5.13.28 | 1.48.0 | Compatibilidad aditiva, pendiente de verificar sobre 5.13.60 real |

En e8148e2, consultar [amir-booking.php](https://github.com/johelp/tours-booking/blob/e8148e2/amir-booking.php#L17-L21), [CLAUDE.md](https://github.com/johelp/tours-booking/blob/e8148e2/CLAUDE.md#L15-L17) y [CONTRIBUTING.md](https://github.com/johelp/tours-booking/blob/e8148e2/CONTRIBUTING.md#L3084). Las notas identifican una copia de trabajo 5.13.60 y archivos omitidos deliberadamente. La definición de option_stock procede de esas notas. El estado de la web instalada sigue sin verificar. La ausencia de conflictos de texto en una prueba contra e8148e2 no cubre los archivos ausentes.

## Instalador

- Se reserva 1.48.0 en esta rama para converger desde ambas 1.47.0. Si se recupera otra línea con versiones superiores (las notas mencionan Pro Max 2), revisar la numeración antes de combinar. Nunca rebajar la opción de un sitio para forzar la migración.
- El alta nueva declara `amir_prices.option_stock SMALLINT UNSIGNED DEFAULT NULL` y `amir_bookings.equipment_selection TEXT NULL`. NULL conserva la ausencia de límite y la regla anterior de material, respectivamente. Añadir la columna de stock no implementa el motor de variantes.
- Se elimina la salida anticipada para 1.45.0 y 1.46.0. Se aísla la cadena anterior a 1.45 porque repite ALTER con listas históricas de estados más cortas. Sobre una base 1.45 íntegra o posterior se ejecuta la parte común de consentimiento, páginas, orígenes, stock y material. Las tablas nuevas se crean con dbDelta. Una base dañada con tablas antiguas ausentes requiere recuperación separada.
- DESCRIBE decide cada alta de columna por separado. Se vuelve a leer después del ALTER. Se conservan las columnas existentes y sus valores. El control periódico de esquema también comprueba ambas columnas aunque la opción ya indique 1.48.0. La caché del control dura hasta una hora. El instalador no convierte tipos incompatibles existentes.
- SHOW COLUMNS lee el ENUM de booking_source. Un único ALTER añade los valores ausentes al final conservando los existentes, incluidos orígenes adicionales. Los ALTER históricos con listas reducidas podrían invalidar reservas. La reactivación evita volver a imponer los ENUM antiguos de precios.
- Solo maybe_update escribe amir_db_version tras las comprobaciones. Si no se crea una columna se conserva la versión previa y se puede reintentar. Los DDL de MariaDB pueden confirmar cambios parciales. Hacer copia y probar su restauración antes de cualquier intervención.

## Verificación reproducible

PHP 8.4.28, PHPUnit 10.5.64, WordPress 6.8.3, MariaDB 11.8.9, sitio local desechable. Se ejecutó PHPUnit en árboles separados sin combinar ramas.

| Ejecución | Resultado observado |
|---|---|
| 03a7eab | 161 pruebas, 315 aserciones, correctas |
| e8148e2 completa | Se interrumpe al cargar tests/unit/CartConfirmationEmailTest.php, línea 34. Falta includes/core/class-date-format.php |
| e8148e2 excluyendo únicamente ese archivo para diagnóstico | 158 pruebas, 289 aserciones, 3 errores en PricingEngineTest. Dos por parámetro option_id desconocido y uno por ausencia de get_price_options() |
| Operaciones con el ajuste | 162 pruebas, 327 aserciones, correctas |
| WordPress, fuera de PHPUnit | 8 escenarios de esquema, 85 comprobaciones del laboratorio Connect, 46 de operaciones y 80 de material, correctas |

La instalación histórica de 03a7eab emitió errores de dbDelta al interpretar el ENUM multilínea de status. Dejó las tablas y la versión 1.45.0. Al cargar el instalador ajustado, subió a 1.48.0 sin errores observados. Las 274 columnas de las 17 tablas coincidieron con el alta nueva en nombre, tipo, nulabilidad y valor por defecto. No se compararon planes de ejecución ni se certificaron índices o datos de producción.

El ensayo automatizado usa prefijos aleatorios y simula la opción de versión. Compara los nombres de las columnas de las 17 tablas, las filas de muestra y los ENUM relevantes. Cubre alta nueva, 1.45, 1.46 con Viator, 1.46 con variantes de precio, 1.47 con stock, 1.47 con material, 1.48 incompleta y ALTER sin efecto seguido de reintento. Los casos con variantes son simulaciones estructurales. Se verificó reactivación sin ALTER repetido. No se ensayó multisite ni MySQL 8.

```sh
composer install
php vendor/bin/phpunit
# Solo WordPress local desechable, un sitio, núcleo activo y datos ficticios.
WP_ROOT=/ruta/al/wordpress TF_TEST_DISPOSABLE=yes php tests/connect-upgrade.php
```

## Alcance y decisión comercial

El historial acredita peticiones del responsable del proyecto. No acredita aprobación del cliente final para desplegar estos módulos.

| Área | Necesidad recogida | Estado durante la pausa |
|---|---|---|
| Material compartido | Petición explícita de descontar material por franja en tours y alquileres, admitir dobles, fotos y proveedores | Desarrollo local. QR y trazabilidad individual son ampliaciones experimentales |
| Monitores | Se planteó como mejora futura asignarlos a salidas o reservas | Ratios obligatorias, control de ausencias y bloqueos siguen en evaluación |
| Tarifas por temporada y hora | Se pidió anotarlas en el roadmap | Editor y simulación experimentales. El cupo por variante documentado en 5.13.60 es un requisito distinto |
| Marketplaces | Prioridad expresada para el operador de La Herradura, con gestión desde TourFlow | Connect 0.7.1 es un laboratorio. Sin certificación, credenciales ni reservas reales de Viator, Tripadvisor o GetYourGuide |

Connect ya tiene archivo principal, versión y activación independientes. Mantener su carpeta como plugin satélite y distribuir un ZIP propio. Los scripts históricos de ediciones ahora excluyen esa carpeta. Se comprobó su sintaxis, sin generar nuevos paquetes. Mantener la activación del laboratorio limitada a local, desarrollo o staging con TOURFLOW_CONNECT_LAB. Una futura extracción a repositorio propio requiere contrato de API y pruebas de compatibilidad. El núcleo sigue siendo responsable del esquema de reservas.

## Antes de autorizar una integración

1. Recuperar el código fuente íntegro de 5.13.60 o el ZIP Pro Max verificado y sus pruebas correspondientes. Comprobar el esquema real en una copia anonimizada. Evitar completar DateFormat con un sustituto ficticio.
2. Revisar especialmente el guardado de precios. En esta rama includes/cpt/class-tour-post-type.php elimina y reconstruye filas genéricas. Podría borrar opciones de precio de la otra línea. El editor de tarifas y el motor de reservas tampoco acreditan compatibilidad con fixed_options. No editar tours de producción con esta rama.
3. Repetir pruebas completas sobre esa base aislada, incluyendo editar sin perder option_stock, reservar la última opción concurrentemente y cancelar. Mantener en pausa la publicación y cualquier fusión hasta obtener autorización.
