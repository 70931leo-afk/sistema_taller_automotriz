<?php
include 'includes/conexion.php';
include 'includes/funciones.php';
$titulo = 'Factura';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// ---------- Cargar la reparación con los datos del cliente, vehículo y mecánico ----------
$sql = "SELECT r.id_reparacion, r.id_mecanico_responsable, r.fecha_entrada, r.hora_entrada,
               r.descripcion_danos, r.estado,
               v.placas, v.modelo, v.color,
               c.curp, c.nombre, c.apellidos, c.direccion, c.telefono,
               m.nombre AS mec_nombre, m.apellidos AS mec_apellidos, m.telefono AS mec_tel
        FROM reparaciones r
        JOIN vehiculos v ON v.id_vehiculo = r.id_vehiculo
        JOIN clientes c ON c.id_cliente = v.id_cliente
        LEFT JOIN mecanicos m ON m.id_mecanico = r.id_mecanico_responsable
        WHERE r.id_reparacion = " . $id;
$rep = $conexion->query($sql)->fetch_assoc();

if (!$rep) {
    include 'includes/encabezado.php';
    echo '<h1>Reparación no encontrada</h1>';
    echo '<p><a class="boton" href="reparaciones.php">Volver a reparaciones</a></p>';
    include 'includes/pie.php';
    exit;
}

$mensaje = '';
$tipo = '';
if (isset($_GET['msg']) && $_GET['msg'] == 'generada') {
    $mensaje = 'Factura generada correctamente. La reparación quedó como facturada.';
    $tipo = 'ok';
}

// ---------- Cálculo de importes a partir de la hoja de parte ----------
$total_ref = un_valor($conexion, "SELECT COALESCE(SUM(cantidad * precio_unitario), 0) FROM reparacion_refacciones WHERE id_reparacion = " . $id);
$total_mo  = un_valor($conexion, "SELECT COALESCE(SUM(monto), 0) FROM reparacion_mano_obra WHERE id_reparacion = " . $id);
$subtotal  = round($total_ref + $total_mo, 2);   // refacciones + mano de obra
$iva       = round($subtotal * 0.16, 2);         // 16 % de IVA sobre el subtotal
$total     = round($subtotal + $iva, 2);         // total a pagar en pesos

// ---------- Generar la factura (POST) ----------
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['accion']) && $_POST['accion'] == 'generar') {
    if ($rep['estado'] != 'Terminada') {
        $mensaje = 'Solo se puede facturar una reparación terminada.'; $tipo = 'error';
    } else {
        $conexion->autocommit(false);   // transacción: se guarda la factura Y se cambia el estado, o nada
        $stmt = $conexion->prepare("INSERT INTO facturas (id_reparacion, fecha_factura, subtotal, iva_porcentaje, iva, total) VALUES (?, NOW(), ?, 16.00, ?, ?)");
        $stmt->bind_param("iddd", $id, $subtotal, $iva, $total);
        $ok = $stmt->execute();
        $stmt->close();
        if ($ok) {
            $stmt = $conexion->prepare("UPDATE reparaciones SET estado = 'Facturada' WHERE id_reparacion = ? AND estado = 'Terminada'");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $filas = $stmt->affected_rows;
            $stmt->close();
            if ($filas == 1) {
                $conexion->commit();
                $conexion->autocommit(true);
                header('Location: factura.php?id=' . $id . '&msg=generada');
                exit;
            }
        }
        $conexion->rollback();
        $conexion->autocommit(true);
        $mensaje = 'No se pudo generar la factura.'; $tipo = 'error';
    }
}

// ---------- Si ya está facturada, mostramos los importes GUARDADOS ----------
$fact = null;
if ($rep['estado'] == 'Facturada') {
    $fact = $conexion->query("SELECT id_factura, fecha_factura, subtotal, iva_porcentaje, iva, total FROM facturas WHERE id_reparacion = " . $id)->fetch_assoc();
    if ($fact) {
        $subtotal = $fact['subtotal'];
        $iva      = $fact['iva'];
        $total    = $fact['total'];
    }
}

// ---------- Listas para el desglose ----------
$refs = array();
$res = $conexion->query("SELECT f.nombre, d.cantidad, d.precio_unitario, d.cantidad * d.precio_unitario AS importe
                         FROM reparacion_refacciones d
                         JOIN refacciones f ON f.id_refaccion = d.id_refaccion
                         WHERE d.id_reparacion = " . $id . " ORDER BY d.id_detalle");
while ($f = $res->fetch_assoc()) { $refs[] = $f; }

$trabajos = array();
$res = $conexion->query("SELECT t.descripcion, t.monto, m.nombre, m.apellidos
                         FROM reparacion_mano_obra t
                         JOIN mecanicos m ON m.id_mecanico = t.id_mecanico
                         WHERE t.id_reparacion = " . $id . " ORDER BY t.id_trabajo");
while ($f = $res->fetch_assoc()) { $trabajos[] = $f; }

$ayudantes = un_valor($conexion, "SELECT GROUP_CONCAT(CONCAT(m.nombre, ' ', m.apellidos) SEPARATOR ', ')
                                   FROM reparacion_mecanicos rm JOIN mecanicos m ON m.id_mecanico = rm.id_mecanico
                                   WHERE rm.id_reparacion = " . $id);

$se_puede_ver = in_array($rep['estado'], array('Terminada', 'Facturada'));

include 'includes/encabezado.php';
?>

<h1 class="no-imprimir">Factura · Reparación #<?php echo $rep['id_reparacion']; ?></h1>

<?php if ($mensaje != '') { ?>
    <div class="alerta alerta-<?php echo $tipo; ?>"><?php echo e($mensaje); ?></div>
<?php } ?>

<?php if (!$se_puede_ver) { ?>

    <div class="alerta alerta-error">Esta reparación todavía no está terminada, por eso aún no se puede facturar.</div>
    <a class="boton" href="reparacion_detalle.php?id=<?php echo $id; ?>">Ir a la reparación</a>

<?php } else { ?>

<?php if (!$fact) { ?>
    <div class="alerta alerta-error no-imprimir">Vista previa: la factura todavía no se ha generado. Revisa los datos y pulsa "Generar factura".</div>
<?php } ?>

<div class="factura-hoja">
    <div class="factura-cab">
        <div>
            <div class="marca-f">REYNOSO <span style="color:var(--rojo-claro)">MOTORS</span></div>
            <div class="nota" style="margin:4px 0 0">Taller mecánico</div>
        </div>
        <div style="text-align:right">
            <div style="font-family:Georgia,serif; font-size:1.3rem">FACTURA <?php echo $fact ? 'No. ' . str_pad($fact['id_factura'], 4, '0', STR_PAD_LEFT) : '(pendiente)'; ?></div>
            <div class="nota" style="margin:4px 0 0">
                <?php echo $fact ? 'Fecha: ' . date('d/m/Y H:i', strtotime($fact['fecha_factura'])) : 'Sin generar'; ?><br>
                Reparación #<?php echo $rep['id_reparacion']; ?>
            </div>
        </div>
    </div>

    <div class="ficha">
        <div class="bloque">
            <h3>Cliente</h3>
            <p><strong><?php echo e($rep['nombre'] . ' ' . $rep['apellidos']); ?></strong></p>
            <p>CURP: <?php echo e($rep['curp']); ?></p>
            <p>Teléfono: <?php echo e($rep['telefono']); ?></p>
            <p><?php echo e($rep['direccion']); ?></p>
        </div>
        <div class="bloque">
            <h3>Vehículo</h3>
            <p><strong><?php echo e($rep['modelo']); ?></strong></p>
            <p>Placas: <?php echo e($rep['placas']); ?></p>
            <p>Color: <?php echo e($rep['color']); ?></p>
            <p>Entrada: <?php echo date('d/m/Y', strtotime($rep['fecha_entrada'])) . ' ' . substr($rep['hora_entrada'], 0, 5); ?></p>
        </div>
        <div class="bloque">
            <h3>Mecánico asignado</h3>
            <p><strong><?php echo e($rep['mec_nombre'] . ' ' . $rep['mec_apellidos']); ?></strong></p>
            <p>Teléfono: <?php echo e($rep['mec_tel']); ?></p>
            <p>Ayudantes: <?php echo $ayudantes ? e($ayudantes) : 'Ninguno'; ?></p>
        </div>
    </div>

    <h2>Refacciones utilizadas</h2>
    <div class="tabla-scroll">
    <table>
        <tr><th>Refacción</th><th>Cantidad</th><th>Precio por unidad</th><th>Importe</th></tr>
        <?php if (count($refs) == 0) { ?><tr><td colspan="4">No se utilizaron refacciones.</td></tr><?php } ?>
        <?php foreach ($refs as $f) { ?>
        <tr>
            <td><?php echo e($f['nombre']); ?></td>
            <td><?php echo $f['cantidad']; ?></td>
            <td><?php echo pesos($f['precio_unitario']); ?></td>
            <td><?php echo pesos($f['importe']); ?></td>
        </tr>
        <?php } ?>
    </table>
    </div>

    <h2>Mano de obra</h2>
    <div class="tabla-scroll">
    <table>
        <tr><th>Trabajo realizado</th><th>Mecánico</th><th>Monto</th></tr>
        <?php foreach ($trabajos as $t) { ?>
        <tr>
            <td><?php echo e($t['descripcion']); ?></td>
            <td><?php echo e($t['nombre'] . ' ' . $t['apellidos']); ?></td>
            <td><?php echo pesos($t['monto']); ?></td>
        </tr>
        <?php } ?>
    </table>
    </div>

    <div class="totales">
        <div><span>Refacciones</span><span><?php echo pesos($total_ref); ?></span></div>
        <div><span>Mano de obra</span><span><?php echo pesos($total_mo); ?></span></div>
        <div><span>Subtotal</span><span><?php echo pesos($subtotal); ?></span></div>
        <div><span>IVA 16%</span><span><?php echo pesos($iva); ?></span></div>
        <div class="gran"><span>Total</span><span><?php echo pesos($total); ?></span></div>
    </div>
    <p class="nota" style="text-align:right">Importes expresados en pesos mexicanos (MXN).</p>
</div>

<div class="no-imprimir" style="margin-top:20px; display:flex; gap:12px; flex-wrap:wrap">
    <a class="boton boton-oscuro" href="reparaciones.php">Volver a reparaciones</a>
    <?php if (!$fact) { ?>
        <a class="boton boton-oscuro" href="reparacion_detalle.php?id=<?php echo $id; ?>">Corregir la hoja de parte</a>
        <form method="post" action="factura.php?id=<?php echo $id; ?>" onsubmit="return confirm('Al generar la factura la reparación ya no se podrá modificar. ¿Continuar?');">
            <input type="hidden" name="accion" value="generar">
            <button type="submit">Generar factura</button>
        </form>
    <?php } else { ?>
        <button type="button" onclick="window.print();">Imprimir factura</button>
    <?php } ?>
</div>

<?php } ?>

<?php include 'includes/pie.php'; ?>