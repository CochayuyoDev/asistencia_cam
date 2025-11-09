<?php
// upload_face_video.php
include("includes/auth.php");
include("includes/db.php"); // Asegúrate de que db.php esté configurado
include("includes/header.php");
include("includes/sidebar.php");

// Permisos: Solo el Administrador puede subir videos.
if ($_SESSION['rol'] !== 'Administrador') {
    header("Location: dashboard.php"); // Redirige a dashboard si no es administrador
    exit();
}

$message = '';
$message_type = '';

// Definir la ruta donde se guardarán los videos temporalmente
// Esta ruta es relativa al directorio actual de upload_face_video.php (asumiendo que está en la raíz de sistema_asistencia/)
$upload_dir = 'uploads/temp_videos/'; 
// Asegúrate de que este directorio exista y tenga permisos de escritura
if (!is_dir($upload_dir)) {
    if (!mkdir($upload_dir, 0777, true)) { // 0777 para depuración, luego ajusta a algo más seguro como 0755
        $message = "Error: No se pudo crear el directorio de subidas. Verifique permisos.";
        $message_type = "error";
    }
}

// RUTA ABSOLUTA DEL SCRIPT DE PYTHON
// ¡AJUSTA ESTA RUTA A LA UBICACIÓN EXACTA DE TU capturandoRostros.py!
$capturar_rostros_script = 'C:/xampp/htdocs/facial_recognition_backend/capturandoRostros.py'; 

// Manejar la subida del archivo
// Aquí usamos 'video_file' como el nombre del campo del formulario, como en tu código funcional.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['video_file']) && isset($_POST['user_id_for_faces'])) {
    $user_id_for_faces = $_POST['user_id_for_faces'];
    $video_file = $_FILES['video_file']; // Cambiado a 'video_file'
    $max_file_size = 50 * 1024 * 1024; // 50 MB

    if (!is_numeric($user_id_for_faces)) {
        $message = "ID de usuario inválido para la captura de rostros.";
        $message_type = "error";
    } elseif ($video_file['error'] !== UPLOAD_ERR_OK) {
        $message = "Error al subir el archivo: " . $video_file['error'];
        $message_type = "error";
    } elseif ($video_file['size'] > $max_file_size) {
        $message = "El archivo es demasiado grande. El tamaño máximo permitido es 50 MB.";
        $message_type = "error";
    } else {
        $file_extension = pathinfo($video_file['name'], PATHINFO_EXTENSION);
        $allowed_extensions = ['mp4', 'avi', 'mov', 'webm']; // Formatos de video comunes
        if (!in_array(strtolower($file_extension), $allowed_extensions)) {
            $message = "Formato de archivo no permitido. Solo se aceptan MP4, AVI, MOV, WEBM.";
            $message_type = "error";
        } else {
            // Generar un nombre de archivo único para el video subido
            $unique_filename = uniqid('video_upload_', true) . '.' . $file_extension;
            $destination_path = $upload_dir . $unique_filename;

            if (move_uploaded_file($video_file['tmp_name'], $destination_path)) {
                $message = "Video subido exitosamente. Procesando rostros...";
                $message_type = "info";

                // --- Ejecutar el script de Python para capturar rostros ---
                // Se pasa el PATH del video y el USER_ID como argumentos.
                // capturandoRostros.py necesitará adaptarse para recibir estos dos argumentos.
                // 2>&1 redirige la salida de error estándar a la salida estándar,
                // así podemos capturarla con shell_exec.
                $command = "py " . escapeshellarg($capturar_rostros_script) . " " . escapeshellarg($destination_path) . " " . escapeshellarg($user_id_for_faces) . " 2>&1";
                
                // Ejecutar el comando de Python
                $output = shell_exec($command);
                
                // Después de ejecutar el script Python, eliminar el video subido para limpiar
                if (file_exists($destination_path)) {
                    unlink($destination_path);
                }

                if ($output === null) {
                    $message = "Error: El comando Python para capturar rostros no pudo ser ejecutado. Revisa el PATH de Python o los permisos. Salida: <pre>" . htmlspecialchars($output) . "</pre>";
                    $message_type = "error";
                    error_log("Error shell_exec en upload_face_video.php: Comando: " . $command . " | Salida (null)");
                } elseif (strpos($output, "Proceso de captura completado.") !== false && strpos($output, "Rostros capturados exitosamente.") !== false) {
                    $message = "Rostros capturados y guardados exitosamente para el usuario ID " . htmlspecialchars($user_id_for_faces) . ". ¡Ahora, no olvides reentrenar el modelo!";
                    $message_type = "success";
                } else {
                    $message = "Hubo un problema al capturar rostros. Salida del script: <pre>" . htmlspecialchars($output) . "</pre>";
                    $message_type = "warning";
                    error_log("Salida inesperada o error de Python en upload_face_video.php: " . $output);
                }

            } else {
                $message = "Error al mover el archivo subido al directorio temporal.";
                $message_type = "error";
            }
        }
    }
}

// Obtener la lista de usuarios para el selector (solo alumnos y docentes, o todos si lo prefieres)
$usuarios_disponibles = [];
$sql_users = "SELECT u.IdUsuario, u.NombreCompleto, r.NombreRol
              FROM Usuarios u
              JOIN Roles r ON u.RolId = r.IdRol
              WHERE r.NombreRol IN ('Alumno', 'Profesor', 'Administrador') -- Incluye Administrador para que tú puedas subir
              ORDER BY u.NombreCompleto";
$result_users = $conn->query($sql_users);
if ($result_users) {
    while ($row = $result_users->fetch_assoc()) {
        $usuarios_disponibles[] = $row;
    }
} else {
    $message = "Error al cargar usuarios disponibles: " . $conn->error;
    $message_type = "error";
}

?>

<div class="main-content">
    <h2>Subir Video para Reconocimiento Facial</h2>

    <?php if ($message): ?>
        <div class="message <?php echo $message_type; ?>">
            <?php echo $message; ?>
        </div>
    <?php endif; ?>

    <div class="form-container">
        <h3>Capturar Rostros desde Video</h3>
        <p>Sube un video de una persona para que el sistema pueda capturar imágenes de su rostro y añadirlas a la base de datos de reconocimiento.</p>
        <div class="message info">
            <strong>Importante:</strong> Asegúrate de que el rostro sea claramente visible y bien iluminado en el video. El archivo no debe exceder los 50 MB.
        </div>
        
        <form action="upload_face_video.php" method="POST" enctype="multipart/form-data">
            <label for="user_id_for_faces">Selecciona el Usuario al que pertenece este rostro:</label>
            <select id="user_id_for_faces" name="user_id_for_faces" required>
                <option value="">-- Selecciona un Usuario --</option>
                <?php foreach ($usuarios_disponibles as $user): ?>
                    <option value="<?php echo htmlspecialchars($user['IdUsuario']); ?>">
                        <?php echo htmlspecialchars($user['NombreCompleto'] . " (" . $user['NombreRol'] . ")"); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="video_file">Selecciona un archivo de video:</label>
            <input type="file" id="video_file" name="video_file" accept="video/mp4,video/avi,video/mov,video/webm" required>
            
            <div class="form-buttons" style="margin-top: 20px;">
                <button type="submit" class="button button-primary">Subir y Procesar Video</button>
            </div>
        </form>
    </div>

    <div class="anuncios-panel" style="margin-top: 30px;">
        <h4>Nota Importante: Reentrenamiento del Modelo</h4>
        <p>Después de subir y procesar videos para nuevos usuarios o para actualizar rostros existentes, es <strong>crucial reentrenar el modelo de reconocimiento facial</strong> para que el sistema pueda reconocer las nuevas imágenes. Esta acción es realizada generalmente por el administrador. Puedes hacerlo desde la sección de <a href="admin/gestionar_rostros.php">Gestión de Rostros</a>.</p>
    </div>
</div>

<?php
include("includes/footer.php");
$conn->close();
?>
