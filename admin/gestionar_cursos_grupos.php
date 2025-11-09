<?php
// admin/gestionar_cursos_grupos.php (Ahora: Gestión de Clases y Horarios)
include("../includes/auth.php");
include("../includes/db.php");
include("../includes/header.php");
include("../includes/sidebar.php");

// Asegurarse de que solo los administradores puedan acceder a esta página
if ($_SESSION['rol'] !== 'Administrador') {
    header("Location: ../dashboard.php");
    exit();
}

$message = '';
$message_type = '';

// --- Manejar la adición, actualización o eliminación de Clases ---
if (isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'add_clase' || $action === 'update_clase') {
        $materiaId = $_POST['materia_id'] ?? null;
        $grupoId = $_POST['grupo_id'] ?? null;
        $docenteId = $_POST['docente_id'] ?? null;
        $diaSemana = $_POST['dia_semana'] ?? '';
        $horaInicio = $_POST['hora_inicio'] ?? '';
        $horaFin = $_POST['hora_fin'] ?? '';
        $idCurso = $_POST['id_curso'] ?? null; // ID del curso, solo para actualización

        if (empty($materiaId) || empty($grupoId) || empty($docenteId) || empty($diaSemana) || empty($horaInicio) || empty($horaFin)) {
            $message = "Todos los campos son obligatorios.";
            $message_type = "error";
        } else {
            if ($action === 'add_clase') {
                $insert_sql = "INSERT INTO Cursos (MateriaId, GrupoId, DocenteId, DiaSemana, HoraInicio, HoraFin) VALUES (?, ?, ?, ?, ?, ?)";
                $stmt = $conn->prepare($insert_sql);
                if ($stmt) {
                    $stmt->bind_param("iiisss", $materiaId, $grupoId, $docenteId, $diaSemana, $horaInicio, $horaFin);
                    if ($stmt->execute()) {
                        $message = "Clase agregada exitosamente.";
                        $message_type = "success";
                    } else {
                        $message = "Error al agregar clase: " . $stmt->error;
                        $message_type = "error";
                    }
                    $stmt->close();
                } else {
                    $message = "Error al preparar la consulta de adición de clase: " . $conn->error;
                    $message_type = "error";
                }
            } elseif ($action === 'update_clase') {
                if ($idCurso) {
                    $update_sql = "UPDATE Cursos SET MateriaId = ?, GrupoId = ?, DocenteId = ?, DiaSemana = ?, HoraInicio = ?, HoraFin = ? WHERE IdCurso = ?";
                    $stmt = $conn->prepare($update_sql);
                    if ($stmt) {
                        $stmt->bind_param("iiisssi", $materiaId, $grupoId, $docenteId, $diaSemana, $horaInicio, $horaFin, $idCurso);
                        if ($stmt->execute()) {
                            $message = "Clase actualizada exitosamente.";
                            $message_type = "success";
                        } else {
                            $message = "Error al actualizar clase: " . $stmt->error;
                            $message_type = "error";
                        }
                        $stmt->close();
                    } else {
                        $message = "Error al preparar la consulta de actualización de clase: " . $conn->error;
                        $message_type = "error";
                    }
                } else {
                    $message = "ID de curso no especificado para actualizar.";
                    $message_type = "error";
                }
            }
        }
    } elseif ($action === 'delete_clase') {
        $idCurso = $_POST['id_curso'] ?? null;
        if ($idCurso) {
            // Verificar si hay asistencias o calificaciones asociadas a este curso
            $check_asistencias_sql = "SELECT COUNT(*) FROM Asistencias WHERE CursoId = ?";
            $stmt_check_asistencias = $conn->prepare($check_asistencias_sql);
            $stmt_check_asistencias->bind_param("i", $idCurso);
            $stmt_check_asistencias->execute();
            $stmt_check_asistencias->bind_result($asistencia_count);
            $stmt_check_asistencias->fetch();
            $stmt_check_asistencias->close();

            $check_calificaciones_sql = "SELECT COUNT(*) FROM Calificaciones WHERE CursoId = ?";
            $stmt_check_calificaciones = $conn->prepare($check_calificaciones_sql);
            $stmt_check_calificaciones->bind_param("i", $idCurso);
            $stmt_check_calificaciones->execute();
            $stmt_check_calificaciones->bind_result($calificacion_count);
            $stmt_check_calificaciones->fetch();
            $stmt_check_calificaciones->close();

            if ($asistencia_count > 0 || $calificacion_count > 0) {
                $message = "No se puede eliminar la clase porque tiene registros de asistencia o calificaciones asociadas. Elimine esos registros primero.";
                $message_type = "error";
            } else {
                $delete_sql = "DELETE FROM Cursos WHERE IdCurso = ?";
                $stmt = $conn->prepare($delete_sql);
                if ($stmt) {
                    $stmt->bind_param("i", $idCurso);
                    if ($stmt->execute()) {
                        $message = "Clase eliminada exitosamente.";
                        $message_type = "success";
                    } else {
                        $message = "Error al eliminar clase: " . $stmt->error;
                        $message_type = "error";
                    }
                    $stmt->close();
                } else {
                    $message = "Error al preparar la consulta de eliminación: " . $conn->error;
                    $message_type = "error";
                }
            }
        } else {
            $message = "ID de curso no especificado para eliminar.";
            $message_type = "error";
        }
    }
}

// --- Obtener datos para los selectores del formulario ---

// Materias
$materias = [];
$sql_materias = "SELECT IdMateria, NombreMateria FROM Materias ORDER BY NombreMateria";
$result_materias = $conn->query($sql_materias);
while ($row = $result_materias->fetch_assoc()) {
    $materias[] = $row;
}

// Grupos
$grupos = [];
$sql_grupos = "SELECT IdGrupo, NombreGrupo, Nivel, AnioAcademico FROM Grupos ORDER BY AnioAcademico DESC, Nivel, NombreGrupo";
$result_grupos = $conn->query($sql_grupos);
while ($row = $result_grupos->fetch_assoc()) {
    $grupos[] = $row;
}

// Docentes (obtener de la tabla Usuarios con rol Docente)
$docentes = [];
$sql_docentes = "SELECT d.IdDocente, u.NombreCompleto FROM Docentes d JOIN Usuarios u ON d.UsuarioId = u.IdUsuario ORDER BY u.NombreCompleto";
$result_docentes = $conn->query($sql_docentes);
while ($row = $result_docentes->fetch_assoc()) {
    $docentes[] = $row;
}

// --- Obtener Clases/Horarios existentes para mostrar en la tabla ---
$clases_existentes = [];
$sql_clases = "SELECT
                    c.IdCurso,
                    m.NombreMateria,
                    g.NombreGrupo,
                    u.NombreCompleto AS NombreDocente,
                    c.DiaSemana,
                    c.HoraInicio,
                    c.HoraFin,
                    c.MateriaId,
                    c.GrupoId,
                    c.DocenteId
               FROM Cursos c
               JOIN Materias m ON c.MateriaId = m.IdMateria
               JOIN Grupos g ON c.GrupoId = g.IdGrupo
               JOIN Docentes d ON c.DocenteId = d.IdDocente
               JOIN Usuarios u ON d.UsuarioId = u.IdUsuario
               ORDER BY c.DiaSemana, c.HoraInicio";
$result_clases = $conn->query($sql_clases);
if ($result_clases) {
    while ($row = $result_clases->fetch_assoc()) {
        $clases_existentes[] = $row;
    }
} else {
    $message = "Error al cargar clases: " . $conn->error;
    $message_type = "error";
}

?>

<div class="main-content">
    <h2>Gestión de Clases y Horarios</h2>

    <?php if ($message): ?>
        <div class="message <?php echo $message_type; ?>">
            <?php echo $message; ?>
        </div>
    <?php endif; ?>

    <div class="form-container">
        <h3><?php echo (isset($_GET['id_curso']) ? 'Editar Clase' : 'Agregar Nueva Clase'); ?></h3>
        <form action="gestionar_cursos_grupos.php" method="POST">
            <input type="hidden" name="action" id="clase_action" value="add_clase">
            <input type="hidden" name="id_curso" id="id_curso_edit" value="">

            <label for="materia_id">Materia:</label>
            <select id="materia_id" name="materia_id" required>
                <option value="">Selecciona una Materia</option>
                <?php foreach ($materias as $m): ?>
                    <option value="<?php echo htmlspecialchars($m['IdMateria']); ?>"><?php echo htmlspecialchars($m['NombreMateria']); ?></option>
                <?php endforeach; ?>
            </select>

            <label for="grupo_id">Grupo:</label>
            <select id="grupo_id" name="grupo_id" required>
                <option value="">Selecciona un Grupo</option>
                <?php foreach ($grupos as $g): ?>
                    <option value="<?php echo htmlspecialchars($g['IdGrupo']); ?>"><?php echo htmlspecialchars($g['NombreGrupo']) . " (" . htmlspecialchars($g['Nivel']) . " - " . htmlspecialchars($g['AnioAcademico']) . ")"; ?></option>
                <?php endforeach; ?>
            </select>

            <label for="docente_id">Docente:</label>
            <select id="docente_id" name="docente_id" required>
                <option value="">Selecciona un Docente</option>
                <?php foreach ($docentes as $d): ?>
                    <option value="<?php echo htmlspecialchars($d['IdDocente']); ?>"><?php echo htmlspecialchars($d['NombreCompleto']); ?></option>
                <?php endforeach; ?>
            </select>

            <label for="dia_semana">Día de la Semana:</label>
            <select id="dia_semana" name="dia_semana" required>
                <option value="">Selecciona un Día</option>
                <option value="Lunes">Lunes</option>
                <option value="Martes">Martes</option>
                <option value="Miércoles">Miércoles</option>
                <option value="Jueves">Jueves</option>
                <option value="Viernes">Viernes</option>
                <option value="Sábado">Sábado</option>
                <option value="Domingo">Domingo</option>
            </select>

            <label for="hora_inicio">Hora de Inicio:</label>
            <input type="time" id="hora_inicio" name="hora_inicio" required>

            <label for="hora_fin">Hora de Fin:</label>
            <input type="time" id="hora_fin" name="hora_fin" required>

            <div class="form-buttons">
                <button type="submit" class="button button-primary" id="clase_submit_button">Agregar Clase</button>
                <button type="button" class="button button-secondary" id="clase_cancel_edit_button" style="display:none;">Cancelar Edición</button>
            </div>
        </form>
    </div>

    <h3>Clases Registradas</h3>
    <?php if (!empty($clases_existentes)): ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Materia</th>
                    <th>Grupo</th>
                    <th>Docente</th>
                    <th>Día</th>
                    <th>Hora Inicio</th>
                    <th>Hora Fin</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($clases_existentes as $clase): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($clase['IdCurso']); ?></td>
                        <td><?php echo htmlspecialchars($clase['NombreMateria']); ?></td>
                        <td><?php echo htmlspecialchars($clase['NombreGrupo']); ?></td>
                        <td><?php echo htmlspecialchars($clase['NombreDocente']); ?></td>
                        <td><?php echo htmlspecialchars($clase['DiaSemana']); ?></td>
                        <td><?php echo htmlspecialchars(substr($clase['HoraInicio'], 0, 5)); ?></td>
                        <td><?php echo htmlspecialchars(substr($clase['HoraFin'], 0, 5)); ?></td>
                        <td>
                            <button class="button button-edit button-small"
                                data-idcurso="<?php echo htmlspecialchars($clase['IdCurso']); ?>"
                                data-materiaid="<?php echo htmlspecialchars($clase['MateriaId']); ?>"
                                data-grupoid="<?php echo htmlspecialchars($clase['GrupoId']); ?>"
                                data-docenteid="<?php echo htmlspecialchars($clase['DocenteId']); ?>"
                                data-dia="<?php echo htmlspecialchars($clase['DiaSemana']); ?>"
                                data-inicio="<?php echo htmlspecialchars($clase['HoraInicio']); ?>"
                                data-fin="<?php echo htmlspecialchars($clase['HoraFin']); ?>">
                                Editar
                            </button>
                            <form action="gestionar_cursos_grupos.php" method="POST" style="display:inline;">
                                <input type="hidden" name="action" value="delete_clase">
                                <input type="hidden" name="id_curso" value="<?php echo htmlspecialchars($clase['IdCurso']); ?>">
                                <button type="submit" class="button button-delete button-small" onclick="return confirm('¿Está seguro de eliminar esta clase? Esto eliminará también los registros de asistencia y calificaciones asociadas.');">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>No hay clases registradas aún.</p>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const idCursoEdit = document.getElementById('id_curso_edit');
    const materiaSelect = document.getElementById('materia_id');
    const grupoSelect = document.getElementById('grupo_id');
    const docenteSelect = document.getElementById('docente_id');
    const diaSemanaSelect = document.getElementById('dia_semana');
    const horaInicioInput = document.getElementById('hora_inicio');
    const horaFinInput = document.getElementById('hora_fin');
    
    const formAction = document.getElementById('clase_action');
    const submitButton = document.getElementById('clase_submit_button');
    const cancelEditButton = document.getElementById('clase_cancel_edit_button');

    const editButtons = document.querySelectorAll('.button-edit');

    editButtons.forEach(button => {
        button.addEventListener('click', function() {
            // Rellenar el formulario para edición
            idCursoEdit.value = this.dataset.idcurso;
            materiaSelect.value = this.dataset.materiaid;
            grupoSelect.value = this.dataset.grupoid;
            docenteSelect.value = this.dataset.docenteid;
            diaSemanaSelect.value = this.dataset.dia;
            horaInicioInput.value = this.dataset.inicio;
            horaFinInput.value = this.dataset.fin;

            formAction.value = 'update_clase';
            submitButton.textContent = 'Actualizar Clase';
            cancelEditButton.style.display = 'inline-block';
        });
    });

    cancelEditButton.addEventListener('click', function() {
        // Resetear el formulario al modo "Agregar"
        idCursoEdit.value = '';
        materiaSelect.value = ''; // Resetear select
        grupoSelect.value = '';   // Resetear select
        docenteSelect.value = ''; // Resetear select
        diaSemanaSelect.value = ''; // Resetear select
        horaInicioInput.value = '';
        horaFinInput.value = '';

        formAction.value = 'add_clase';
        submitButton.textContent = 'Agregar Clase';
        cancelEditButton.style.display = 'none';
    });
});
</script>

<?php
include("../includes/footer.php");
// Cierra la conexión a la base de datos si está abierta
if (isset($conn) && $conn instanceof mysqli) {
    $conn->close();
}
?>
