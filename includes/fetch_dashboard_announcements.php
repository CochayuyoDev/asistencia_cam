<?php
// includes/fetch_dashboard_announcements.php
// Este archivo será incluido por los archivos de contenido del dashboard (admin_content.php, etc.).
// Asume que la conexión a la base de datos ($conn) y las variables de sesión
// $_SESSION['usuario_id'] y $_SESSION['rol'] ya están disponibles.

$user_id = $_SESSION['usuario_id'] ?? null;
$user_rol = $_SESSION['rol'] ?? 'Invitado'; // Rol por defecto si no está definido

$anuncios = []; // Array para almacenar los anuncios que se mostrarán al usuario actual

// Si no hay un ID de usuario o la conexión a la DB no es válida, no se buscan anuncios.
if ($user_id === null || !isset($conn) || $conn->connect_error) {
    if (!isset($conn) || $conn->connect_error) {
        error_log("Error de conexión a la base de datos en fetch_dashboard_announcements.php");
    }
    return; // Salir si no hay usuario autenticado o conexión a la DB
}

// --- Lógica para obtener el/los GrupoId del usuario si es Alumno o Padre ---
$group_ids_for_user = []; // Almacenará los IDs de grupo relevantes para el usuario

if ($user_rol === 'Alumno') {
    $sql_get_grupo = "SELECT m.GrupoId FROM Alumnos a JOIN Matriculas m ON a.IdAlumno = m.AlumnoId WHERE a.UsuarioId = ?";
    $stmt_get_grupo = $conn->prepare($sql_get_grupo);
    if ($stmt_get_grupo === false) {
        error_log("Fallo en la preparación de la consulta de grupo para alumno: " . $conn->error);
    } else {
        $stmt_get_grupo->bind_param("i", $user_id);
        $stmt_get_grupo->execute();
        $result_get_grupo = $stmt_get_grupo->get_result();
        while ($row = $result_get_grupo->fetch_assoc()) {
            $group_ids_for_user[] = $row['GrupoId'];
        }
        $stmt_get_grupo->close();
    }
} elseif ($user_rol === 'Padre') {
    // Primero, obtener los IDs de los hijos de este padre
    $hijo_ids = [];
    $sql_hijos = "SELECT AlumnoId FROM PadreAlumno pa JOIN Padres p ON pa.PadreId = p.IdPadre WHERE p.UsuarioId = ?";
    $stmt_hijos = $conn->prepare($sql_hijos);
    if ($stmt_hijos === false) {
        error_log("Fallo en la preparación de la consulta de hijos para padre: " . $conn->error);
    } else {
        $stmt_hijos->bind_param("i", $user_id);
        $stmt_hijos->execute();
        $result_hijos = $stmt_hijos->get_result();
        while ($row = $result_hijos->fetch_assoc()) {
            $hijo_ids[] = $row['AlumnoId'];
        }
        $stmt_hijos->close();
    }

    if (!empty($hijo_ids)) {
        // Luego, obtener los IDs de grupo para cada hijo
        $placeholders = implode(',', array_fill(0, count($hijo_ids), '?'));
        $sql_get_grupo_hijos = "SELECT DISTINCT GrupoId FROM Matriculas WHERE AlumnoId IN ($placeholders)";
        $stmt_get_grupo_hijos = $conn->prepare($sql_get_grupo_hijos);
        if ($stmt_get_grupo_hijos === false) {
            error_log("Fallo en la preparación de la consulta de grupo para hijos: " . $conn->error);
        } else {
            $types = str_repeat('i', count($hijo_ids));
            // call_user_func_array requiere que los argumentos sean pasados por referencia para bind_param
            $bind_args_hijos = [$types];
            foreach ($hijo_ids as $key => $value) {
                $bind_args_hijos[] = &$hijo_ids[$key];
            }
            call_user_func_array([$stmt_get_grupo_hijos, 'bind_param'], $bind_args_hijos);
            
            $stmt_get_grupo_hijos->execute();
            $result_get_grupo_hijos = $stmt_get_grupo_hijos->get_result();
            while ($row = $result_get_grupo_hijos->fetch_assoc()) {
                $group_ids_for_user[] = $row['GrupoId'];
            }
            $stmt_get_grupo_hijos->close();
        }
    }
}

// --- Construcción de la consulta SQL para obtener anuncios ---
$sql_anuncios = "SELECT a.Titulo, a.Contenido, a.FechaPublicacion
                 FROM Anuncios a
                 WHERE a.DirigidoA = 'Todos' OR a.DirigidoA = ?";
$params = [$user_rol];
$types = 's';

// Si el usuario pertenece a algún grupo (Alumno o Padre), añadir la condición para anuncios dirigidos a grupos
if (!empty($group_ids_for_user)) {
    $placeholders = implode(',', array_fill(0, count($group_ids_for_user), '?'));
    $sql_anuncios .= " OR (a.DirigidoA = 'Grupo' AND a.GrupoDestinoId IN ($placeholders))";
    $params = array_merge($params, $group_ids_for_user);
    $types .= str_repeat('i', count($group_ids_for_user));
}

$sql_anuncios .= " ORDER BY a.FechaPublicacion DESC LIMIT 5"; // Limitar a los 5 anuncios más recientes

$stmt_anuncios = $conn->prepare($sql_anuncios);

if ($stmt_anuncios === false) {
    error_log("DEBUG: Fallo en la preparación de la consulta de anuncios: " . $conn->error);
    return;
}

if (!empty($params)) {
    // Construir el array de argumentos para bind_param
    // El primer elemento debe ser el string de tipos
    $bind_args = [$types];

    // Ahora, añadir las referencias de los parámetros al mismo array
    foreach ($params as $key => $value) {
        $bind_args[] = &$params[$key]; // Aseguramos que se pasa la referencia
    }

    // Llamar a bind_param usando call_user_func_array con el array de argumentos
    call_user_func_array([$stmt_anuncios, 'bind_param'], $bind_args);
}

// --- NUEVAS LÍNEAS DE DEPURACIÓN DE EJECUCIÓN Y RESULTADO ---
$execute_success = $stmt_anuncios->execute();
error_log("DEBUG: stmt->execute() success: " . ($execute_success ? 'true' : 'false') . ", Error: " . $stmt_anuncios->error);

if ($execute_success) {
    $result_anuncios = $stmt_anuncios->get_result();
    error_log("DEBUG: get_result() returned: " . (is_object($result_anuncios) ? 'object' : 'not object'));

    if (is_object($result_anuncios)) {
        error_log("DEBUG: Número de filas de anuncios: " . $result_anuncios->num_rows);
        while ($row = $result_anuncios->fetch_assoc()) {
            $anuncios[] = $row;
        }
    } else {
        error_log("DEBUG: get_result() no devolvió un objeto mysqli_result.");
    }
    $stmt_anuncios->close();
} else {
    error_log("DEBUG: La ejecución de stmt_anuncios falló.");
}

// NOTA: La conexión a la base de datos ($conn) no se cierra aquí,
// ya que otros archivos incluidos en dashboard.php (como calendar_panel.php)
// pueden necesitarla. Se cierra en footer.php o dashboard.php.
?>
