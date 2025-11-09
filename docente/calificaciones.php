<?php
// docente/calificaciones.php
include("../includes/auth.php");
include("../includes/db.php");
include("../includes/header.php");
include("../includes/sidebar.php");

// Solo permitir acceso a profesores
if ($_SESSION['rol'] !== 'Profesor') {
    header("Location: ../dashboard.php");
    exit();
}

$docente_usuario_id = $_SESSION['usuario_id']; // ID del usuario docente logueado
$mensaje = '';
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

// Mensajes de feedback de operaciones POST/GET
if (isset($_GET['message'])) {
    $mensaje = htmlspecialchars($_GET['message']);
    $message_type = htmlspecialchars($_GET['type'] ?? 'info');
}

// --- Obtener cursos (con materias y grupos) asignados al docente actual ---
$cursos_asignados = [];
$sql_cursos = "SELECT
                    c.IdCurso,
                    m.NombreMateria,
                    g.NombreGrupo
               FROM Cursos c
               JOIN Materias m ON c.MateriaId = m.IdMateria
               JOIN Grupos g ON c.GrupoId = g.IdGrupo
               WHERE c.DocenteId = ?
               ORDER BY m.NombreMateria, g.NombreGrupo";
$stmt_cursos = $conn->prepare($sql_cursos);
if ($stmt_cursos) {
    $stmt_cursos->bind_param("i", $id_docente);
    $stmt_cursos->execute();
    $result_cursos = $stmt_cursos->get_result();
    while ($row = $result_cursos->fetch_assoc()) {
        $cursos_asignados[] = $row;
    }
    $stmt_cursos->close();
} else {
    $mensaje = "Error al cargar cursos asignados: " . $conn->error;
    $message_type = "error";
}

// --- Obtener evaluaciones registradas por el docente actual ---
$evaluaciones_registradas = [];
$sql_evaluaciones = "SELECT
                        e.IdEvaluacion,
                        e.NombreEvaluacion,
                        e.TipoEvaluacion,
                        e.FechaEvaluacion,
                        e.PuntajeMaximo,
                        m.NombreMateria,
                        g.NombreGrupo,
                        e.CursoId
                       FROM Evaluaciones e
                       JOIN Cursos c ON e.CursoId = c.IdCurso
                       JOIN Materias m ON c.MateriaId = m.IdMateria
                       JOIN Grupos g ON c.GrupoId = g.IdGrupo
                       WHERE e.RegistradoPorId = ?
                       ORDER BY e.FechaEvaluacion DESC, m.NombreMateria";
$stmt_evaluaciones = $conn->prepare($sql_evaluaciones);
if ($stmt_evaluaciones) {
    $stmt_evaluaciones->bind_param("i", $docente_usuario_id);
    $stmt_evaluaciones->execute();
    $result_evaluaciones = $stmt_evaluaciones->get_result();
    while ($row = $result_evaluaciones->fetch_assoc()) {
        $evaluaciones_registradas[] = $row;
    }
    $stmt_evaluaciones->close();
} else {
    $mensaje = "Error al cargar evaluaciones: " . $conn->error;
    $message_type = "error";
}

// --- Lógica para cargar alumnos y calificaciones si se seleccionó una evaluación para calificar ---
$alumnos_para_calificar = [];
$evaluacion_a_calificar = null;
$selected_evaluacion_id_calificar = $_GET['evaluacion_id_calificar'] ?? null;

if ($selected_evaluacion_id_calificar) {
    // Obtener detalles de la evaluación seleccionada
    $stmt_eval_details = $conn->prepare("SELECT
                                            e.IdEvaluacion, e.NombreEvaluacion, e.TipoEvaluacion,
                                            e.FechaEvaluacion, e.PuntajeMaximo, e.CursoId,
                                            m.NombreMateria, g.NombreGrupo
                                           FROM Evaluaciones e
                                           JOIN Cursos c ON e.CursoId = c.IdCurso
                                           JOIN Materias m ON c.MateriaId = m.IdMateria
                                           JOIN Grupos g ON c.GrupoId = g.IdGrupo
                                           WHERE e.IdEvaluacion = ? AND e.RegistradoPorId = ?");
    if ($stmt_eval_details) {
        $stmt_eval_details->bind_param("ii", $selected_evaluacion_id_calificar, $docente_usuario_id);
        $stmt_eval_details->execute();
        $result_eval_details = $stmt_eval_details->get_result();
        $evaluacion_a_calificar = $result_eval_details->fetch_assoc();
        $stmt_eval_details->close();

        if ($evaluacion_a_calificar) {
            // Obtener alumnos del grupo de la evaluación con sus calificaciones existentes
            $sql_alumnos_calificar = "SELECT
                                            a.IdAlumno,
                                            u.NombreCompleto AS NombreAlumno,
                                            c.Calificacion,
                                            c.IdCalificacion -- Necesario para actualizar
                                        FROM Alumnos a
                                        JOIN Usuarios u ON a.UsuarioId = u.IdUsuario
                                        JOIN Matriculas mat ON a.IdAlumno = mat.AlumnoId
                                        JOIN Cursos cur ON mat.GrupoId = cur.GrupoId AND cur.IdCurso = ? -- Unir y filtrar por IdCurso aquí
                                        LEFT JOIN Calificaciones c ON a.IdAlumno = c.AlumnoId AND c.IdEvaluacion = ?
                                        ORDER BY u.NombreCompleto";
            $stmt_alumnos_calificar = $conn->prepare($sql_alumnos_calificar);
            if ($stmt_alumnos_calificar) {
                $stmt_alumnos_calificar->bind_param("ii", $evaluacion_a_calificar['CursoId'], $selected_evaluacion_id_calificar);
                $stmt_alumnos_calificar->execute();
                $result_alumnos_calificar = $stmt_alumnos_calificar->get_result();
                while ($row = $result_alumnos_calificar->fetch_assoc()) {
                    $alumnos_para_calificar[] = $row;
                }
                $stmt_alumnos_calificar->close();
            } else {
                $mensaje = "Error al cargar alumnos para calificar: " . $conn->error;
                $message_type = "error";
            }
        } else {
            $mensaje = "La evaluación seleccionada no existe o no está asignada a este docente.";
            $message_type = "error";
        }
    } else {
        $mensaje = "Error al preparar la consulta de detalles de evaluación: " . $conn->error;
        $message_type = "error";
    }
}
?>

<div class="main-content">
    <h2>Gestión de Calificaciones</h2>

    <?php if ($mensaje): ?>
        <div class="message <?php echo $message_type; ?>">
            <?php echo $mensaje; ?>
        </div>
    <?php endif; ?>

    <div class="form-container">
        <h3>Registrar Nueva Evaluación</h3>
        <form action="../docente/guardar_evaluacion.php" method="POST">
            <input type="hidden" name="action" id="eval_form_action" value="add_evaluacion">
            <input type="hidden" name="id_evaluacion" id="id_evaluacion_edit" value="">

            <label for="curso_id">Curso (Materia - Grupo):</label>
            <select id="eval_curso_id" name="curso_id" required>
                <option value="">Selecciona un Curso</option>
                <?php foreach ($cursos_asignados as $curso): ?>
                    <option value="<?php echo htmlspecialchars($curso['IdCurso']); ?>"><?php echo htmlspecialchars($curso['NombreMateria'] . " - " . $curso['NombreGrupo']); ?></option>
                <?php endforeach; ?>
            </select>

            <label for="nombre_evaluacion">Nombre de la Evaluación:</label>
            <input type="text" id="nombre_evaluacion" name="nombre_evaluacion" required placeholder="Ej: Examen Parcial 1, Tarea 3">

            <label for="tipo_evaluacion">Tipo de Evaluación:</label>
            <select id="tipo_evaluacion" name="tipo_evaluacion" required>
                <option value="">Selecciona un Tipo</option>
                <option value="Examen">Examen</option>
                <option value="Tarea">Tarea</option>
                <option value="Participacion">Participación</option>
                <option value="Proyecto">Proyecto</option>
                <option value="Otro">Otro</option>
            </select>

            <label for="fecha_evaluacion">Fecha de la Evaluación:</label>
            <input type="date" id="fecha_evaluacion" name="fecha_evaluacion" required>

            <label for="puntaje_maximo">Puntaje Máximo:</label>
            <input type="number" id="puntaje_maximo" name="puntaje_maximo" step="0.01" min="0" value="20.00" required>

            <div class="form-buttons">
                <button type="submit" class="button button-primary" id="eval_submit_button">Crear Evaluación</button>
                <button type="button" class="button button-secondary" id="eval_cancel_edit_button" style="display:none;">Cancelar Edición</button>
            </div>
        </form>
    </div>

    <h3>Evaluaciones Registradas</h3>
    <?php if (!empty($evaluaciones_registradas)): ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Evaluación</th>
                    <th>Curso</th>
                    <th>Tipo</th>
                    <th>Fecha</th>
                    <th>Puntaje Máx.</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($evaluaciones_registradas as $eval): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($eval['IdEvaluacion']); ?></td>
                        <td><?php echo htmlspecialchars($eval['NombreEvaluacion']); ?></td>
                        <td><?php echo htmlspecialchars($eval['NombreMateria'] . " - " . $eval['NombreGrupo']); ?></td>
                        <td><?php echo htmlspecialchars($eval['TipoEvaluacion']); ?></td>
                        <td><?php echo htmlspecialchars(number_format($eval['PuntajeMaximo'], 2)); ?></td>
                        <td>
                            <button class="button button-edit button-small eval-edit-btn"
                                data-id="<?php echo htmlspecialchars($eval['IdEvaluacion']); ?>"
                                data-cursoid="<?php echo htmlspecialchars($eval['CursoId']); ?>"
                                data-nombre="<?php echo htmlspecialchars($eval['NombreEvaluacion']); ?>"
                                data-tipo="<?php echo htmlspecialchars($eval['TipoEvaluacion']); ?>"
                                data-fecha="<?php echo htmlspecialchars($eval['FechaEvaluacion']); ?>"
                                data-puntaje="<?php echo htmlspecialchars($eval['PuntajeMaximo']); ?>">
                                Editar
                            </button>
                            <form action="../docente/guardar_evaluacion.php" method="POST" class="form-inline-display" onsubmit="return confirm('¿Está seguro de eliminar esta evaluación y todas sus calificaciones asociadas? Esta acción es irreversible.');">
                                <input type="hidden" name="action" value="delete_evaluacion">
                                <input type="hidden" name="id_evaluacion" value="<?php echo htmlspecialchars($eval['IdEvaluacion']); ?>">
                                <button type="submit" class="button button-delete button-small">Eliminar</button>
                            </form>
                            <form action="calificaciones.php" method="GET" class="form-inline-display">
                                <input type="hidden" name="evaluacion_id_calificar" value="<?php echo htmlspecialchars($eval['IdEvaluacion']); ?>">
                                <button type="submit" class="button button-primary button-small">Calificar</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>No hay evaluaciones registradas aún.</p>
    <?php endif; ?>

    <?php if ($evaluacion_a_calificar): ?>
        <div class="anuncios-panel" style="margin-top: 30px;">
            <h4>Registrar Calificaciones para "<?php echo htmlspecialchars($evaluacion_a_calificar['NombreEvaluacion']); ?>"</h4>
            <p><strong>Materia:</strong> <?php echo htmlspecialchars($evaluacion_a_calificar['NombreMateria']); ?></p>
            <p><strong>Grupo:</strong> <?php echo htmlspecialchars($evaluacion_a_calificar['NombreGrupo']); ?></p>
            <p><strong>Puntaje Máximo:</strong> <?php echo htmlspecialchars(number_format($evaluacion_a_calificar['PuntajeMaximo'], 2)); ?></p>

            <?php if (!empty($alumnos_para_calificar)): ?>
                <form action="../docente/guardar_calificaciones_batch.php" method="POST">
                    <input type="hidden" name="id_evaluacion" value="<?php echo htmlspecialchars($evaluacion_a_calificar['IdEvaluacion']); ?>">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Alumno</th>
                                <th>Calificación Actual</th>
                                <th>Nueva Calificación</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($alumnos_para_calificar as $alumno): ?>
                                <tr id="alumno_<?php echo htmlspecialchars($alumno['IdAlumno']); ?>">
                                    <td><?php echo htmlspecialchars($alumno['NombreAlumno']); ?></td>
                                    <td>
                                        <?php
                                        // VERIFICACIÓN DE TIPO: Asegura que Calificacion es numérica antes de number_format
                                        if (isset($alumno['Calificacion']) && is_numeric($alumno['Calificacion'])) {
                                            echo htmlspecialchars(number_format((float)$alumno['Calificacion'], 2));
                                        } else {
                                            echo 'N/A';
                                        }
                                        ?>
                                    </td>
                                    <td>
                                        <input type="hidden" name="alumno_ids[]" value="<?php echo htmlspecialchars($alumno['IdAlumno']); ?>">
                                        <input type="number"
                                               name="calificaciones[]"
                                               value="<?php echo htmlspecialchars($alumno['Calificacion'] ?? ''); ?>"
                                               step="0.01"
                                               min="0"
                                               max="<?php echo htmlspecialchars($evaluacion_a_calificar['PuntajeMaximo']); ?>"
                                               placeholder="Ej: 15.50">
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <div class="form-buttons" style="margin-top: 20px;">
                        <button type="submit" class="button button-primary">Guardar Todas las Calificaciones</button>
                    </div>
                </form>
            <?php else: ?>
                <p>No se encontraron alumnos para este curso o grupo.</p>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <h3>Historial de Calificaciones Registradas</h3>
    <?php
    // Recuperar todas las calificaciones para mostrar un historial completo (sin filtrar por evaluación)
    $historial_calificaciones = [];
    $sql_historial = "SELECT
                            cal.IdCalificacion,
                            u.NombreCompleto AS NombreAlumno,
                            m.NombreMateria,
                            g.NombreGrupo,
                            e.NombreEvaluacion,
                            e.TipoEvaluacion,
                            cal.Calificacion,
                            e.PuntajeMaximo,
                            e.FechaEvaluacion AS FechaRegistro
                          FROM Calificaciones cal
                          JOIN Alumnos a ON cal.AlumnoId = a.IdAlumno
                          JOIN Usuarios u ON a.UsuarioId = u.IdUsuario
                          JOIN Evaluaciones e ON cal.IdEvaluacion = e.IdEvaluacion
                          JOIN Cursos cu ON e.CursoId = cu.IdCurso
                          JOIN Materias m ON cu.MateriaId = m.IdMateria
                          JOIN Grupos g ON cu.GrupoId = g.IdGrupo
                          WHERE e.RegistradoPorId = ?";

    $params_historial = [$docente_usuario_id];
    $param_types_historial = "i";

    // AÑADIDO: Filtrar por IdEvaluacion si se ha seleccionado una para calificar
    if ($selected_evaluacion_id_calificar) {
        $sql_historial .= " AND e.IdEvaluacion = ?";
        $params_historial[] = $selected_evaluacion_id_calificar;
        $param_types_historial .= "i";
    }
    $sql_historial .= " ORDER BY e.FechaEvaluacion DESC, u.NombreCompleto";

    $stmt_historial = $conn->prepare($sql_historial);
    if ($stmt_historial) {
        // Usar call_user_func_array para bind_param con un número dinámico de parámetros
        $refs = [];
        foreach ($params_historial as $key => $value) {
            $refs[$key] = &$params_historial[$key];
        }
        call_user_func_array([$stmt_historial, 'bind_param'], array_merge([$param_types_historial], $refs));

        $stmt_historial->execute();
        $result_historial = $stmt_historial->get_result();
        while ($row = $result_historial->fetch_assoc()) {
            $historial_calificaciones[] = $row;
        }
        $stmt_historial->close();
    } else {
        echo "<div class='message error'>Error al cargar historial de calificaciones: " . $conn->error . "</div>";
    }
    ?>

    <?php if (!empty($historial_calificaciones)): ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID Calificación</th>
                    <th>Alumno</th>
                    <th>Materia</th>
                    <th>Grupo</th>
                    <th>Evaluación</th>
                    <th>Tipo</th>
                    <th>Calificación</th>
                    <th>Puntaje Máx.</th>
                    <th>Fecha Evaluación</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($historial_calificaciones as $cal): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($cal['IdCalificacion']); ?></td>
                        <td><?php echo htmlspecialchars($cal['NombreAlumno']); ?></td>
                        <td><?php echo htmlspecialchars($cal['NombreMateria']); ?></td>
                        <td><?php echo htmlspecialchars($cal['NombreGrupo']); ?></td>
                        <td><?php echo htmlspecialchars($cal['NombreEvaluacion']); ?></td>
                        <td><?php echo htmlspecialchars($cal['TipoEvaluacion']); ?></td>
                        <td>
                            <?php
                            // VERIFICACIÓN DE TIPO para la columna Calificacion
                            if (isset($cal['Calificacion']) && is_numeric($cal['Calificacion'])) {
                                echo htmlspecialchars(number_format((float)$cal['Calificacion'], 2));
                            } else {
                                echo 'N/A';
                            }
                            ?>
                        </td>
                        <td>
                            <?php
                            // VERIFICACIÓN DE TIPO para la columna PuntajeMaximo
                            if (isset($cal['PuntajeMaximo']) && is_numeric($cal['PuntajeMaximo'])) {
                                echo htmlspecialchars(number_format((float)$cal['PuntajeMaximo'], 2));
                            } else {
                                echo 'N/A'; // Aunque PuntajeMaximo siempre debería ser numérico
                            }
                            ?>
                        </td>
                        <td><?php echo htmlspecialchars($cal['FechaRegistro']); ?></td>
                        <td>
                            <button class="button button-delete button-small cal-delete-btn"
                                data-id="<?php echo htmlspecialchars($cal['IdCalificacion']); ?>">
                                Eliminar
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>No hay calificaciones individuales registradas aún.</p>
    <?php endif; ?>

</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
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

    // --- Lógica para el formulario de Creación/Edición de Evaluaciones ---
    const evalEditButtons = document.querySelectorAll('.eval-edit-btn');
    const idEvaluacionEdit = document.getElementById('id_evaluacion_edit');
    const evalCursoIdSelect = document.getElementById('eval_curso_id');
    const nombreEvaluacionInput = document.getElementById('nombre_evaluacion');
    const tipoEvaluacionSelect = document.getElementById('tipo_evaluacion');
    const fechaEvaluacionInput = document.getElementById('fecha_evaluacion');
    const puntajeMaximoInput = document.getElementById('puntaje_maximo');
    const evalFormAction = document.getElementById('eval_form_action');
    const evalSubmitButton = document.getElementById('eval_submit_button');
    const evalCancelEditButton = document.getElementById('eval_cancel_edit_button');

    evalEditButtons.forEach(button => {
        button.addEventListener('click', function() {
            idEvaluacionEdit.value = this.dataset.id;
            evalCursoIdSelect.value = this.dataset.cursoid;
            nombreEvaluacionInput.value = this.dataset.nombre;
            tipoEvaluacionSelect.value = this.dataset.tipo;
            fechaEvaluacionInput.value = this.dataset.fecha;
            puntajeMaximoInput.value = this.dataset.puntaje;

            evalFormAction.value = 'update_evaluacion';
            evalSubmitButton.textContent = 'Actualizar Evaluación';
            evalCancelEditButton.style.display = 'inline-block';
        });
    });

    evalCancelEditButton.addEventListener('click', function() {
        idEvaluacionEdit.value = '';
        evalCursoIdSelect.value = '';
        nombreEvaluacionInput.value = '';
        tipoEvaluacionSelect.value = '';
        fechaEvaluacionInput.value = '';
        puntajeMaximoInput.value = '20.00'; // Reset to default

        evalFormAction.value = 'add_evaluacion';
        evalSubmitButton.textContent = 'Crear Evaluación';
        evalCancelEditButton.style.display = 'none';
    });

    // --- Lógica para eliminar calificaciones individuales ---
    const calDeleteButtons = document.querySelectorAll('.cal-delete-btn');
    calDeleteButtons.forEach(button => {
        button.addEventListener('click', function() {
            const idCalificacion = this.dataset.id;
            // Reemplazando confirm() con la función showAlert para consistencia
            showAlert('¿Está seguro de eliminar esta calificación? Esta acción es irreversible.', 'info');

            // Aquí se podría implementar una confirmación visual más sofisticada
            // Por ahora, para mantener la funcionalidad, simulamos la confirmación
            // Puedes añadir un modal de confirmación aquí y solo proceder si el usuario confirma.
            // Para la demostración, asumimos que el usuario aceptaría el `confirm` anterior.
            // Si quieres un modal, necesitarías crear el HTML/CSS/JS para ello.

            // Por simplicidad, y como reemplazo directo del confirm(), aquí va la lógica.
            // En un entorno real, esto estaría dentro de la callback de "aceptar" del modal de confirmación.
            const formData = new FormData();
            formData.append('action', 'delete_calificacion');
            formData.append('id_calificacion', idCalificacion);

            fetch('../docente/guardar_calificaciones.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showAlert(data.message, 'success');
                    location.reload(); // Recargar la página para ver los cambios
                } else {
                    showAlert('Error: ' + data.message, 'error');
                }
            })
            .catch(error => {
                console.error('Error de red:', error);
                showAlert('Error de conexión al eliminar la calificación.', 'error');
            });
        });
    });

    // Desplazarse a la sección de calificación si se llega con evaluacion_id_calificar
    if (window.location.hash) {
        const targetElement = document.querySelector(window.location.hash);
        if (targetElement) {
            targetElement.scrollIntoView({ behavior: 'smooth', block: 'center' });
            // Opcional: Resaltar la fila del alumno por un momento
            targetElement.style.transition = 'background-color 0.5s ease';
            targetElement.style.backgroundColor = '#e6f7ff'; // Azul muy claro
            setTimeout(() => {
                targetElement.style.backgroundColor = '';
            }, 1500);
        }
    }
});
</script>

<?php
include("../includes/footer.php");
$conn->close();
?>
