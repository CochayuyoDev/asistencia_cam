<?php
// alumno/agenda.php
include("../includes/auth.php");
include("../includes/db.php");
include("../includes/header.php");
include("../includes/sidebar.php");

if ($_SESSION['rol'] !== 'Alumno') {
    header("Location: ../dashboard.php");
    exit();
}

$alumno_id = $_SESSION['usuario_id']; // ID del usuario Alumno logueado

// Obtener el ID del Alumno de la tabla Alumnos
$stmt_alumno_id = $conn->prepare("SELECT IdAlumno FROM Alumnos WHERE UsuarioId = ?");
$stmt_alumno_id->bind_param("i", $alumno_id);
$stmt_alumno_id->execute();
$result_alumno_id = $stmt_alumno_id->get_result();
$alumno_data = $result_alumno_id->fetch_assoc();
$id_alumno_db = $alumno_data['IdAlumno'] ?? null;
$stmt_alumno_id->close();

if (!$id_alumno_db) {
    echo '<div class="main-content"><div class="message error">Error: No se encontró el ID del alumno para su usuario.</div></div>';
    include("../includes/footer.php");
    $conn->close();
    exit();
}

// Obtener los grupos a los que pertenece el alumno
$grupos_alumno = [];
$sql_grupos = "SELECT g.IdGrupo, g.NombreGrupo
               FROM Matriculas m
               JOIN Grupos g ON m.GrupoId = g.IdGrupo
               WHERE m.AlumnoId = ?";
$stmt_grupos = $conn->prepare($sql_grupos);
$stmt_grupos->bind_param("i", $id_alumno_db);
$stmt_grupos->execute();
$result_grupos = $stmt_grupos->get_result();
while ($row = $result_grupos->fetch_assoc()) {
    $grupos_alumno[] = $row;
}
$stmt_grupos->close();

$clases_alumno = [];
if (!empty($grupos_alumno)) {
    // Obtener las clases de los grupos a los que pertenece el alumno
    $grupo_ids = array_column($grupos_alumno, 'IdGrupo');
    $placeholders = implode(',', array_fill(0, count($grupo_ids), '?'));
    $sql_clases = "SELECT
                        c.IdCurso,
                        m.NombreMateria,
                        g.NombreGrupo,
                        u.NombreCompleto AS NombreDocente,
                        c.DiaSemana,
                        c.HoraInicio,
                        c.HoraFin,
                        h.Aula
                   FROM Cursos c
                   JOIN Materias m ON c.MateriaId = m.IdMateria
                   JOIN Grupos g ON c.GrupoId = g.IdGrupo
                   JOIN Docentes d ON c.DocenteId = d.IdDocente
                   JOIN Usuarios u ON d.UsuarioId = u.IdUsuario
                   LEFT JOIN HorariosClase h ON h.AsignacionDGMId = (SELECT IdAsignacionDGM FROM AsignacionesDocenteMateriaGrupo WHERE DocenteId = d.IdDocente AND MateriaId = m.IdMateria AND GrupoId = g.IdGrupo LIMIT 1) AND h.DiaSemana = c.DiaSemana AND h.HoraInicio = c.HoraInicio AND h.HoraFin = c.HoraFin
                   WHERE c.GrupoId IN (" . $placeholders . ")
                   ORDER BY FIELD(c.DiaSemana, 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'), c.HoraInicio";
    
    $stmt_clases = $conn->prepare($sql_clases);
    if ($stmt_clases) {
        $types = str_repeat('i', count($grupo_ids));
        $stmt_clases->bind_param($types, ...$grupo_ids);
        $stmt_clases->execute();
        $result_clases = $stmt_clases->get_result();
        while ($row = $result_clases->fetch_assoc()) {
            $clases_alumno[] = $row;
        }
        $stmt_clases->close();
    }
}

// Obtener actividades del cronograma relevantes para el alumno
$cronograma_actividades = [];
// Obtener los IDs de grupo para filtrar el cronograma
$group_ids_for_user = array_column($grupos_alumno, 'IdGrupo'); // IDs de los grupos del alumno
$placeholders_cronograma = '';
$params_cronograma = [];
$param_types_cronograma = '';

// Condición inicial: actividades dirigidas a 'Todos' o 'Alumnos'
$sql_cronograma_base = "SELECT
                            Titulo, Descripcion, FechaActividad, HoraInicio, HoraFin, Lugar
                        FROM CronogramaActividades
                        WHERE DirigidoA IN ('Todos', 'Alumnos')";

// Si el alumno pertenece a algún grupo, añadir actividades dirigidas a esos grupos
if (!empty($group_ids_for_user)) {
    $placeholders_cronograma = implode(',', array_fill(0, count($group_ids_for_user), '?'));
    $sql_cronograma_base .= " OR (DirigidoA = 'Grupo' AND GrupoDestinoId IN ($placeholders_cronograma))";
    $params_cronograma = $group_ids_for_user;
    $param_types_cronograma = str_repeat('i', count($group_ids_for_user));
}

$sql_cronograma_final = $sql_cronograma_base . " ORDER BY FechaActividad ASC, HoraInicio ASC";
$stmt_cronograma = $conn->prepare($sql_cronograma_final);

if ($stmt_cronograma) {
    if (!empty($params_cronograma)) {
        // Para bind_param, necesitamos referencias para call_user_func_array
        $refs = [];
        foreach ($params_cronograma as $key => $value) {
            $refs[$key] = &$params_cronograma[$key];
        }
        call_user_func_array([$stmt_cronograma, 'bind_param'], array_merge([$param_types_cronograma], $refs));
    }
    
    $stmt_cronograma->execute();
    $result_cronograma = $stmt_cronograma->get_result();
    while ($row = $result_cronograma->fetch_assoc()) {
        $cronograma_actividades[] = $row;
    }
    $stmt_cronograma->close();
}


?>

<div class="main-content">
    <h2>Mi Agenda</h2>

    <h3>Mis Clases Asignadas</h3>
    <?php if (!empty($clases_alumno)): ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Materia</th>
                    <th>Grupo</th>
                    <th>Docente</th>
                    <th>Día</th>
                    <th>Hora Inicio</th>
                    <th>Hora Fin</th>
                    <th>Aula</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($clases_alumno as $clase): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($clase['NombreMateria']); ?></td>
                        <td><?php echo htmlspecialchars($clase['NombreGrupo']); ?></td>
                        <td><?php echo htmlspecialchars($clase['NombreDocente']); ?></td>
                        <td><?php echo htmlspecialchars($clase['DiaSemana']); ?></td>
                        <td><?php echo htmlspecialchars(substr($clase['HoraInicio'], 0, 5)); ?></td>
                        <td><?php echo htmlspecialchars(substr($clase['HoraFin'], 0, 5)); ?></td>
                        <td><?php echo htmlspecialchars($clase['Aula'] ?? 'N/A'); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>No tienes clases asignadas aún.</p>
    <?php endif; ?>

    <h3>Próximas Actividades del Cronograma</h3>
    <?php if (!empty($cronograma_actividades)): ?>
        <div class="anuncio-list">
            <?php foreach ($cronograma_actividades as $actividad): ?>
                <div class="anuncio-item">
                    <h5><?php echo htmlspecialchars($actividad['Titulo']); ?></h5>
                    <p class="anuncio-date">
                        Fecha: <?php echo date('d/m/Y', strtotime($actividad['FechaActividad'])); ?>
                        <?php if ($actividad['HoraInicio']): ?>
                            Hora: <?php echo htmlspecialchars(substr($actividad['HoraInicio'], 0, 5)); ?> - <?php echo htmlspecialchars(substr($actividad['HoraFin'], 0, 5) ?? 'N/A'); ?>
                        <?php endif; ?>
                        <?php if ($actividad['Lugar']): ?>
                            Lugar: <?php echo htmlspecialchars($actividad['Lugar']); ?>
                        <?php endif; ?>
                    </p>
                    <p><?php echo nl2br(htmlspecialchars($actividad['Descripcion'])); ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p>No hay actividades programadas en el cronograma para ti.</p>
    <?php endif; ?>
</div>

<?php
include("../includes/footer.php");
$conn->close();
?>
