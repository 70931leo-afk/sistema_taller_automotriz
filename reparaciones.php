<?php
include 'includes/conexion.php';
include 'includes/funciones.php';
$titulo = 'Reparaciones';

// Estados válidos (lista blanca: solo estos valores se aceptan en el filtro)
$estados = array('Registrada', 'En evaluacion', 'En reparacion', 'Terminada', 'Facturada');
$activo = '';
$filtro = '';
if (isset($_GET['estado']) && in_array($_GET['estado'], $estados, true)) {
    $activo = $_GET['estado'];
    $filtro = "WHERE r.estado = '" . $activo . "'";
}

$sql = "SELECT r.id_reparacion, c.nombre, c.apellidos, v.placas, v.modelo,
               r.fecha_entrada, r.hora_entrada, r.estado, m.nombre AS mecanico
        FROM reparaciones r
        JOIN vehiculos v ON v.id_vehiculo = r.id_vehiculo
        JOIN clientes c ON c.id_cliente = v.id_cliente
        LEFT JOIN mecanicos m ON m.id_mecanico = r.id_mecanico_responsable
        $filtro
        ORDER BY r.fecha_entrada DESC, r.hora_entrada DESC";
$lista = $conexion->query($sql);

include 'includes/encabezado.php';
?>

<h1>Reparaciones</h1>

<div class="filtros">
    <a class="boton boton-chico <?php echo $activo == '' ? '' : 'boton-oscuro'; ?>" href="reparaciones.php">Todas</a>
    <?php foreach ($estados as $est) { ?>
        <a class="boton boton-chico <?php echo $activo == $est ? '' : 'boton-oscuro'; ?>" href="reparaciones.php?estado=<?php echo urlencode($est); ?>"><?php echo e($est); ?></a>
    <?php } ?>
</div>

<div class="tabla-scroll">
<table>
    <tr><th>Folio</th><th>Cliente</th><th>Vehículo</th><th>Entrada</th><th>Responsable</th><th>Estado</th><th>Acciones</th></tr>
    <?php if ($lista->num_rows == 0) { ?>
        <tr><td colspan="7">No hay reparaciones con ese filtro.</td></tr>
    <?php } ?>
    <?php while ($r = $lista->fetch_assoc()) { ?>
    <tr>
        <td>#<?php echo $r['id_reparacion']; ?></td>
        <td><?php echo e($r['nombre'] . ' ' . $r['apellidos']); ?></td>
        <td><?php echo e($r['modelo']); ?> &middot; <?php echo e($r['placas']); ?></td>
        <td><?php echo date('d/m/Y', strtotime($r['fecha_entrada'])) . ' ' . substr($r['hora_entrada'], 0, 5); ?></td>
        <td><?php echo $r['mecanico'] ? e($r['mecanico']) : 'Sin asignar'; ?></td>
        <td><span class="estado estado-<?php echo str_replace(' ', '-', strtolower($r['estado'])); ?>"><?php echo e($r['estado']); ?></span></td>
        <td class="acciones">
            <a class="boton boton-chico" href="reparacion_detalle.php?id=<?php echo $r['id_reparacion']; ?>">Gestionar</a>
            <?php if ($r['estado'] == 'Terminada') { ?>
                <a class="boton boton-oscuro boton-chico" href="factura.php?id=<?php echo $r['id_reparacion']; ?>">Facturar</a>
            <?php } elseif ($r['estado'] == 'Facturada') { ?>
                <a class="boton boton-oscuro boton-chico" href="factura.php?id=<?php echo $r['id_reparacion']; ?>">Ver factura</a>
            <?php } ?>
        </td>
    </tr>
    <?php } ?>
</table>
</div>

<p style="margin-top:24px"><a class="boton" href="registro.php">Registrar nuevo ingreso</a></p>

<?php include 'includes/pie.php'; ?>