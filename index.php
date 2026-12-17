<?php
include 'includes/conexion.php';
include 'includes/funciones.php';
$titulo = 'Panel principal';

// Datos de las tarjetas
$total_clientes = un_valor($conexion, "SELECT COUNT(*) FROM clientes");
$activas        = un_valor($conexion, "SELECT COUNT(*) FROM reparaciones WHERE estado <> 'Facturada'");
$mecanicos      = un_valor($conexion, "SELECT COUNT(*) FROM mecanicos WHERE activo = 1");
$facturado      = un_valor($conexion, "SELECT COALESCE(SUM(total), 0) FROM facturas");

$sql = "SELECT r.id_reparacion, c.nombre, c.apellidos, v.placas, v.modelo,
               r.fecha_entrada, r.hora_entrada, r.estado, m.nombre AS mecanico
        FROM reparaciones r
        JOIN vehiculos v ON v.id_vehiculo = r.id_vehiculo
        JOIN clientes c ON c.id_cliente = v.id_cliente
        LEFT JOIN mecanicos m ON m.id_mecanico = r.id_mecanico_responsable
        ORDER BY r.fecha_entrada DESC, r.hora_entrada DESC
        LIMIT 5";
$reparaciones = $conexion->query($sql);

include 'includes/encabezado.php';
?>

<h1>Panel principal</h1>

<div class="tarjetas">
    <div class="tarjeta"><div class="numero"><?php echo $total_clientes; ?></div><div class="etiqueta">Clientes</div></div>
    <div class="tarjeta"><div class="numero"><?php echo $activas; ?></div><div class="etiqueta">Reparaciones activas</div></div>
    <div class="tarjeta"><div class="numero"><?php echo $mecanicos; ?></div><div class="etiqueta">Mecánicos activos</div></div>
    <div class="tarjeta"><div class="numero"><?php echo pesos($facturado); ?></div><div class="etiqueta">Total facturado</div></div>
</div>

<h2>Últimas entradas al taller</h2>
<div class="tabla-scroll">
<table>
    <tr><th>Folio</th><th>Cliente</th><th>Vehículo</th><th>Entrada</th><th>Responsable</th><th>Estado</th></tr>
    <?php while ($r = $reparaciones->fetch_assoc()) { ?>
    <tr>
        <td>#<?php echo $r['id_reparacion']; ?></td>
        <td><?php echo e($r['nombre'] . ' ' . $r['apellidos']); ?></td>
        <td><?php echo e($r['modelo']); ?> &middot; <?php echo e($r['placas']); ?></td>
        <td><?php echo date('d/m/Y', strtotime($r['fecha_entrada'])) . ' ' . substr($r['hora_entrada'], 0, 5); ?></td>
        <td><?php echo $r['mecanico'] ? e($r['mecanico']) : 'Sin asignar'; ?></td>
        <td><span class="estado estado-<?php echo str_replace(' ', '-', strtolower($r['estado'])); ?>"><?php echo e($r['estado']); ?></span></td>
    </tr>
    <?php } ?>
</table>
</div>

<p style="margin-top:24px"><a class="boton" href="registro.php">Registrar nuevo ingreso</a></p>

<?php include 'includes/pie.php'; ?>