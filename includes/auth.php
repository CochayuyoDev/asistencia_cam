<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    // Redirige a index.php si no hay sesión
    header("Location: /sistema_asistencia/index.php"); // Asegúrate de la ruta correcta
    exit();
}
?>
