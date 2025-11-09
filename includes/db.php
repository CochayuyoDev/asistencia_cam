<?php
// Configuración de la base de datos
$servername = "localhost";
$username = "root";
$password = "02052006";
$dbname = "sis_ejemplo";
$port = 3307; 

// Crear conexión

$conn = new mysqli($servername, $username, $password, $dbname, $port);

// Verificar la conexión
if ($conn->connect_error) {
    // Si hay un error, detener la ejecución y mostrar el mensaje de error
    die("Error de conexión a la base de datos: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");

?>
