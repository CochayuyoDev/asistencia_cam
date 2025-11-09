<?php
// includes/fetch_cronograma_events.php
// Este archivo solo se encarga de devolver los eventos del cronograma en JSON.

include("db.php"); // Asegúrate de que db.php ya esté incluido en la parte superior del archivo que llama
include("auth.php"); // Para acceder a $_SESSION['usuario_id'] y $_SESSION['rol']

header('Content-Type: application/json');

$response = ['success' => false, 'message' => '', 'events' => []];

if (!isset($conn) || $conn->connect_error) {
    $response['message'] = 'Error interno del servidor: Fallo la conexión a la base de datos.';
    echo json_encode($response);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['month_year'])) {
    $month_year_param = $_POST['month_year']; // Formato 'YYYY-MM'
    $current_user_id = $_SESSION['usuario_id'] ?? null;
    $current_user_rol = $_SESSION['rol'] ?? 'Invitado';
    $user_group_ids_json = $_POST['user_group_ids'] ?? '[]';
    $user_group_ids = json_decode($user_group_ids_json);

    // Consulta base para eventos del cronograma
    // Se filtrará por rol y grupo más adelante
    $sql_cronograma_events = "SELECT
                                IdActividad,
                                Titulo,
                                Descripcion,
                                FechaActividad,
                                HoraInicio,
                                HoraFin,
                                Lugar
                              FROM
                                CronogramaActividades
                              WHERE
                                DATE_FORMAT(FechaActividad, '%Y-%m') = ?";
    $params = [$month_year_param];
    $param_types = "s";

    // Lógica para filtrar por rol
    $sql_cronograma_events .= " AND (DirigidoA = 'Todos'";

    if ($current_user_rol === 'Administrador') {
        $sql_cronograma_events .= " OR DirigidoA = 'Administrador'";
    } elseif ($current_user_rol === 'Profesor') {
        $sql_cronograma_events .= " OR DirigidoA = 'Profesor'";
    } elseif ($current_user_rol === 'Alumno') {
        $sql_cronograma_events .= " OR DirigidoA = 'Alumno'";
    } elseif ($current_user_rol === 'Padre') {
        $sql_cronograma_events .= " OR DirigidoA = 'Padre'";
    }

    // Si el usuario pertenece a algún grupo, añadir los eventos dirigidos a esos grupos
    if (!empty($user_group_ids) && is_array($user_group_ids)) {
        // Asegurarse de que los IDs de grupo son enteros
        $user_group_ids = array_map('intval', $user_group_ids);

        // Añadir OR para los grupos específicos
        $placeholders = implode(',', array_fill(0, count($user_group_ids), '?'));
        $sql_cronograma_events .= " OR (DirigidoA = 'Grupo' AND GrupoDestinoId IN ($placeholders))";
        $params = array_merge($params, $user_group_ids);
        $param_types .= str_repeat('i', count($user_group_ids));
    }

    $sql_cronograma_events .= ") ORDER BY FechaActividad ASC, HoraInicio ASC";


    $stmt_events = $conn->prepare($sql_cronograma_events);
    if ($stmt_events) {
        // Para bind_param, necesitamos referencias para call_user_func_array
        $refs = [];
        foreach ($params as $key => $value) {
            $refs[$key] = &$params[$key];
        }
        call_user_func_array([$stmt_events, 'bind_param'], array_merge([$param_types], $refs));
        
        $stmt_events->execute();
        $result_events = $stmt_events->get_result(); // Obtener el conjunto de resultados

        $events = [];
        // Corregido: Iterar directamente sobre el objeto $result_events
        while ($row = $result_events->fetch_assoc()) {
            $events[] = $row;
        }
        $stmt_events->close();

        $response['success'] = true;
        $response['events'] = $events;

    } else {
        $response['message'] = 'Error al preparar la consulta de cronograma: ' . $conn->error;
        error_log("Error al preparar la consulta de cronograma: " . $conn->error);
    }
} else {
    $response['message'] = 'Solicitud inválida o datos incompletos.';
}

// Cierra la conexión a la base de datos
if (isset($conn) && $conn instanceof mysqli) {
    $conn->close();
}

echo json_encode($response);
exit();
?>
