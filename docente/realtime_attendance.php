<?php
// docente/realtime_attendance.php
include("../includes/auth.php");
include("../includes/db.php");
include("../includes/header.php");
include("../includes/sidebar.php");

// Solo permitir acceso a profesores
if ($_SESSION['rol'] !== 'Profesor') {
    header("Location: /sistema_asistencia/dashboard.php");
    exit();
}

$docente_usuario_id = $_SESSION['usuario_id']; // ID del usuario docente logueado
$message = '';
$message_type = '';

// Obtener el ID del Docente a partir del UsuarioId
$stmt_docente_id = $conn->prepare("SELECT IdDocente FROM Docentes WHERE UsuarioId = ?");
if ($stmt_docente_id === false) {
    echo '<div class="main-content"><div class="message error">Error al preparar la consulta de ID de docente: ' . $conn->error . '</div></div>';
    include("../includes/footer.php");
    $conn->close();
    exit();
}
$stmt_docente_id->bind_param("i", $docente_usuario_id);
$stmt_docente_id->execute();
$result_docente_id = $stmt_docente_id->get_result();
$docente_data = $result_docente_id->fetch_assoc();
$id_docente = $docente_data['IdDocente'] ?? null;
$stmt_docente_id->close();

if (!$id_docente) {
    echo '<div class="main-content"><div class="message error">Error: No se encontró el ID del docente para su usuario.</div></div>';
    include("../includes/footer.php");
    $conn->close();
    exit();
}

// Obtener las clases/cursos asignados al docente actual para el selector
$clases_asignadas = [];
$sql_clases = "SELECT
    c.IdCurso,
    m.NombreMateria,
    g.NombreGrupo,
    c.DiaSemana,
    c.HoraInicio,
    c.HoraFin
FROM Cursos c
JOIN Materias m ON c.MateriaId = m.IdMateria
JOIN Grupos g ON c.GrupoId = g.IdGrupo
WHERE c.DocenteId = ?
ORDER BY m.NombreMateria, g.NombreGrupo, c.DiaSemana, c.HoraInicio";

$stmt_clases = $conn->prepare($sql_clases);
if ($stmt_clases === false) {
    $message = "<div class='message error'>Error al preparar la consulta de clases asignadas: " . $conn->error . "</div>";
    $message_type = "error";
} else {
    $stmt_clases->bind_param("i", $id_docente);
    $stmt_clases->execute();
    $result_clases = $stmt_clases->get_result();
    while ($row = $result_clases->fetch_assoc()) {
        $clases_asignadas[] = $row;
    }
    $stmt_clases->close();
}

?>

<div class="main-content">
    <h2>Asistencia por Reconocimiento Facial</h2>

    <?php if ($message): ?>
        <div class="message <?php echo $message_type; ?>">
            <?php echo $message; ?>
        </div>
    <?php endif; ?>

    <div class="form-container">
        <h3>Configuración de Asistencia</h3>
        <label for="curso_id">Seleccionar Curso:</label>
        <select id="curso_id" name="curso_id" required class="full-width-select">
            <option value="">-- Seleccione un curso --</option>
            <?php foreach ($clases_asignadas as $clase): ?>
                <option value="<?php echo htmlspecialchars($clase['IdCurso']); ?>"
                        data-docente-id="<?php echo htmlspecialchars($docente_usuario_id); ?>">
                    <?php echo htmlspecialchars($clase['NombreMateria'] . " - " . $clase['NombreGrupo'] . " (" . substr($clase['HoraInicio'], 0, 5) . "-" . substr($clase['HoraFin'], 0, 5) . ")"); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <p class="small-text">Selecciona el curso para el cual tomarás asistencia.</p>
    </div>

    <div class="anuncios-panel" style="margin-top: 20px;">
        <h3>Cámara en Vivo</h3>
        <div class="camera-controls">
            <button id="startButton" class="button button-primary">Iniciar Cámara</button>
            <button id="stopButton" class="button button-secondary" disabled>Detener Cámara</button>
            <button id="toggleRecognition" class="button button-info" disabled>Iniciar Reconocimiento</button>
        </div>
        <div class="camera-feed-area">
            <video id="videoFeed" autoplay playsinline class="video-preview"></video>
            <canvas id="canvas" style="display:none;"></canvas>
            <div id="recognitionStatus" class="status-message">Estado: Inactivo</div>
            <div id="recognitionResult" class="recognition-result"></div>
        </div>
    </div>

    <div class="anuncios-panel" style="margin-top: 20px;">
        <h3>Alumnos Reconocidos en la Sesión</h3>
        <p class="small-text">Los alumnos reconocidos durante esta sesión de asistencia se mostrarán aquí. Los duplicados no se añadirán.</p>
        <table class="data-table" id="recognizedStudentsTable">
            <thead>
                <tr>
                    <th>Hora</th>
                    <th>Alumno</th>
                    <th>Estado Asistencia</th>
                </tr>
            </thead>
            <tbody>
                <!-- Recognized students will be appended here -->
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const videoFeed = document.getElementById('videoFeed');
    const canvas = document.getElementById('canvas');
    const context = canvas.getContext('2d');
    const startButton = document.getElementById('startButton');
    const stopButton = document.getElementById('stopButton');
    const toggleRecognitionButton = document.getElementById('toggleRecognition');
    const recognitionStatus = document.getElementById('recognitionStatus');
    const recognitionResult = document.getElementById('recognitionResult');
    const cursoSelect = document.getElementById('curso_id');
    const recognizedStudentsTableBody = document.getElementById('recognizedStudentsTable').querySelector('tbody');

    let stream = null;
    let recognitionInterval = null;
    let isRecognizing = false;
    let recognizedStudents = new Set(); // To store unique recognized student IDs in this session

    // Dimensiones del canvas para capturar la imagen
    const captureWidth = 640;
    const captureHeight = 480;

    canvas.width = captureWidth;
    canvas.height = captureHeight;

    // Función para mostrar mensajes personalizados (reutilizada de otros archivos, pero con mejoras locales)
    function showAlert(title, message, type) {
        const mainContent = document.querySelector('.main-content');
        let alertDiv = document.getElementById('customAlertDialog');
        if (!alertDiv) {
            alertDiv = document.createElement('div');
            alertDiv.id = 'customAlertDialog';
            alertDiv.style.cssText = `
                position: fixed; top: 20%; left: 50%; transform: translate(-50%, -50%);
                background-color: white; padding: 20px; border-radius: 8px; box-shadow: 0 4px 10px rgba(0,0,0,0.2);
                z-index: 1000; max-width: 400px; text-align: center;
                border: 1px solid;
            `;
            mainContent.prepend(alertDiv);
        }

        alertDiv.innerHTML = `<h4>${htmlspecialchars(title)}</h4><p>${htmlspecialchars(message)}</p><button class="button button-secondary" style="margin-top: 15px;">Cerrar</button>`;
        alertDiv.querySelector('button').onclick = () => alertDiv.style.display = 'none';

        // Apply type-specific styles
        if (type === 'error') {
            alertDiv.style.borderColor = '#e74c3c';
            alertDiv.style.color = '#e74c3c';
        } else if (type === 'warning') {
            alertDiv.style.borderColor = '#f39c12';
            alertDiv.style.color = '#f39c12';
        } else { // info or success
            alertDiv.style.borderColor = '#3498db';
            alertDiv.style.color = '#3498db';
        }
        alertDiv.style.display = 'block';
    }
    
    // Helper para HTML entities (simple, para texto)
    function htmlspecialchars(str) {
        if (typeof str !== 'string' && typeof str !== 'number') return str;
        str = String(str);
        const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
        return str.replace(/[&<>"']/g, function(m) { return map[m]; });
    }

    // Función para iniciar la cámara
    startButton.addEventListener('click', async () => {
        try {
            stream = await navigator.mediaDevices.getUserMedia({ video: true });
            videoFeed.srcObject = stream;
            videoFeed.play();
            recognitionStatus.textContent = "Estado: Cámara activa";
            startButton.disabled = true;
            stopButton.disabled = false;
            toggleRecognitionButton.disabled = false;
        } catch (err) {
            console.error("Error al acceder a la cámara: ", err);
            recognitionStatus.textContent = "Error: No se pudo acceder a la cámara. Asegúrate de tener una y de dar permisos.";
            showAlert("Error de Cámara", "No se pudo acceder a la cámara. Asegúrate de tener una y de dar permisos. " + err.message, "error");
        }
    });

    // Función para detener la cámara
    stopButton.addEventListener('click', () => {
        stopRecognition(); // Detener el reconocimiento si está activo
        if (stream) {
            stream.getTracks().forEach(track => track.stop());
            videoFeed.srcObject = null;
        }
        recognitionStatus.textContent = "Estado: Inactivo";
        startButton.disabled = false;
        stopButton.disabled = true;
        toggleRecognitionButton.disabled = true;
        toggleRecognitionButton.textContent = "Iniciar Reconocimiento"; // Reset text
        recognitionResult.textContent = ""; // Clear recognition result
    });

    // Función para iniciar/detener el reconocimiento
    toggleRecognitionButton.addEventListener('click', () => {
        if (isRecognizing) {
            stopRecognition();
            toggleRecognitionButton.textContent = "Iniciar Reconocimiento";
        } else {
            startRecognition();
            toggleRecognitionButton.textContent = "Detener Reconocimiento";
        }
    });

    function startRecognition() {
        if (!cursoSelect.value) {
            showAlert("Error de Configuración", "Por favor, selecciona un curso antes de iniciar el reconocimiento.", "warning");
            return;
        }
        if (stream) {
            isRecognizing = true;
            recognitionStatus.textContent = "Estado: Reconocimiento activo...";
            recognitionResult.textContent = ""; // Clear previous results
            recognitionInterval = setInterval(captureAndSendFrame, 2000); // Enviar un frame cada 2 segundos
        } else {
            showAlert("Error", "La cámara no está activa.", "error");
        }
    }

    function stopRecognition() {
        isRecognizing = false;
        clearInterval(recognitionInterval);
        recognitionInterval = null;
        recognitionStatus.textContent = "Estado: Reconocimiento detenido.";
    }

    // Función para capturar un frame y enviarlo al servidor
    async function captureAndSendFrame() {
        if (!isRecognizing || !stream) return;

        context.drawImage(videoFeed, 0, 0, captureWidth, captureHeight);
        // Obtener la imagen en formato base64 JPEG para eficiencia (menos datos que PNG)
        const imageData = canvas.toDataURL('image/jpeg', 0.8); // 0.8 calidad JPEG

        const cursoId = cursoSelect.value;
        // Obtenemos el docente_usuario_id directamente de la sesión PHP para evitar manipulación en JS
        const docenteUsuarioId = cursoSelect.options[cursoSelect.selectedIndex].dataset.docenteId; 
        const currentDateTime = new Date().toISOString().slice(0, 19).replace('T', ' '); // YYYY-MM-DD HH:MM:SS

        const formData = new FormData();
        formData.append('image', imageData);
        formData.append('curso_id', cursoId);
        formData.append('docente_id', docenteUsuarioId); // Pasa el ID del usuario docente (desde la sesión)
        formData.append('fecha_asistencia', currentDateTime.split(' ')[0]); // Solo la fecha
        formData.append('hora_asistencia', currentDateTime.split(' ')[1]); // Solo la hora

        recognitionResult.textContent = "Procesando...";
        recognitionResult.className = "recognition-result"; // Reset class

        try {
            const response = await fetch('/sistema_asistencia/docente/process_face_recognition.php', {
                method: 'POST',
                body: formData
            });
            const data = await response.json();

            if (data.success) {
                recognitionResult.textContent = data.message;
                recognitionResult.classList.add('success');
                if (data.recognized_user_id && !recognizedStudents.has(data.recognized_user_id)) {
                    recognizedStudents.add(data.recognized_user_id);
                    addRecognizedStudentToTable(data.recognized_user_name, currentDateTime.split(' ')[1]);
                }
            } else {
                recognitionResult.textContent = data.message;
                recognitionResult.classList.add('error');
                console.error("Error en process_face_recognition.php:", data.message);
            }
        } catch (error) {
            console.error("Error al enviar el frame para reconocimiento: ", error);
            recognitionResult.textContent = "Error de conexión o servidor al procesar el reconocimiento.";
            recognitionResult.classList.add('error');
            showAlert("Error de Conexión", "Hubo un problema al comunicarse con el servidor de reconocimiento. " + error.message, "error");
        }
    }

    function addRecognizedStudentToTable(studentName, time) {
        const newRow = recognizedStudentsTableBody.insertRow();
        const timeCell = newRow.insertCell(0);
        const nameCell = newRow.insertCell(1);
        const statusCell = newRow.insertCell(2);

        timeCell.textContent = time.substring(0, 5); // Solo HH:MM
        nameCell.textContent = studentName;
        statusCell.textContent = "Presente";
        statusCell.classList.add('status-presente'); // Clase para estilos (asegúrate de definirla en estilo.css si es necesario)
    }

    // Asegurarse de detener la cámara al salir de la página
    window.addEventListener('beforeunload', () => {
        if (stream) {
            stream.getTracks().forEach(track => track.stop());
        }
        if (recognitionInterval) {
            clearInterval(recognitionInterval);
        }
    });

    // Limpia el estado inicial del botón de reconocimiento al cargar la página.
    document.addEventListener('DOMContentLoaded', () => {
        toggleRecognitionButton.textContent = "Iniciar Reconocimiento";
        recognitionStatus.textContent = "Estado: Inactivo";
        recognitionResult.textContent = "";
        startButton.disabled = false;
        stopButton.disabled = true;
        toggleRecognitionButton.disabled = true;
    });
});
</script>

<?php
include("../includes/footer.php");
$conn->close();
?>
