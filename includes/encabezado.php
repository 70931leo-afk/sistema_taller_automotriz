<?php
$titulo_pagina = isset($titulo) ? $titulo : 'Reynoso Motors';
// Nombre del archivo actual, para marcar el menú activo
$actual = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo e($titulo_pagina); ?> | Reynoso Motors</title>
    <link rel="stylesheet" href="css/estilos.css">
</head>
<body>
<header class="barra">
    <a class="marca" href="index.php">REYNOSO <span>MOTORS</span></a>
    <nav class="menu">
        <a href="index.php"         class="<?php echo $actual == 'index.php' ? 'activo' : ''; ?>">Inicio</a>
        <a href="registro.php"      class="<?php echo $actual == 'registro.php' ? 'activo' : ''; ?>">Registro</a>
        <a href="reparaciones.php"  class="<?php echo ($actual == 'reparaciones.php' || $actual == 'reparacion_detalle.php' || $actual == 'factura.php') ? 'activo' : ''; ?>">Reparaciones</a>
        <a href="clientes.php"      class="<?php echo $actual == 'clientes.php' ? 'activo' : ''; ?>">Clientes</a>
        <a href="mecanicos.php"     class="<?php echo $actual == 'mecanicos.php' ? 'activo' : ''; ?>">Mecánicos</a>
        <a href="refacciones.php"   class="<?php echo $actual == 'refacciones.php' ? 'activo' : ''; ?>">Refacciones</a>
    </nav>
</header>
<main class="contenedor">