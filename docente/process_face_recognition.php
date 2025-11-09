<?php
// docente/process_face_recognition.php
// Este script recibe un fotograma de la cámara, lo procesa con el modelo de reconocimiento facial
// y registra la asistencia si se identifica a un alumno en el curso correcto.

// Desactivar la visualización de errores en producción para evitar fugas de información sensible
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL); // Asegura que los errores se registren en los logs del servidor

include("../includes/db.php"); // Conexión a la base de datos
include("../includes/auth.php"); // Para verificar la sesión del docente y obtener el usuario_id

header('Content-Type: application/json'); // La respuesta será en formato JSON

$response = ['success' => false, 'message' => 'Error desconocido.', 'recognized_user_id' => null, 'recognized_user_name' => null];

// Verificar que la conexión a la base de datos sea válida
if (!isset($conn) || $conn->connect_error) {
    $response['message'] = 'Error interno del servidor: Fallo la conexión a la base de datos.';
    error_log("Error fatal: \$conn no está definida o la conexión falló en process_face_recognition.php: " . ($conn->connect_error ?? 'Desconocido'));
    echo json_encode($response);
    exit();
}

// Solo permitir acceso a profesores para esta función
if ($_SESSION['rol'] !== 'Profesor') {
    $response['message'] = 'Acceso no autorizado. Solo los profesores pueden usar esta función.';
    echo json_encode($response);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $imageData = $_POST['image'] ?? '';
    $cursoId = filter_var($_POST['curso_id'] ?? null, FILTER_VALIDATE_INT);
    // Nota: $docente_id aquí es el ID de Usuario (Usuarios.IdUsuario), no el IdDocente de la tabla Docentes
    $docenteUsuarioId = $_SESSION['usuario_id'];
    $fechaAsistencia = $_POST['fecha_asistencia'] ?? date('Y-m-d'); // Usar la fecha enviada o la actual
    $horaAsistencia = $_POST['hora_asistencia'] ?? date('H:i:s'); // Usar la hora enviada o la actual

    if (empty($imageData) || $cursoId === false || $cursoId === null) {
        $response['message'] = 'Datos insuficientes (imagen o ID de curso no proporcionado).';
        error_log("Datos insuficientes en process_face_recognition.php: " . print_r($_POST, true));
        echo json_encode($response);
        exit();
    }

    // Decodificar la imagen base64
    // Asegurarse de que el prefijo 'data:image/jpeg;base64,' o 'data:image/png;base64,' sea eliminado
    $imageData = preg_replace('/^data:image\/(png|jpeg);base64,/', '', $imageData);
    $imageData = str_replace(' ', '+', $imageData);
    $decodedImage = base64_decode($imageData);

    if ($decodedImage === false) {
        $response['message'] = 'Error al decodificar la imagen base64.';
        error_log("Error al decodificar imagen base64 en process_face_recognition.php.");
        echo json_encode($response);
        exit();
    }

    // Rutas del proyecto PHP (sistema_asistencia)
    $sistemaAsistenciaRoot = realpath(dirname(__FILE__) . '/..'); // C:/xampp/htdocs/sistema_asistencia

    // Directorio para guardar imágenes temporales dentro de sistema_asistencia
    $tempImagesDir = $sistemaAsistenciaRoot . '/temp_images';

    // Verificar si el directorio existe, si no, intentar crearlo
    if (!file_exists($tempImagesDir)) {
        if (!mkdir($tempImagesDir, 0755, true)) { // Permisos 0755: lectura/escritura/ejecución para propietario, lectura/ejecución para grupo y otros
            $response['message'] = 'Error: No se pudo crear el directorio de imágenes temporales. Verifique permisos del servidor.';
            error_log("Error al crear directorio de imágenes temporales: " . $tempImagesDir . " - " . (error_get_last()['message'] ?? 'Desconocido'));
            echo json_encode($response);
            exit();
        }
    }

    // Guardar la imagen temporalmente
    $tempImagePath = $tempImagesDir . '/' . uniqid() . '.jpg';
    if (!file_put_contents($tempImagePath, $decodedImage)) {
        $response['message'] = 'Error al guardar la imagen temporal. Verifique los permisos de escritura en la carpeta: ' . $tempImagesDir;
        error_log("Error al guardar imagen temporal en: " . $tempImagePath . " - Error: " . (error_get_last()['message'] ?? 'Desconocido') . " Permisos esperados para la carpeta: 0755 o superior.");
        echo json_encode($response);
        exit();
    }

    // --- Configuración de rutas para el backend de Python ---
    // AJUSTA ESTAS RUTAS PARA QUE COINCIDAN CON TU INSTALACIÓN DE PYTHON Y LA CARPETA 'facial_recognition_backend'
    // Ejemplo:
    // $python_executable_path = 'C:/Users/anton/AppData/Local/Programs/Python/Python313/python.exe';
    // $facial_recognition_backend_root = 'C:/xampp/htdocs/facial_recognition_backend';

    // *** DEBES CONFIGURAR ESTAS VARIABLES CON LAS RUTAS ABSOLUTAS CORRECTAS EN TU SERVIDOR ***
    $python_executable_path = 'C:/Users/anton/AppData/Local/Programs/Python/Python313/python.exe'; // Usa la ruta absoluta que el log sugiere para tu caso
    $facial_recognition_backend_root = realpath(dirname(__FILE__) . '/../../facial_recognition_backend'); // Ruta relativa a 'facial_recognition_backend' desde 'docente'

    // Rutas completas a los archivos del backend de Python
    $recognize_face_script = $facial_recognition_backend_root . '/recognize_face.py';
    $data_path = $facial_recognition_backend_root . '/Data'; // Ruta a tu carpeta Data
    $model_path = $facial_recognition_backend_root . '/models/modeloLBPHFace.xml'; // Asegúrate de que este modelo exista
    // Eliminado: $names_map_file = $facial_recognition_backend_root . '/names.txt'; // Archivo de mapeo de nombres

    // Verificar si los archivos de Python existen
    if (!file_exists($recognize_face_script)) {
        $response['message'] = "Error: Script de Python no encontrado en: " . htmlspecialchars($recognize_face_script);
        error_log($response['message']);
        unlink($tempImagePath); echo json_encode($response); exit();
    }
    if (!file_exists($model_path)) {
        $response['message'] = "Error: Modelo de reconocimiento facial no encontrado en: " . htmlspecialchars($model_path);
        error_log($response['message']);
        unlink($tempImagePath); echo json_encode($response); exit();
    }
    // Eliminado: if (!file_exists($names_map_file)) { ... }

    // Comando para ejecutar el script de Python
    // Se pasan 3 argumentos al script Python: <ruta_imagen> <ruta_datos_rostros> <ruta_modelo>
    // Se usa 2>&1 para redirigir stderr a stdout y capturar errores de Python en $output
    $command = escapeshellcmd($python_executable_path) . ' ' .
               escapeshellarg($recognize_face_script) . ' ' .
               escapeshellarg($tempImagePath) . ' ' .
               escapeshellarg($data_path) . ' ' . // data_path es el sys.argv[2], aunque recognize_face.py no lo use directamente.
               escapeshellarg($model_path) .
               ' 2>&1'; // Se eliminó el names_map_file de aquí

    error_log("Ejecutando comando Python: " . $command); // Log del comando para depuración

    // Ejecutar el script de Python y capturar la salida
    $output = shell_exec($command);
    error_log("Salida de Python (raw): " . ($output ? $output : "Vacío/Error al ejecutar.")); // Log de la salida de Python

    // Eliminar la imagen temporal
    if (file_exists($tempImagePath)) {
        unlink($tempImagePath);
    }

    // Si la salida está vacía, es un problema con la ejecución de Python (ruta, permisos, etc.)
    if (empty($output)) {
        $response['message'] = 'No se recibió respuesta del script de reconocimiento facial. Posible error de ruta de Python o del script.';
        error_log("Error: Salida de shell_exec vacía. Comando: " . $command);
        echo json_encode($response);
        exit();
    }

    // Parsear la salida del script de Python
    // Se modificó la expresión regular para que la parte del nombre sea opcional.
    $matches = [];
    if (preg_match('/Recognized_ID:(\S+)(?: - Name:(.+))?/', $output, $matches)) {
        $recognizedId = trim($matches[1]);
        // Si el nombre no está presente en la salida de Python, $matches[2] no existirá o será vacío
        $recognizedNameFromPython = trim($matches[2] ?? '');
        error_log("Parsed Python Output -> ID: " . $recognizedId . ", Name from Python: " . $recognizedNameFromPython); // Log de la salida parseada

        if ($recognizedId === 'Unknown') {
            // Si Python reporta "Unknown", el mensaje de error del frontend debe ser claro.
            // Se usa $recognizedNameFromPython para capturar la razón del "Unknown" (ej. "No se detectaron rostros").
            $response['message'] = 'Rostro no reconocido: ' . (empty($recognizedNameFromPython) ? 'Desconocido o confianza baja.' : htmlspecialchars($recognizedNameFromPython));
            echo json_encode($response);
            exit();
        }

        // --- Paso 1: Obtener el IdAlumno y NombreCompleto del Usuario reconocido desde la DB ---
        // El ID reconocido por Python es el UsuarioId (de la tabla Usuarios)
        $alumnoId = null;
        $recognizedName = ''; // Nombre que se usará en la respuesta y en la DB

        $stmt_get_user_info = $conn->prepare("SELECT a.IdAlumno, u.NombreCompleto FROM Alumnos a JOIN Usuarios u ON a.UsuarioId = u.IdUsuario WHERE u.IdUsuario = ?");
        if ($stmt_get_user_info === false) {
            $response['message'] = 'Error al preparar consulta de información de usuario/alumno: ' . $conn->error;
            error_log("Error al preparar SELECT Alumno/Usuario info: " . $conn->error);
            echo json_encode($response);
            exit();
        }
        $stmt_get_user_info->bind_param("i", $recognizedId);
        $stmt_get_user_info->execute();
        $result_get_user_info = $stmt_get_user_info->get_result();
        if ($row_user_info = $result_get_user_info->fetch_assoc()) {
            $alumnoId = $row_user_info['IdAlumno'];
            $recognizedName = $row_user_info['NombreCompleto'];
        }
        $stmt_get_user_info->close();

        if (!$alumnoId) {
            $response['message'] = 'Usuario reconocido no es un alumno registrado en el sistema o su ID no existe. (ID de usuario reconocido: ' . htmlspecialchars($recognizedId) . ')';
            error_log("Usuario reconocido (ID: " . $recognizedId . ") no es un alumno o no encontrado en DB.");
            echo json_encode($response);
            exit();
        }

        // --- Paso 2: Verificar si el alumno pertenece al curso seleccionado ---
        $stmt_check_matricula = $conn->prepare("SELECT COUNT(*) FROM Matriculas mt JOIN Cursos c ON mt.GrupoId = c.GrupoId WHERE mt.AlumnoId = ? AND c.IdCurso = ?");
        if ($stmt_check_matricula === false) {
            $response['message'] = 'Error al preparar verificación de matrícula: ' . $conn->error;
            error_log("Error al preparar SELECT Matriculas: " . $conn->error);
            echo json_encode($response);
            exit();
        }
        $stmt_check_matricula->bind_param("ii", $alumnoId, $cursoId);
        $stmt_check_matricula->execute();
        $result_check_matricula = $stmt_check_matricula->get_result();
        $row_matricula = $result_check_matricula->fetch_row();
        $is_enrolled_in_course = $row_matricula[0] > 0;
        $stmt_check_matricula->close();

        if (!$is_enrolled_in_course) {
            $response['message'] = "El alumno '{$recognizedName}' no está matriculado en el curso seleccionado. (ID de curso: " . htmlspecialchars($cursoId) . ")";
            echo json_encode($response);
            exit();
        }

        // --- Paso 3: Registrar/Actualizar asistencia ---
        // Verificar si ya hay un registro para este alumno, curso y fecha
        $sql_check_attendance = "SELECT IdAsistencia FROM Asistencias WHERE AlumnoId = ? AND CursoId = ? AND Fecha = ?";
        $stmt_check_attendance = $conn->prepare($sql_check_attendance);
        if ($stmt_check_attendance === false) {
            $response['message'] = 'Error al preparar verificación de asistencia existente: ' . $conn->error;
            error_log("Error al preparar SELECT Asistencias (existente): " . $conn->error);
            echo json_encode($response);
            exit();
        }
        $stmt_check_attendance->bind_param("iis", $alumnoId, $cursoId, $fechaAsistencia);
        $stmt_check_attendance->execute();
        $result_check_attendance = $stmt_check_attendance->get_result();
        $existing_attendance = $result_check_attendance->fetch_assoc();
        $stmt_check_attendance->close();

        if ($existing_attendance) {
            // Actualizar registro existente (marcar como presente, facial, quitar justificada)
            $sql_update_attendance = "UPDATE Asistencias SET Presente = TRUE, Justificada = FALSE, MetodoRegistro = 'facial', HoraRegistro = ? WHERE IdAsistencia = ?";
            $stmt_update_attendance = $conn->prepare($sql_update_attendance);
            if ($stmt_update_attendance === false) {
                $response['message'] = 'Error al preparar actualización de asistencia: ' . $conn->error;
                error_log("Error al preparar UPDATE Asistencias: " . $conn->error);
                echo json_encode($response);
                exit();
            }
            $stmt_update_attendance->bind_param("si", $horaAsistencia, $existing_attendance['IdAsistencia']);
            if ($stmt_update_attendance->execute()) {
                $response['success'] = true;
                $response['message'] = "Asistencia actualizada para {$recognizedName} (Presente).";
                $response['recognized_user_id'] = $recognizedId;
                $response['recognized_user_name'] = $recognizedName;
            } else {
                $response['message'] = "Error al actualizar asistencia para {$recognizedName}: " . $stmt_update_attendance->error;
                error_log("Error al ejecutar UPDATE Asistencias: " . $stmt_update_attendance->error);
            }
            $stmt_update_attendance->close();
        } else {
            // Insertar nuevo registro de asistencia
            $sql_insert_attendance = "INSERT INTO Asistencias (AlumnoId, CursoId, Fecha, HoraRegistro, Presente, Justificada, MetodoRegistro) VALUES (?, ?, ?, ?, TRUE, FALSE, 'facial')";
            $stmt_insert_attendance = $conn->prepare($sql_insert_attendance);
            if ($stmt_insert_attendance === false) {
                $response['message'] = 'Error al preparar inserción de asistencia: ' . $conn->error;
                error_log("Error al preparar INSERT Asistencias: " . $conn->error);
                echo json_encode($response);
                exit();
            }
            $stmt_insert_attendance->bind_param("iiss", $alumnoId, $cursoId, $fechaAsistencia, $horaAsistencia);
            if ($stmt_insert_attendance->execute()) {
                $response['success'] = true;
                $response['message'] = "Asistencia registrada para {$recognizedName} (Presente).";
                $response['recognized_user_id'] = $recognizedId;
                $response['recognized_user_name'] = $recognizedName;
            } else {
                $response['message'] = "Error al registrar asistencia para {$recognizedName}: " . $stmt_insert_attendance->error;
                error_log("Error al ejecutar INSERT Asistencias: " . $stmt_insert_attendance->error);
            }
            $stmt_insert_attendance->close();
        }

    } else {
        // Esto captura cualquier otra salida inesperada de Python que no coincida con el patrón.
        $response['message'] = 'Respuesta inesperada del reconocimiento facial. Revise los logs del servidor.';
        error_log("Salida de Python no parseable: " . $output);
    }

} else {
    $response['message'] = 'Método de solicitud no permitido.';
}

// Cierra la conexión a la base de datos
if (isset($conn) && $conn instanceof mysqli) {
    $conn->close();
}

echo json_encode($response);
exit();
?>
