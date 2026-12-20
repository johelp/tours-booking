# TourFlow 5.13.32 · Operaciones en WordPress

Rama tourflow/operaciones. Solo para actualizar el laboratorio 5.13.31 con DB 1.50.0 y Connect 0.20.0. No instalar sobre la línea 5.13.66 de producción. No cambia el esquema ni requiere reinstalar satélites.

En el escritorio de cada sitio, abrir **TourFlow** con un administrador que tenga `manage_options`. Un superadministrador debe entrar al escritorio del sitio correspondiente. El menú de red queda fuera de esta entrega.

- Panel rápido consulta la hora de la salida vinculada y calcula el depósito y el saldo a partir del porcentaje de la reserva. No concilia pagos bancarios.
- Material, equipo de trabajo, tarifas y extensiones comparten vistas y datos con /gestor. Los QR impresos siguen abriendo /gestor.
- Módulos del gestor permite recuperar secciones desactivadas. Las pantallas nativas de WordPress mantienen sus permisos y rutas.
- Canales y monitor requieren Connect activo y el [entorno de laboratorio](tourflow-connect/SANDBOX.md) con TOURFLOW_CONNECT_LAB habilitado. WhatsApp depende del satélite y de su configuración. La pantalla de Canales permite configurar el perfil y revisar el CSV de Viator. La habilitación externa sigue pendiente.

## Verificación

Sobre WordPress local desechable con los satélites instalados, ejecutar `TF_TEST_DISPOSABLE=yes WP_ROOT=/ruta/wp php tests/admin-operations.php`. Verifica acceso, menú, navegación, QR y una reserva ficticia en una transacción. Ejecutar también manager-modules, connect-mappings, connect-monitor, connect-viator y connect-inventory del mismo directorio.

Se comprobaron ocho pantallas a 320, 390, 768 y 1280 px y el guardado del perfil de prueba. Quedan fuera la red multisitio real y las reservas externas.

## Actualización del catálogo

El importador identifica fichas por slug y puede sobrescribir campos omitidos con valores predeterminados. Antes de importar, conservar una copia de la instalación, conciliar los slugs de destino y contrastar las fichas públicas con los horarios y precios internos. El CSV de Viator no especifica duración, capacidad ni tarifas.
