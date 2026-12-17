<?php
date_default_timezone_set('America/Mexico_City');
// Datos para conectarnos a MySQL (valores por defecto de WampServer)
$servidor = "localhost";
$usuario  = "root";
$clave    = "";
$base     = "taller_reynoso_motors";

// Abrimos la conexión
$conexion = new mysqli($servidor, $usuario, $clave, $base);

// Si falló, detenemos todo y mostramos el motivo
if ($conexion->connect_error) {
    die("Error de conexión: " . $conexion->connect_error);
}

// Para que los acentos se vean bien
$conexion->set_charset("utf8");
?>
