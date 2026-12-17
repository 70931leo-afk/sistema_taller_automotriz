<?php include 'includes/conexion.php'; ?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><title>Prueba</title></head>
<body>
<h1>Conexión exitosa</h1>
<?php
$resultado = $conexion->query("SELECT nombre, apellidos FROM clientes");
while ($fila = $resultado->fetch_assoc()) {
    echo "<p>" . htmlspecialchars($fila['nombre']) . " " . htmlspecialchars($fila['apellidos']) . "</p>";
}
?>
</body>
</html>