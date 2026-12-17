<?php
include 'includes/conexion.php';
include 'includes/funciones.php';
$titulo = 'Refacciones';

$mensaje = '';
$tipo = '';
$id_edit = 0; $nombre = ''; $precio = '';

// ---------- Mensajes después de guardar o eliminar ----------
if (isset($_GET['msg'])) {
    if ($_GET['msg'] == 'guardado')  { $mensaje = 'Refacción guardada correctamente.'; $tipo = 'ok'; }
    if ($_GET['msg'] == 'eliminado') { $mensaje = 'Refacción eliminada.'; $tipo = 'ok'; }
}

// ---------- Procesar formularios (POST) ----------
if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    // GUARDAR (crear o actualizar)
    if ($_POST['accion'] == 'guardar') {
        $id_edit = (int)$_POST['id_refaccion'];
        $nombre  = trim($_POST['nombre']);
        $precio  = trim($_POST['precio']);

        if ($nombre == '' || $precio == '') {
            $mensaje = 'Completa todos los campos.'; $tipo = 'error';
        } elseif (!is_numeric($precio) || $precio <= 0) {
            $mensaje = 'El precio debe ser un número mayor que cero.'; $tipo = 'error';
        } else {
            $precio_num = (float)$precio;
            if ($id_edit == 0) {
                $stmt = $conexion->prepare("INSERT INTO refacciones (nombre, precio) VALUES (?, ?)");
                $stmt->bind_param("sd", $nombre, $precio_num);
            } else {
                $stmt = $conexion->prepare("UPDATE refacciones SET nombre = ?, precio = ? WHERE id_refaccion = ?");
                $stmt->bind_param("sdi", $nombre, $precio_num, $id_edit);
            }
            if ($stmt->execute()) {
                header('Location: refacciones.php?msg=guardado');
                exit;
            }
            $mensaje = 'No se pudo guardar.'; $tipo = 'error';
            $stmt->close();
        }
    }

    // ELIMINAR
    if ($_POST['accion'] == 'eliminar') {
        $id = (int)$_POST['id_refaccion'];
        $stmt = $conexion->prepare("DELETE FROM refacciones WHERE id_refaccion = ?");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            header('Location: refacciones.php?msg=eliminado');
            exit;
        } elseif ($stmt->errno == 1451) {
            $mensaje = 'No se puede eliminar: esta refacción ya se usó en una reparación.';
            $tipo = 'error';
        } else {
            $mensaje = 'No se pudo eliminar.'; $tipo = 'error';
        }
        $stmt->close();
    }
}

// ---------- Cargar una refacción para editarla (GET) ----------
if ($_SERVER['REQUEST_METHOD'] == 'GET' && isset($_GET['editar'])) {
    $id_edit = (int)$_GET['editar'];
    $stmt = $conexion->prepare("SELECT nombre, precio FROM refacciones WHERE id_refaccion = ?");
    $stmt->bind_param("i", $id_edit);
    $stmt->execute();
    $stmt->bind_result($nombre, $precio);
    if (!$stmt->fetch()) { $id_edit = 0; }
    $stmt->close();
}

// ---------- Lista del catálogo ----------
$lista = $conexion->query("SELECT * FROM refacciones ORDER BY nombre");

include 'includes/encabezado.php';
?>

<h1>Refacciones</h1>

<?php if ($mensaje != '') { ?>
    <div class="alerta alerta-<?php echo $tipo; ?>"><?php echo e($mensaje); ?></div>
<?php } ?>

<form class="formulario" method="post" action="refacciones.php">
    <input type="hidden" name="accion" value="guardar">
    <input type="hidden" name="id_refaccion" value="<?php echo $id_edit; ?>">
    <h2 style="margin-top:0"><?php echo $id_edit ? 'Editar refacción' : 'Nueva refacción'; ?></h2>
    <div class="fila">
        <div><label>Nombre de la pieza</label><input type="text" name="nombre" maxlength="80" value="<?php echo e($nombre); ?>"></div>
        <div><label>Precio unitario (MXN)</label><input type="text" name="precio" maxlength="10" value="<?php echo e($precio); ?>"></div>
    </div>
    <button type="submit"><?php echo $id_edit ? 'Actualizar' : 'Guardar'; ?></button>
    <?php if ($id_edit) { ?><a class="boton boton-oscuro" href="refacciones.php">Cancelar</a><?php } ?>
</form>

<h2>Catálogo</h2>
<div class="tabla-scroll">
<table>
    <tr><th>#</th><th>Refacción</th><th>Precio unitario</th><th>Acciones</th></tr>
    <?php while ($r = $lista->fetch_assoc()) { ?>
    <tr>
        <td><?php echo $r['id_refaccion']; ?></td>
        <td><?php echo e($r['nombre']); ?></td>
        <td><?php echo pesos($r['precio']); ?></td>
        <td class="acciones">
            <a class="boton boton-chico" href="refacciones.php?editar=<?php echo $r['id_refaccion']; ?>">Editar</a>
            <form method="post" action="refacciones.php" onsubmit="return confirm('¿Eliminar esta refacción?');">
                <input type="hidden" name="accion" value="eliminar">
                <input type="hidden" name="id_refaccion" value="<?php echo $r['id_refaccion']; ?>">
                <button type="submit" class="boton-oscuro boton-chico">Eliminar</button>
            </form>
        </td>
    </tr>
    <?php } ?>
</table>
</div>

<?php include 'includes/pie.php'; ?>