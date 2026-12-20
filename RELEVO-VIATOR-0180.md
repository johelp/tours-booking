# Connect 0.18.0 · Catálogo local de Viator

Rama `tourflow/operaciones`, núcleo 5.13.31 DB 1.50.0 y Connect 0.18.0 en [WordPress de laboratorio](tourflow-connect/SANDBOX.md). Sin migración del núcleo. El piloto [GetYourGuide y OCTO](RELEVO-CONNECT-0170.md) sigue disponible. El CSV no acredita acceso a la API de Viator, disponibilidad diaria ni ventas activas.

## Operación en móvil o escritorio

1. Descargar la lista completa de productos en Cuenta → Conectividad del proveedor. Mantener el original fuera del repositorio.
2. Como administrador abrir /gestor → Canales → Viator · Catálogo CSV. Elegir el archivo original y pulsar **Revisar CSV**.
3. Verificar el código del proveedor, el número de opciones y las horas. La primera confirmación determina el proveedor del sitio. El administrador debe comprobarlo antes de guardar. Si hay una importación previa, revisar también la cantidad de opciones ausentes.
4. **Confirmar importación** reemplaza solo el catálogo de referencia local. Salir sin guardar conserva el catálogo anterior. La vista previa se almacena como transient privado por usuario y sitio con vigencia de diez minutos. Una nueva vista previa invalida la anterior del usuario. El gestor puede consultar el catálogo confirmado.
5. Contrastar las horas con el operador en la zona local de la actividad. Un horario vacío requiere revisión. El listado no establece fechas, días operativos, duración, zona horaria, materiales, precios ni aforo.

## Interpretación y límites

- CSV UTF-8 con o sin BOM, separado por comas, hasta 1 MiB y 1000 filas de datos. Se requieren las 13 cabeceras definidas en Viator\HEADER en cualquier orden. Las horas tienen formato HH:MM separadas por espacios.
- Se conservan el código del proveedor, códigos y nombres de producto y opción, horas y estado API declarado. Se descartan los demás campos al leer. El archivo original no se copia a la biblioteca de medios.
- La identidad es proveedor + código de producto + código de opción. El nombre de opción puede ser DEFAULT aunque el código sea TG1. Al coincidir identidad y metadatos se unen y ordenan las horas sin duplicados. Se rechazan conflictos, mezclas de proveedor y cambios concurrentes.
- El catálogo se guarda en la opción local tfc_viator_catalog sin carga automática. No se crean tours, horarios ni vínculos. La carga no cambia inventario, reservas ni conexiones externas. No se envían solicitudes a Viator.
- Siguiente etapa propuesta para 0.19.0. Resolver cada combinación de producto, opción y hora con el horario de TourFlow. La clave actual del vínculo de laboratorio solo distingue canal, producto y opción. No inventar códigos por hora ni asignar la primera salida automáticamente. Revisar la asociación del proveedor si se clona un sitio para otro cliente.

## Verificación

Con WP_ROOT y TF_TEST_DISPOSABLE=yes en un sitio local desechable vacío, ejecutar `php tests/connect-viator.php`, `php tests/connect-mappings.php`, `php tests/connect-monitor.php` y `php tests/connect-inventory.php`. El primer script usa datos sintéticos y comprueba el rechazo de archivos inválidos, permisos, confirmación, concurrencia y aislamiento de vínculos. Para la prueba manual subir un CSV con varias horas y una opción sin hora, comprobar la vista previa en móvil y salir sin confirmar.
