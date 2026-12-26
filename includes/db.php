<?php
// Configuración de la base de datos
$servername = getenv('DB_HOST') ?: 'localhost';
$username = getenv('DB_USER') ?: 'root';
$password = getenv('DB_PASSWORD') ?: '';
$dbname = getenv('DB_NAME') ?: 'sistema_asistencia';
$port = (int) (getenv('DB_PORT') ?: 3306); 

// Crear conexión

$conn = new mysqli($servername, $username, $password, $dbname, $port);

// Verificar la conexión
if ($conn->connect_error) {
    // Si hay un error, detener la ejecución y mostrar el mensaje de error
    die("Error de conexión a la base de datos: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");

?>
