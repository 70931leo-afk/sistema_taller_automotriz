# Sistema de Taller Automotriz

Sistema web para administrar un taller automotriz. Permite llevar el control de clientes, mecánicos, refacciones, reparaciones y facturas, y se conecta a una base de datos donde guarda toda la información.

## Módulos

- **Clientes:** registro y consulta de los clientes del taller.
- **Mecánicos:** administración de los mecánicos.
- **Refacciones:** control de las refacciones disponibles.
- **Reparaciones:** registro de las reparaciones realizadas.
- **Facturas:** generación y consulta de facturas.
- **Registro:** alta de usuarios o datos en el sistema.
- **Preparación al detalle:** módulo para los servicios de detallado.
- **Inicio (index):** página principal desde donde se accede a los módulos.

## Código reutilizable

Para no repetir código, el sistema usa archivos compartidos:

- **Conexión:** conexión a la base de datos en PHP.
- **Encabezado y pie:** partes comunes de todas las páginas.
- **Funciones:** funciones generales usadas por varios módulos.
- **Estilos:** hoja de estilos en CSS para el diseño.

## Tecnologías

- PHP
- Base de datos
- HTML y CSS

## Cómo usarlo

1. Descarga o clona este repositorio.
2. Colócalo en la carpeta de tu servidor local (por ejemplo, XAMPP).
3. Crea la base de datos del proyecto y configura la conexión en el archivo de conexión.
4. Abre el sistema desde el navegador, en la página de inicio.

## Autora

Verónica Reynoso Negrete
