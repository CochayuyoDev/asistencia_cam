<?php
// alumno/calificaciones.php
include("../includes/auth.php");
include("../includes/db.php");
include("../includes/header.php");
include("../includes/sidebar.php");

// Solo permitir acceso a Alumnos
if ($_SESSION['rol'] !== 'Alumno') {
    header("Location: ../dashboard.php");
    exit();
}

$current_user_id = $_SESSION['usuario_id']; // ID del usuario alumno logueado
$message = '';
$message_type = '';

// Obtener el IdAlumno a partir del UsuarioId
$stmt_alumno_id = $conn->prepare("SELECT IdAlumno FROM Alumnos WHERE UsuarioId = ?");
$stmt_alumno_id->bind_param("i", $current_user_id);
$stmt_alumno_id->execute();
$result_alumno_id = $stmt_alumno_id->get_result();
$alumno_data = $result_alumno_id->fetch_assoc();
$id_alumno = $alumno_data['IdAlumno'] ?? null;
$stmt_alumno_id->close();

if (!$id_alumno) {
    echo '<div class="main-content"><div class="message error">Error: No se encontró el ID del alumno para su usuario.</div></div>';
    include("../includes/footer.php");
    $conn->close();
    exit();
}

// --- Obtener calificaciones del alumno actual ---
$calificaciones_alumno = [];
$sql_calificaciones = "SELECT
                            c.Periodo,
                            c.TipoEvaluacion,
                            c.Calificacion,
                            c.FechaCalificacion AS FechaRegistro,
                            e.NombreEvaluacion,
                            e.PuntajeMaximo,
                            m.NombreMateria,
                            g.NombreGrupo
                        FROM Calificaciones c
                        JOIN Evaluaciones e ON c.IdEvaluacion = e.IdEvaluacion
                        JOIN Cursos cu ON e.CursoId = cu.IdCurso
                        JOIN Materias m ON cu.MateriaId = m.IdMateria
                        JOIN Grupos g ON cu.GrupoId = g.IdGrupo
                        WHERE c.AlumnoId = ?
                        ORDER BY c.FechaCalificacion DESC, m.NombreMateria";

$stmt_calificaciones = $conn->prepare($sql_calificaciones);
if ($stmt_calificaciones) {
    $stmt_calificaciones->bind_param("i", $id_alumno);
    $stmt_calificaciones->execute();
    $result_calificaciones = $stmt_calificaciones->get_result();
    while ($row = $result_calificaciones->fetch_assoc()) {
        $calificaciones_alumno[] = $row;
    }
    $stmt_calificaciones->close();
} else {
    $message = "Error al cargar calificaciones: " . $conn->error;
    $message_type = "error";
}

?>

<div class="main-content">
    <h2>Mis Calificaciones</h2>

    <?php if ($message): ?>
        <div class="message <?php echo $message_type; ?>">
            <?php echo $message; ?>
        </div>
    <?php endif; ?>

    <div class="anuncios-panel">
        <h4>Historial de Calificaciones</h4>
        <?php if (!empty($calificaciones_alumno)): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Materia</th>
                        <th>Grupo</th>
                        <th>Evaluación</th>
                        <th>Tipo</th>
                        <th>Fecha Evaluación</th>
                        <th>Puntaje Máx.</th>
                        <th>Calificación</th>
                        <th>Fecha Registro</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($calificaciones_alumno as $cal): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($cal['NombreMateria']); ?></td>
                            <td><?php echo htmlspecialchars($cal['NombreGrupo']); ?></td>
                            <td><?php echo htmlspecialchars($cal['NombreEvaluacion']); ?></td>
                            <td><?php echo htmlspecialchars($cal['TipoEvaluacion']); ?></td>
                            <td><?php echo htmlspecialchars($cal['FechaEvaluacion']); ?></td>
                            <td><?php echo htmlspecialchars($cal['PuntajeMaximo']); ?></td>
                            <td><?php echo htmlspecialchars($cal['Calificacion']); ?></td>
                            <td><?php echo htmlspecialchars($cal['FechaRegistro']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p>No tienes calificaciones registradas aún.</p>
        <?php endif; ?>
    </div>
</div>

<?php
include("../includes/footer.php");
$conn->close();
?>
