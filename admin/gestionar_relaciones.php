<?php
// gestionar_relaciones.php
include("../includes/auth.php"); // Assuming this path is correct from admin/
include("../includes/db.php");
include("../includes/header.php");
include("../includes/sidebar.php");

// Ensure only administrators can access this page
if ($_SESSION['rol'] !== 'Administrador') {
    header("Location: ../dashboard.php");
    exit();
}

$message = '';
$message_type = '';

// --- Handle Add Relationship ---
if (isset($_POST['action']) && $_POST['action'] === 'add_relacion') {
    $padreId = $_POST['padre_id'] ?? null;
    $alumnoId = $_POST['alumno_id'] ?? null;

    // Basic validation
    if (!empty($padreId) && !empty($alumnoId)) {
        // Check if relationship already exists
        $check_sql = "SELECT COUNT(*) FROM PadreAlumno WHERE PadreId = ? AND AlumnoId = ?";
        $stmt_check = $conn->prepare($check_sql);
        if ($stmt_check) {
            $stmt_check->bind_param("ii", $padreId, $alumnoId);
            $stmt_check->execute();
            $stmt_check->bind_result($count);
            $stmt_check->fetch();
            $stmt_check->close();

            if ($count == 0) {
                $insert_sql = "INSERT INTO PadreAlumno (PadreId, AlumnoId) VALUES (?, ?)";
                $stmt = $conn->prepare($insert_sql);
                if ($stmt) {
                    $stmt->bind_param("ii", $padreId, $alumnoId);
                    if ($stmt->execute()) {
                        $message = "Relación padre-alumno agregada exitosamente.";
                        $message_type = "success";
                    } else {
                        $message = "Error al agregar relación: " . $stmt->error;
                        $message_type = "error";
                    }
                    $stmt->close();
                } else {
                    $message = "Error al preparar la consulta de adición de relación: " . $conn->error;
                    $message_type = "error";
                }
            } else {
                $message = "La relación padre-alumno ya existe.";
                $message_type = "info";
            }
        } else {
            $message = "Error al verificar relación existente: " . $conn->error;
            $message_type = "error";
        }
    } else {
        $message = "Por favor, selecciona tanto al padre como al alumno.";
        $message_type = "error";
    }
}

// --- Handle Delete Relationship ---
if (isset($_POST['action']) && $_POST['action'] === 'eliminar_relacion') {
    $idRelacion = $_POST['id_relacion'] ?? null;
    if ($idRelacion) {
        $delete_sql = "DELETE FROM PadreAlumno WHERE IdPadreAlumno = ?";
        $stmt = $conn->prepare($delete_sql);
        if ($stmt) {
            $stmt->bind_param("i", $idRelacion);
            if ($stmt->execute()) {
                if ($stmt->affected_rows > 0) {
                    $message = "Relación eliminada exitosamente.";
                    $message_type = "success";
                } else {
                    $message = "La relación no fue encontrada.";
                    $message_type = "info";
                }
            } else {
                $message = "Error al eliminar relación: " . $stmt->error;
                $message_type = "error";
            }
            $stmt->close();
        } else {
            $message = "Error al preparar la consulta de eliminación: " . $conn->error;
            $message_type = "error";
        }
    } else {
        $message = "ID de relación no especificado para eliminar.";
        $message_type = "error";
    }
}


// --- Fetch Parents and Students for form selectors ---
$padres = [];
$sql_padres = "SELECT p.IdPadre, u.NombreCompleto, u.CorreoElectronico FROM Padres p JOIN Usuarios u ON p.UsuarioId = u.IdUsuario ORDER BY u.NombreCompleto";
$result_padres = $conn->query($sql_padres);
if ($result_padres) {
    while ($row = $result_padres->fetch_assoc()) {
        $padres[] = $row;
    }
} else {
    $message = "Error al cargar padres: " . $conn->error;
    $message_type = "error";
}

$alumnos = [];
$sql_alumnos = "SELECT a.IdAlumno, u.NombreCompleto, a.Matricula FROM Alumnos a JOIN Usuarios u ON a.UsuarioId = u.IdUsuario ORDER BY u.NombreCompleto";
$result_alumnos = $conn->query($sql_alumnos);
if ($result_alumnos) {
    while ($row = $result_alumnos->fetch_assoc()) {
        $alumnos[] = $row;
    }
} else {
    $message = "Error al cargar alumnos: " . $conn->error;
    $message_type = "error";
}

// --- Fetch existing relationships for display ---
$relaciones = [];
$sql_relaciones = "SELECT
                        pa.IdPadreAlumno,
                        up.NombreCompleto AS NombrePadre,
                        up.CorreoElectronico AS CorreoPadre,
                        ua.NombreCompleto AS NombreAlumno,
                        al.Matricula AS MatriculaAlumno
                   FROM PadreAlumno pa
                   JOIN Padres p ON pa.PadreId = p.IdPadre
                   JOIN Usuarios up ON p.UsuarioId = up.IdUsuario
                   JOIN Alumnos al ON pa.AlumnoId = al.IdAlumno
                   JOIN Usuarios ua ON al.UsuarioId = ua.IdUsuario
                   ORDER BY NombrePadre, NombreAlumno";
$result = $conn->query($sql_relaciones);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $relaciones[] = $row;
    }
} else {
    $message = "Error al cargar las relaciones: " . $conn->error;
    $message_type = "error";
}

?>

<div class="main-content">
    <h2>Gestión de Relaciones Padre-Alumno</h2>

    <?php if ($message): ?>
        <div class="message <?php echo $message_type; ?>">
            <?php echo $message; ?>
        </div>
    <?php endif; ?>

    <div class="form-container">
        <h3>Agregar Nueva Relación</h3>
        <form action="gestionar_relaciones.php" method="POST">
            <input type="hidden" name="action" value="add_relacion">
            
            <label for="padre_id">Padre:</label>
            <select id="padre_id" name="padre_id" required>
                <option value="">Selecciona un Padre</option>
                <?php foreach ($padres as $padre): ?>
                    <option value="<?php echo htmlspecialchars($padre['IdPadre']); ?>"><?php echo htmlspecialchars($padre['NombreCompleto']) . " (" . htmlspecialchars($padre['CorreoElectronico']) . ")"; ?></option>
                <?php endforeach; ?>
            </select>

            <label for="alumno_id">Alumno:</label>
            <select id="alumno_id" name="alumno_id" required>
                <option value="">Selecciona un Alumno</option>
                <?php foreach ($alumnos as $alumno): ?>
                    <option value="<?php echo htmlspecialchars($alumno['IdAlumno']); ?>"><?php echo htmlspecialchars($alumno['NombreCompleto']) . " (Matrícula: " . htmlspecialchars($alumno['Matricula']) . ")"; ?></option>
                <?php endforeach; ?>
            </select>

            <div class="form-buttons">
                <button type="submit" class="button button-primary">Agregar Relación</button>
            </div>
        </form>
    </div>

    <h3>Relaciones Existentes</h3>
    <?php if (!empty($relaciones)): ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID Relación</th>
                    <th>Nombre del Padre</th>
                    <th>Correo del Padre</th>
                    <th>Nombre del Alumno</th>
                    <th>Matrícula del Alumno</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($relaciones as $row): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($row['IdPadreAlumno']); ?></td>
                        <td><?php echo htmlspecialchars($row['NombrePadre']); ?></td>
                        <td><?php echo htmlspecialchars($row['CorreoPadre']); ?></td>
                        <td><?php echo htmlspecialchars($row['NombreAlumno']); ?></td>
                        <td><?php echo htmlspecialchars($row['MatriculaAlumno']); ?></td>
                        <td>
                            <form action='gestionar_relaciones.php' method='POST' class='form-inline-display' onsubmit="return confirm('¿Está seguro de eliminar esta relación?');">
                                <input type='hidden' name='action' value='eliminar_relacion'>
                                <input type='hidden' name='id_relacion' value='<?php echo htmlspecialchars($row['IdPadreAlumno']); ?>'>
                                <button type='submit' class='button button-delete button-small'>Eliminar</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>No hay relaciones padre-alumno registradas.</p>
    <?php endif; ?>
</div>

<?php
include("../includes/footer.php");
$conn->close();
?>
