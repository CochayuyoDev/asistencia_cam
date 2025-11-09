<?php
// padre/asistencia.php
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

$asistencias_hijos = [];

// Para cada hijo, obtener sus grupos y luego las asistencias en esos grupos
foreach ($hijos_del_padre as $hijo) {
    $id_alumno = $hijo['IdAlumno'];
    $nombre_alumno = $hijo['NombreAlumno'];
    $asistencias_por_curso = [];

    // Obtener los grupos a los que pertenece el hijo
    $grupos_hijo = [];
    $sql_grupos_hijo = "SELECT g.IdGrupo FROM Matriculas m JOIN Grupos g ON m.GrupoId = g.IdGrupo WHERE m.AlumnoId = ?";
    $stmt_grupos_hijo = $conn->prepare($sql_grupos_hijo);
    if ($stmt_grupos_hijo) {
        $stmt_grupos_hijo->bind_param("i", $id_alumno);
        $stmt_grupos_hijo->execute();
        $result_grupos_hijo = $stmt_grupos_hijo->get_result();
        while ($row_grupo = $result_grupos_hijo->fetch_assoc()) {
            $grupos_hijo[] = $row_grupo['IdGrupo'];
        }
        $stmt_grupos_hijo->close();
    }

    if (!empty($grupos_hijo)) {
        // Obtener los cursos (clases) asociados a esos grupos
        $placeholders_cursos = implode(',', array_fill(0, count($grupos_hijo), '?'));
        $sql_cursos_hijo = "SELECT
                                c.IdCurso,
                                m.NombreMateria,
                                g.NombreGrupo,
                                u.NombreCompleto AS NombreDocente
                            FROM Cursos c
                            JOIN Materias m ON c.MateriaId = m.IdMateria
                            JOIN Grupos g ON c.GrupoId = g.IdGrupo
                            JOIN Docentes d ON c.DocenteId = d.IdDocente
                            JOIN Usuarios u ON d.UsuarioId = u.IdUsuario
                            WHERE c.GrupoId IN ($placeholders_cursos)
                            ORDER BY m.NombreMateria, g.NombreGrupo";
        $stmt_cursos_hijo = $conn->prepare($sql_cursos_hijo);
        if ($stmt_cursos_hijo) {
            $types = str_repeat('i', count($grupos_hijo));
            $stmt_cursos_hijo->bind_param($types, ...$grupos_hijo);
            $stmt_cursos_hijo->execute();
            $result_cursos_hijo = $stmt_cursos_hijo->get_result();
            while ($curso = $result_cursos_hijo->fetch_assoc()) {
                $curso_id = $curso['IdCurso'];
                $registros_asistencia_curso = [];

                // Obtener las asistencias para este alumno en este curso
                $sql_asistencia_curso = "SELECT
                                            a.Fecha,
                                            a.Presente,
                                            a.Justificada,
                                            c.DiaSemana,
                                            c.HoraInicio,
                                            c.HoraFin
                                        FROM Asistencias a
                                        JOIN Cursos c ON a.CursoId = c.IdCurso
                                        WHERE a.AlumnoId = ? AND a.CursoId = ?
                                        ORDER BY a.Fecha DESC, c.HoraInicio DESC";
                $stmt_asistencia_curso = $conn->prepare($sql_asistencia_curso);
                if ($stmt_asistencia_curso) {
                    $stmt_asistencia_curso->bind_param("ii", $id_alumno, $curso_id);
                    $stmt_asistencia_curso->execute();
                    $result_asistencia_curso = $stmt_asistencia_curso->get_result();
                    while ($reg = $result_asistencia_curso->fetch_assoc()) {
                        $registros_asistencia_curso[] = $reg;
                    }
                    $stmt_asistencia_curso->close();
                }

                $asistencias_por_curso[] = [
                    'curso_info' => $curso,
                    'asistencias' => $registros_asistencia_curso
                ];
            }
            $stmt_cursos_hijo->close();
        }
    }

    $asistencias_hijos[] = [
        'id' => $id_alumno,
        'nombre' => $nombre_alumno,
        'cursos_asistencia' => $asistencias_por_curso
    ];
}

?>

<div class="main-content">
    <h2>Asistencias de Mis Hijos</h2>

    <?php if (empty($hijos_del_padre)): ?>
        <p class="message info">No tienes hijos asociados a tu cuenta. Por favor, contacta a la administración para configurar las relaciones.</p>
    <?php endif; ?>

    <div class="asistencia-hijos-sections">
        <?php foreach ($asistencias_hijos as $hijo_data): ?>
            <div class="asistencia-hijo-card">
                <h3>Asistencia de <?php echo htmlspecialchars($hijo_data['nombre']); ?></h3>

                <?php if (!empty($hijo_data['cursos_asistencia'])): ?>
                    <?php foreach ($hijo_data['cursos_asistencia'] as $curso_asistencia): ?>
                        <div class="asistencia-curso-card">
                            <h4><?php echo htmlspecialchars($curso_asistencia['curso_info']['NombreMateria'] . " - " . $curso_asistencia['curso_info']['NombreGrupo']); ?></h4>
                            <p><strong>Docente:</strong> <?php echo htmlspecialchars($curso_asistencia['curso_info']['NombreDocente']); ?></p>

                            <?php if (!empty($curso_asistencia['asistencias'])): ?>
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>Fecha</th>
                                            <th>Día</th>
                                            <th>Hora Inicio</th>
                                            <th>Hora Fin</th>
                                            <th>Estado</th>
                                            <th>Justificada</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($curso_asistencia['asistencias'] as $registro): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($registro['Fecha']); ?></td>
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
                                <p>No hay registros de asistencia para este curso.</p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p>No hay cursos asignados o registros de asistencia para este hijo.</p>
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
