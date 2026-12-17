<?php
include 'includes/conexion.php';
include 'includes/funciones.php';
$titulo = 'Detalle de reparación';



// Redirige a la misma página con un mensaje de éxito (así F5 no repite la acción)
function volver($id, $clave) {
    header('Location: reparacion_detalle.php?id=' . $id . '&msg=' . $clave);
    exit;
}

// ¿El mecánico existe y está activa
function mecanico_activo($conexion, $id_mec) {
    return un_valor($conexion, "SELECT COUNT(*) FROM mecanicos WHERE activo = 1 AND id_mecanico = " . (int)$id_mec) > 0;
}

// ¿Es el responsable o uno de los ayudantes de esta reparación
function es_participante($conexion, $id_rep, $id_mec, $id_resp) {
    if ($id_resp !== null && (int)$id_resp == (int)$id_mec) {
        return true;
    }
    return un_valor($conexion, "SELECT COUNT(*) FROM reparacion_mecanicos WHERE id_reparacion = " . (int)$id_rep . " AND id_mecanico = " . (int)$id_mec) > 0;
}

// Cuando ya se anota trabajo, "En evaluacion" pasa a "En reparacion"
function pasar_a_reparacion($conexion, $id) {
    $stmt = $conexion->prepare("UPDATE reparaciones SET estado = 'En reparacion' WHERE id_reparacion = ? AND estado = 'En evaluacion'");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();
}

// ---------- Cargar la reparación ----------
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$sql = "SELECT r.id_reparacion, r.id_mecanico_responsable, r.fecha_entrada, r.hora_entrada,
               r.descripcion_danos, r.estado,
               v.placas, v.modelo, v.color,
               c.nombre, c.apellidos, c.curp, c.telefono, c.direccion,
               m.nombre AS mec_nombre, m.apellidos AS mec_apellidos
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

$id_resp     = $rep['id_mecanico_responsable'];          // null si aún no se asigna
$tiene_resp  = ($id_resp !== null);
$id_resp_num = $tiene_resp ? (int)$id_resp : 0;
// Solo se puede modificar mientras no esté terminada ni facturada
$editable    = in_array($rep['estado'], array('Registrada', 'En evaluacion', 'En reparacion'));

// ---------- Mensajes ----------
$mensaje = '';
$tipo = '';
$mensajes_ok = array(
    'responsable'       => 'Mecánico responsable asignado.',
    'ayudante'          => 'Ayudante agregado.',
    'ayudante_quitado'  => 'Ayudante quitado.',
    'refaccion'         => 'Refacción anotada en la hoja de parte.',
    'refaccion_quitada' => 'Refacción eliminada de la hoja de parte.',
    'trabajo'           => 'Mano de obra anotada.',
    'trabajo_quitado'   => 'Mano de obra eliminada.',
    'terminada'         => 'Reparación terminada. Ya se puede generar la factura.',
    'reabierta'         => 'Reparación reabierta para corregir la hoja de parte.'
);
if (isset($_GET['msg']) && isset($mensajes_ok[$_GET['msg']])) {
    $mensaje = $mensajes_ok[$_GET['msg']];
    $tipo = 'ok';
}

// ---------- Procesar acciones 
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $accion = isset($_POST['accion']) ? $_POST['accion'] : '';
    $acciones_edicion = array('asignar_responsable', 'agregar_ayudante', 'quitar_ayudante',
                              'agregar_refaccion', 'quitar_refaccion', 'agregar_trabajo',
                              'quitar_trabajo', 'terminar');

    if (in_array($accion, $acciones_edicion) && !$editable) {
        $mensaje = 'Esta reparación ya está terminada o facturada y no se puede modificar.'; $tipo = 'error';

    // ----- Asignar o cambiar al responsable -----
    } elseif ($accion == 'asignar_responsable') {
        $nuevo = isset($_POST['id_mecanico']) ? (int)$_POST['id_mecanico'] : 0;
        if (!mecanico_activo($conexion, $nuevo)) {
            $mensaje = 'Elige un mecánico activo.'; $tipo = 'error';
        } elseif ($tiene_resp && $nuevo == $id_resp_num) {
            $mensaje = 'Ese mecánico ya es el responsable.'; $tipo = 'error';
        } else {
            $conexion->autocommit(false);
            $stmt = $conexion->prepare("UPDATE reparaciones SET id_mecanico_responsable = ?, estado = IF(estado = 'Registrada', 'En evaluacion', estado) WHERE id_reparacion = ?");
            $stmt->bind_param("ii", $nuevo, $id);
            $stmt->execute();
            $stmt->close();
            // Si el nuevo responsable era ayudante, deja de serlo
            $stmt = $conexion->prepare("DELETE FROM reparacion_mecanicos WHERE id_reparacion = ? AND id_mecanico = ?");
            $stmt->bind_param("ii", $id, $nuevo);
            $stmt->execute();
            $stmt->close();
            // El responsable anterior pasa a ser ayudante (conserva su historial)
            if ($tiene_resp) {
                $stmt = $conexion->prepare("INSERT IGNORE INTO reparacion_mecanicos (id_reparacion, id_mecanico) VALUES (?, ?)");
                $stmt->bind_param("ii", $id, $id_resp_num);
                $stmt->execute();
                $stmt->close();
            }
            $conexion->commit();
            $conexion->autocommit(true);
            volver($id, 'responsable');
        }

    // ----- Agregar ayudante -----
    } elseif ($accion == 'agregar_ayudante') {
        $id_mec = isset($_POST['id_mecanico']) ? (int)$_POST['id_mecanico'] : 0;
        if (!$tiene_resp) {
            $mensaje = 'Primero asigna al mecánico responsable.'; $tipo = 'error';
        } elseif ($id_mec == $id_resp_num) {
            $mensaje = 'El responsable no puede ser también ayudante.'; $tipo = 'error';
        } elseif (!mecanico_activo($conexion, $id_mec)) {
            $mensaje = 'Elige un mecánico activo.'; $tipo = 'error';
        } else {
            $stmt = $conexion->prepare("INSERT INTO reparacion_mecanicos (id_reparacion, id_mecanico) VALUES (?, ?)");
            $stmt->bind_param("ii", $id, $id_mec);
            if ($stmt->execute()) {
                volver($id, 'ayudante');
            } elseif ($stmt->errno == 1062) {   // 1062 = registro duplicado
                $mensaje = 'Ese mecánico ya es ayudante de esta reparación.'; $tipo = 'error';
            } else {
                $mensaje = 'No se pudo agregar al ayudante.'; $tipo = 'error';
            }
            $stmt->close();
        }

    // ----- Quitar ayudante (solo si no ha anotado nada) -----
    } elseif ($accion == 'quitar_ayudante') {
        $id_mec = isset($_POST['id_mecanico']) ? (int)$_POST['id_mecanico'] : 0;
        $anotado = un_valor($conexion, "SELECT (SELECT COUNT(*) FROM reparacion_refacciones WHERE id_reparacion = $id AND id_mecanico = $id_mec) + (SELECT COUNT(*) FROM reparacion_mano_obra WHERE id_reparacion = $id AND id_mecanico = $id_mec)");
        if ($anotado > 0) {
            $mensaje = 'No se puede quitar: este ayudante ya anotó trabajo en la hoja de parte.'; $tipo = 'error';
        } else {
            $stmt = $conexion->prepare("DELETE FROM reparacion_mecanicos WHERE id_reparacion = ? AND id_mecanico = ?");
            $stmt->bind_param("ii", $id, $id_mec);
            $stmt->execute();
            $stmt->close();
            volver($id, 'ayudante_quitado');
        }

    // ----- Anotar una refacción -----
    } elseif ($accion == 'agregar_refaccion') {
        $id_ref = isset($_POST['id_refaccion']) ? (int)$_POST['id_refaccion'] : 0;
        $id_mec = isset($_POST['id_mecanico'])  ? (int)$_POST['id_mecanico']  : 0;
        $cant   = isset($_POST['cantidad'])     ? trim($_POST['cantidad'])    : '';
        if (!$tiene_resp) {
            $mensaje = 'Primero asigna al mecánico responsable.'; $tipo = 'error';
        } elseif (!es_participante($conexion, $id, $id_mec, $id_resp)) {
            $mensaje = 'Solo el responsable o sus ayudantes pueden anotar en la hoja de parte.'; $tipo = 'error';
        } elseif (!preg_match('/^[0-9]{1,3}$/', $cant) || (int)$cant < 1) {
            $mensaje = 'La cantidad debe ser un número entero mayor que cero.'; $tipo = 'error';
        } else {
            $cant = (int)$cant;
            // 1) Leemos el precio ACTUAL del catálogo
            $stmt = $conexion->prepare("SELECT precio FROM refacciones WHERE id_refaccion = ?");
            $stmt->bind_param("i", $id_ref);
            $stmt->execute();
            $stmt->bind_result($precio);
            $existe = $stmt->fetch();
            $stmt->close();
            if (!$existe) {
                $mensaje = 'Elige una refacción del catálogo.'; $tipo = 'error';
            } else {
                // 2) Lo COPIAMOS en la hoja de parte: si el catálogo cambia después, esta fila no cambia
                $stmt = $conexion->prepare("INSERT INTO reparacion_refacciones (id_reparacion, id_refaccion, id_mecanico, cantidad, precio_unitario) VALUES (?, ?, ?, ?, ?)");
                $stmt->bind_param("iiiid", $id, $id_ref, $id_mec, $cant, $precio);
                if ($stmt->execute()) {
                    $stmt->close();
                    pasar_a_reparacion($conexion, $id);
                    volver($id, 'refaccion');
                }
                $mensaje = 'No se pudo anotar la refacción.'; $tipo = 'error';
                $stmt->close();
            }
        }

    // ----- Quitar una refacción -----
    } elseif ($accion == 'quitar_refaccion') {
        $id_det = isset($_POST['id_detalle']) ? (int)$_POST['id_detalle'] : 0;
        $stmt = $conexion->prepare("DELETE FROM reparacion_refacciones WHERE id_detalle = ? AND id_reparacion = ?");
        $stmt->bind_param("ii", $id_det, $id);
        $stmt->execute();
        $stmt->close();
        volver($id, 'refaccion_quitada');

    // ----- Anotar mano de obra -----
    } elseif ($accion == 'agregar_trabajo') {
        $id_mec = isset($_POST['id_mecanico'])  ? (int)$_POST['id_mecanico']  : 0;
        $desc   = isset($_POST['descripcion'])  ? trim($_POST['descripcion']) : '';
        $monto  = isset($_POST['monto'])        ? trim($_POST['monto'])       : '';
        if (!$tiene_resp) {
            $mensaje = 'Primero asigna al mecánico responsable.'; $tipo = 'error';
        } elseif (!es_participante($conexion, $id, $id_mec, $id_resp)) {
            $mensaje = 'Solo el responsable o sus ayudantes pueden anotar en la hoja de parte.'; $tipo = 'error';
        } elseif ($desc == '') {
            $mensaje = 'Describe el trabajo realizado.'; $tipo = 'error';
        } elseif (!is_numeric($monto) || $monto <= 0) {
            $mensaje = 'El monto debe ser un número mayor que cero.'; $tipo = 'error';
        } else {
            $monto = (float)$monto;
            $stmt = $conexion->prepare("INSERT INTO reparacion_mano_obra (id_reparacion, id_mecanico, descripcion, monto) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("iisd", $id, $id_mec, $desc, $monto);
            if ($stmt->execute()) {
                $stmt->close();
                pasar_a_reparacion($conexion, $id);
                volver($id, 'trabajo');
            }
            $mensaje = 'No se pudo anotar la mano de obra.'; $tipo = 'error';
            $stmt->close();
        }

    // ----- Quitar mano de obra -----
    } elseif ($accion == 'quitar_trabajo') {
        $id_tra = isset($_POST['id_trabajo']) ? (int)$_POST['id_trabajo'] : 0;
        $stmt = $conexion->prepare("DELETE FROM reparacion_mano_obra WHERE id_trabajo = ? AND id_reparacion = ?");
        $stmt->bind_param("ii", $id_tra, $id);
        $stmt->execute();
        $stmt->close();
        volver($id, 'trabajo_quitado');

    // ----- Terminar la reparación -----
    } elseif ($accion == 'terminar') {
        $n_trabajos = un_valor($conexion, "SELECT COUNT(*) FROM reparacion_mano_obra WHERE id_reparacion = " . $id);
        if (!$tiene_resp) {
            $mensaje = 'No se puede terminar sin mecánico responsable.'; $tipo = 'error';
        } elseif ($n_trabajos == 0) {
            $mensaje = 'Anota al menos un trabajo de mano de obra antes de terminar.'; $tipo = 'error';
        } else {
            $stmt = $conexion->prepare("UPDATE reparaciones SET estado = 'Terminada' WHERE id_reparacion = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->close();
            volver($id, 'terminada');
        }

    // ----- Reabrir (corregir antes de facturar) -----
    } elseif ($accion == 'reabrir') {
        if ($rep['estado'] != 'Terminada') {
            $mensaje = 'Solo se puede reabrir una reparación terminada que aún no está facturada.'; $tipo = 'error';
        } else {
            $stmt = $conexion->prepare("UPDATE reparaciones SET estado = 'En reparacion' WHERE id_reparacion = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->close();
            volver($id, 'reabierta');
        }
    }
}

// ---------- Datos para mostrar ----------

// Mecánicos activos (para elegir al responsable)
$activos = array();
$res = $conexion->query("SELECT id_mecanico, nombre, apellidos FROM mecanicos WHERE activo = 1 ORDER BY nombre");
while ($f = $res->fetch_assoc()) { $activos[] = $f; }

// Ayudantes de esta reparación
$ayudantes = array();
$res = $conexion->query("SELECT m.id_mecanico, m.nombre, m.apellidos
                         FROM reparacion_mecanicos rm
                         JOIN mecanicos m ON m.id_mecanico = rm.id_mecanico
                         WHERE rm.id_reparacion = " . $id . " ORDER BY m.nombre");
while ($f = $res->fetch_assoc()) { $ayudantes[] = $f; }

// Participantes = responsable + ayudantes (los que pueden anotar en la hoja de parte)
$participantes = array();
if ($tiene_resp) {
    $participantes[] = array('id_mecanico' => $id_resp_num, 'nombre' => $rep['mec_nombre'],
                             'apellidos' => $rep['mec_apellidos'], 'rol' => 'Responsable');
}
foreach ($ayudantes as $a) {
    $a['rol'] = 'Ayudante';
    $participantes[] = $a;
}

// Mecánicos que todavía se pueden agregar como ayudantes
$candidatos = array();
$res = $conexion->query("SELECT id_mecanico, nombre, apellidos FROM mecanicos
                         WHERE activo = 1 AND id_mecanico <> " . $id_resp_num . "
                         AND id_mecanico NOT IN (SELECT id_mecanico FROM reparacion_mecanicos WHERE id_reparacion = " . $id . ")
                         ORDER BY nombre");
while ($f = $res->fetch_assoc()) { $candidatos[] = $f; }

// Refacciones anotadas
$refs = array();
$total_ref = 0;
$res = $conexion->query("SELECT d.id_detalle, f.nombre, d.cantidad, d.precio_unitario,
                                d.cantidad * d.precio_unitario AS importe, m.nombre AS anoto
                         FROM reparacion_refacciones d
                         JOIN refacciones f ON f.id_refaccion = d.id_refaccion
                         JOIN mecanicos m ON m.id_mecanico = d.id_mecanico
                         WHERE d.id_reparacion = " . $id . " ORDER BY d.id_detalle");
while ($f = $res->fetch_assoc()) { $refs[] = $f; $total_ref += $f['importe']; }

// Mano de obra anotada
$trabajos = array();
$total_mo = 0;
$res = $conexion->query("SELECT t.id_trabajo, t.descripcion, t.monto, m.nombre AS anoto
                         FROM reparacion_mano_obra t
                         JOIN mecanicos m ON m.id_mecanico = t.id_mecanico
                         WHERE t.id_reparacion = " . $id . " ORDER BY t.id_trabajo");
while ($f = $res->fetch_assoc()) { $trabajos[] = $f; $total_mo += $f['monto']; }

// Catálogo de refacciones (para el menú)
$catalogo = array();
$res = $conexion->query("SELECT id_refaccion, nombre, precio FROM refacciones ORDER BY nombre");
while ($f = $res->fetch_assoc()) { $catalogo[] = $f; }

// Texto sugerido para "Trabajo realizado": las refacciones anotadas, separadas por " / "
$sugerencia = '';
foreach ($refs as $f) {
    $pieza = $f['nombre'] . ' x' . $f['cantidad'];
    $nuevo = ($sugerencia == '') ? 'Instalación de: ' . $pieza : $sugerencia . ' / ' . $pieza;
    if (strlen($nuevo) > 140) {   // la columna admite 150 caracteres
        $sugerencia .= ' / ...';
        break;
    }
    $sugerencia = $nuevo;
}
// Vista previa de los importes
$subtotal = $total_ref + $total_mo;
$iva      = round($subtotal * 0.16, 2);
$total    = round($subtotal + $iva, 2);

include 'includes/encabezado.php';
?>

<h1>Reparación #<?php echo $rep['id_reparacion']; ?>
    <span class="estado estado-<?php echo str_replace(' ', '-', strtolower($rep['estado'])); ?>" style="font-size:.7rem; vertical-align:middle"><?php echo e($rep['estado']); ?></span>
</h1>

<?php if ($mensaje != '') { ?>
    <div class="alerta alerta-<?php echo $tipo; ?>"><?php echo e($mensaje); ?></div>
<?php } ?>

<div class="ficha">
    <div class="bloque">
        <h3>Cliente</h3>
        <p><strong><?php echo e($rep['nombre'] . ' ' . $rep['apellidos']); ?></strong></p>
        <p>CURP: <?php echo e($rep['curp']); ?></p>
        <p>Tel: <?php echo e($rep['telefono']); ?></p>
        <p><?php echo e($rep['direccion']); ?></p>
    </div>
    <div class="bloque">
        <h3>Vehículo</h3>
        <p><strong><?php echo e($rep['modelo']); ?></strong></p>
        <p>Placas: <?php echo e($rep['placas']); ?></p>
        <p>Color: <?php echo e($rep['color']); ?></p>
    </div>
    <div class="bloque">
        <h3>Entrada al taller</h3>
        <p><strong><?php echo date('d/m/Y', strtotime($rep['fecha_entrada'])) . ' ' . substr($rep['hora_entrada'], 0, 5); ?></strong></p>
        <p>Falla: <?php echo $rep['descripcion_danos'] ? e($rep['descripcion_danos']) : 'No especificada'; ?></p>
    </div>
</div>

<!-- ================= RESPONSABLE ================= -->
<h2>Mecánico responsable</h2>
<?php if ($tiene_resp) { ?>
    <p class="nota">Responsable actual: <strong style="color:var(--texto)"><?php echo e($rep['mec_nombre'] . ' ' . $rep['mec_apellidos']); ?></strong></p>
<?php } else { ?>
    <div class="alerta alerta-error">Esta reparación aún no tiene responsable. Asígnalo para poder anotar la hoja de parte.</div>
<?php } ?>
<?php if ($editable) { ?>
<form class="formulario" method="post" action="reparacion_detalle.php?id=<?php echo $id; ?>">
    <input type="hidden" name="accion" value="asignar_responsable">
    <div class="en-linea">
        <div>
            <label><?php echo $tiene_resp ? 'Cambiar responsable' : 'Asignar responsable'; ?></label>
            <select name="id_mecanico">
                <?php foreach ($activos as $m) { ?>
                <option value="<?php echo $m['id_mecanico']; ?>" <?php echo ($m['id_mecanico'] == $id_resp_num) ? 'selected' : ''; ?>><?php echo e($m['nombre'] . ' ' . $m['apellidos']); ?></option>
                <?php } ?>
            </select>
        </div>
        <button type="submit"><?php echo $tiene_resp ? 'Cambiar' : 'Asignar'; ?></button>
    </div>
    <?php if ($tiene_resp) { ?><p class="nota">Si cambias al responsable, el anterior pasa a ser ayudante.</p><?php } ?>
</form>
<?php } ?>

<!-- ================= AYUDANTES ================= -->
<h2>Mecánicos ayudantes</h2>
<div class="tabla-scroll">
<table>
    <tr><th>Mecánico</th><th>Acciones</th></tr>
    <?php if (count($ayudantes) == 0) { ?><tr><td colspan="2">Sin ayudantes.</td></tr><?php } ?>
    <?php foreach ($ayudantes as $a) { ?>
    <tr>
        <td><?php echo e($a['nombre'] . ' ' . $a['apellidos']); ?></td>
        <td class="acciones">
            <?php if ($editable) { ?>
            <form method="post" action="reparacion_detalle.php?id=<?php echo $id; ?>" onsubmit="return confirm('¿Quitar a este ayudante?');">
                <input type="hidden" name="accion" value="quitar_ayudante">
                <input type="hidden" name="id_mecanico" value="<?php echo $a['id_mecanico']; ?>">
                <button type="submit" class="boton-oscuro boton-chico">Quitar</button>
            </form>
            <?php } ?>
        </td>
    </tr>
    <?php } ?>
</table>
</div>
<?php if ($editable && $tiene_resp && count($candidatos) > 0) { ?>
<form class="formulario" style="margin-top:14px" method="post" action="reparacion_detalle.php?id=<?php echo $id; ?>">
    <input type="hidden" name="accion" value="agregar_ayudante">
    <div class="en-linea">
        <div>
            <label>Agregar ayudante</label>
            <select name="id_mecanico">
                <?php foreach ($candidatos as $m) { ?>
                <option value="<?php echo $m['id_mecanico']; ?>"><?php echo e($m['nombre'] . ' ' . $m['apellidos']); ?></option>
                <?php } ?>
            </select>
        </div>
        <button type="submit">Agregar</button>
    </div>
</form>
<?php } ?>

<!-- ================= HOJA DE PARTE: REFACCIONES ================= -->
<h2>Hoja de parte: refacciones</h2>
<div class="tabla-scroll">
<table>
    <tr><th>Refacción</th><th>Cant.</th><th>Precio unitario</th><th>Importe</th><th>Anotó</th><th>Acciones</th></tr>
    <?php if (count($refs) == 0) { ?><tr><td colspan="6">Aún no hay refacciones anotadas.</td></tr><?php } ?>
    <?php foreach ($refs as $f) { ?>
    <tr>
        <td><?php echo e($f['nombre']); ?></td>
        <td><?php echo $f['cantidad']; ?></td>
        <td><?php echo pesos($f['precio_unitario']); ?></td>
        <td><?php echo pesos($f['importe']); ?></td>
        <td><?php echo e($f['anoto']); ?></td>
        <td class="acciones">
            <?php if ($editable) { ?>
            <form method="post" action="reparacion_detalle.php?id=<?php echo $id; ?>" onsubmit="return confirm('¿Quitar esta refacción?');">
                <input type="hidden" name="accion" value="quitar_refaccion">
                <input type="hidden" name="id_detalle" value="<?php echo $f['id_detalle']; ?>">
                <button type="submit" class="boton-oscuro boton-chico">Quitar</button>
            </form>
            <?php } ?>
        </td>
    </tr>
    <?php } ?>
</table>
</div>
<?php if ($editable && $tiene_resp) { ?>
<form class="formulario" style="margin-top:14px" method="post" action="reparacion_detalle.php?id=<?php echo $id; ?>">
    <input type="hidden" name="accion" value="agregar_refaccion">
    <div class="en-linea">
        <div>
            <label>Refacción</label>
            <select name="id_refaccion">
                <?php foreach ($catalogo as $c) { ?>
                <option value="<?php echo $c['id_refaccion']; ?>"><?php echo e($c['nombre']) . ' — ' . pesos($c['precio']); ?></option>
                <?php } ?>
            </select>
        </div>
        <div style="max-width:110px"><label>Cantidad</label><input type="text" name="cantidad" maxlength="3" value="1"></div>
        <div>
            <label>Anotado por</label>
            <select name="id_mecanico">
                <?php foreach ($participantes as $p) { ?>
                <option value="<?php echo $p['id_mecanico']; ?>"><?php echo e($p['nombre'] . ' (' . $p['rol'] . ')'); ?></option>
                <?php } ?>
            </select>
        </div>
        <button type="submit">Agregar</button>
    </div>
</form>
<?php } ?>

<!-- ================= HOJA DE PARTE: MANO DE OBRA ================= -->
<h2>Hoja de parte: mano de obra</h2>
<div class="tabla-scroll">
<table>
    <tr><th>Trabajo realizado</th><th>Mecánico</th><th>Monto</th><th>Acciones</th></tr>
    <?php if (count($trabajos) == 0) { ?><tr><td colspan="4">Aún no hay mano de obra anotada.</td></tr><?php } ?>
    <?php foreach ($trabajos as $t) { ?>
    <tr>
        <td><?php echo e($t['descripcion']); ?></td>
        <td><?php echo e($t['anoto']); ?></td>
        <td><?php echo pesos($t['monto']); ?></td>
        <td class="acciones">
            <?php if ($editable) { ?>
            <form method="post" action="reparacion_detalle.php?id=<?php echo $id; ?>" onsubmit="return confirm('¿Quitar este trabajo?');">
                <input type="hidden" name="accion" value="quitar_trabajo">
                <input type="hidden" name="id_trabajo" value="<?php echo $t['id_trabajo']; ?>">
                <button type="submit" class="boton-oscuro boton-chico">Quitar</button>
            </form>
            <?php } ?>
        </td>
    </tr>
    <?php } ?>
</table>
</div>
<?php if ($editable && $tiene_resp) { ?>
<form class="formulario" style="margin-top:14px" method="post" action="reparacion_detalle.php?id=<?php echo $id; ?>">
    <input type="hidden" name="accion" value="agregar_trabajo">
    <div class="en-linea">
        <div style="flex:2"><label>Trabajo realizado</label><input type="text" name="descripcion" maxlength="150" value="<?php echo e($sugerencia); ?>"></div>
        <div style="max-width:150px"><label>Monto (MXN)</label><input type="text" name="monto" maxlength="10"></div>
        <div>
            <label>Anotado por</label>
            <select name="id_mecanico">
                <?php foreach ($participantes as $p) { ?>
                <option value="<?php echo $p['id_mecanico']; ?>"><?php echo e($p['nombre'] . ' (' . $p['rol'] . ')'); ?></option>
                <?php } ?>
            </select>
        </div>
        <button type="submit">Agregar</button>
    </div>
</form>
<?php } ?>

<!-- ================= TOTALES ================= -->
<div class="totales">
    <div><span>Refacciones</span><span><?php echo pesos($total_ref); ?></span></div>
    <div><span>Mano de obra</span><span><?php echo pesos($total_mo); ?></span></div>
    <div><span>Subtotal</span><span><?php echo pesos($subtotal); ?></span></div>
    <div><span>IVA 16%</span><span><?php echo pesos($iva); ?></span></div>
    <div class="gran"><span>Total</span><span><?php echo pesos($total); ?></span></div>
</div>
<p class="nota" style="text-align:right">Vista previa. Los importes se fijan al generar la factura.</p>

<!-- ================= ACCIONES FINALES ================= -->
<div style="margin-top:20px; display:flex; gap:12px; flex-wrap:wrap">
    <a class="boton boton-oscuro" href="reparaciones.php">Volver a reparaciones</a>
    <?php if ($editable) { ?>
    <form method="post" action="reparacion_detalle.php?id=<?php echo $id; ?>" onsubmit="return confirm('¿Marcar la reparación como terminada?');">
        <input type="hidden" name="accion" value="terminar">
        <button type="submit">Marcar como terminada</button>
    </form>
    <?php } elseif ($rep['estado'] == 'Terminada') { ?>
    <form method="post" action="reparacion_detalle.php?id=<?php echo $id; ?>">
        <input type="hidden" name="accion" value="reabrir">
        <button type="submit" class="boton-oscuro">Reabrir para corregir</button>
    </form>
    <a class="boton" href="factura.php?id=<?php echo $id; ?>">Generar factura</a>
    <?php } else { ?>
    <a class="boton" href="factura.php?id=<?php echo $id; ?>">Ver factura</a>
    <?php } ?>
</div>

<?php include 'includes/pie.php'; ?>