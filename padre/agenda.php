<?php
// padre/agenda.php
include("../includes/auth.php");
include("../includes/db.php");
include("../includes/header.php");
include("../includes/sidebar.php");

if ($_SESSION['rol'] !== 'Padre') {
    header("Location: ../dashboard.php");
    exit();
}

$padre_usuario_id = $_SESSION['usuario_id']; // ID del usuario Padre logueado

// Obtener el IdPadre de la tabla Padres
$stmt_padre_db_id = $conn->prepare("SELECT IdPadre FROM Padres WHERE UsuarioId = ?");
$stmt_padre_db_id->bind_param("i", $padre_usuario_id);
$stmt_padre_db_id->execute();
$result_padre_db_id = $stmt_padre_db_id->get_result();
$padre_data_db = $result_padre_db_id->fetch_assoc();
$id_padre_db = $padre_data_db['IdPadre'] ?? null;
$stmt_padre_db_id->close();

if (!$id_padre_db) {
    echo '<div class="main-content"><div class="message error">Error: No se encontró el ID del padre para su usuario.</div></div>';
    include("../includes/footer.php");
    $conn->close();
    exit();
}

// Obtener los IDs de los hijos de este padre
$hijos_del_padre = [];
$sql_hijos = "SELECT a.IdAlumno, u.NombreCompleto AS NombreAlumno
              FROM PadreAlumno pa
              JOIN Alumnos a ON pa.AlumnoId = a.IdAlumno
              JOIN Usuarios u ON a.UsuarioId = u.IdUsuario
              WHERE pa.PadreId = ?";
$stmt_hijos = $conn->prepare($sql_hijos);
if ($stmt_hijos) {
    $stmt_hijos->bind_param("i", $id_padre_db);
    $stmt_hijos->execute();
    $result_hijos = $stmt_hijos->get_result();
    while ($row = $result_hijos->fetch_assoc()) {
        $hijos_del_padre[] = $row;
    }
    $stmt_hijos->close();
} else {
    echo '<div class="main-content"><div class="message error">Error al cargar hijos: ' . $conn->error . '</div></div>';
    include("../includes/footer.php");
    $conn->close();
    exit();
}

$agenda_hijos = [];

foreach ($hijos_del_padre as $hijo) {
    $id_alumno = $hijo['IdAlumno'];
    $nombre_alumno = $hijo['NombreAlumno'];

    // Obtener los grupos a los que pertenece el hijo
    $grupos_hijo = [];
    $sql_grupos_hijo = "SELECT g.IdGrupo, g.NombreGrupo
                        FROM Matriculas m
                        JOIN Grupos g ON m.GrupoId = g.IdGrupo
                        WHERE m.AlumnoId = ?";
    $stmt_grupos_hijo = $conn->prepare($sql_grupos_hijo);
    if ($stmt_grupos_hijo) {
        $stmt_grupos_hijo->bind_param("i", $id_alumno);
        $stmt_grupos_hijo->execute();
        $result_grupos_hijo = $stmt_grupos_hijo->get_result();
        while ($row = $result_grupos_hijo->fetch_assoc()) {
            $grupos_hijo[] = $row;
        }
        $stmt_grupos_hijo->close();
    }

    $clases_hijo = [];
    if (!empty($grupos_hijo)) {
        $grupo_ids = array_column($grupos_hijo, 'IdGrupo');
        $placeholders = implode(',', array_fill(0, count($grupo_ids), '?'));
        $sql_clases_hijo = "SELECT
                                c.IdCurso,
                                m.NombreMateria,
                                g.NombreGrupo,
                                u.NombreCompleto AS NombreDocente,
                                c.DiaSemana,
                                c.HoraInicio,
                                c.HoraFin
                            FROM Cursos c
                            JOIN Materias m ON c.MateriaId = m.IdMateria
                            JOIN Grupos g ON c.GrupoId = g.IdGrupo
                            JOIN Docentes d ON c.DocenteId = d.IdDocente
                            JOIN Usuarios u ON d.UsuarioId = u.IdUsuario
                            WHERE c.GrupoId IN (" . $placeholders . ")
                            ORDER BY FIELD(c.DiaSemana, 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'), c.HoraInicio";
        
        $stmt_clases_hijo = $conn->prepare($sql_clases_hijo);
        if ($stmt_clases_hijo) {
            $types = str_repeat('i', count($grupo_ids));
            // Usar el operador de expansión (...) para pasar los elementos de $grupo_ids como argumentos individuales
            $stmt_clases_hijo->bind_param($types, ...$grupo_ids);
            $stmt_clases_hijo->execute();
            $result_clases_hijo = $stmt_clases_hijo->get_result();
            while ($row = $result_clases_hijo->fetch_assoc()) {
                $clases_hijo[] = $row;
            }
            $stmt_clases_hijo->close();
        }
    }

    // Obtener actividades del cronograma relevantes para el hijo
    $cronograma_hijo = [];
    $group_ids_for_hijo = array_column($grupos_hijo, 'IdGrupo');
    $placeholders_cronograma = '';
    $params_cronograma = [];
    $param_types_cronograma = '';

    $sql_cronograma_base = "SELECT
                                Titulo, Descripcion, FechaActividad, HoraInicio, HoraFin, Lugar
                            FROM CronogramaActividades
                            WHERE DirigidoA IN ('Todos', 'Alumnos')";

    if (!empty($group_ids_for_hijo)) {
        $placeholders_cronograma = implode(',', array_fill(0, count($group_ids_for_hijo), '?'));
        $sql_cronograma_base .= " OR (DirigidoA = 'Grupo' AND GrupoDestinoId IN ($placeholders_cronograma))";
        $params_cronograma = $group_ids_for_hijo;
        $param_types_cronograma = str_repeat('i', count($group_ids_for_hijo));
    }

    $sql_cronograma_final = $sql_cronograma_base . " ORDER BY FechaActividad ASC, HoraInicio ASC";
    $stmt_cronograma_hijo = $conn->prepare($sql_cronograma_final);

    if ($stmt_cronograma_hijo) {
        if (!empty($params_cronograma)) {
            $refs = [];
            foreach ($params_cronograma as $key => $value) {
                $refs[$key] = &$params_cronograma[$key];
            }
            call_user_func_array([$stmt_cronograma_hijo, 'bind_param'], array_merge([$param_types_cronograma], $refs));
        }
        
        $stmt_cronograma_hijo->execute();
        $result_cronograma_hijo = $stmt_cronograma_hijo->get_result();
        while ($row = $result_cronograma_hijo->fetch_assoc()) {
            $cronograma_hijo[] = $row;
        }
        $stmt_cronograma_hijo->close();
    }

    $agenda_hijos[] = [
        'id' => $id_alumno,
        'nombre' => $nombre_alumno,
        'clases' => $clases_hijo,
        'cronograma' => $cronograma_hijo
    ];
}
?>

<div class="main-content">
    <h2>Agenda Escolar de Mis Hijos</h2>

    <?php if (empty($hijos_del_padre)): ?>
        <p class="message info">No tienes hijos asociados a tu cuenta. Por favor, contacta a la administración para configurar las relaciones.</p>
    <?php endif; ?>

    <div class="agenda-hijos-sections">
        <?php foreach ($agenda_hijos as $data): ?>
            <div class="agenda-hijo-card">
                <h3>Agenda de <?php echo htmlspecialchars($data['nombre']); ?></h3>

                <h4>Clases Asignadas</h4>
                <?php if (!empty($data['clases'])): ?>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Materia</th>
                                <th>Grupo</th>
                                <th>Docente</th>
                                <th>Día</th>
                                <th>Hora Inicio</th>
                                <th>Hora Fin</th>
                                <!-- <th>Aula</th> --> <!-- Eliminado ya que la tabla HorariosClase no existe -->
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($data['clases'] as $clase): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($clase['NombreMateria']); ?></td>
                                    <td><?php echo htmlspecialchars($clase['NombreGrupo']); ?></td>
                                    <td><?php echo htmlspecialchars($clase['NombreDocente']); ?></td>
                                    <td><?php echo htmlspecialchars($clase['DiaSemana']); ?></td>
                                    <td><?php echo htmlspecialchars(substr($clase['HoraInicio'], 0, 5)); ?></td>
                                    <td><?php echo htmlspecialchars(substr($clase['HoraFin'], 0, 5)); ?></td>
                                    <!-- <td><?php echo htmlspecialchars($clase['Aula'] ?? 'N/A'); ?></td> --> <!-- Eliminado -->
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p>No tiene clases asignadas aún.</p>
                <?php endif; ?>

                <h4>Próximas Actividades del Cronograma</h4>
                <?php if (!empty($data['cronograma'])): ?>
                    <div class="anuncio-list">
                        <?php foreach ($data['cronograma'] as $actividad): ?>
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
                    <p>No hay actividades programadas en el cronograma para <?php echo htmlspecialchars($data['nombre']); ?>.</p>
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
