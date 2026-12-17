<?php
include 'includes/conexion.php';
include 'includes/funciones.php';
$titulo = 'Mecánicos';

$mensaje = '';
$tipo = '';
$id_edit = 0; $nombre = ''; $apellidos = ''; $telefono = ''; $activo = 1;

// ---------- Mensajes después de guardar o eliminar ----------
if (isset($_GET['msg'])) {
    if ($_GET['msg'] == 'guardado')  { $mensaje = 'Mecánico guardado correctamente.'; $tipo = 'ok'; }
    if ($_GET['msg'] == 'eliminado') { $mensaje = 'Mecánico eliminado.'; $tipo = 'ok'; }
}

// ---------- Procesar formularios (POST) ----------
if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    // GUARDAR (crear o actualizar)
    if ($_POST['accion'] == 'guardar') {
        $id_edit   = (int)$_POST['id_mecanico'];
        $nombre    = trim($_POST['nombre']);
        $apellidos = trim($_POST['apellidos']);
        $telefono  = trim($_POST['telefono']);
        $activo    = isset($_POST['activo']) ? 1 : 0;

        if ($nombre == '' || $apellidos == '' || $telefono == '') {
            $mensaje = 'Completa todos los campos.'; $tipo = 'error';
        } elseif (!preg_match('/^[0-9]{10}$/', $telefono)) {
            $mensaje = 'El teléfono debe tener 10 dígitos.'; $tipo = 'error';
        } else {
            if ($id_edit == 0) {
                $stmt = $conexion->prepare("INSERT INTO mecanicos (nombre, apellidos, telefono, activo) VALUES (?, ?, ?, ?)");
                $stmt->bind_param("sssi", $nombre, $apellidos, $telefono, $activo);
            } else {
                $stmt = $conexion->prepare("UPDATE mecanicos SET nombre = ?, apellidos = ?, telefono = ?, activo = ? WHERE id_mecanico = ?");
                $stmt->bind_param("sssii", $nombre, $apellidos, $telefono, $activo, $id_edit);
            }
            if ($stmt->execute()) {
                header('Location: mecanicos.php?msg=guardado');
                exit;
            }
            $mensaje = 'No se pudo guardar.'; $tipo = 'error';
            $stmt->close();
        }
    }

    // ELIMINAR
    if ($_POST['accion'] == 'eliminar') {
        $id = (int)$_POST['id_mecanico'];
        $stmt = $conexion->prepare("DELETE FROM mecanicos WHERE id_mecanico = ?");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            header('Location: mecanicos.php?msg=eliminado');
            exit;
        } elseif ($stmt->errno == 1451) {   // 1451 = clave foránea lo impide
            $mensaje = 'No se puede eliminar: este mecánico tiene reparaciones registradas. Márcalo como inactivo.';
            $tipo = 'error';
        } else {
            $mensaje = 'No se pudo eliminar.'; $tipo = 'error';
        }
        $stmt->close();
    }
}

// ---------- Cargar un mecánico para editarlo (GET) ----------
if ($_SERVER['REQUEST_METHOD'] == 'GET' && isset($_GET['editar'])) {
    $id_edit = (int)$_GET['editar'];
    $stmt = $conexion->prepare("SELECT nombre, apellidos, telefono, activo FROM mecanicos WHERE id_mecanico = ?");
    $stmt->bind_param("i", $id_edit);
    $stmt->execute();
    $stmt->bind_result($nombre, $apellidos, $telefono, $activo);
    if (!$stmt->fetch()) { $id_edit = 0; }
    $stmt->close();
}

// ---------- Lista de mecánicos ----------
$lista = $conexion->query("SELECT * FROM mecanicos ORDER BY apellidos, nombre");

include 'includes/encabezado.php';
?>

<h1>Mecánicos</h1>

<?php if ($mensaje != '') { ?>
    <div class="alerta alerta-<?php echo $tipo; ?>"><?php echo e($mensaje); ?></div>
<?php } ?>

<form class="formulario" method="post" action="mecanicos.php">
    <input type="hidden" name="accion" value="guardar">
    <input type="hidden" name="id_mecanico" value="<?php echo $id_edit; ?>">
    <h2 style="margin-top:0"><?php echo $id_edit ? 'Editar mecánico' : 'Nuevo mecánico'; ?></h2>
    <div class="fila">
        <div><label>Nombre</label><input type="text" name="nombre" maxlength="60" value="<?php echo e($nombre); ?>"></div>
        <div><label>Apellidos</label><input type="text" name="apellidos" maxlength="80" value="<?php echo e($apellidos); ?>"></div>
        <div><label>Teléfono (10 dígitos)</label><input type="text" name="telefono" maxlength="10" value="<?php echo e($telefono); ?>"></div>
        <label class="casilla"><input type="checkbox" name="activo" <?php echo $activo ? 'checked' : ''; ?>> Activo en el taller</label>
    </div>
    <button type="submit"><?php echo $id_edit ? 'Actualizar' : 'Guardar'; ?></button>
    <?php if ($id_edit) { ?><a class="boton boton-oscuro" href="mecanicos.php">Cancelar</a><?php } ?>
</form>

<h2>Plantilla del taller</h2>
<div class="tabla-scroll">
<table>
    <tr><th>#</th><th>Nombre</th><th>Teléfono</th><th>Estado</th><th>Acciones</th></tr>
    <?php while ($m = $lista->fetch_assoc()) { ?>
    <tr>
        <td><?php echo $m['id_mecanico']; ?></td>
        <td><?php echo e($m['nombre'] . ' ' . $m['apellidos']); ?></td>
        <td><?php echo e($m['telefono']); ?></td>
        <td><?php echo $m['activo'] ? 'Activo' : 'Inactivo'; ?></td>
        <td class="acciones">
            <a class="boton boton-chico" href="mecanicos.php?editar=<?php echo $m['id_mecanico']; ?>">Editar</a>
            <form method="post" action="mecanicos.php" onsubmit="return confirm('¿Eliminar a este mecánico?');">
                <input type="hidden" name="accion" value="eliminar">
                <input type="hidden" name="id_mecanico" value="<?php echo $m['id_mecanico']; ?>">
                <button type="submit" class="boton-oscuro boton-chico">Eliminar</button>
            </form>
        </td>
    </tr>
    <?php } ?>
</table>
</div>

<?php include 'includes/pie.php'; ?>