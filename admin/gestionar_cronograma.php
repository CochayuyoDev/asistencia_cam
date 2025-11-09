<?php
// admin/gestionar_cronograma.php
include("../includes/auth.php");
include("../includes/db.php");
include("../includes/header.php");
include("../includes/sidebar.php");

if ($_SESSION['rol'] !== 'Administrador') {
    header("Location: ../dashboard.php");
    exit();
}

// --- Handle Add/Update Cronograma Item ---
if (isset($_POST['action'])) {
    $titulo = $_POST['titulo'] ?? '';
    $descripcion = $_POST['descripcion'] ?? '';
    $fechaActividad = $_POST['fecha'] ?? ''; // Mapea a FechaActividad
    $horaInicio = $_POST['hora'] ?? '';   // Mapea a HoraInicio
    $horaFin = $_POST['hora_fin'] ?? NULL; // Si agregaste el campo 'hora_fin' al formulario
    $lugar = $_POST['lugar'] ?? NULL; // Si agregaste el campo 'lugar' al formulario
    $dirigidoA = $_POST['dirigido_a'] ?? 'Todos'; // Por defecto 'Todos'
    $grupoDestinoId = isset($_POST['grupo_destino_id']) && $_POST['grupo_destino_id'] !== '' ? $_POST['grupo_destino_id'] : NULL;
    $publicadoPorId = $_SESSION['usuario_id']; // Current admin user

    if (empty($titulo) || empty($descripcion) || empty($fechaActividad) || empty($horaInicio)) {
        echo "<div class='message error'>Todos los campos obligatorios (Título, Descripción, Fecha y Hora de Inicio) deben ser completados.</div>";
    } else {
        if ($_POST['action'] === 'add_cronograma') {
            $insert_sql = "INSERT INTO CronogramaActividades (Titulo, Descripcion, FechaActividad, HoraInicio, HoraFin, Lugar, PublicadoPorId, DirigidoA, GrupoDestinoId) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($insert_sql);
            if ($stmt) {
                $stmt->bind_param("ssssssisi", $titulo, $descripcion, $fechaActividad, $horaInicio, $horaFin, $lugar, $publicadoPorId, $dirigidoA, $grupoDestinoId);
                if ($stmt->execute()) {
                    echo "<div class='message success'>Actividad de cronograma agregada exitosamente.</div>";
                } else {
                    echo "<div class='message error'>Error al agregar actividad al cronograma: " . $stmt->error . "</div>";
                }
                $stmt->close();
            } else {
                echo "<div class='message error'>Error al preparar la consulta de adición de cronograma: " . $conn->error . "</div>";
            }
        } elseif ($_POST['action'] === 'update_cronograma') {
            $idActividad = $_POST['id_actividad'] ?? null;
            if ($idActividad) {
                $update_sql = "UPDATE CronogramaActividades SET Titulo = ?, Descripcion = ?, FechaActividad = ?, HoraInicio = ?, HoraFin = ?, Lugar = ?, DirigidoA = ?, GrupoDestinoId = ? WHERE IdActividad = ?";
                $stmt = $conn->prepare($update_sql);
                if ($stmt) {
                    $stmt->bind_param("ssssssiii", $titulo, $descripcion, $fechaActividad, $horaInicio, $horaFin, $lugar, $dirigidoA, $grupoDestinoId, $idActividad);
                    if ($stmt->execute()) {
                        echo "<div class='message success'>Actividad de cronograma actualizada exitosamente.</div>";
                    } else {
                        echo "<div class='message error'>Error al actualizar actividad del cronograma: " . $stmt->error . "</div>";
                    }
                    $stmt->close();
                } else {
                    echo "<div class='message error'>Error al preparar la consulta de actualización de cronograma: " . $conn->error . "</div>";
                }
            } else {
                echo "<div class='message error'>ID de actividad no especificado para actualizar.</div>";
            }
        }
    }
}

// --- Handle Delete Cronograma Item ---
if (isset($_POST['action']) && $_POST['action'] === 'delete_cronograma') {
    $idActividad = $_POST['id_actividad'] ?? null;
    if ($idActividad) {
        $delete_sql = "DELETE FROM CronogramaActividades WHERE IdActividad = ?";
        $stmt = $conn->prepare($delete_sql);
        if ($stmt) {
            $stmt->bind_param("i", $idActividad);
            if ($stmt->execute()) {
                echo "<div class='message success'>Actividad de cronograma eliminada exitosamente.</div>";
            } else {
                echo "<div class='message error'>Error al eliminar actividad del cronograma: " . $stmt->error . "</div>";
            }
            $stmt->close();
        } else {
            echo "<div class='message error'>Error al preparar la consulta de eliminación de cronograma: " . $conn->error . "</div>";
        }
    } else {
        echo "<div class='message error'>ID de actividad no especificado para eliminar.</div>";
    }
}

// --- Fetch Cronograma Activities for Display ---
$cronograma_actividades = [];
$sql_cronograma = "SELECT ca.IdActividad, ca.Titulo, ca.Descripcion, ca.FechaActividad, ca.HoraInicio, ca.HoraFin, ca.Lugar, ca.DirigidoA, g.NombreGrupo AS GrupoDestinoNombre
                   FROM CronogramaActividades ca
                   LEFT JOIN Grupos g ON ca.GrupoDestinoId = g.IdGrupo
                   ORDER BY ca.FechaActividad DESC, ca.HoraInicio DESC";
$result_cronograma = $conn->query($sql_cronograma);

if ($result_cronograma) {
    while ($row = $result_cronograma->fetch_assoc()) {
        $cronograma_actividades[] = $row;
    }
} else {
    echo "<div class='message error'>Error al cargar actividades del cronograma: " . $conn->error . "</div>";
}

// --- Fetch Grupos for Select Option ---
$grupos_disponibles = [];
$sql_grupos = "SELECT IdGrupo, NombreGrupo FROM Grupos ORDER BY NombreGrupo";
$result_grupos = $conn->query($sql_grupos);
if ($result_grupos) {
    while ($row = $result_grupos->fetch_assoc()) {
        $grupos_disponibles[] = $row;
    }
} else {
    echo "<div class='message error'>Error al cargar grupos: " . $conn->error . "</div>";
}

?>

<div class="main-content">
    <h2>Gestión de Cronograma de Actividades</h2>

    <div class="form-container">
        <h3>Crear/Editar Actividad</h3>
        <form action="gestionar_cronograma.php" method="POST">
            <input type="hidden" name="action" id="cronograma_form_action" value="add_cronograma">
            <input type="hidden" name="id_actividad" id="id_actividad_edit" value="">

            <label for="titulo">Título de la Actividad:</label>
            <input type="text" id="titulo" name="titulo" required placeholder="Ej: Reunión de Padres, Examen Final">

            <label for="descripcion">Descripción:</label>
            <textarea id="descripcion" name="descripcion" rows="4" required placeholder="Detalles de la actividad..."></textarea>

            <label for="fecha">Fecha de la Actividad:</label>
            <input type="date" id="fecha" name="fecha" required>

            <label for="hora">Hora de Inicio:</label>
            <input type="time" id="hora" name="hora" required>

            <label for="hora_fin">Hora de Fin (opcional):</label>
            <input type="time" id="hora_fin" name="hora_fin">

            <label for="lugar">Lugar (opcional):</label>
            <input type="text" id="lugar" name="lugar" placeholder="Ej: Auditorio, Aula Magna">

            <label for="dirigido_a">Dirigido a:</label>
            <select id="dirigido_a" name="dirigido_a" required>
                <option value="Todos">Todos</option>
                <option value="Administradores">Administradores</option>
                <option value="Profesores">Profesores</option>
                <option value="Alumnos">Alumnos</option>
                <option value="Padres">Padres</option>
                <option value="Grupo">Grupo Específico</option>
            </select>

            <div id="grupo_destino_div" style="display:none; margin-top: 15px;">
                <label for="grupo_destino_id">Seleccionar Grupo:</label>
                <select id="grupo_destino_id" name="grupo_destino_id">
                    <option value="">-- Selecciona un grupo --</option>
                    <?php foreach ($grupos_disponibles as $grupo): ?>
                        <option value="<?php echo htmlspecialchars($grupo['IdGrupo']); ?>"><?php echo htmlspecialchars($grupo['NombreGrupo']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-buttons">
                <button type="submit" class="button button-primary" id="cronograma_submit_button">Agregar Actividad</button>
                <button type="button" class="button button-secondary" id="cronograma_cancel_edit_button" style="display:none;">Cancelar Edición</button>
            </div>
        </form>
    </div>

    <h3>Actividades Programadas</h3>
    <?php if (!empty($cronograma_actividades)): ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Título</th>
                    <th>Descripción</th>
                    <th>Fecha</th>
                    <th>Hora Inicio</th>
                    <th>Hora Fin</th>
                    <th>Lugar</th>
                    <th>Dirigido A</th>
                    <th>Grupo</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($cronograma_actividades as $actividad): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($actividad['IdActividad']); ?></td>
                        <td><?php echo htmlspecialchars($actividad['Titulo']); ?></td>
                        <td><?php echo nl2br(htmlspecialchars($actividad['Descripcion'])); ?></td>
                        <td><?php echo htmlspecialchars($actividad['FechaActividad']); ?></td>
                        <td><?php echo htmlspecialchars(substr($actividad['HoraInicio'], 0, 5)); ?></td>
                        <td><?php echo htmlspecialchars(substr($actividad['HoraFin'] ?? 'N/A', 0, 5)); ?></td>
                        <td><?php echo htmlspecialchars($actividad['Lugar'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($actividad['DirigidoA']); ?></td>
                        <td><?php echo htmlspecialchars($actividad['GrupoDestinoNombre'] ?? 'N/A'); ?></td>
                        <td>
                            <button class="button button-edit button-small"
                                data-id="<?php echo htmlspecialchars($actividad['IdActividad']); ?>"
                                data-titulo="<?php echo htmlspecialchars($actividad['Titulo']); ?>"
                                data-descripcion="<?php echo htmlspecialchars($actividad['Descripcion']); ?>"
                                data-fecha="<?php echo htmlspecialchars($actividad['FechaActividad']); ?>"
                                data-hora="<?php echo htmlspecialchars($actividad['HoraInicio']); ?>"
                                data-hora-fin="<?php echo htmlspecialchars($actividad['HoraFin'] ?? ''); ?>"
                                data-lugar="<?php echo htmlspecialchars($actividad['Lugar'] ?? ''); ?>"
                                data-dirigido="<?php echo htmlspecialchars($actividad['DirigidoA']); ?>"
                                data-grupo="<?php echo htmlspecialchars($actividad['GrupoDestinoId'] ?? ''); ?>">
                                Editar
                            </button>
                            <form action="gestionar_cronograma.php" method="POST" style="display:inline;">
                                <input type="hidden" name="action" value="delete_cronograma">
                                <input type="hidden" name="id_actividad" value="<?php echo htmlspecialchars($actividad['IdActividad']); ?>">
                                <button type="submit" class="button button-delete button-small" onclick="return confirm('¿Está seguro de eliminar esta actividad del cronograma?');">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>No hay actividades programadas en el cronograma.</p>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const dirigidoASelect = document.getElementById('dirigido_a');
    const grupoDestinoDiv = document.getElementById('grupo_destino_div');
    const grupoDestinoSelect = document.getElementById('grupo_destino_id');

    function toggleGrupoDestino() {
        if (dirigidoASelect.value === 'Grupo') {
            grupoDestinoDiv.style.display = 'block';
            grupoDestinoSelect.setAttribute('required', 'required');
        } else {
            grupoDestinoDiv.style.display = 'none';
            grupoDestinoSelect.removeAttribute('required');
            grupoDestinoSelect.value = ''; // Clear selection when hidden
        }
    }

    // Initial call to set visibility based on default/loaded value
    toggleGrupoDestino();

    // Event listener for changes
    dirigidoASelect.addEventListener('change', toggleGrupoDestino);

    // --- Lógica para rellenar el formulario al editar ---
    const editButtons = document.querySelectorAll('.button-edit');
    const idActividadEdit = document.getElementById('id_actividad_edit');
    const tituloInput = document.getElementById('titulo');
    const descripcionTextarea = document.getElementById('descripcion');
    const fechaInput = document.getElementById('fecha');
    const horaInput = document.getElementById('hora');
    const horaFinInput = document.getElementById('hora_fin'); // Nuevo
    const lugarInput = document.getElementById('lugar'); // Nuevo

    const formAction = document.getElementById('cronograma_form_action');
    const submitButton = document.getElementById('cronograma_submit_button');
    const cancelEditButton = document.getElementById('cronograma_cancel_edit_button');

    editButtons.forEach(button => {
        button.addEventListener('click', function() {
            idActividadEdit.value = this.dataset.id;
            tituloInput.value = this.dataset.titulo;
            descripcionTextarea.value = this.dataset.descripcion;
            fechaInput.value = this.dataset.fecha;
            horaInput.value = this.dataset.hora;
            horaFinInput.value = this.dataset.horaFin || ''; // Nuevo, maneja si es nulo
            lugarInput.value = this.dataset.lugar || ''; // Nuevo, maneja si es nulo

            dirigidoASelect.value = this.dataset.dirigido; // Set dirigido_a
            grupoDestinoSelect.value = this.dataset.grupo || ''; // Set grupo_destino_id

            toggleGrupoDestino(); // Update visibility based on loaded data

            formAction.value = 'update_cronograma';
            submitButton.textContent = 'Actualizar Actividad';
            cancelEditButton.style.display = 'inline-block';
        });
    });

    cancelEditButton.addEventListener('click', function() {
        idActividadEdit.value = '';
        tituloInput.value = '';
        descripcionTextarea.value = '';
        fechaInput.value = '';
        horaInput.value = '';
        horaFinInput.value = ''; // Nuevo
        lugarInput.value = ''; // Nuevo
        
        dirigidoASelect.value = 'Todos'; // Reset to default 'Todos'
        grupoDestinoSelect.value = ''; // Clear group selection

        toggleGrupoDestino(); // Hide group select and remove required

        formAction.value = 'add_cronograma';
        submitButton.textContent = 'Agregar Actividad';
        cancelEditButton.style.display = 'none';
    });
});
</script>

<?php
include("../includes/footer.php");
$conn->close();
?>
