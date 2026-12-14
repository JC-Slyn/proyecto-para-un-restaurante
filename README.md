# Sistema web de Pollos Soffy

Sistema web para organizar la atención del restaurante y dar seguimiento a sus operaciones. Está desarrollado con Laravel y presenta una interfaz en español para el personal de Pollos Soffy.

![Vista de presentación del acceso de Pollos Soffy](docs/images/login-preview.jpg)

![Vista de presentación del panel principal de Pollos Soffy](docs/images/dashboard-preview.jpg)

Las imágenes son vistas de presentación compuestas con la interfaz y los recursos gráficos del proyecto. Los valores que aparecen son ilustrativos; no corresponden a clientes ni a movimientos reales.

## Módulos del sistema

- **Panel principal:** resumen diario, actividad e indicadores de operación.
- **Pedidos:** registro y seguimiento de pedidos, productos, cantidades, cliente y mesa; el total se calcula en el servidor.
- **Mesas:** administración de mesas del primer y segundo piso y consulta de disponibilidad.
- **Cocina y órdenes de servicio:** recepción de comandas y actualización de su estado durante la preparación.
- **Menú:** gestión de categorías, productos, precios, disponibilidad e imágenes.
- **Clientes:** registro y consulta de datos.
- **Usuarios y roles:** acceso diferenciado para administrador, mesero y cocina.
- **Reportes:** consulta de actividad e ingresos registrados.

## Tecnologías

PHP, Laravel, Blade, HTML5, CSS3, JavaScript, Bootstrap, MySQL, Composer y XAMPP.

## Organización

La aplicación sigue la estructura MVC de Laravel. Las rutas están en `routes/`; los controladores, servicios y modelos en `app/`; las migraciones en `database/`; y las vistas y recursos de interfaz en `resources/`.

## Modelo de datos

![Diagrama entidad-relación de Pollos Soffy](docs/diagrama-er-pollos-soffy.png)

## Alcance

El sistema gestiona la atención de pedidos y órdenes de servicio del restaurante. No incluye una pasarela de pagos.