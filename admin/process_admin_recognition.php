<?php
// admin/process_admin_recognition.php
// Este script recibe un fotograma Base64 de la cámara,
// lo guarda temporalmente, lo pasa al script de reconocimiento facial de Python,
// y devuelve el nombre del usuario reconocido (sin registrar asistencia).

ini_set('display_errors', 0); // Desactivar la visualización de errores en producción
ini_set('display_startup_errors', 0);
error_reporting(E_ALL); // Asegura que los errores se registren en el log del servidor

include("../includes/auth.php"); // Para verificar la sesión y rol del usuario
include("../includes/db.php");   // Para la conexión a la base de datos

// Establecer el encabezado para que el navegador sepa que la respuesta es JSON
header('Content-Type: application/json');

// Inicializar la respuesta por defecto (fallida)
$response = ['success' => false, 'message' => ''];

// Asegurarse de que solo los administradores puedan acceder a este script
if ($_SESSION['rol'] !== 'Administrador') {
    $response['message'] = 'Acceso no autorizado. Solo los administradores pueden usar esta función.';
    error_log("Intento de acceso no autorizado a process_admin_recognition.php por rol: " . ($_SESSION['rol'] ?? 'N/A'));
    echo json_encode($response);
    exit();
}

// Verificar que la conexión a la base de datos sea válida
if (!isset($conn) || $conn->connect_error) {
    $response['message'] = 'Error interno del servidor: Fallo la conexión a la base de datos.';
    error_log("Error fatal: \$conn no está definida o la conexión falló en process_admin_recognition.php: " . ($conn->connect_error ?? 'Desconocido'));
    echo json_encode($response);
    exit();
}

// Verificar que la solicitud sea POST y que contenga los datos necesarios
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['image'])) {
    $imageData = $_POST['image'];

    // Ruta para guardar la imagen temporalmente
    $temp_image_dir = '../../uploads/temp_frames/'; // Asume que sistema_asistencia está en htdocs
    $temp_image_path = $temp_image_dir . 'temp_admin_frame.jpg';

    // Asegurarse de que el directorio temporal exista y sea escribible
    if (!is_dir($temp_image_dir)) {
        if (!mkdir($temp_image_dir, 0777, true)) { 
            $response['message'] = 'Error: No se pudo crear el directorio temporal para imágenes. Verifique permisos.';
            error_log("Error al crear directorio temporal: " . $temp_image_dir);
            echo json_encode($response);
            exit();
        }
    }

    // Decodificar la imagen Base64 y guardarla
    $decoded_image = base64_decode($imageData);
    if ($decoded_image === false) {
        $response['message'] = 'Error al decodificar la imagen Base64.';
        error_log("Error al decodificar imagen Base64 en process_admin_recognition.php");
        echo json_encode($response);
        exit();
    }

    if (file_put_contents($temp_image_path, $decoded_image) === false) {
        $response['message'] = 'Error al guardar la imagen temporalmente en el servidor. Verifique permisos de escritura en ' . $temp_image_path;
        error_log("Error al guardar imagen temporal: " . $temp_image_path);
        echo json_encode($response);
        exit();
    }

    // --- Ejecutar el script de reconocimiento facial de Python ---
    // ¡AJUSTA ESTAS RUTAS A LA UBICACIÓN EXACTA DE TUS ARCHIVOS!

    // Ruta absoluta al ejecutable de Python
    $python_executable_path = 'C:/Users/anton/AppData/Local/Programs/Python/Python313/python.exe'; 
    
    // Ruta absoluta al script recognize_face.py
    $python_script = 'C:/xampp/htdocs/facial_recognition_backend/recognize_face.py'; 

    // Ruta absoluta al archivo de modelo entrenado
    $model_path = 'C:/xampp/htdocs/facial_recognition_backend/models/modeloLBPHFace.xml';

    // Construir los argumentos de Python por separado
    $python_args = escapeshellarg($temp_image_path) . " " . 
                   escapeshellarg("DUMMY_PATH") . " " . # Este es el sys.argv[2] que recognize_face.py espera pero no usa.
                   escapeshellarg($model_path);

    // Construir el comando completo.
    // escapeshellcmd() se aplica al comando base, y luego se añaden los argumentos escapados y la redirección.
    $command = escapeshellcmd($python_executable_path . " " . $python_script) . " " . $python_args . " 2>&1"; 

    error_log("Comando Python a ejecutar: " . $command); // Para depuración

    $python_output = shell_exec($command);
    error_log("Salida completa de Python: " . $python_output); // Para depuración

    // Eliminar la imagen temporal después de procesarla
    if (file_exists($temp_image_path)) {
        unlink($temp_image_path);
    }

    // Procesar la salida del script de Python
    $recognized_id = trim($python_output);
    error_log("ID reconocido por Python (trim): " . var_export($recognized_id, true));

    // Si la salida contiene "Recognized_ID:", intentamos extraer el ID real
    if (strpos($recognized_id, 'Recognized_ID:') !== false) {
        $parts = explode('Recognized_ID:', $recognized_id);
        $actual_id_and_status = trim($parts[1] ?? 'Unknown');
        
        if (strpos($actual_id_and_status, 'Unknown') !== false || strpos(strtolower($actual_id_and_status), 'error') !== false) { # También buscar "error" en minúsculas
            $recognized_user_id = null; 
            $response['success'] = true;
            $response['message'] = 'Rostro detectado pero no reconocido en la base de datos.';
            if (strpos(strtolower($actual_id_and_status), 'error') !== false) {
                $response['message'] = 'Error en el reconocimiento: ' . htmlspecialchars($actual_id_and_status);
            }
        } else {
            // Se ha reconocido un ID numérico
            $recognized_user_id = filter_var($actual_id_and_status, FILTER_VALIDATE_INT);
            if ($recognized_user_id === false) {
                $response['message'] = 'ID de usuario reconocido inválido por Python: ' . htmlspecialchars($actual_id_and_status);
                error_log("ID de usuario reconocido inválido: " . $actual_id_and_status);
            }
        }
    } else {
        // La salida de Python no tiene el formato esperado, o es vacía, o un error genérico
        $recognized_user_id = null;
        $response['success'] = true; 
        $response['message'] = 'No se ha reconocido ningún rostro.';
        if (!empty($python_output)) { 
            $response['message'] = 'Salida inesperada del script de reconocimiento: ' . htmlspecialchars($python_output);
        }
    }

    if ($recognized_user_id !== null) {
        // Se ha reconocido un ID, buscar el nombre y rol en la base de datos
        $sql_user_info = "SELECT u.NombreCompleto, r.NombreRol
                              FROM Usuarios u
                              JOIN Roles r ON u.RolId = r.IdRol
                              WHERE u.IdUsuario = ?";
        $stmt_user_info = $conn->prepare($sql_user_info);

        if ($stmt_user_info === false) {
            $response['message'] = 'Error al preparar consulta de información de usuario: ' . $conn->error;
            error_log("Error al preparar SELECT user_info: " . $conn->error);
        } else {
            $stmt_user_info->bind_param("i", $recognized_user_id);
            $stmt_user_info->execute();
            $result_user_info = $stmt_user_info->get_result();

            if ($user_data = $result_user_info->fetch_assoc()) {
                $response['success'] = true;
                $response['recognized_name'] = htmlspecialchars($user_data['NombreCompleto']);
                $response['recognized_role'] = htmlspecialchars($user_data['NombreRol']);
                $response['message'] = 'Rostro reconocido exitosamente.';
            } else {
                $response['success'] = true; 
                $response['message'] = 'Rostro reconocido pero el ID no se encontró en la base de datos: ' . htmlspecialchars($recognized_id);
                error_log("ID reconocido no encontrado en DB: " . $recognized_id);
            }
            $stmt_user_info->close();
        }
    }
} else {
    $response['message'] = 'Solicitud inválida o datos incompletos.';
    error_log("Solicitud inválida en process_admin_recognition.php: " . print_r($_POST, true));
}

// Cerrar la conexión a la base de datos
if (isset($conn) && $conn instanceof mysqli) {
    $conn->close();
}

echo json_encode($response);
exit();
?>
