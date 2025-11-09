<?php
// docente/asistencia.php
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
$mensaje = '';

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

// Obtener las clases/cursos asignados al docente actual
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
    $mensaje = "<div class='message error'>Error al preparar la consulta de clases asignadas: " . $conn->error . "</div>";
} else {
    $stmt_clases->bind_param("i", $id_docente);
    $stmt_clases->execute();
    $result_clases = $stmt_clases->get_result();
    while ($row = $result_clases->fetch_assoc()) {
        $clases_asignadas[] = $row;
    }
    $stmt_clases->close();
}

// --- Lógica para procesar la selección del curso y fecha ---
$selected_curso_id = $_POST['curso_id'] ?? null;
$selected_fecha = $_POST['fecha'] ?? date('Y-m-d'); // Fecha actual por defecto

$alumnos_en_curso = [];
if ($selected_curso_id) {
    // Obtener información del curso seleccionado
    $curso_info = null;
    $stmt_curso_info = $conn->prepare("SELECT
        m.NombreMateria, g.NombreGrupo, c.DiaSemana, c.HoraInicio, c.HoraFin
        FROM Cursos c
        JOIN Materias m ON c.MateriaId = m.IdMateria
        JOIN Grupos g ON c.GrupoId = g.IdGrupo
        WHERE c.IdCurso = ? AND c.DocenteId = ?"); // Asegurarse de que el docente tiene acceso al curso
    if ($stmt_curso_info === false) {
        $mensaje .= "<div class='message error'>Error al preparar la consulta de información del curso: " . $conn->error . "</div>";
    } else {
        $stmt_curso_info->bind_param("ii", $selected_curso_id, $id_docente);
        $stmt_curso_info->execute();
        $result_curso_info = $stmt_curso_info->get_result();
        $curso_info = $result_curso_info->fetch_assoc();
        $stmt_curso_info->close();
    }

    if ($curso_info) {
        // Obtener alumnos matriculados en el grupo de este curso y su asistencia para la fecha
        // Se añade IdUsuario para el mapeo, y CorreoElectronico si deseas mostrarlo
        $sql_alumnos_curso = "SELECT
            a.IdAlumno,
            u.IdUsuario, -- Necesario para el mapeo con el reconocimiento facial
            u.NombreCompleto AS NombreAlumno,
            u.CorreoElectronico, -- Si deseas mostrar el correo
            mat.IdMatricula,
            COALESCE(s.Presente, NULL) AS Presente,
            COALESCE(s.Justificada, NULL) AS Justificada
        FROM Alumnos a
        JOIN Usuarios u ON a.UsuarioId = u.IdUsuario
        JOIN Matriculas mat ON a.IdAlumno = mat.AlumnoId
        JOIN Cursos c_lookup ON mat.GrupoId = c_lookup.GrupoId AND c_lookup.IdCurso = ?
        LEFT JOIN Asistencias s ON a.IdAlumno = s.AlumnoId AND s.CursoId = ? AND s.Fecha = ?
        ORDER BY u.NombreCompleto";

        $stmt_alumnos_curso = $conn->prepare($sql_alumnos_curso);
        if ($stmt_alumnos_curso === false) {
            $mensaje .= "<div class='message error'>Error al preparar la consulta de alumnos en curso: " . $conn->error . "</div>";
        } else {
            $stmt_alumnos_curso->bind_param("iis", $selected_curso_id, $selected_curso_id, $selected_fecha);
            $stmt_alumnos_curso->execute();
            $result_alumnos_curso = $stmt_alumnos_curso->get_result();
            while ($row = $result_alumnos_curso->fetch_assoc()) {
                $alumnos_en_curso[] = $row;
            }
            $stmt_alumnos_curso->close();
        }
    } else {
        $mensaje = "<div class='message error'>El curso seleccionado no es válido o no está asignado a este docente.</div>";
    }
}

?>

<div class="main-content">
    <h2>Registro de Asistencia</h2>

    <?php echo $mensaje; ?>

    <div class="form-container">
        <h3>Seleccionar Curso y Fecha</h3>
        <form action="asistencia.php" method="POST">
            <label for="curso_id">Seleccionar Curso:</label>
            <select id="curso_id" name="curso_id" required>
                <option value="">-- Seleccione un curso --</option>
                <?php foreach ($clases_asignadas as $clase): ?>
                    <option value="<?php echo htmlspecialchars($clase['IdCurso']); ?>"
                        <?php echo ($selected_curso_id == $clase['IdCurso']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($clase['NombreMateria'] . " - " . $clase['NombreGrupo'] . " (" . substr($clase['HoraInicio'], 0, 5) . "-" . substr($clase['HoraFin'], 0, 5) . ")"); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="fecha">Fecha de Asistencia:</label>
            <input type="date" id="fecha" name="fecha" value="<?php echo htmlspecialchars($selected_fecha); ?>" required>

            <div class="form-buttons">
                <button type="submit" class="button button-primary">Cargar Alumnos</button>
            </div>
        </form>
    </div>

    <?php if ($selected_curso_id && $curso_info): ?>
        <div class="anuncios-panel">
            <h4>Asistencia para: <?php echo htmlspecialchars($curso_info['NombreMateria'] . " - " . $curso_info['NombreGrupo']); ?></h4>
            <p><strong>Día:</strong> <?php echo htmlspecialchars($curso_info['DiaSemana']); ?> <strong>Hora:</strong> <?php echo htmlspecialchars(substr($curso_info['HoraInicio'], 0, 5)) . " - " . htmlspecialchars(substr($curso_info['HoraFin'], 0, 5)); ?></p>
            <p><strong>Fecha:</strong> <?php echo htmlspecialchars($selected_fecha); ?></p>
        </div>

        <?php if (!empty($alumnos_en_curso)): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID Alumno</th>
                        <th>Nombre Alumno</th>
                        <th>Correo Electrónico</th>
                        <th>Presente</th>
                        <th>Justificada</th>
                        <th>Estado de Asistencia</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($alumnos_en_curso as $alumno): ?>
                        <tr data-alumno-id="<?php echo htmlspecialchars($alumno['IdAlumno']); ?>"
                            data-matricula-id="<?php echo htmlspecialchars($alumno['IdMatricula']); ?>"
                            data-curso-id="<?php echo htmlspecialchars($selected_curso_id); ?>"
                            data-fecha="<?php echo htmlspecialchars($selected_fecha); ?>">
                            <td><?php echo htmlspecialchars($alumno['IdAlumno']); ?></td>
                            <td><?php echo htmlspecialchars($alumno['NombreAlumno']); ?></td>
                            <td><?php echo htmlspecialchars($alumno['CorreoElectronico']); ?></td>
                            <td>
                                <input type="checkbox" class="attendance-checkbox"
                                       data-alumno-id="<?php echo htmlspecialchars($alumno['IdAlumno']); ?>"
                                       data-curso-id="<?php echo htmlspecialchars($selected_curso_id); ?>"
                                       data-fecha="<?php echo htmlspecialchars($selected_fecha); ?>"
                                       <?php echo ($alumno['Presente'] === 1) ? 'checked' : ''; ?>>
                            </td>
                            <td>
                                <input type="checkbox" class="justified-checkbox"
                                       data-alumno-id="<?php echo htmlspecialchars($alumno['IdAlumno']); ?>"
                                       data-curso-id="<?php echo htmlspecialchars($selected_curso_id); ?>"
                                       data-fecha="<?php echo htmlspecialchars($selected_fecha); ?>"
                                       <?php echo ($alumno['Justificada'] === 1) ? 'checked' : ''; ?>>
                            </td>
                            <td>
                                <span class="attendance-status-text">
                                    <?php
                                        if ($alumno['Presente'] === 1) {
                                            echo 'Presente';
                                        } elseif ($alumno['Presente'] === 0 && $alumno['Justificada'] === 1) {
                                            echo 'Ausente (Justificada)';
                                        } elseif ($alumno['Presente'] === 0 && $alumno['Justificada'] === 0) {
                                            echo 'Ausente (Falta)';
                                        } else {
                                            echo 'Pendiente';
                                        }
                                    ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p>No se encontraron alumnos matriculados para este curso.</p>
        <?php endif; ?>
    <?php elseif ($selected_curso_id && !$curso_info): ?>
        <div class="message error">No se pudo encontrar información para el curso seleccionado o no tiene permisos para acceder a él.</div>
    <?php endif; ?>
</div>

<script>
// Función para mostrar mensajes personalizados (reemplaza alert())
function showAlert(message, type = 'info') {
    const mainContent = document.querySelector('.main-content');
    let alertDiv = document.getElementById('custom-alert');

    if (!alertDiv) {
        alertDiv = document.createElement('div');
        alertDiv.id = 'custom-alert';
        alertDiv.style.cssText = `
            position: fixed;
            top: 20px;
            left: 50%;
            transform: translateX(-50%);
            padding: 15px 30px;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.2);
            z-index: 1000;
            font-weight: bold;
            display: flex;
            align-items: center;
            gap: 10px;
            opacity: 0;
            transition: opacity 0.3s ease-in-out, transform 0.3s ease-in-out;
        `;
        mainContent.prepend(alertDiv);
    }

    alertDiv.textContent = message;
    alertDiv.className = 'message'; // Restablecer clases
    if (type === 'success') {
        alertDiv.classList.add('success');
        alertDiv.style.backgroundColor = '#d4edda';
        alertDiv.style.color = '#155724';
        alertDiv.style.border = '1px solid #c3e6cb';
    } else if (type === 'error') {
        alertDiv.classList.add('error');
        alertDiv.style.backgroundColor = '#f8d7da';
        alertDiv.style.color = '#721c24'; // Corrección aquí: 'color' en lugar de '.color'
        alertDiv.style.border = '1px solid #f5c6cb';
    } else { // info
        alertDiv.classList.add('info');
        alertDiv.style.backgroundColor = '#d1ecf1';
        alertDiv.style.color = '#0c5460';
        alertDiv.style.border = '1px solid #bee5eb';
    }

    alertDiv.style.opacity = 1;
    alertDiv.style.transform = 'translateX(-50%) translateY(0)';

    setTimeout(() => {
        alertDiv.style.opacity = 0;
        alertDiv.style.transform = 'translateX(-50%) translateY(-20px)';
        setTimeout(() => alertDiv.remove(), 300); // Eliminar después de la transición
    }, 3000);
}


// Función para guardar asistencia vía AJAX
async function saveAttendance(alumnoId, cursoId, fecha, presenteStatus, justificadaStatus) {
    console.log(`Enviando AlumnoID: ${alumnoId}, CursoID: ${cursoId}, Fecha: ${fecha}, Estado Presente: ${presenteStatus}, Estado Justificada: ${justificadaStatus}`);

    const formData = new FormData();
    formData.append('action', 'save_attendance');
    formData.append('alumno_id', alumnoId); // Aquí es donde se añade alumno_id
    formData.append('curso_id', cursoId);
    formData.append('fecha', fecha);
    formData.append('presente_status', presenteStatus);
    formData.append('justificada_status', justificadaStatus); // Siempre se envía, incluso si es 0

    try {
        const response = await fetch('/sistema_asistencia/docente/guardar_asistencia.php', { // Se sigue usando el mismo backend de guardar
            method: 'POST',
            body: formData
        });
        const data = await response.json();

        if (data.success) {
            console.log(data.message);
            showAlert(data.message, 'success');
            // Actualizar el texto de estado en la fila
            const row = document.querySelector(`tr[data-alumno-id="${alumnoId}"][data-curso-id="${cursoId}"][data-fecha="${fecha}"]`);
            if (row) {
                const statusTextElement = row.querySelector('.attendance-status-text');
                if (statusTextElement) {
                    if (presenteStatus === 1) {
                        statusTextElement.textContent = 'Presente';
                    } else if (presenteStatus === 0 && justificadaStatus === 1) {
                        statusTextElement.textContent = 'Ausente (Justificada)';
                    } else if (presenteStatus === 0 && justificadaStatus === 0) {
                        statusTextElement.textContent = 'Ausente (Falta)';
                    } else { // presenteStatus === null
                        statusTextElement.textContent = 'Pendiente';
                    }
                }
                row.style.transition = 'background-color 0.5s ease';
                row.style.backgroundColor = '#e6ffe6'; // Verde claro para éxito
                setTimeout(() => {
                    row.style.backgroundColor = ''; // Volver al color original
                }, 1000);
            }
        } else {
            console.error(data.message);
            showAlert('Error al guardar asistencia: ' + data.message, 'error');
        }
    } catch (error) {
        console.error('Error de red o del servidor:', error);
        showAlert('Error de conexión al guardar asistencia: ' + error.message, 'error');
    }
}

// Event listener para cambios en los checkboxes
document.addEventListener('DOMContentLoaded', function() {
    const attendanceCheckboxes = document.querySelectorAll('.attendance-checkbox');
    const justifiedCheckboxes = document.querySelectorAll('.justified-checkbox');

    // Manejar cambios en el checkbox de asistencia
    attendanceCheckboxes.forEach(checkbox => {
        checkbox.addEventListener('change', function() {
            const alumnoId = this.dataset.alumnoId;
            const cursoId = this.dataset.cursoId;
            const fecha = this.dataset.fecha;
            const presenteStatus = this.checked ? 1 : 0;

            // Encontrar el checkbox de justificación correspondiente para enviar su estado actual
            const row = this.closest('tr');
            const justifiedCheckbox = row.querySelector('.justified-checkbox');
            const justificadaStatus = justifiedCheckbox ? (justifiedCheckbox.checked ? 1 : 0) : 0;

            // Desmarcar justificada si se marca presente
            if (presenteStatus === 1 && justificadaStatus === 1) {
                justifiedCheckbox.checked = false;
                justificadaStatus = 0;
            }

            saveAttendance(alumnoId, cursoId, fecha, presenteStatus, justificadaStatus);
        });
    });

    // Manejar cambios en el checkbox de justificación
    justifiedCheckboxes.forEach(checkbox => {
        checkbox.addEventListener('change', function() {
            const alumnoId = this.dataset.alumnoId;
            const cursoId = this.dataset.cursoId;
            const fecha = this.dataset.fecha;
            const justificadaStatus = this.checked ? 1 : 0;

            // Encontrar el checkbox de asistencia correspondiente para enviar su estado actual
            const row = this.closest('tr');
            const attendanceCheckbox = row.querySelector('.attendance-checkbox');
            const presenteStatus = attendanceCheckbox ? (attendanceCheckbox.checked ? 1 : 0) : 0;

            // Desmarcar presente si se marca justificada
            if (justificadaStatus === 1 && presenteStatus === 1) {
                attendanceCheckbox.checked = false;
                presenteStatus = 0;
            }

            saveAttendance(alumnoId, cursoId, fecha, presenteStatus, justificadaStatus);
        });
    });
});
</script>

<?php
include("../includes/footer.php");
// La conexión a la base de datos se cierra en includes/footer.php.
// Si no fuera así, se debería cerrar explícitamente aquí:
if (isset($conn) && $conn instanceof mysqli) {
    $conn->close();
}
?>
