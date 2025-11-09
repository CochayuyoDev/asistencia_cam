<?php
include("../includes/auth.php");
include("../includes/db.php");
include("../includes/header.php");
include("../includes/sidebar.php");

if ($_SESSION['rol'] !== 'Administrador') {
    header("Location: /sistema_asistencia/dashboard.php");
    exit();
}

$mensaje = '';
$asignacion_dgm_id = $_GET['asignacion_dgm_id'] ?? null;

// Si no se proporciona una asignación DGM ID, redirigir o mostrar un error
if (!is_numeric($asignacion_dgm_id)) {
    echo '<div class="main-content"><div class="message error">Error: Debes seleccionar una Asignación Docente-Materia-Grupo para gestionar sus horarios.</div></div>';
    include("../includes/footer.php");
    $conn->close();
    exit();
}

// Obtener detalles de la asignación DGM para mostrar en el título
$asignacion_info = null;
$stmt_info = $conn->prepare("SELECT u.NombreCompleto AS Docente, m.NombreMateria AS Materia, g.NombreGrupo AS Grupo, adgm.AnioAcademico
                            FROM AsignacionesDocenteMateriaGrupo adgm
                            JOIN Docentes d ON adgm.DocenteId = d.IdDocente
                            JOIN Usuarios u ON d.UsuarioId = u.IdUsuario
                            JOIN Materias m ON adgm.MateriaId = m.IdMateria
                            JOIN Grupos g ON adgm.GrupoId = g.IdGrupo
                            WHERE adgm.IdAsignacionDGM = ?");
$stmt_info->bind_param("i", $asignacion_dgm_id);
$stmt_info->execute();
$result_info = $stmt_info->get_result();
if ($result_info->num_rows > 0) {
    $asignacion_info = $result_info->fetch_assoc();
}
$stmt_info->close();

if (!$asignacion_info) {
    echo '<div class="main-content"><div class="message error">Error: La Asignación Docente-Materia-Grupo especificada no existe.</div></div>';
    include("../includes/footer.php");
    $conn->close();
    exit();
}


// --- Lógica para agregar, editar y eliminar horarios ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['accion'])) {
        $accion = $_POST['accion'];
        $diaSemana = $_POST['dia_semana'] ?? '';
        $horaInicio = $_POST['hora_inicio'] ?? '';
        $horaFin = $_POST['hora_fin'] ?? '';
        $aula = $_POST['aula'] ?? '';
        $idHorario = $_POST['id_horario'] ?? null; // Para edición y eliminación

        if ($accion === 'agregar') {
            if (!empty($diaSemana) && !empty($horaInicio) && !empty($horaFin)) {
                $stmt = $conn->prepare("INSERT INTO HorariosClase (AsignacionDGMId, DiaSemana, HoraInicio, HoraFin, Aula) VALUES (?, ?, ?, ?, ?)");
                if ($stmt) {
                    $stmt->bind_param("issss", $asignacion_dgm_id, $diaSemana, $horaInicio, $horaFin, $aula);
                    if ($stmt->execute()) {
                        $mensaje = '<div class="message success">Horario agregado exitosamente.</div>';
                    } else {
                        $mensaje = '<div class="message error">Error al agregar horario: ' . $stmt->error . '</div>';
                    }
                    $stmt->close();
                } else {
                    $mensaje = '<div class="message error">Error al preparar la consulta de agregar horario: ' . $conn->error . '</div>';
                }
            } else {
                $mensaje = '<div class="message error">Todos los campos de horario son obligatorios.</div>';
            }
        } elseif ($accion === 'editar') {
            if (!empty($idHorario) && !empty($diaSemana) && !empty($horaInicio) && !empty($horaFin)) {
                $stmt = $conn->prepare("UPDATE HorariosClase SET DiaSemana = ?, HoraInicio = ?, HoraFin = ?, Aula = ? WHERE IdHorario = ? AND AsignacionDGMId = ?");
                if ($stmt) {
                    $stmt->bind_param("ssssii", $diaSemana, $horaInicio, $horaFin, $aula, $idHorario, $asignacion_dgm_id);
                    if ($stmt->execute()) {
                        $mensaje = '<div class="message success">Horario actualizado exitosamente.</div>';
                    } else {
                        $mensaje = '<div class="message error">Error al actualizar horario: ' . $stmt->error . '</div>';
                    }
                    $stmt->close();
                } else {
                    $mensaje = '<div class="message error">Error al preparar la consulta de editar horario: ' . $conn->error . '</div>';
                }
            } else {
                $mensaje = '<div class="message error">Todos los campos de horario son obligatorios para la edición.</div>';
            }
        } elseif ($accion === 'eliminar') {
            if (!empty($idHorario)) {
                $stmt = $conn->prepare("DELETE FROM HorariosClase WHERE IdHorario = ? AND AsignacionDGMId = ?");
                if ($stmt) {
                    $stmt->bind_param("ii", $idHorario, $asignacion_dgm_id);
                    if ($stmt->execute()) {
                        $mensaje = '<div class="message success">Horario eliminado exitosamente.</div>';
                    } else {
                        $mensaje = '<div class="message error">Error al eliminar horario: ' . $stmt->error . '</div>';
                    }
                    $stmt->close();
                } else {
                    $mensaje = '<div class="message error">Error al preparar la consulta de eliminar horario: ' . $conn->error . '</div>';
                }
            } else {
                $mensaje = '<div class="message error">ID de horario no especificado para eliminar.</div>';
            }
        }
    }
}

// Obtener horarios existentes para esta asignación DGM
$horarios_existentes = [];
$sql_horarios = "SELECT IdHorario, DiaSemana, HoraInicio, HoraFin, Aula FROM HorariosClase WHERE AsignacionDGMId = ? ORDER BY FIELD(DiaSemana, 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'), HoraInicio";
$stmt_horarios = $conn->prepare($sql_horarios);
$stmt_horarios->bind_param("i", $asignacion_dgm_id);
$stmt_horarios->execute();
$result_horarios = $stmt_horarios->get_result();
while ($row = $result_horarios->fetch_assoc()) {
    $horarios_existentes[] = $row;
}
$stmt_horarios->close();

?>

<div class="main-content">
    <h2>Gestionar Horarios para <?php echo htmlspecialchars($asignacion_info['Materia']) . " - " . htmlspecialchars($asignacion_info['Grupo']) . " (" . htmlspecialchars($asignacion_info['Docente']) . ", " . htmlspecialchars($asignacion_info['AnioAcademico']) . ")"; ?></h2>

    <?php echo $mensaje; ?>

    <div class="form-container">
        <h3><?php echo (isset($_GET['id_horario']) ? 'Editar Horario' : 'Agregar Nuevo Horario'); ?></h3>
        <form action="horarios.php?asignacion_dgm_id=<?php echo htmlspecialchars($asignacion_dgm_id); ?>" method="POST">
            <input type="hidden" name="accion" id="horario_accion" value="agregar">
            <input type="hidden" name="id_horario" id="id_horario_edit" value="">

            <label for="dia_semana">Día de la Semana:</label>
            <select id="dia_semana" name="dia_semana" required>
                <option value="">Selecciona un día</option>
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

            <label for="aula">Aula:</label>
            <input type="text" id="aula" name="aula" placeholder="Ej: Aula 101, Laboratorio" required>

            <div class="form-buttons">
                <button type="submit" class="button button-primary" id="horario_submit_button">Agregar Horario</button>
                <button type="button" class="button button-secondary" id="horario_cancel_edit_button" style="display:none;">Cancelar Edición</button>
            </div>
        </form>
    </div>

    <h3>Horarios Registrados</h3>
    <?php if (!empty($horarios_existentes)): ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Día</th>
                    <th>Hora Inicio</th>
                    <th>Hora Fin</th>
                    <th>Aula</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($horarios_existentes as $horario): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($horario['IdHorario']); ?></td>
                        <td><?php echo htmlspecialchars($horario['DiaSemana']); ?></td>
                        <td><?php echo htmlspecialchars(substr($horario['HoraInicio'], 0, 5)); ?></td>
                        <td><?php echo htmlspecialchars(substr($horario['HoraFin'], 0, 5)); ?></td>
                        <td><?php echo htmlspecialchars($horario['Aula']); ?></td>
                        <td>
                            <button class="button button-edit button-small"
                                data-id="<?php echo htmlspecialchars($horario['IdHorario']); ?>"
                                data-dia="<?php echo htmlspecialchars($horario['DiaSemana']); ?>"
                                data-inicio="<?php echo htmlspecialchars($horario['HoraInicio']); ?>"
                                data-fin="<?php echo htmlspecialchars($horario['HoraFin']); ?>"
                                data-aula="<?php echo htmlspecialchars($horario['Aula']); ?>">
                                Editar
                            </button>
                            <form action="horarios.php?asignacion_dgm_id=<?php echo htmlspecialchars($asignacion_dgm_id); ?>" method="POST" style="display:inline;">
                                <input type="hidden" name="accion" value="eliminar">
                                <input type="hidden" name="id_horario" value="<?php echo htmlspecialchars($horario['IdHorario']); ?>">
                                <button type="submit" class="button button-delete button-small" onclick="return confirm('¿Está seguro de eliminar este horario?');">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>No hay horarios registrados para esta asignación.</p>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const editButtons = document.querySelectorAll('.button-edit');
    const formActionInput = document.getElementById('horario_accion');
    const idHorarioEditInput = document.getElementById('id_horario_edit');
    const diaSemanaSelect = document.getElementById('dia_semana');
    const horaInicioInput = document.getElementById('hora_inicio');
    const horaFinInput = document.getElementById('hora_fin');
    const aulaInput = document.getElementById('aula');
    const submitButton = document.getElementById('horario_submit_button');
    const cancelEditButton = document.getElementById('horario_cancel_edit_button');

    editButtons.forEach(button => {
        button.addEventListener('click', function() {
            idHorarioEditInput.value = this.dataset.id;
            diaSemanaSelect.value = this.dataset.dia;
            horaInicioInput.value = this.dataset.inicio;
            horaFinInput.value = this.dataset.fin;
            aulaInput.value = this.dataset.aula;

            formActionInput.value = 'editar';
            submitButton.textContent = 'Actualizar Horario';
            cancelEditButton.style.display = 'inline-block';
        });
    });

    cancelEditButton.addEventListener('click', function() {
        // Resetear el formulario a su estado original de "Agregar"
        idHorarioEditInput.value = '';
        diaSemanaSelect.value = '';
        horaInicioInput.value = '';
        horaFinInput.value = '';
        aulaInput.value = '';

        formActionInput.value = 'agregar';
        submitButton.textContent = 'Agregar Horario';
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
