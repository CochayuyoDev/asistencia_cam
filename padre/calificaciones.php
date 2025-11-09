<?php
// padre/calificaciones.php
include("../includes/auth.php");
include("../includes/db.php");
include("../includes/header.php");
include("../includes/sidebar.php");

// Solo permitir acceso a Padres
if ($_SESSION['rol'] !== 'Padre') {
    header("Location: ../dashboard.php");
    exit();
}

$current_user_id = $_SESSION['usuario_id']; // ID del usuario padre logueado
$message = '';
$message_type = '';

// Obtener el IdPadre a partir del UsuarioId
$stmt_padre_id = $conn->prepare("SELECT IdPadre FROM Padres WHERE UsuarioId = ?");
$stmt_padre_id->bind_param("i", $current_user_id);
$stmt_padre_id->execute();
$result_padre_id = $stmt_padre_id->get_result();
$padre_data = $result_padre_id->fetch_assoc();
$id_padre = $padre_data['IdPadre'] ?? null;
$stmt_padre_id->close();

if (!$id_padre) {
    echo '<div class="main-content"><div class="message error">Error: No se encontró el ID del padre para su usuario.</div></div>';
    include("../includes/footer.php");
    $conn->close();
    exit();
}

// Obtener los IDs de todos los hijos asociados a este padre
$hijos_del_padre = [];
$sql_hijos = "SELECT a.IdAlumno, u.NombreCompleto AS NombreAlumno
              FROM PadreAlumno pa
              JOIN Alumnos a ON pa.AlumnoId = a.IdAlumno
              JOIN Usuarios u ON a.UsuarioId = u.IdUsuario
              WHERE pa.PadreId = ?";
$stmt_hijos = $conn->prepare($sql_hijos);
if ($stmt_hijos) {
    $stmt_hijos->bind_param("i", $id_padre);
    $stmt_hijos->execute();
    $result_hijos = $stmt_hijos->get_result();
    while ($row = $result_hijos->fetch_assoc()) {
        $hijos_del_padre[] = $row;
    }
    $stmt_hijos->close();
} else {
    echo '<div class="main-content"><div class="message error">Error al cargar la lista de hijos: ' . $conn->error . '</div></div>';
    include("../includes/footer.php");
    $conn->close();
    exit();
}

$calificaciones_hijos = [];

// Para cada hijo, obtener sus calificaciones
foreach ($hijos_del_padre as $hijo) {
    $id_alumno = $hijo['IdAlumno'];
    $nombre_alumno = $hijo['NombreAlumno'];
    $calificaciones_alumno_actual = [];

    // Se ajusta la consulta para reflejar la estructura de la base de datos
    $sql_calificaciones = "SELECT
                                e.TipoEvaluacion,
                                c.Calificacion,
                                c.FechaRegistro, -- Fecha de registro de la calificación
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
                            ORDER BY c.FechaRegistro DESC, m.NombreMateria";

    $stmt_calificaciones = $conn->prepare($sql_calificaciones);
    if ($stmt_calificaciones) {
        $stmt_calificaciones->bind_param("i", $id_alumno);
        $stmt_calificaciones->execute();
        $result_calificaciones = $stmt_calificaciones->get_result();
        while ($cal = $result_calificaciones->fetch_assoc()) {
            $calificaciones_alumno_actual[] = $cal;
        }
        $stmt_calificaciones->close();
    } else {
        $message .= "<div class='message error'>Error al cargar calificaciones para " . htmlspecialchars($nombre_alumno) . ": " . $conn->error . "</div>";
    }

    $calificaciones_hijos[] = [
        'id' => $id_alumno,
        'nombre' => $nombre_alumno,
        'calificaciones' => $calificaciones_alumno_actual
    ];
}

?>

<div class="main-content">
    <h2>Calificaciones de Mis Hijos</h2>

    <?php if (empty($hijos_del_padre)): ?>
        <p class="message info">No tienes hijos asociados a tu cuenta. Por favor, contacta a la administración para configurar las relaciones.</p>
    <?php endif; ?>

    <div class="calificaciones-hijos-sections">
        <?php foreach ($calificaciones_hijos as $hijo_data): ?>
            <div class="calificaciones-hijo-card">
                <h3>Calificaciones de <?php echo htmlspecialchars($hijo_data['nombre']); ?></h3>

                <?php if (!empty($hijo_data['calificaciones'])): ?>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Materia</th>
                                <th>Grupo</th>
                                <th>Evaluación</th>
                                <th>Tipo</th>
                                <th>Puntaje Máx.</th>
                                <th>Calificación</th>
                                <th>Fecha Registro</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($hijo_data['calificaciones'] as $cal): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($cal['NombreMateria']); ?></td>
                                    <td><?php echo htmlspecialchars($cal['NombreGrupo']); ?></td>
                                    <td><?php echo htmlspecialchars($cal['NombreEvaluacion']); ?></td>
                                    <td><?php echo htmlspecialchars($cal['TipoEvaluacion']); ?></td>
                                    <td><?php echo htmlspecialchars($cal['PuntajeMaximo']); ?></td>
                                    <td><?php echo htmlspecialchars($cal['Calificacion']); ?></td>
                                    <td><?php echo htmlspecialchars($cal['FechaRegistro']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p>No hay calificaciones registradas para este hijo aún.</p>
                <?php endif; ?>
                <hr class="section-divider">
            </div>
        <?php endforeach; ?>
    </div>
</div>

<?php
include("../includes/footer.php");
$conn->close();
?>
