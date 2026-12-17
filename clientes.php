<?php
include 'includes/conexion.php';
include 'includes/funciones.php';
$titulo = 'Clientes';

$mensaje = '';
$tipo = '';

// Valores de los formularios de edición 
$fc = array('id' => 0, 'curp' => '', 'nombre' => '', 'apellidos' => '', 'direccion' => '', 'telefono' => '');
$fv = array('id' => 0, 'placas' => '', 'modelo' => '', 'color' => '');

// Redirige con un mensaje de éxito
function volver($clave) {
    header('Location: clientes.php?msg=' . $clave);
    exit;
}

// ---------- Mensajes de éxito ----------
$mensajes_ok = array(
    'cliente_guardado'   => 'Cliente actualizado correctamente.',
    'cliente_eliminado'  => 'Cliente eliminado.',
    'vehiculo_guardado'  => 'Vehículo actualizado correctamente.',
    'vehiculo_eliminado' => 'Vehículo eliminado.'
);
if (isset($_GET['msg']) && isset($mensajes_ok[$_GET['msg']])) {
    $mensaje = $mensajes_ok[$_GET['msg']];
    $tipo = 'ok';
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $accion = isset($_POST['accion']) ? $_POST['accion'] : '';

    // ----- Guardar cambios de un cliente -----
    if ($accion == 'guardar_cliente') {
        $fc['id']        = isset($_POST['id_cliente']) ? (int)$_POST['id_cliente'] : 0;
        $fc['curp']      = isset($_POST['curp'])      ? strtoupper(trim($_POST['curp'])) : '';
        $fc['nombre']    = isset($_POST['nombre'])    ? trim($_POST['nombre'])    : '';
        $fc['apellidos'] = isset($_POST['apellidos']) ? trim($_POST['apellidos']) : '';
        $fc['direccion'] = isset($_POST['direccion']) ? trim($_POST['direccion']) : '';
        $fc['telefono']  = isset($_POST['telefono'])  ? trim($_POST['telefono'])  : '';

        if ($fc['id'] == 0) {
            $mensaje = 'Elige un cliente de la lista para editarlo.'; $tipo = 'error';
        } elseif ($fc['curp'] == '' || $fc['nombre'] == '' || $fc['apellidos'] == '' || $fc['direccion'] == '' || $fc['telefono'] == '') {
            $mensaje = 'Completa todos los campos del cliente.'; $tipo = 'error';
        } elseif (!preg_match('/^[A-Z0-9]{18}$/', $fc['curp'])) {
            $mensaje = 'El CURP debe tener exactamente 18 caracteres (letras y números).'; $tipo = 'error';
        } elseif (!preg_match('/^[0-9]{10}$/', $fc['telefono'])) {
            $mensaje = 'El teléfono debe tener 10 dígitos.'; $tipo = 'error';
        } else {
            $stmt = $conexion->prepare("UPDATE clientes SET curp = ?, nombre = ?, apellidos = ?, direccion = ?, telefono = ? WHERE id_cliente = ?");
            $stmt->bind_param("sssssi", $fc['curp'], $fc['nombre'], $fc['apellidos'], $fc['direccion'], $fc['telefono'], $fc['id']);
            if ($stmt->execute()) {
                volver('cliente_guardado');
            } elseif ($stmt->errno == 1062) {   // 1062 = valor duplicado (CURP único)
                $mensaje = 'Ese CURP ya pertenece a otro cliente.'; $tipo = 'error';
            } else {
                $mensaje = 'No se pudo guardar el cliente.'; $tipo = 'error';
            }
            $stmt->close();
        }
    }

    // ----- Eliminar un cliente
    if ($accion == 'eliminar_cliente') {
        $id = isset($_POST['id_cliente']) ? (int)$_POST['id_cliente'] : 0;
        $stmt = $conexion->prepare("DELETE FROM clientes WHERE id_cliente = ?");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            volver('cliente_eliminado');
        } elseif ($stmt->errno == 1451) {       // 1451 = una clave foránea lo impide
            $mensaje = 'No se puede eliminar: el cliente tiene vehículos registrados. Elimina primero sus vehículos.'; $tipo = 'error';
        } else {
            $mensaje = 'No se pudo eliminar el cliente.'; $tipo = 'error';
        }
        $stmt->close();
    }

    // ----- Guardar cambios de un vehículo -----
    if ($accion == 'guardar_vehiculo') {
        $fv['id']     = isset($_POST['id_vehiculo']) ? (int)$_POST['id_vehiculo'] : 0;
        $fv['placas'] = isset($_POST['placas']) ? strtoupper(trim($_POST['placas'])) : '';
        $fv['modelo'] = isset($_POST['modelo']) ? trim($_POST['modelo']) : '';
        $fv['color']  = isset($_POST['color'])  ? trim($_POST['color'])  : '';

        if ($fv['id'] == 0) {
            $mensaje = 'Elige un vehículo de la lista para editarlo.'; $tipo = 'error';
        } elseif ($fv['placas'] == '' || $fv['modelo'] == '' || $fv['color'] == '') {
            $mensaje = 'Completa todos los campos del vehículo.'; $tipo = 'error';
        } elseif (!preg_match('/^[A-Z0-9-]{5,10}$/', $fv['placas'])) {
            $mensaje = 'Las placas deben tener entre 5 y 10 caracteres (letras, números o guion).'; $tipo = 'error';
        } else {
            $stmt = $conexion->prepare("UPDATE vehiculos SET placas = ?, modelo = ?, color = ? WHERE id_vehiculo = ?");
            $stmt->bind_param("sssi", $fv['placas'], $fv['modelo'], $fv['color'], $fv['id']);
            if ($stmt->execute()) {
                volver('vehiculo_guardado');
            } elseif ($stmt->errno == 1062) {
                $mensaje = 'Esas placas ya están registradas en otro vehículo.'; $tipo = 'error';
            } else {
                $mensaje = 'No se pudo guardar el vehículo.'; $tipo = 'error';
            }
            $stmt->close();
        }
    }

    // ----- Eliminar un vehículo 
    if ($accion == 'eliminar_vehiculo') {
        $id = isset($_POST['id_vehiculo']) ? (int)$_POST['id_vehiculo'] : 0;
        $stmt = $conexion->prepare("DELETE FROM vehiculos WHERE id_vehiculo = ?");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            volver('vehiculo_eliminado');
        } elseif ($stmt->errno == 1451) {
            $mensaje = 'No se puede eliminar: el vehículo tiene reparaciones registradas.'; $tipo = 'error';
        } else {
            $mensaje = 'No se pudo eliminar el vehículo.'; $tipo = 'error';
        }
        $stmt->close();
    }
}

// ---------- Cargar un cliente o vehículo para editarlo 
if ($_SERVER['REQUEST_METHOD'] == 'GET' && isset($_GET['editar'])) {
    $id = (int)$_GET['editar'];
    $stmt = $conexion->prepare("SELECT curp, nombre, apellidos, direccion, telefono FROM clientes WHERE id_cliente = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->bind_result($fc['curp'], $fc['nombre'], $fc['apellidos'], $fc['direccion'], $fc['telefono']);
    if ($stmt->fetch()) { $fc['id'] = $id; }
    $stmt->close();
}
if ($_SERVER['REQUEST_METHOD'] == 'GET' && isset($_GET['editar_vehiculo'])) {
    $id = (int)$_GET['editar_vehiculo'];
    $stmt = $conexion->prepare("SELECT placas, modelo, color FROM vehiculos WHERE id_vehiculo = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->bind_result($fv['placas'], $fv['modelo'], $fv['color']);
    if ($stmt->fetch()) { $fv['id'] = $id; }
    $stmt->close();
}

// ---------- Listas ----------
$clientes = $conexion->query("SELECT c.id_cliente, c.curp, c.nombre, c.apellidos, c.direccion, c.telefono,
                                     GROUP_CONCAT(v.placas SEPARATOR ', ') AS placas
                              FROM clientes c
                              LEFT JOIN vehiculos v ON v.id_cliente = c.id_cliente
                              GROUP BY c.id_cliente, c.curp, c.nombre, c.apellidos, c.direccion, c.telefono
                              ORDER BY c.apellidos, c.nombre");

$vehiculos = $conexion->query("SELECT v.id_vehiculo, v.placas, v.modelo, v.color, c.nombre, c.apellidos
                               FROM vehiculos v
                               JOIN clientes c ON c.id_cliente = v.id_cliente
                               ORDER BY v.placas");

include 'includes/encabezado.php';
?>

<h1>Clientes y vehículos</h1>

<?php if ($mensaje != '') { ?>
    <div class="alerta alerta-<?php echo $tipo; ?>"><?php echo e($mensaje); ?></div>
<?php } ?>

<p class="nota">Los clientes y sus vehículos nuevos se dan de alta desde <a href="registro.php" style="color:var(--rojo-claro)">Registro</a>. Aquí puedes consultarlos, corregir sus datos o eliminarlos.</p>

<?php if ($fc['id'] > 0) { ?>
<form class="formulario" method="post" action="clientes.php" style="margin-bottom:24px">
    <input type="hidden" name="accion" value="guardar_cliente">
    <input type="hidden" name="id_cliente" value="<?php echo $fc['id']; ?>">
    <h2 style="margin-top:0">Editar cliente</h2>
    <div class="fila">
        <div><label>CURP</label><input type="text" name="curp" maxlength="18" value="<?php echo e($fc['curp']); ?>"></div>
        <div><label>Nombre(s)</label><input type="text" name="nombre" maxlength="60" value="<?php echo e($fc['nombre']); ?>"></div>
        <div><label>Apellidos</label><input type="text" name="apellidos" maxlength="80" value="<?php echo e($fc['apellidos']); ?>"></div>
    </div>
    <div class="fila">
        <div><label>Dirección</label><input type="text" name="direccion" maxlength="150" value="<?php echo e($fc['direccion']); ?>"></div>
        <div><label>Teléfono (10 dígitos)</label><input type="text" name="telefono" maxlength="10" value="<?php echo e($fc['telefono']); ?>"></div>
    </div>
    <button type="submit">Actualizar</button>
    <a class="boton boton-oscuro" href="clientes.php">Cancelar</a>
</form>
<?php } ?>

<?php if ($fv['id'] > 0) { ?>
<form class="formulario" method="post" action="clientes.php" style="margin-bottom:24px">
    <input type="hidden" name="accion" value="guardar_vehiculo">
    <input type="hidden" name="id_vehiculo" value="<?php echo $fv['id']; ?>">
    <h2 style="margin-top:0">Editar vehículo</h2>
    <div class="fila">
        <div><label>Placas</label><input type="text" name="placas" maxlength="10" value="<?php echo e($fv['placas']); ?>"></div>
        <div><label>Modelo</label><input type="text" name="modelo" maxlength="60" value="<?php echo e($fv['modelo']); ?>"></div>
        <div><label>Color</label><input type="text" name="color" maxlength="30" value="<?php echo e($fv['color']); ?>"></div>
    </div>
    <button type="submit">Actualizar</button>
    <a class="boton boton-oscuro" href="clientes.php">Cancelar</a>
</form>
<?php } ?>

<h2>Clientes</h2>
<div class="tabla-scroll">
<table>
    <tr><th>Cliente</th><th>CURP</th><th>Teléfono</th><th>Dirección</th><th>Vehículos</th><th>Acciones</th></tr>
    <?php while ($c = $clientes->fetch_assoc()) { ?>
    <tr>
        <td><?php echo e($c['nombre'] . ' ' . $c['apellidos']); ?></td>
        <td><?php echo e($c['curp']); ?></td>
        <td><?php echo e($c['telefono']); ?></td>
        <td><?php echo e($c['direccion']); ?></td>
        <td><?php echo $c['placas'] ? e($c['placas']) : 'Sin vehículos'; ?></td>
        <td class="acciones">
            <a class="boton boton-chico" href="clientes.php?editar=<?php echo $c['id_cliente']; ?>">Editar</a>
            <form method="post" action="clientes.php" onsubmit="return confirm('¿Eliminar a este cliente?');">
                <input type="hidden" name="accion" value="eliminar_cliente">
                <input type="hidden" name="id_cliente" value="<?php echo $c['id_cliente']; ?>">
                <button type="submit" class="boton-oscuro boton-chico">Eliminar</button>
            </form>
        </td>
    </tr>
    <?php } ?>
</table>
</div>

<h2>Vehículos</h2>
<div class="tabla-scroll">
<table>
    <tr><th>Placas</th><th>Modelo</th><th>Color</th><th>Dueño</th><th>Acciones</th></tr>
    <?php while ($v = $vehiculos->fetch_assoc()) { ?>
    <tr>
        <td><?php echo e($v['placas']); ?></td>
        <td><?php echo e($v['modelo']); ?></td>
        <td><?php echo e($v['color']); ?></td>
        <td><?php echo e($v['nombre'] . ' ' . $v['apellidos']); ?></td>
        <td class="acciones">
            <a class="boton boton-chico" href="clientes.php?editar_vehiculo=<?php echo $v['id_vehiculo']; ?>">Editar</a>
            <form method="post" action="clientes.php" onsubmit="return confirm('¿Eliminar este vehículo?');">
                <input type="hidden" name="accion" value="eliminar_vehiculo">
                <input type="hidden" name="id_vehiculo" value="<?php echo $v['id_vehiculo']; ?>">
                <button type="submit" class="boton-oscuro boton-chico">Eliminar</button>
            </form>
        </td>
    </tr>
    <?php } ?>
</table>
</div>

<?php include 'includes/pie.php'; ?>