<?php
// docente/incidentes.php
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

// --- Manejar el reporte, actualización o eliminación de Incidentes ---
if (isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'report_incidente' || $action === 'update_incidente') {
        $alumnoId = $_POST['alumno_id'] ?? null;
        $tipoIncidente = $_POST['tipo_incidente'] ?? '';
        $descripcion = $_POST['descripcion'] ?? '';
        $fechaIncidente = $_POST['fecha_incidente'] ?? '';
        $idIncidente = $_POST['id_incidente'] ?? null; // Solo para actualización

        if (empty($alumnoId) || empty($tipoIncidente) || empty($descripcion) || empty($fechaIncidente)) {
            $mensaje = "Todos los campos obligatorios deben ser completados.";
            $message_type = "error";
        } else {
            if ($action === 'report_incidente') {
                // CORREGIDO: Usar ReportadoPorId en lugar de ReportadoPorDocenteId
                $insert_sql = "INSERT INTO Incidentes (AlumnoId, TipoIncidente, Descripcion, FechaIncidente, ReportadoPorId) VALUES (?, ?, ?, ?, ?)";
                $stmt = $conn->prepare($insert_sql);
                if ($stmt) {
                    // El id_docente aquí es el id del usuario (Usuarios.IdUsuario), no Docentes.IdDocente
                    // ya que ReportadoPorId referencia a Usuarios.IdUsuario
                    $stmt->bind_param("isssi", $alumnoId, $tipoIncidente, $descripcion, $fechaIncidente, $docente_usuario_id);
                    if ($stmt->execute()) {
                        $mensaje = "Incidente reportado exitosamente.";
                        $message_type = "success";
                    } else {
                        $mensaje = "Error al reportar incidente: " . $stmt->error;
                        $message_type = "error";
                    }
                    $stmt->close();
                } else {
                    $mensaje = "Error al preparar la consulta de reporte de incidente: " . $conn->error;
                    $message_type = "error";
                }
            } elseif ($action === 'update_incidente') {
                if ($idIncidente) {
                    // CORREGIDO: Usar ReportadoPorId en lugar de ReportadoPorDocenteId en el WHERE
                    $update_sql = "UPDATE Incidentes SET AlumnoId = ?, TipoIncidente = ?, Descripcion = ?, FechaIncidente = ? WHERE IdIncidente = ? AND ReportadoPorId = ?";
                    $stmt = $conn->prepare($update_sql);
                    if ($stmt) {
                        $stmt->bind_param("isssii", $alumnoId, $tipoIncidente, $descripcion, $fechaIncidente, $idIncidente, $docente_usuario_id);
                        if ($stmt->execute()) {
                            if ($stmt->affected_rows > 0) {
                                $mensaje = "Incidente actualizado exitosamente.";
                                $message_type = "success";
                            } else {
                                $mensaje = "No se pudo actualizar el incidente (verifique que tenga permiso).";
                                $message_type = "info";
                            }
                        } else {
                            $mensaje = "Error al actualizar incidente: " . $stmt->error;
                            $message_type = "error";
                        }
                        $stmt->close();
                    } else {
                        $mensaje = "Error al preparar la consulta de actualización de incidente: " . $conn->error;
                        $message_type = "error";
                    }
                } else {
                    $mensaje = "ID de incidente no especificado para actualizar.";
                    $message_type = "error";
                }
            }
        }
    } elseif ($action === 'delete_incidente') {
        $idIncidente = $_POST['id_incidente'] ?? null;
        if ($idIncidente) {
            // CORREGIDO: Usar ReportadoPorId en lugar de ReportadoPorDocenteId en el WHERE
            $delete_sql = "DELETE FROM Incidentes WHERE IdIncidente = ? AND ReportadoPorId = ?";
            $stmt = $conn->prepare($delete_sql);
            if ($stmt) {
                $stmt->bind_param("ii", $idIncidente, $docente_usuario_id);
                if ($stmt->execute()) {
                    if ($stmt->affected_rows > 0) {
                        $mensaje = "Incidente eliminado exitosamente.";
                        $message_type = "success";
                    } else {
                        $mensaje = "No tienes permiso para eliminar este incidente o no existe.";
                        $message_type = "info";
                    }
                } else {
                    $mensaje = "Error al eliminar incidente: " . $stmt->error;
                    $message_type = "error";
                }
                $stmt->close();
            } else {
                $mensaje = "Error al preparar la consulta de eliminación de incidente: " . $conn->error;
                $message_type = "error";
            }
        } else {
            $mensaje = "ID de incidente no especificado para eliminar.";
            $message_type = "error";
        }
    }
}

// --- Obtener alumnos disponibles para el select (solo de los grupos del docente actual) ---
$alumnos_disponibles = [];
// Obtener los grupos del docente
$grupos_docente = [];
$sql_grupos_docente = "SELECT GrupoId FROM Cursos WHERE DocenteId = ?";
$stmt_grupos_docente = $conn->prepare($sql_grupos_docente);
if ($stmt_grupos_docente) {
    $stmt_grupos_docente->bind_param("i", $id_docente);
    $stmt_grupos_docente->execute();
    $result_grupos_docente = $stmt_grupos_docente->get_result();
    while($row = $result_grupos_docente->fetch_assoc()) {
        $grupos_docente[] = $row['GrupoId'];
    }
    $stmt_grupos_docente->close();
}

if (!empty($grupos_docente)) {
    $placeholders = implode(',', array_fill(0, count($grupos_docente), '?'));
    $sql_alumnos = "SELECT DISTINCT a.IdAlumno, u.NombreCompleto, a.Matricula
                    FROM Alumnos a
                    JOIN Usuarios u ON a.UsuarioId = u.IdUsuario
                    JOIN Matriculas m ON a.IdAlumno = m.AlumnoId
                    WHERE m.GrupoId IN ($placeholders)
                    ORDER BY u.NombreCompleto";
    $stmt_alumnos = $conn->prepare($sql_alumnos);
    if ($stmt_alumnos) {
        $types = str_repeat('i', count($grupos_docente));
        // Usar call_user_func_array para bind_param con un número dinámico de parámetros
        $refs = [];
        foreach ($grupos_docente as $key => $value) {
            $refs[$key] = &$grupos_docente[$key];
        }
        call_user_func_array([$stmt_alumnos, 'bind_param'], array_merge([$types], $refs));

        $stmt_alumnos->execute();
        $result_alumnos = $stmt_alumnos->get_result();
        while ($row = $result_alumnos->fetch_assoc()) {
            $alumnos_disponibles[] = $row;
        }
        $stmt_alumnos->close();
    }
}


// --- Obtener incidentes reportados por el docente actual ---
$incidentes_reportados = [];
$sql_incidentes = "SELECT
                        i.IdIncidente,
                        u.NombreCompleto AS NombreAlumno,
                        al.Matricula,
                        i.TipoIncidente,
                        i.Descripcion,
                        i.FechaIncidente,
                        i.AlumnoId -- Incluir AlumnoId para el botón de edición
                   FROM Incidentes i
                   JOIN Alumnos al ON i.AlumnoId = al.IdAlumno
                   JOIN Usuarios u ON al.UsuarioId = u.IdUsuario
                   WHERE i.ReportadoPorId = ?
                   ORDER BY i.FechaIncidente DESC, u.NombreCompleto";
$stmt_incidentes = $conn->prepare($sql_incidentes);
if ($stmt_incidentes) {
    // Aquí usamos $docente_usuario_id porque ReportadoPorId en Incidentes
    // es un IdUsuario (referencia a Usuarios.IdUsuario), no un IdDocente.
    $stmt_incidentes->bind_param("i", $docente_usuario_id);
    $stmt_incidentes->execute();
    $result_incidentes = $stmt_incidentes->get_result();
    while ($row = $result_incidentes->fetch_assoc()) {
        $incidentes_reportados[] = $row;
    }
    $stmt_incidentes->close();
} else {
    $mensaje = "Error al cargar incidentes reportados: " . $conn->error;
    $message_type = "error";
}

?>

<div class="main-content">
    <h2>Gestión de Conducta e Incidentes</h2>

    <?php if ($mensaje): ?>
        <div class="message <?php echo $message_type; ?>">
            <?php echo $mensaje; ?>
        </div>
    <?php endif; ?>

    <div class="form-container">
        <h3>Reportar Nuevo Incidente</h3>
        <form action="incidentes.php" method="POST">
            <input type="hidden" name="action" id="incidente_form_action" value="report_incidente">
            <input type="hidden" name="id_incidente" id="id_incidente_edit" value="">
            
            <label for="alumno_id">Alumno:</label>
            <select id="alumno_id" name="alumno_id" required>
                <option value="">Selecciona un Alumno</option>
                <?php foreach ($alumnos_disponibles as $alumno): ?>
                    <option value="<?php echo htmlspecialchars($alumno['IdAlumno']); ?>"><?php echo htmlspecialchars($alumno['NombreCompleto']) . " (Matrícula: " . htmlspecialchars($alumno['Matricula']) . ")"; ?></option>
                <?php endforeach; ?>
            </select>

            <label for="tipo_incidente">Tipo de Incidente:</label>
            <select id="tipo_incidente" name="tipo_incidente" required>
                <option value="">Selecciona un Tipo</option>
                <option value="Falta de respeto">Falta de respeto</option>
                <option value="Indisciplina">Indisciplina</option>
                <option value="Acoso">Acoso</option>
                <option value="Incumplimiento de normas">Incumplimiento de normas</option>
                <option value="Daño a la propiedad">Daño a la propiedad</option>
                <option value="Otro">Otro</option>
            </select>

            <label for="descripcion">Descripción del Incidente:</label>
            <textarea id="descripcion" name="descripcion" rows="5" required placeholder="Detalles del incidente y acciones tomadas..."></textarea>

            <label for="fecha_incidente">Fecha del Incidente:</label>
            <input type="date" id="fecha_incidente" name="fecha_incidente" value="<?php echo date('Y-m-d'); ?>" required>

            <div class="form-buttons">
                <button type="submit" class="button button-primary" id="incidente_submit_button">Reportar Incidente</button>
                <button type="button" class="button button-secondary" id="incidente_cancel_edit_button" style="display:none;">Cancelar Edición</button>
            </div>
        </form>
    </div>

    <h3>Incidentes Reportados</h3>
    <?php if (!empty($incidentes_reportados)): ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Alumno</th>
                    <th>Tipo</th>
                    <th>Descripción</th>
                    <th>Fecha</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($incidentes_reportados as $incidente): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($incidente['IdIncidente']); ?></td>
                        <td><?php echo htmlspecialchars($incidente['NombreAlumno'] . " (" . $incidente['Matricula'] . ")"); ?></td>
                        <td><?php echo htmlspecialchars($incidente['TipoIncidente']); ?></td>
                        <td><?php echo nl2br(htmlspecialchars($incidente['Descripcion'])); ?></td>
                        <td><?php echo htmlspecialchars($incidente['FechaIncidente']); ?></td>
                        <td>
                            <button class="button button-edit button-small edit-btn"
                                data-id="<?php echo htmlspecialchars($incidente['IdIncidente']); ?>"
                                data-alumno="<?php echo htmlspecialchars($incidente['AlumnoId']); ?>"
                                data-tipo="<?php echo htmlspecialchars($incidente['TipoIncidente']); ?>"
                                data-descripcion="<?php echo htmlspecialchars($incidente['Descripcion']); ?>"
                                data-fecha="<?php echo htmlspecialchars($incidente['FechaIncidente']); ?>">
                                Editar
                            </button>
                            <form action="incidentes.php" method="POST" class="form-inline-display" onsubmit="return confirm('¿Está seguro de eliminar este incidente?');">
                                <input type="hidden" name="action" value="delete_incidente">
                                <input type="hidden" name="id_incidente" value="<?php echo htmlspecialchars($incidente['IdIncidente']); ?>">
                                <button type="submit" class="button button-delete button-small">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>No se han reportado incidentes aún.</p>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const editButtons = document.querySelectorAll('.edit-btn');
    const idIncidenteEdit = document.getElementById('id_incidente_edit');
    const alumnoSelect = document.getElementById('alumno_id');
    const tipoIncidenteSelect = document.getElementById('tipo_incidente');
    const descripcionTextarea = document.getElementById('descripcion');
    const fechaIncidenteInput = document.getElementById('fecha_incidente');
    const incidenteFormAction = document.getElementById('incidente_form_action');
    const incidenteSubmitButton = document.getElementById('incidente_submit_button');
    const incidenteCancelEditButton = document.getElementById('incidente_cancel_edit_button');

    editButtons.forEach(button => {
        button.addEventListener('click', function() {
            idIncidenteEdit.value = this.dataset.id;
            alumnoSelect.value = this.dataset.alumno;
            tipoIncidenteSelect.value = this.dataset.tipo;
            
            // CORREGIDO: Descodificar entidades HTML y saltos de línea para la descripción
            const tempDiv = document.createElement('div');
            tempDiv.innerHTML = this.dataset.descripcion;
            descripcionTextarea.value = tempDiv.textContent || tempDiv.innerText || '';

            fechaIncidenteInput.value = this.dataset.fecha;

            incidenteFormAction.value = 'update_incidente';
            incidenteSubmitButton.textContent = 'Actualizar Incidente';
            incidenteCancelEditButton.style.display = 'inline-block';
        });
    });

    incidenteCancelEditButton.addEventListener('click', function() {
        idIncidenteEdit.value = '';
        alumnoSelect.value = '';
        tipoIncidenteSelect.value = '';
        descripcionTextarea.value = '';
        fechaIncidenteInput.value = '<?php echo date('Y-m-d'); ?>'; // Resetear a la fecha actual

        incidenteFormAction.value = 'report_incidente';
        incidenteSubmitButton.textContent = 'Reportar Incidente';
        incidenteCancelEditButton.style.display = 'none';
    });
});
</script>

<?php
include("../includes/footer.php");
$conn->close();
?>
