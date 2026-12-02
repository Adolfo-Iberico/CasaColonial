# Casa Colonial

Sistema de gestión administrativa desarrollado con Laravel para centralizar las operaciones de un restaurante: clientes, proveedores, compras, mesas y órdenes, con usuarios y permisos según el puesto.

## Funcionalidades

- Gestión de clientes y proveedores.
- Registro de compras y sus detalles.
- Administración de mesas y órdenes.
- Exportación de información a PDF, incluyendo reportes de compras y detalles de compra.
- Autenticación de usuarios y gestión de perfil, contraseña y apariencia.
- Roles para administración, caja/barra, mozo, cocina, panadería, limpieza y reparto.
- Permisos aplicados en rutas, navegación y acciones de cada módulo.
- Registro público deshabilitado: las cuentas las crea un administrador desde Gestión de usuarios.
- MVP operativo de POS/caja, comandas de salón y pantalla KDS para barra y cocina.
- Entrega parcial por producto: barra puede entregar bebidas listas mientras cocina prepara los demás ítems; solo se aceptan cobros cuando todos los productos están entregados.
- Pagos en efectivo, Yape, Plin, tarjeta y transferencia; registra abonos y normaliza referencias quitando separadores. Evita duplicados en Yape, Plin y transferencia; las referencias de tarjeta se conservan, pero pueden repetirse.
- Apertura y cierre de caja por usuario, con efectivo esperado, contado, diferencia y resumen de cobros por medio de pago.
- Carta de productos con precio y estación de preparación; cada venta guarda el precio y nombre aplicados.
- Estados de mesa derivados de las órdenes: libre, ocupada, por cobrar o fuera de servicio.
- Inventario de insumos con unidades base, stock mínimo, alertas y registro de movimientos.
- Recetas ligadas a productos; al crear/enviar una comanda se descuentan automáticamente sus insumos.
- La edición de recetas se sincroniza con el consumo de inventario para evitar aplicar una receta a medio actualizar.
- Compras vinculables opcionalmente a insumos: recibir, editar o eliminar una compra actualiza o revierte el stock.
- En cada compra se indica si el IGV es recuperable; solo en ese caso se excluye del costo del insumo.
- La pantalla de recetas lista productos activos sin receta y ofrece a caja/administración un reporte de costo estimado y margen por producto, calculado sobre ventas sin IGV cuando `PRICES_INCLUDE_IGV=true` (por defecto).
- Conversión automática entre kg/g y L/ml; las ventas no se bloquean por falta de stock y pueden dejar saldo negativo con alerta.
- Permite agregar productos a una comanda abierta y descontar la receta solo de los ítems nuevos.
- Anulación de ítems o comandas sin cobros, con motivo, usuario, fecha y reversión trazable del inventario; los registros se conservan.
- Administración puede cerrar órdenes entregadas como cortesía o cuenta incobrable, con motivo y auditoría; si hubo abonos, el saldo restante queda registrado como castigado.
- El dashboard separa ventas registradas, cobros recibidos y saldos castigados por cortesía o incobrabilidad.
- El historial administrativo de órdenes es de solo lectura y muestra cobrado frente al saldo castigado en cierres con abonos.
- Reporte de pérdidas por período, valorizado con costo promedio ponderado e incluye mermas, ajustes negativos y consumos reclasificados; disponible para caja y administración.

## Funcionalidades pendientes

- Reportes detallados de ventas por producto, mozo, hora y medio de pago, con exportación a Excel. El dashboard actual muestra totales, pero no el detalle.
- Emisión de comprobantes electrónicos (boletas y facturas) e integración con SUNAT. Actualmente el POS solo registra el tipo de comprobante y el RUC indicado.
- Gestión de pedidos por delivery. El flujo de pedidos para llevar ya está disponible en POS y Comandas.
- Registro de asistencia, checklists operativos y producción por lotes.

## Tecnologías

- PHP 8.2+ y Laravel 12
- Livewire 3, Livewire Volt y Flux UI
- Tailwind CSS 4 y Vite
- SQLite para desarrollo local y MySQL 8.4 para producción
- DomPDF para generar PDF

## Requisitos

- PHP 8.2 o superior con las extensiones habituales de Laravel
- Composer
- Node.js y npm

## Instalación

1. Clona el repositorio y entra en la carpeta:

   ```bash
   git clone https://github.com/Adolfo-Iberico/CasaColonial.git
   cd CasaColonial
   ```

2. Instala las dependencias:

   ```bash
   composer install
   npm install
   ```

3. Crea el archivo de entorno y genera la clave de la aplicación:

   - Windows (PowerShell):

     ```powershell
     Copy-Item .env.example .env
     ```

   - Linux / macOS:

     ```bash
     cp .env.example .env
     ```

   ```bash
   php artisan key:generate
   ```

   La configuración de ejemplo usa `America/Lima`, idioma español y `APP_DEBUG=false`. En producción, conserva `APP_DEBUG=false` y configura `APP_ENV=production`.

4. Prepara la base de datos SQLite para desarrollo local:

   - Windows (PowerShell):

     ```powershell
     New-Item -ItemType File -Path database\database.sqlite -Force
     ```

   - Linux / macOS:

     ```bash
     touch database/database.sqlite
     ```

   ```bash
   php artisan migrate
   ```

## Producción, respaldos y CI

La aplicación está preparada para MySQL 8.4 en producción. Crea una base de datos y un usuario exclusivos para la aplicación, limita el acceso de red de MySQL al servidor de la app y configura en `.env` los valores `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD`. CI verifica PHP 8.2 y 8.4; usa una de esas versiones en producción. No copies credenciales reales a `.env.example` ni al repositorio. Usa `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://tu-dominio`, `APP_TIMEZONE=America/Lima` y `SESSION_SECURE_COOKIE=true`.

Termina TLS con un certificado válido y configura el servidor web o proveedor para redirigir todo HTTP a HTTPS. Si la app recibe tráfico a través de un balanceador o proxy, configura `TRUSTED_PROXIES` en `.env` con las IP o rangos CIDR exactos que indique el proveedor, separados por comas. Déjalo vacío si no hay proxy y no uses `*` salvo que el proveedor documente y restrinja la red de origen.

En el servidor, instala dependencias de producción y genera los activos antes de habilitar tráfico:

```bash
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan optimize
```

Genera `APP_KEY` una sola vez al preparar la instalación; no la cambies al desplegar versiones nuevas. Mantén `storage` y `bootstrap/cache` escribibles por el usuario del servidor web. Antes de **cada despliegue** que pueda cambiar datos o esquema, crea una instantánea o respaldo manual del proveedor.

Configura en el panel del proveedor respaldos administrados **diarios**, con **30 días de retención**, incluyendo la base MySQL y los archivos persistentes de la aplicación. Un respaldo diario puede implicar hasta 24 horas de pérdida de datos: si el proveedor lo ofrece, habilita recuperación a un punto en el tiempo (PITR/binlogs) y confirma su retención. Guarda una copia cifrada de `.env` y `APP_KEY` en un gestor de secretos o contraseñas separado, con acceso restringido; son necesarios para reconstruir la aplicación junto con la base y los archivos. Programa una restauración de prueba al menos mensualmente en un entorno separado.

La app usa actualmente sesiones, caché y cola en la base de datos. No hay jobs encolados que requieran un worker dedicado; si se agregan, configura un worker supervisado y monitorea los jobs fallidos.

GitHub Actions ejecuta `php artisan test` con PHP 8.2 y 8.4, tanto en SQLite como en MySQL 8.4, para cada push y pull request a `main` o `develop`; comprueba que cada job usa el driver esperado y compila los activos. El workflow de calidad ejecuta Pint en modo `--test`. Una prueba de integración exclusiva de MySQL envía dos cobros simultáneos a la misma orden y comprueba que el bloqueo con `lockForUpdate()` evita sobrecobrarla; SQLite omite ese caso porque no implementa bloqueos de fila equivalentes.

## Ejecución

```bash
composer run dev
```

Inicia el servidor de Laravel, la cola y Vite. La aplicación queda disponible en `http://127.0.0.1:8000`.

También puedes ejecutar los procesos por separado:

```bash
php artisan serve
npm run dev
```

## Acceso

Las cuentas nuevas se crean desde `/admin/users`, disponible solo para administradores. Desde el mismo gestor se pueden reasignar puestos a cuentas existentes; el sistema sincroniza el acceso de administrador con el puesto asignado.

| Puesto | Acceso actual |
| --- | --- |
| Administrador | Todos los módulos y la gestión de usuarios |
| Cajero / Barra | POS, caja, cobros, comandas, anulaciones autorizadas, inventario, ajustes, compras, recetas y dashboard financiero |
| Mozo | Comandas, toma de pedidos, mapa de mesas y actualización de entrega |
| Barista | KDS de barra |
| Cocinero / Ayudante de cocina | KDS de cocina, consulta de inventario y recetas, registro de mermas |
| Panadero / Pastelero | Consulta de inventario y recetas, registro de mermas |
| Repartidor y limpieza | Dashboard; delivery y checklists quedan para fases posteriores |

Compras y detalles pueden ser gestionados por administración y caja; la gestión de proveedores permanece administrativa. Antes de vender, la administración debe cargar los productos, precios y estaciones en `/admin/menu`. El KDS separa automáticamente los pedidos de barra y cocina y se actualiza cada cinco segundos; avisa visualmente cuando un producto lleva diez minutos o más esperando.

El POS puede registrar si corresponde boleta o factura y guardar el RUC indicado, pero **todavía no emite comprobantes ni se conecta con SUNAT**. La integración requiere escoger un proveedor de facturación y configurar credenciales. Los pedidos para llevar están disponibles; gestión de delivery, asistencia, checklists y producción por lotes quedan para fases posteriores.

Las existencias se guardan en kg, L o unidades. Las recetas y compras aceptan kg/g, L/ml o unidades según corresponda. Los detalles de compras pueden quedar sin vínculo a inventario; solo los vinculados generan movimientos de stock. En cada compra se marca si el IGV es recuperable: solo cuando aplica se descuenta el 18% del costo unitario; para compras sin crédito fiscal, el costo conserva el IGV. Si se corrige esa clasificación después de consumos o mermas, el sistema conserva los costos históricos y revaloriza únicamente el stock restante según su participación en el costo promedio; registra un movimiento de auditoría sin cambiar cantidades. El costo promedio ponderado se actualiza al recibir compras vinculadas y se congela como costo unitario en cada movimiento. El reporte de costo y margen calcula el costo estimado de las recetas usando ese promedio; si algún insumo no tiene costo conocido, el producto se marca como no valorizado. El margen compara el costo de receta con el precio neto de IGV cuando `PRICES_INCLUDE_IGV=true` (por defecto); cambiar la opción a `false` indica que los precios guardados ya son netos. No incluye mano de obra ni gastos operativos. Las recetas se descuentan al enviar una comanda o agregarle productos; cada ítem mantiene su movimiento idempotente. Se pueden anular ítems o comandas sin cobros y antes de la entrega: si siguen pendientes, se revierte el stock; si ya comenzaron a prepararse, el movimiento de venta original permanece inmutable y se reclasifica como merma, sin devolver existencias. Administración puede cerrar órdenes entregadas como cortesía o cuenta incobrable, indicando un motivo; cualquier abono se conserva y el saldo restante se registra como castigado, sin alterar existencias. El dashboard separa ventas registradas, cobros reales del período y saldos castigados. La creación manual de órdenes con total libre fue retirada; el historial administrativo es de solo lectura y las ventas se registran desde POS o Comandas para preservar caja e inventario. El reporte de pérdidas incluye mermas manuales, ventas reclasificadas y ajustes negativos por usuario. El reporte solo está disponible para caja y administración; cocina consulta inventario y recetas y registra mermas, pero no puede editar compras, recetas ni ajustes de stock. Los movimientos antiguos sin costo conocido se muestran como no valorizados. Una alerta indica cuando un insumo llega al mínimo o queda bajo cero.

Para crear el primer administrador de forma interactiva, ejecuta:

```bash
php artisan app:create-admin
```

El comando solicita correo, nombre y contraseña; también permite promover a administrador una cuenta existente. No guarda credenciales en el código ni utiliza `DatabaseSeeder`.

Para insertar datos aleatorios de prueba en las tablas de usuarios, clientes, proveedores, compras, detalles, mesas y órdenes, ejecuta:

```bash
php artisan db:seed --class="Database\Seeders\RandomDataSeeder"
```

Este comando es independiente de `DatabaseSeeder` y agrega nuevos registros sin borrar los existentes.

## Últimas modificaciones

- Las rutas y acciones administrativas se protegen según los permisos del puesto.
- El dashboard oculta datos financieros para los puestos que no manejan caja.
- La gestión de usuarios en `/admin/users` solo está disponible para administradores y permite asignar puestos.
- El registro público está deshabilitado.
- El entorno local tiene 8 productos de demostración (4 de cocina y 4 de barra) y 3 comandas abiertas para validar carta, mesas y KDS. Estos registros se insertaron directamente en la base configurada; no se generan automáticamente ni se usa `DatabaseSeeder`.
- Los pedidos con cobros no pueden editarse ni borrarse desde el módulo administrativo para preservar el historial de pagos.

## Rutas principales

Las rutas administrativas requieren autenticación y están bajo `/admin`:

| Ruta               | Módulo             |
| ------------------ | ------------------ |
| `/admin/customers` | Clientes           |
| `/admin/proveedor` | Proveedores        |
| `/admin/compra`    | Compras            |
| `/admin/detalle`   | Detalle de compras |
| `/admin/mesas`     | Mesas              |
| `/admin/menu`      | Carta de productos (administradores) |
| `/admin/inventory` | Inventario de insumos |
| `/admin/recipes`   | Recetas de productos |
| `/admin/recipes/cost-report` | Costo y margen estimado por producto (caja/administración) |
| `/admin/orden`     | Órdenes            |
| `/admin/users`    | Gestión de usuarios (administradores) |
| `/pos`             | POS y caja (cajero/administrador) |
| `/comandas`        | Salón y comandas (mozo/cajero/administrador) |
| `/kds`              | Pantalla de barra/cocina |

Los PDF se generan desde cada sección correspondiente.

## Pruebas

```bash
php artisan test
```
