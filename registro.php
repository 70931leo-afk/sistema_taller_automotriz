<?php
include 'includes/conexion.php';
include 'includes/funciones.php';
$titulo = 'Registro de ingreso';

// ---------- Registra cliente + vehículo + entrada + ayudantes en una transacción ----------
function registrar_ingreso($conexion, $d, $ayudantes) {
    $conexion->autocommit(false);   // inicia la transacción

    // 1. CLIENTE: buscarlo por CURP; si no existe, crearlo
    $stmt = $conexion->prepare("SELECT id_cliente FROM clientes WHERE curp = ?");
    $stmt->bind_param("s", $d['curp']);
    $stmt->execute();
    $stmt->bind_result($id_cliente);
    $cliente_existe = $stmt->fetch();
    $stmt->close();

    if (!$cliente_existe) {
        $stmt = $conexion->prepare("INSERT INTO clientes (curp, nombre, apellidos, direccion, telefono) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("sssss", $d['curp'], $d['nombre'], $d['apellidos'], $d['direccion'], $d['telefono']);
        if (!$stmt->execute()) {
            $conexion->rollback();
            $conexion->autocommit(true);
            return array(false, 'No se pudo registrar al cliente.');
        }
        $id_cliente = $conexion->insert_id;   // id que MySQL le asignó
        $stmt->close();
    }

    // 2. VEHÍCULO: buscarlo por placas; si no existe, crearlo
    $stmt = $conexion->prepare("SELECT id_vehiculo, id_cliente FROM vehiculos WHERE placas = ?");
    $stmt->bind_param("s", $d['placas']);
    $stmt->execute();
    $stmt->bind_result($id_vehiculo, $id_dueno);
    $vehiculo_existe = $stmt->fetch();
    $stmt->close();

    if ($vehiculo_existe) {
        if ($id_dueno != $id_cliente) {
            $conexion->rollback();
            $conexion->autocommit(true);
            return array(false, 'Esas placas ya están registradas a nombre de otro cliente.');
        }
    } else {
        $stmt = $conexion->prepare("INSERT INTO vehiculos (id_cliente, placas, modelo, color) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("isss", $id_cliente, $d['placas'], $d['modelo'], $d['color']);
        if (!$stmt->execute()) {
            $conexion->rollback();
            $conexion->autocommit(true);
            return array(false, 'No se pudo registrar el vehículo.');
        }
        $id_vehiculo = $conexion->insert_id;
        $stmt->close();
    }

    // 3. ¿Ya tiene una reparación sin facturar?
    $stmt = $conexion->prepare("SELECT COUNT(*) FROM reparaciones WHERE id_vehiculo = ? AND estado <> 'Facturada'");
    $stmt->bind_param("i", $id_vehiculo);
    $stmt->execute();
    $stmt->bind_result($abiertas);
    $stmt->fetch();
    $stmt->close();
    if ($abiertas > 0) {
        $conexion->rollback();
        $conexion->autocommit(true);
        return array(false, 'Este vehículo ya tiene una reparación en curso.');
    }

    // 4. ENTRADA AL TALLER: fecha y hora las pone MySQL con el reloj de la computadora
    $id_mec = ($d['mecanico'] == '') ? null : (int)$d['mecanico'];
    $estado = ($id_mec === null) ? 'Registrada' : 'En evaluacion';
    $stmt = $conexion->prepare("INSERT INTO reparaciones (id_vehiculo, id_mecanico_responsable, fecha_entrada, hora_entrada, descripcion_danos, estado) VALUES (?, ?, CURDATE(), CURTIME(), ?, ?)");
    $stmt->bind_param("iiss", $id_vehiculo, $id_mec, $d['danos'], $estado);
    if (!$stmt->execute()) {
        $conexion->rollback();
        $conexion->autocommit(true);
        return array(false, 'No se pudo registrar la entrada. Verifica el mecánico elegido.');
    }
    $folio = $conexion->insert_id;
    $stmt->close();

    // 5. AYUDANTES: una fila por cada ayudante elegido
    foreach ($ayudantes as $id_ayudante) {
        $stmt = $conexion->prepare("INSERT INTO reparacion_mecanicos (id_reparacion, id_mecanico) VALUES (?, ?)");
        $stmt->bind_param("ii", $folio, $id_ayudante);
        if (!$stmt->execute()) {
            $conexion->rollback();
            $conexion->autocommit(true);
            return array(false, 'No se pudieron registrar los ayudantes. Verifica los mecánicos elegidos.');
        }
        $stmt->close();
    }

    $conexion->commit();            // todo salió bien: se guarda de verdad
    $conexion->autocommit(true);
    return array(true, $folio);
}

// ---------- Valores iniciales del formulario ----------
$mensaje = '';
$tipo = '';
$d = array('curp' => '', 'nombre' => '', 'apellidos' => '', 'direccion' => '',
           'telefono' => '', 'placas' => '', 'modelo' => '', 'color' => '',
           'danos' => '', 'mecanico' => '');
$ayudantes = array();   // ids de los mecánicos ayudantes elegidos

if (isset($_GET['folio'])) {
    $mensaje = 'Ingreso registrado correctamente. Folio #' . (int)$_GET['folio'] . '.';
    $tipo = 'ok';
}

// ---------- Procesar el formulario ----------
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    foreach ($d as $campo => $valor) {
        $d[$campo] = isset($_POST[$campo]) ? trim($_POST[$campo]) : '';
    }
    $d['curp']   = strtoupper($d['curp']);
    $d['placas'] = strtoupper($d['placas']);

    // Ayudantes: llegan como arreglo (ayudantes[]); los convertimos a enteros sin repetir
    if (isset($_POST['ayudantes']) && is_array($_POST['ayudantes'])) {
        $ayudantes = array_values(array_unique(array_map('intval', $_POST['ayudantes'])));
    }

    if ($d['curp'] == '' || $d['nombre'] == '' || $d['apellidos'] == '' || $d['direccion'] == ''
        || $d['telefono'] == '' || $d['placas'] == '' || $d['modelo'] == '' || $d['color'] == '') {
        $mensaje = 'Completa todos los campos obligatorios.'; $tipo = 'error';
    } elseif (!preg_match('/^[A-Z0-9]{18}$/', $d['curp'])) {
        $mensaje = 'El CURP debe tener exactamente 18 caracteres (letras y números).'; $tipo = 'error';
    } elseif (!preg_match('/^[0-9]{10}$/', $d['telefono'])) {
        $mensaje = 'El teléfono debe tener 10 dígitos.'; $tipo = 'error';
    } elseif (!preg_match('/^[A-Z0-9-]{5,10}$/', $d['placas'])) {
        $mensaje = 'Las placas deben tener entre 5 y 10 caracteres (letras, números o guion).'; $tipo = 'error';
    } elseif (count($ayudantes) > 0 && $d['mecanico'] == '') {
        $mensaje = 'Para agregar ayudantes primero elige al mecánico responsable.'; $tipo = 'error';
    } elseif (in_array((int)$d['mecanico'], $ayudantes)) {
        $mensaje = 'El mecánico responsable no puede ser también su propio ayudante.'; $tipo = 'error';
    } else {
        $resultado = registrar_ingreso($conexion, $d, $ayudantes);
        if ($resultado[0]) {
            header('Location: registro.php?folio=' . $resultado[1]);
            exit;
        }
        $mensaje = $resultado[1]; $tipo = 'error';
    }
}

// ---------- Mecánicos disponibles (para el menú y las casillas) ----------
$lista_mecs = array();
$res = $conexion->query("SELECT id_mecanico, nombre, apellidos FROM mecanicos WHERE activo = 1 ORDER BY nombre");
while ($m = $res->fetch_assoc()) {
    $lista_mecs[] = $m;
}

include 'includes/encabezado.php';
?>

<h1>Registro de ingreso</h1>

<?php if ($mensaje != '') { ?>
    <div class="alerta alerta-<?php echo $tipo; ?>"><?php echo e($mensaje); ?></div>
<?php } ?>

<form class="formulario" method="post" action="registro.php">

    <h2 style="margin-top:0">Datos del cliente</h2>
    <div class="fila">
        <div><label>CURP</label><input type="text" name="curp" maxlength="18" value="<?php echo e($d['curp']); ?>"></div>
        <div><label>Nombre(s)</label><input type="text" name="nombre" maxlength="60" value="<?php echo e($d['nombre']); ?>"></div>
        <div><label>Apellidos</label><input type="text" name="apellidos" maxlength="80" value="<?php echo e($d['apellidos']); ?>"></div>
    </div>
    <div class="fila">
        <div><label>Dirección</label><input type="text" name="direccion" maxlength="150" value="<?php echo e($d['direccion']); ?>"></div>
        <div><label>Teléfono (10 dígitos)</label><input type="text" name="telefono" maxlength="10" value="<?php echo e($d['telefono']); ?>"></div>
    </div>

    <h2>Datos del vehículo</h2>
    <div class="fila">
        <div><label>Placas</label><input type="text" name="placas" maxlength="10" value="<?php echo e($d['placas']); ?>"></div>
        <div><label>Modelo</label><input type="text" name="modelo" maxlength="60" value="<?php echo e($d['modelo']); ?>"></div>
        <div><label>Color</label><input type="text" name="color" maxlength="30" value="<?php echo e($d['color']); ?>"></div>
    </div>
    <div class="fila">
        <div><label>Daños o falla reportada (opcional)</label><input type="text" name="danos" maxlength="255" value="<?php echo e($d['danos']); ?>"></div>
    </div>

    <h2>Mecánicos</h2>
    <div class="fila">
        <div>
            <label>Mecánico responsable (evalúa los daños)</label>
            <select name="mecanico" id="mecanico">
                <option value="">Asignar después</option>
                <?php foreach ($lista_mecs as $m) { ?>
                <option value="<?php echo $m['id_mecanico']; ?>" <?php echo ($d['mecanico'] == $m['id_mecanico']) ? 'selected' : ''; ?>><?php echo e($m['nombre'] . ' ' . $m['apellidos']); ?></option>
                <?php } ?>
            </select>
        </div>
    </div>
    <label>Mecánicos ayudantes (opcional)</label>
    <div class="ayudantes">
        <?php foreach ($lista_mecs as $m) { ?>
        <label class="casilla">
            <input type="checkbox" name="ayudantes[]" class="chk-ayudante" value="<?php echo $m['id_mecanico']; ?>" <?php echo in_array((int)$m['id_mecanico'], $ayudantes) ? 'checked' : ''; ?>>
            <?php echo e($m['nombre'] . ' ' . $m['apellidos']); ?>
        </label>
        <?php } ?>
    </div>
    <p class="nota">Los ayudantes apoyan al responsable en la reparación. Primero elige al responsable.</p>

    <p style="color:var(--apagado); font-size:.85rem; margin-bottom:18px">
        La fecha y hora de entrada se registran automáticamente al guardar.
        Si el CURP ya existe, se usan los datos guardados del cliente.
    </p>
    <button type="submit">Registrar ingreso</button>
</form>

<script>
// Comodidad: el responsable elegido no puede marcarse también como ayudante
var selectResp = document.getElementById('mecanico');
var casillas = document.querySelectorAll('.chk-ayudante');
function actualizarAyudantes() {
    for (var i = 0; i < casillas.length; i++) {
        var esResp = (casillas[i].value === selectResp.value);
        casillas[i].disabled = esResp;
        if (esResp) { casillas[i].checked = false; }
    }
}
selectResp.addEventListener('change', actualizarAyudantes);
actualizarAyudantes();
</script>

<?php include 'includes/pie.php'; ?>