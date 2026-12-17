<?php
// Escapa texto para mostrarlo seguro en HTML (evita código inyectado)
function e($texto) {
    return htmlspecialchars($texto, ENT_QUOTES, 'UTF-8');
}

// Da formato de pesos: 1229.6 -> $1,229.60 MXN
function pesos($monto) {
    return '$' . number_format($monto, 2) . ' MXN';
}

// Ejecuta una consulta que devuelve UN solo valor (por ejemplo un COUNT)
function un_valor($conexion, $sql) {
    $resultado = $conexion->query($sql);
    $fila = $resultado->fetch_row();
    return $fila[0];
}
?>