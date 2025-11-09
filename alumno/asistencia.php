<?php
// alumno/asistencia.php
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

// --- Obtener registros de asistencia del alumno actual ---
$registros_asistencia = [];
$sql_asistencia = "SELECT
                        a.Fecha,
                        a.Presente,
                        a.Justificada,
                        c.DiaSemana,
                        c.HoraInicio,
                        c.HoraFin,
                        m.NombreMateria,
                        g.NombreGrupo
                   FROM Asistencias a
                   JOIN Cursos c ON a.CursoId = c.IdCurso
                   JOIN Materias m ON c.MateriaId = m.IdMateria
                   JOIN Grupos g ON c.GrupoId = g.IdGrupo
                   WHERE a.AlumnoId = ?
                   ORDER BY a.Fecha DESC, c.HoraInicio DESC";

$stmt_asistencia = $conn->prepare($sql_asistencia);
if ($stmt_asistencia) {
    $stmt_asistencia->bind_param("i", $id_alumno);
    $stmt_asistencia->execute();
    $result_asistencia = $stmt_asistencia->get_result();
    while ($row = $result_asistencia->fetch_assoc()) {
        $registros_asistencia[] = $row;
    }
    $stmt_asistencia->close();
} else {
    $message = "Error al cargar registros de asistencia: " . $conn->error;
    $message_type = "error";
}

?>

<div class="main-content">
    <h2>Mi Asistencia</h2>

    <?php if ($message): ?>
        <div class="message <?php echo $message_type; ?>">
            <?php echo $message; ?>
        </div>
    <?php endif; ?>

    <div class="anuncios-panel">
        <h4>Historial de Asistencia</h4>
        <?php if (!empty($registros_asistencia)): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Materia</th>
                        <th>Grupo</th>
                        <th>Día</th>
                        <th>Hora Inicio</th>
                        <th>Hora Fin</th>
                        <th>Estado</th>
                        <th>Justificada</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($registros_asistencia as $registro): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($registro['Fecha']); ?></td>
                            <td><?php echo htmlspecialchars($registro['NombreMateria']); ?></td>
                            <td><?php echo htmlspecialchars($registro['NombreGrupo']); ?></td>
                            <td><?php echo htmlspecialchars($registro['DiaSemana']); ?></td>
                            <td><?php echo htmlspecialchars(substr($registro['HoraInicio'], 0, 5)); ?></td>
                            <td><?php echo htmlspecialchars(substr($registro['HoraFin'], 0, 5)); ?></td>
                            <td><?php echo ($registro['Presente'] ? 'Presente' : 'Ausente'); ?></td>
                            <td><?php echo ($registro['Justificada'] ? 'Sí' : 'No'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p>No tienes registros de asistencia aún.</p>
        <?php endif; ?>
    </div>
</div>

<?php
include("../includes/footer.php");
$conn->close();
?>
