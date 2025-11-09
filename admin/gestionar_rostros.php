<?php
// admin/gestionar_rostros.php
include("../includes/auth.php");
include("../includes/db.php");
include("../includes/header.php");
include("../includes/sidebar.php");

// Solo permitir acceso a administradores
if ($_SESSION['rol'] !== 'Administrador') {
    header("Location: ../dashboard.php");
    exit();
}

$message = '';
$message_type = '';

// Definir la ruta base donde se guardan los datos de rostros (ABSOLUTA o correctamente RELATIVA)
// Corregido: Desde admin/gestionar_rostros.php, necesitas subir dos niveles para llegar a htdocs/,
// y luego bajar a facial_recognition_backend/Data/.
$base_face_data_path = '../../facial_recognition_backend/Data/';
$models_path = '../../facial_recognition_backend/models/'; // Ajustar también la ruta a models
$entrenar_rf_script = '../../facial_recognition_backend/entrenandoRF.py'; // Ajustar también la ruta al script de entrenamiento

// --- Función para eliminar un directorio y su contenido (recursivo) ---
function deleteDir($dir) {
    if (!file_exists($dir)) {
        return true;
    }
    if (!is_dir($dir)) {
        return unlink($dir);
    }
    foreach (scandir($dir) as $item) {
        if ($item == '.' || $item == '..') {
            continue;
        }
        if (!deleteDir($dir . DIRECTORY_SEPARATOR . $item)) {
            return false;
        }
    }
    return rmdir($dir);
}


// --- Manejar acciones POST (Eliminar Rostros, Reentrenar Modelo) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        $action = $_POST['action'];

        if ($action === 'delete_faces') {
            $user_id_to_delete = $_POST['user_id'] ?? null;
            if (is_numeric($user_id_to_delete)) {
                $user_face_folder = $base_face_data_path . $user_id_to_delete;
                if (file_exists($user_face_folder) && is_dir($user_face_folder)) {
                    if (deleteDir($user_face_folder)) {
                        $message = "Rostros del usuario " . htmlspecialchars($user_id_to_delete) . " eliminados exitosamente. Recuerda reentrenar el modelo.";
                        $message_type = "success";
                    } else {
                        $message = "Error al eliminar rostros del usuario " . htmlspecialchars($user_id_to_delete) . ". Revisa permisos.";
                        $message_type = "error";
                    }
                } else {
                    $message = "La carpeta de rostros para el usuario " . htmlspecialchars($user_id_to_delete) . " no existe.";
                    $message_type = "info";
                }
            } else {
                $message = "ID de usuario inválido para eliminar rostros.";
                $message_type = "error";
            }
        } elseif ($action === 'retrain_model') {
            // Ejecutar el script de entrenamiento de Python en segundo plano
            $command = "py " . escapeshellarg($entrenar_rf_script) . " 2>&1";
            $output = shell_exec($command);

            if ($output === null) {
                $message = "Error: El comando Python para reentrenar no pudo ser ejecutado. Revisa el PATH de Python o permisos. Salida: <pre>" . htmlspecialchars($output) . "</pre>";
                $message_type = "error";
                error_log("Error shell_exec en gestionar_rostros.php (reentrenar): Comando: " . $command . " | Salida (null)");
            } elseif (strpos($output, "Proceso de entrenamiento completado.") !== false) {
                $message = "Modelo de reconocimiento facial reentrenado exitosamente.";
                $message_type = "success";
            } else {
                $message = "Hubo un problema al reentrenar el modelo. Salida del script: <pre>" . htmlspecialchars($output) . "</pre>";
                $message_type = "warning";
                error_log("Salida inesperada de Python en gestionar_rostros.php (reentrenar): " . $output);
            }
        }
    }
}

// --- Obtener todos los usuarios del sistema ---
$usuarios = [];
$sql_usuarios = "SELECT u.IdUsuario, u.NombreCompleto, r.NombreRol
                  FROM Usuarios u
                  JOIN Roles r ON u.RolId = r.IdRol
                  ORDER BY u.NombreCompleto";
$result_usuarios = $conn->query($sql_usuarios);
if ($result_usuarios) {
    while ($row = $result_usuarios->fetch_assoc()) {
        $usuarios[] = $row;
    }
} else {
    $message .= "<div class='message error'>Error al cargar usuarios: " . $conn->error . "</div>";
}

// --- Obtener los rostros para un usuario específico (para mostrar miniaturas) ---
$selected_user_id_for_display = $_GET['view_user_id'] ?? null;
$user_faces_to_display = [];
$selected_user_name = '';

if ($selected_user_id_for_display && is_numeric($selected_user_id_for_display)) {
    // Buscar el nombre completo del usuario seleccionado
    $stmt_user_name = $conn->prepare("SELECT NombreCompleto FROM Usuarios WHERE IdUsuario = ?");
    $stmt_user_name->bind_param("i", $selected_user_id_for_display);
    $stmt_user_name->execute();
    $result_user_name = $stmt_user_name->get_result();
    if ($row_user_name = $result_user_name->fetch_assoc()) {
        $selected_user_name = $row_user_name['NombreCompleto'];
    }
    $stmt_user_name->close();

    $user_face_folder = $base_face_data_path . $selected_user_id_for_display;
    
    // Las líneas de depuración se han eliminado aquí.
    // Comprueba si la carpeta existe y su contenido si es necesario depurar en el futuro.

    if (file_exists($user_face_folder) && is_dir($user_face_folder)) {
        $files = scandir($user_face_folder);
        foreach ($files as $file) {
            if ($file != '.' && $file != '..' && (preg_match('/\.(jpg|jpeg|png|gif)$/i', $file))) {
                // Generar la URL para el script proxy get_face_image.php
                $user_faces_to_display[] = '../get_face_image.php?user_id=' . htmlspecialchars($selected_user_id_for_display) . '&filename=' . urlencode($file);
            }
        }
    }
}

?>

<div class="main-content">
    <h2>Gestión de Rostros para Reconocimiento Facial</h2>

    <?php if ($message): ?>
        <div class="message <?php echo $message_type; ?>">
            <?php echo $message; ?>
        </div>
    <?php endif; ?>

    <div class="anuncios-panel text-center">
        <h4>Reentrenar Modelo de Reconocimiento Facial</h4>
        <p>Después de agregar o eliminar rostros, es <strong>IMPRESCINDIBLE</strong> reentrenar el modelo para que los cambios surtan efecto en el sistema de reconocimiento.</p>
        <form action="gestionar_rostros.php" method="POST" onsubmit="return confirm('¿Está seguro de reentrenar el modelo? Esto puede tardar unos minutos y bloqueará la interfaz de reconocimiento temporalmente.');">
            <input type="hidden" name="action" value="retrain_model">
            <button type="submit" class="button button-primary">Reentrenar Modelo Ahora</button>
        </form>
    </div>

    <div class="anuncios-panel text-center" style="margin-top: 20px;">
        <h4>Generar Archivo de Nombres (names.txt)</h4>
        <p>Este archivo es utilizado por el script de reconocimiento facial para asociar los IDs de usuario con sus nombres completos. Es vital generarlo después de añadir o modificar usuarios.</p>
        <button type="button" id="generateNamesFileBtn" class="button button-info">Generar names.txt</button>
        <div id="namesFileStatus" class="status-message" style="margin-top: 10px;"></div>
    </div>


    <h3>Usuarios con Rostros</h3>
    <table class="data-table">
        <thead>
            <tr>
                <th>ID</th>
                <th>Nombre Completo</th>
                <th>Rol</th>
                <th>¿Rostros Capturados?</th>
                <th>Acciones</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($usuarios as $usuario): 
                // La ruta para verificar la existencia debe ser la correcta
                $user_folder_check = $base_face_data_path . $usuario['IdUsuario'];
                $has_faces = file_exists($user_folder_check) && count(array_diff(scandir($user_folder_check), array('.', '..'))) > 0;
            ?>
                <tr>
                    <td><?php echo htmlspecialchars($usuario['IdUsuario']); ?></td>
                    <td><?php echo htmlspecialchars($usuario['NombreCompleto']); ?></td>
                    <td><?php echo htmlspecialchars($usuario['NombreRol']); ?></td>
                    <td>
                        <?php if ($has_faces): ?>
                            <span class="text-success">Sí</span>
                        <?php else: ?>
                            <span class="text-error">No</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($has_faces): ?>
                            <a href="gestionar_rostros.php?view_user_id=<?php echo htmlspecialchars($usuario['IdUsuario']); ?>" class="button button-info button-small">Ver Rostros</a>
                            <form action="gestionar_rostros.php" method="POST" class="form-inline-display" onsubmit="return confirm('¿Está seguro de ELIMINAR TODOS LOS ROSTROS de <?php echo htmlspecialchars($usuario['NombreCompleto']); ?>? Esto es irreversible y requerirá reentrenar el modelo.');">
                                <input type="hidden" name="action" value="delete_faces">
                                <input type="hidden" name="user_id" value="<?php echo htmlspecialchars($usuario['IdUsuario']); ?>">
                                <button type="submit" class="button button-delete button-small">Eliminar Rostros</button>
                            </form>
                        <?php else: ?>
                            N/A (No hay rostros)
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <?php if (!empty($user_faces_to_display)): ?>
        <div class="anuncios-panel mt-30">
            <h4>Rostros Capturados para: <?php echo htmlspecialchars($selected_user_name); ?> (ID: <?php echo htmlspecialchars($selected_user_id_for_display); ?>)</h4>
            <div class="face-thumbnails-container">
                <?php foreach ($user_faces_to_display as $face_url): ?>
                    <img src="<?php echo htmlspecialchars($face_url); ?>" alt="Rostro" class="face-thumbnail">
                <?php endforeach; ?>
            </div>
            <a href="gestionar_rostros.php" class="button button-secondary mt-20">Volver a la Lista de Usuarios</a>
        </div>
    <?php elseif ($selected_user_id_for_display): ?>
        <div class="message info mt-30">
            No se encontraron rostros capturados para el usuario ID: <?php echo htmlspecialchars($selected_user_id_for_display); ?>.
        </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const generateNamesFileBtn = document.getElementById('generateNamesFileBtn');
    const namesFileStatus = document.getElementById('namesFileStatus');

    if (generateNamesFileBtn) {
        generateNamesFileBtn.addEventListener('click', async function() {
            namesFileStatus.textContent = 'Generando names.txt...';
            namesFileStatus.className = 'status-message info'; // Clase para estilo de carga

            try {
                const response = await fetch('generar_names_file.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded'
                    },
                    body: 'action=generate' // Puedes enviar cualquier dato POST si lo necesitas para el script PHP
                });
                const data = await response.json();

                if (data.success) {
                    namesFileStatus.textContent = data.message;
                    namesFileStatus.className = 'status-message success';
                } else {
                    namesFileStatus.textContent = 'Error: ' + data.message;
                    namesFileStatus.className = 'status-message error';
                }
            } catch (error) {
                console.error('Error al generar names.txt:', error);
                namesFileStatus.textContent = 'Error de conexión o del servidor al generar names.txt.';
                namesFileStatus.className = 'status-message error';
            }
        });
    }
});
</script>

<?php
include("../includes/footer.php");
$conn->close();
?>
