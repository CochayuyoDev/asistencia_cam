<?php
// admin/gestionar_matriculas.php
include("../includes/auth.php");
include("../includes/db.php");
include("../includes/header.php");
include("../includes/sidebar.php");

// Redireccionar si el usuario no es Administrador
if ($_SESSION['rol'] !== 'Administrador') {
    header("Location: ../dashboard.php");
    exit();
}

$message = '';
$message_type = '';

// --- Manejar Matriculación de Alumno en Grupo ---
if (isset($_POST['action']) && $_POST['action'] === 'enroll_student') {
    $alumnoId = $_POST['alumno_id'] ?? null;
    $grupoId = $_POST['grupo_id'] ?? null;

    // Validar y sanear las entradas
    $alumnoId = filter_var($alumnoId, FILTER_VALIDATE_INT);
    $grupoId = filter_var($grupoId, FILTER_VALIDATE_INT);

    if ($alumnoId !== false && $grupoId !== false) { // Asegurarse de que son enteros válidos
        // Verificar si ya está matriculado en la tabla 'Matriculas'
        $check_sql = "SELECT COUNT(*) FROM Matriculas WHERE AlumnoId = ? AND GrupoId = ?";
        $stmt_check = $conn->prepare($check_sql);
        if ($stmt_check) {
            $stmt_check->bind_param("ii", $alumnoId, $grupoId);
            $stmt_check->execute();
            $stmt_check->bind_result($count);
            $stmt_check->fetch();
            $stmt_check->close();

            if ($count == 0) {
                // Insertar la nueva matrícula
                $insert_sql = "INSERT INTO Matriculas (AlumnoId, GrupoId, FechaMatricula) VALUES (?, ?, CURDATE())";
                $stmt = $conn->prepare($insert_sql);
                if ($stmt) {
                    $stmt->bind_param("ii", $alumnoId, $grupoId);
                    if ($stmt->execute()) {
                        $message = "Alumno matriculado exitosamente en el grupo.";
                        $message_type = "success";
                    } else {
                        $message = "Error al matricular alumno: " . $stmt->error;
                        $message_type = "error";
                    }
                    $stmt->close();
                } else {
                    $message = "Error al preparar la consulta de matriculación: " . $conn->error;
                    $message_type = "error";
                }
            } else {
                $message = "El alumno ya está matriculado en este grupo.";
                $message_type = "info";
            }
        } else {
            $message = "Error al verificar matrícula existente: " . $conn->error;
            $message_type = "error";
        }
    } else {
        $message = "Datos de alumno o grupo inválidos.";
        $message_type = "error";
    }
}

// --- Manejar Anulación de Matrícula ---
if (isset($_POST['action']) && $_POST['action'] === 'unenroll_student') {
    $idMatricula = $_POST['id_alumno_grupo'] ?? null; // Ahora usamos IdMatricula

    // Validar y sanear la entrada
    $idMatricula = filter_var($idMatricula, FILTER_VALIDATE_INT);

    if ($idMatricula !== false) {
        // Antes de eliminar la matrícula, verificar si hay asistencias o calificaciones asociadas a este alumno en cursos de este grupo.
        // Esto es complejo y podría requerir una lógica más profunda o eliminar en cascada.
        // Por simplicidad, se asumirá que la eliminación de la matrícula no afecta registros históricos si no hay FK ON DELETE CASCADE.
        // Si hay FKs con ON DELETE RESTRICT, esta eliminación fallará.

        $delete_sql = "DELETE FROM Matriculas WHERE IdMatricula = ?";
        $stmt = $conn->prepare($delete_sql);
        if ($stmt) {
            $stmt->bind_param("i", $idMatricula);
            if ($stmt->execute()) {
                if ($stmt->affected_rows > 0) {
                    $message = "Matrícula anulada exitosamente.";
                    $message_type = "success";
                } else {
                    $message = "La matrícula no fue encontrada o ya había sido anulada.";
                    $message_type = "info";
                }
            } else {
                $message = "Error al anular matrícula: " . $stmt->error;
                $message_type = "error";
            }
            $stmt->close();
        } else {
            $message = "Error al preparar la consulta de anulación de matrícula: " . $conn->error;
            $message_type = "error";
        }
    } else {
        $message = "ID de matrícula inválido para anular.";
        $message_type = "error";
    }
}

// --- Obtener datos para los selectores del formulario ---

// Alumnos disponibles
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

// Grupos disponibles
$grupos = [];
$sql_grupos = "SELECT IdGrupo, NombreGrupo FROM Grupos ORDER BY NombreGrupo";
$result_grupos = $conn->query($sql_grupos);
if ($result_grupos) {
    while ($row = $result_grupos->fetch_assoc()) {
        $grupos[] = $row;
    }
} else {
    $message = "Error al cargar grupos: " . $conn->error;
    $message_type = "error";
}

// --- Obtener matrículas registradas ---
$matriculas_registradas = [];
// CORRECCIÓN: Unir con Usuarios para obtener el nombre del alumno, y con Grupos para el nombre del grupo
$sql_matriculas = "SELECT
                        m.IdMatricula,
                        u.NombreCompleto AS NombreAlumno,
                        a.Matricula AS CodigoMatricula,
                        g.NombreGrupo
                   FROM Matriculas m
                   JOIN Alumnos a ON m.AlumnoId = a.IdAlumno
                   JOIN Usuarios u ON a.UsuarioId = u.IdUsuario
                   JOIN Grupos g ON m.GrupoId = g.IdGrupo
                   ORDER BY g.NombreGrupo, u.NombreCompleto";
$result_matriculas = $conn->query($sql_matriculas);
if ($result_matriculas) {
    while ($row = $result_matriculas->fetch_assoc()) {
        $matriculas_registradas[] = $row;
    }
} else {
    $message = "Error al cargar matrículas registradas: " . $conn->error;
    $message_type = "error";
}

?>

<div class="main-content">
    <h2>Gestión de Matrículas</h2>

    <?php if ($message): ?>
        <div class="message <?php echo $message_type; ?>">
            <?php echo $message; ?>
        </div>
    <?php endif; ?>

    <div class="form-container">
        <h3>Matricular Alumno en Grupo</h3>
        <form action="gestionar_matriculas.php" method="POST">
            <input type="hidden" name="action" value="enroll_student">
            
            <label for="alumno_id">Alumno:</label>
            <select id="alumno_id" name="alumno_id" required>
                <option value="">Selecciona un Alumno</option>
                <?php foreach ($alumnos as $alumno): ?>
                    <option value="<?php echo htmlspecialchars($alumno['IdAlumno']); ?>"><?php echo htmlspecialchars($alumno['NombreCompleto']) . " (" . htmlspecialchars($alumno['Matricula']) . ")"; ?></option>
                <?php endforeach; ?>
            </select>

            <label for="grupo_id">Grupo:</label>
            <select id="grupo_id" name="grupo_id" required>
                <option value="">Selecciona un Grupo</option>
                <?php foreach ($grupos as $grupo): ?>
                    <option value="<?php echo htmlspecialchars($grupo['IdGrupo']); ?>"><?php echo htmlspecialchars($grupo['NombreGrupo']); ?></option>
                <?php endforeach; ?>
            </select>

            <div class="form-buttons">
                <button type="submit" class="button button-primary">Matricular Alumno</button>
            </div>
        </form>
    </div>

    <h3>Matrículas Registradas</h3>
    <?php if (!empty($matriculas_registradas)): ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID Matrícula</th>
                    <th>Alumno</th>
                    <th>Matrícula del Alumno</th>
                    <th>Grupo</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php
                foreach ($matriculas_registradas as $row) {
                    echo "<tr>";
                    echo "<td>" . htmlspecialchars($row['IdMatricula']) . "</td>";
                    echo "<td>" . htmlspecialchars($row['NombreAlumno']) . "</td>";
                    echo "<td>" . htmlspecialchars($row['CodigoMatricula']) . "</td>";
                    echo "<td>" . htmlspecialchars($row['NombreGrupo']) . "</td>";
                    echo "<td>";
                    echo "<form action='gestionar_matriculas.php' method='POST' style='display:inline;' onsubmit=\"return confirm('¿Está seguro de anular esta matrícula?');\">"; // Confirmación simple
                    echo "<input type='hidden' name='action' value='unenroll_student'>";
                    echo "<input type='hidden' name='id_alumno_grupo' value='" . htmlspecialchars($row['IdMatricula']) . "'>";
                    echo "<button type='submit' class='button button-delete button-small'>Anular Matrícula</button>";
                    echo "</form>";
                    echo "</td>";
                    echo "</tr>";
                }
                ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>No hay matrículas registradas.</p>
    <?php endif; ?>
</div>

<?php
include("../includes/footer.php");
// Cierra la conexión a la base de datos si está abierta
if (isset($conn) && $conn instanceof mysqli) {
    $conn->close();
}
?>
