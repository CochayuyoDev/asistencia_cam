<?php
// admin/asistencia.php
// Incluye archivos esenciales para autenticación, conexión a DB, encabezado y barra lateral.
include("../includes/auth.php");
include("../includes/db.php");
include("../includes/header.php");
include("../includes/sidebar.php");

// Restricción de acceso: Solo usuarios con rol 'Administrador' pueden acceder a esta página.
if ($_SESSION['rol'] !== 'Administrador') {
    header("Location: /sistema_asistencia/dashboard.php");
    exit();
}

$admin_id = $_SESSION['usuario_id']; // Obtiene el ID del usuario administrador logueado.
$mensaje = ''; // Variable para almacenar mensajes de estado o error.

// --- Obtener TODAS las clases/cursos disponibles para la selección del administrador ---
$clases_disponibles = [];
$sql_clases_disponibles = "SELECT
    c.IdCurso,
    m.NombreMateria,
    g.NombreGrupo,
    u.NombreCompleto AS NombreDocente,
    c.DiaSemana,
    c.HoraInicio,
    c.HoraFin
FROM Cursos c
JOIN Materias m ON c.MateriaId = m.IdMateria
JOIN Grupos g ON c.GrupoId = g.IdGrupo
JOIN Docentes d ON c.DocenteId = d.IdDocente
JOIN Usuarios u ON d.UsuarioId = u.IdUsuario
ORDER BY m.NombreMateria, g.NombreGrupo, c.DiaSemana, c.HoraInicio";

$stmt_clases_disponibles = $conn->prepare($sql_clases_disponibles);
if ($stmt_clases_disponibles === false) {
    $mensaje = "<div class='message error'>Error al preparar la consulta de clases disponibles: " . $conn->error . "</div>";
} else {
    $stmt_clases_disponibles->execute();
    $result_clases_disponibles = $stmt_clases_disponibles->get_result();
    while ($row = $result_clases_disponibles->fetch_assoc()) {
        $clases_disponibles[] = $row;
    }
    $stmt_clases_disponibles->close();
}

// --- Lógica para obtener alumnos y su estado de asistencia para un curso y fecha seleccionados ---
$alumnos_asistencia = [];
$curso_seleccionado_id = $_GET['curso_id'] ?? null; // ID del curso seleccionado del formulario.
$fecha_seleccionada = $_GET['fecha'] ?? date('Y-m-d'); // Fecha seleccionada o la fecha actual por defecto.

if ($curso_seleccionado_id) {
    // Obtener información detallada del curso seleccionado para mostrar en el encabezado.
    $sql_curso_info = "SELECT m.NombreMateria, g.NombreGrupo
                       FROM Cursos c
                       JOIN Materias m ON c.MateriaId = m.IdMateria
                       JOIN Grupos g ON c.GrupoId = g.IdGrupo
                       WHERE c.IdCurso = ?";
    $stmt_curso_info = $conn->prepare($sql_curso_info);
    if ($stmt_curso_info === false) {
        $mensaje = "<div class='message error'>Error al preparar la consulta de información del curso: " . $conn->error . "</div>";
    } else {
        $stmt_curso_info->bind_param("i", $curso_seleccionado_id);
        $stmt_curso_info->execute();
        $result_curso_info = $stmt_curso_info->get_result();
        $curso_info = $result_curso_info->fetch_assoc();
        $stmt_curso_info->close();
    }

    // Consulta para obtener todos los alumnos matriculados en el grupo del curso seleccionado
    // y su estado de asistencia (Presente, Justificada) para la fecha específica.
    // LEFT JOIN con Asistencias: Esto asegura que todos los alumnos del grupo se muestren,
    // incluso si no tienen un registro de asistencia para la fecha.
    // COALESCE(columna, 0): Si no hay un registro de asistencia (es decir, el LEFT JOIN no encuentra coincidencia),
    // COALESCE establece Presente y Justificada a 0 (falso), lo que hace que los checkboxes se muestren desmarcados.
    $sql_alumnos_curso = "SELECT
                            a.IdAlumno,
                            u.NombreCompleto AS NombreAlumno,
                            u.CorreoElectronico,
                            COALESCE(ast.Presente, 0) AS Presente,
                            COALESCE(ast.Justificada, 0) AS Justificada,
                            mt.IdMatricula
                          FROM Matriculas mt
                          JOIN Alumnos a ON mt.AlumnoId = a.IdAlumno
                          JOIN Usuarios u ON a.UsuarioId = u.IdUsuario
                          JOIN Cursos c ON mt.GrupoId = c.GrupoId -- Se une con Cursos para filtrar por el GrupoId del Curso
                          LEFT JOIN Asistencias ast ON ast.AlumnoId = a.IdAlumno AND ast.CursoId = ? AND ast.Fecha = ?
                          WHERE c.IdCurso = ? AND mt.GrupoId = c.GrupoId -- Se asegura que el alumno esté matriculado en el grupo del curso
                          ORDER BY u.NombreCompleto";

    $stmt_alumnos = $conn->prepare($sql_alumnos_curso);
    if ($stmt_alumnos === false) {
        $mensaje = "<div class='message error'>Error al preparar la consulta de alumnos para asistencia: " . $conn->error . "</div>";
    } else {
        // Se vinculan los parámetros: dos para el LEFT JOIN (CursoId, Fecha) y uno para el WHERE principal (CursoId).
        $stmt_alumnos->bind_param("isi", $curso_seleccionado_id, $fecha_seleccionada, $curso_seleccionado_id);
        $stmt_alumnos->execute();
        $result_alumnos = $stmt_alumnos->get_result();
        while ($row = $result_alumnos->fetch_assoc()) {
            $alumnos_asistencia[] = $row;
        }
        $stmt_alumnos->close();
    }
}
?>

<div class="main-content">
    <h2>Gestión de Asistencia</h2>

    <?php if ($mensaje): ?>
        <?php echo $mensaje; ?>
    <?php endif; ?>

    <div class="form-container">
        <form action="asistencia.php" method="GET">
            <label for="curso_id_select">Selecciona un Curso:</label>
            <select id="curso_id_select" name="curso_id" onchange="this.form.submit()" required>
                <option value="">-- Selecciona un Curso --</option>
                <?php foreach ($clases_disponibles as $clase): ?>
                    <option value="<?php echo htmlspecialchars($clase['IdCurso']); ?>"
                        <?php echo ($curso_seleccionado_id == $clase['IdCurso']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($clase['NombreMateria'] . " - " . $clase['NombreGrupo'] . " (" . $clase['NombreDocente'] . ") " . $clase['DiaSemana'] . " " . substr($clase['HoraInicio'], 0, 5) . "-" . substr($clase['HoraFin'], 0, 5)); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="fecha_asistencia">Fecha:</label>
            <input type="date" id="fecha_asistencia" name="fecha" value="<?php echo htmlspecialchars($fecha_seleccionada); ?>" onchange="this.form.submit()" required>
        </form>
    </div>

    <?php if ($curso_seleccionado_id && isset($curso_info)): ?>
        <div class="attendance-table-section">
            <h3>Asistencia para <?php echo htmlspecialchars($curso_info['NombreMateria'] . " - " . $curso_info['NombreGrupo']); ?> el <?php echo htmlspecialchars($fecha_seleccionada); ?></h3>

            <?php if (!empty($alumnos_asistencia)): ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID Alumno</th>
                            <th>Nombre Alumno</th>
                            <th>Correo Electrónico</th>
                            <th>Presente</th>
                            <th>Justificada</th>
                            <th>Estado de Asistencia</th> <!-- Nueva columna para el estado dinámico -->
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($alumnos_asistencia as $alumno): ?>
                            <tr data-alumno-id="<?php echo htmlspecialchars($alumno['IdAlumno']); ?>"
                                data-curso-id="<?php echo htmlspecialchars($curso_seleccionado_id); ?>"
                                data-fecha="<?php echo htmlspecialchars($fecha_seleccionada); ?>">
                                <td><?php echo htmlspecialchars($alumno['IdAlumno']); ?></td>
                                <td><?php echo htmlspecialchars($alumno['NombreAlumno']); ?></td>
                                <td><?php echo htmlspecialchars($alumno['CorreoElectronico']); ?></td>
                                <td>
                                    <input type="checkbox" class="attendance-checkbox"
                                           data-alumno-id="<?php echo htmlspecialchars($alumno['IdAlumno']); ?>"
                                           data-curso-id="<?php echo htmlspecialchars($curso_seleccionado_id); ?>"
                                           data-fecha="<?php echo htmlspecialchars($fecha_seleccionada); ?>"
                                           <?php echo ($alumno['Presente'] ? 'checked' : ''); ?>>
                                </td>
                                <td>
                                    <input type="checkbox" class="justified-checkbox"
                                           data-alumno-id="<?php echo htmlspecialchars($alumno['IdAlumno']); ?>"
                                           data-curso-id="<?php echo htmlspecialchars($curso_seleccionado_id); ?>"
                                           data-fecha="<?php echo htmlspecialchars($fecha_seleccionada); ?>"
                                           <?php echo ($alumno['Justificada'] ? 'checked' : ''); ?>>
                                </td>
                                <td class="attendance-status-cell">
                                    <?php
                                        // Determinar el estado inicial para mostrar
                                        if ($alumno['Presente']) {
                                            echo 'Presente';
                                        } elseif ($alumno['Justificada']) {
                                            echo 'Ausente Justificado';
                                        } else {
                                            echo 'Ausente (Falta)';
                                        }
                                    ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No hay alumnos matriculados en este curso para la fecha seleccionada.</p>
            <?php endif; ?>
        </div>
    <?php elseif ($curso_seleccionado_id): ?>
        <p class="message info">No se encontró información para el curso seleccionado.</p>
    <?php else: ?>
        <p class="message info">Por favor, selecciona un curso y una fecha para gestionar la asistencia.</p>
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
            max-width: 90%; /* Responsive */
            text-align: center;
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
        alertDiv.style.color = '#721c24';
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
async function saveAttendance(alumnoId, cursoId, fecha, presenteStatus, justificadaStatus, rowElement) {
    console.log(`Enviando AlumnoID: ${alumnoId}, CursoID: ${cursoId}, Fecha: ${fecha}, Estado Presente: ${presenteStatus}, Estado Justificada: ${justificadaStatus}`);

    const formData = new FormData();
    formData.append('action', 'save_attendance');
    formData.append('alumno_id', alumnoId);
    formData.append('curso_id', cursoId);
    formData.append('fecha', fecha);
    formData.append('presente_status', presenteStatus);
    formData.append('justificada_status', justificadaStatus);

    try {
        const response = await fetch('/sistema_asistencia/docente/guardar_asistencia.php', {
            method: 'POST',
            body: formData
        });
        const data = await response.json();

        if (data.success) {
            console.log(data.message);
            showAlert(data.message, 'success');

            // Resaltar la fila para indicar éxito
            if (rowElement) {
                rowElement.style.transition = 'background-color 0.5s ease';
                rowElement.style.backgroundColor = '#e6ffe6'; // Verde claro para éxito
                setTimeout(() => {
                    rowElement.style.backgroundColor = ''; // Volver al color original
                }, 1000);
            }
        } else {
            console.error(data.message);
            showAlert('Error al guardar asistencia: ' + data.message, 'error');
            // Nota: Aquí no se revierte el estado del checkbox automáticamente,
            // si el backend falló, es mejor que el usuario vea el error y corrija.
            // La información de depuración en los logs del servidor (php_error.log)
            // de docente/guardar_asistencia.php será crucial para entender el fallo.
        }
    } catch (error) {
        console.error('Error de red o del servidor:', error);
        showAlert('Error de conexión al guardar asistencia: ' + error.message, 'error');
    }
}

// Función para actualizar el texto del estado de asistencia en la tabla
function updateAttendanceStatusText(row) {
    const presenteCheckbox = row.querySelector('.attendance-checkbox');
    const justificadaCheckbox = row.querySelector('.justified-checkbox');
    const statusCell = row.querySelector('.attendance-status-cell');

    if (presenteCheckbox && justificadaCheckbox && statusCell) {
        if (presenteCheckbox.checked) {
            statusCell.textContent = 'Presente';
            justificadaCheckbox.checked = false; // Si está presente, no puede estar justificado
        } else {
            if (justificadaCheckbox.checked) {
                statusCell.textContent = 'Ausente Justificado';
            } else {
                statusCell.textContent = 'Ausente (Falta)'; // Si no está presente ni justificado, es falta
            }
        }
    }
}

// Event listeners para cambios en los checkboxes
document.addEventListener('DOMContentLoaded', function() {
    // Inicializar el texto de la columna "Estado de Asistencia" al cargar la página
    document.querySelectorAll('.data-table tbody tr').forEach(row => {
        updateAttendanceStatusText(row);
    });

    const attendanceCheckboxes = document.querySelectorAll('.attendance-checkbox');
    const justifiedCheckboxes = document.querySelectorAll('.justified-checkbox');

    // Manejar cambios en el checkbox de asistencia (Presente)
    attendanceCheckboxes.forEach(checkbox => {
        checkbox.addEventListener('change', function() {
            const alumnoId = this.dataset.alumnoId;
            const cursoId = this.dataset.cursoId;
            const fecha = this.dataset.fecha;
            const presenteStatus = this.checked ? 1 : 0;
            const row = this.closest('tr');

            // Si se marca "Presente", desmarcar "Justificada"
            if (this.checked) {
                const justifiedCheckbox = row.querySelector('.justified-checkbox');
                if (justifiedCheckbox && justifiedCheckbox.checked) {
                    justifiedCheckbox.checked = false;
                }
            }

            // Obtener el estado actualizado del checkbox "Justificada" después de la posible modificación.
            const justificadaStatus = row.querySelector('.justified-checkbox').checked ? 1 : 0;

            saveAttendance(alumnoId, cursoId, fecha, presenteStatus, justificadaStatus, row);
            updateAttendanceStatusText(row); // Actualizar inmediatamente el texto en la UI
        });
    });

    // Manejar cambios en el checkbox de justificación (Justificada)
    justifiedCheckboxes.forEach(checkbox => {
        checkbox.addEventListener('change', function() {
            const alumnoId = this.dataset.alumnoId;
            const cursoId = this.dataset.cursoId;
            const fecha = this.dataset.fecha;
            const justificadaStatus = this.checked ? 1 : 0;
            const row = this.closest('tr');

            // Si se marca "Justificada", desmarcar "Presente"
            if (this.checked) {
                const attendanceCheckbox = row.querySelector('.attendance-checkbox');
                if (attendanceCheckbox && attendanceCheckbox.checked) {
                    attendanceCheckbox.checked = false;
                }
            }

            // Obtener el estado actualizado del checkbox "Presente" después de la posible modificación.
            const presenteStatus = row.querySelector('.attendance-checkbox').checked ? 1 : 0;

            saveAttendance(alumnoId, cursoId, fecha, presenteStatus, justificadaStatus, row);
            updateAttendanceStatusText(row); // Actualizar inmediatamente el texto en la UI
        });
    });
});
</script>

<?php
include("../includes/footer.php");
// La conexión a la base de datos se cierra en includes/footer.php.
// Si no fuera así, se debería cerrar explícitamente aquí:
// if (isset($conn) && $conn instanceof mysqli) {
//     $conn->close();
// }
?>
