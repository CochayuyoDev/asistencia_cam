<?php
// admin/generar_names_file.php
// Este script es invocado por el administrador para crear el archivo names.txt
// que mapea los IDs de usuario a sus nombres completos.
// Esto es crucial para que el script de reconocimiento facial de Python
// pueda devolver nombres legibles en lugar de solo IDs numéricos.

include("../includes/auth.php");
include("../includes/db.php");

// Solo permitir acceso a administradores
if ($_SESSION['rol'] !== 'Administrador') {
    header("Location: /sistema_asistencia/dashboard.php");
    exit();
}

header('Content-Type: application/json'); // La respuesta será JSON

$response = ['success' => false, 'message' => ''];

// Definir la ruta al archivo names.txt
// Asumiendo que el archivo de nombres debe estar en facial_recognition_backend/
// Si este script está en admin/, ../../ sube dos niveles para llegar a la raíz del proyecto
// y luego entra a facial_recognition_backend/.
$names_file_path = '../../facial_recognition_backend/names.txt'; 

// Obtener todos los usuarios de la base de datos que tienen un rol para el cual queremos mapear rostros
// Esto generalmente incluye Alumnos, y posiblemente Administradores o Profesores si también suben sus fotos.
// Para el reconocimiento facial, los IDs de usuario en la tabla 'Usuarios' son los que se mapean.
$sql = "SELECT u.IdUsuario, u.NombreCompleto FROM Usuarios u WHERE u.RolId IN (SELECT IdRol FROM Roles WHERE NombreRol IN ('Alumno', 'Administrador', 'Profesor')) ORDER BY u.IdUsuario";
$result = $conn->query($sql);

if ($result) {
    $names_content = [];
    while ($row = $result->fetch_assoc()) {
        // Formato: IdUsuario,NombreCompleto
        $names_content[] = $row['IdUsuario'] . "," . $row['NombreCompleto'];
    }

    // Unir las líneas con saltos de línea
    $file_content = implode("\n", $names_content);

    // Guardar el contenido en el archivo names.txt
    try {
        if (file_put_contents($names_file_path, $file_content) !== false) {
            $response['success'] = true;
            $response['message'] = "Archivo names.txt generado exitosamente en: " . $names_file_path;
        } else {
            $response['message'] = "Error: No se pudo escribir en el archivo names.txt. Verifique permisos de escritura en el directorio: " . dirname($names_file_path);
        }
    } catch (Exception $e) {
        $response['message'] = "Error al guardar el archivo names.txt: " . $e->getMessage();
    }
} else {
    $response['message'] = "Error al obtener usuarios de la base de datos: " . $conn->error;
}

$conn->close();
echo json_encode($response);
exit();
?>
