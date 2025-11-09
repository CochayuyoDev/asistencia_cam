<?php
// docente/guardar_asistencia.php
// Desactiva la visualización de errores en el navegador.
// Los errores seguirán siendo registrados en los logs del servidor (php_error.log o apache_error.log).
// Esto es crucial en producción y útil en desarrollo para evitar que los errores corrompan las respuestas JSON.
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL); // Asegura que todos los errores se registren en el log

// Incluye el archivo de conexión a la base de datos.
// Asegúrate de que este archivo establezca la variable $conn correctamente y no imprima nada.
include("../includes/db.php");

// Establece la cabecera para indicar que la respuesta será en formato JSON.
header('Content-Type: application/json');

// Inicializa la respuesta por defecto con un estado de fallo.
$response = ['success' => false, 'message' => ''];

// Verifica si la conexión a la base de datos es válida
if (!isset($conn) || $conn->connect_error) {
    $response['message'] = 'Error interno del servidor: Fallo la conexión a la base de datos.';
    // Log del error para depuración en el servidor
    error_log("Error fatal: \$conn no está definida o la conexión falló en guardar_asistencia.php: " . ($conn->connect_error ?? 'Desconocido'));
    echo json_encode($response);
    exit(); // Termina la ejecución si no hay conexión a la DB
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Depuración: Registra los datos POST crudos
    error_log("Datos POST crudos en guardar_asistencia.php: " . print_r($_POST, true));

    $alumnoIdRaw = $_POST['alumno_id'] ?? null;
    $cursoIdRaw = $_POST['curso_id'] ?? null;
    $fecha = $_POST['fecha'] ?? '';
    $presenteStatusRaw = $_POST['presente_status'] ?? null;
    $justificadaStatusRaw = $_POST['justificada_status'] ?? 0;

    // Depuración adicional para valores crudos
    error_log("alumno_id crudo: " . var_export($alumnoIdRaw, true) . ", tipo: " . gettype($alumnoIdRaw));
    error_log("curso_id crudo: " . var_export($cursoIdRaw, true) . ", tipo: " . gettype($cursoIdRaw));
    error_log("presente_status crudo: " . var_export($presenteStatusRaw, true) . ", tipo: " . gettype($presenteStatusRaw));


    $alumnoIdFromMatricula = filter_var($alumnoIdRaw, FILTER_VALIDATE_INT);
    $cursoIdInt = filter_var($cursoIdRaw, FILTER_VALIDATE_INT);
    $presenteDB = filter_var($presenteStatusRaw, FILTER_VALIDATE_INT);
    $justificadaDB = filter_var($justificadaStatusRaw, FILTER_VALIDATE_INT);

    // Depuración después de filter_var
    error_log("alumnoIdFromMatricula filtrado: " . var_export($alumnoIdFromMatricula, true) . ", tipo: " . gettype($alumnoIdFromMatricula));
    error_log("cursoIdInt filtrado: " . var_export($cursoIdInt, true) . ", tipo: " . gettype($cursoIdInt));
    error_log("presenteDB filtrado: " . var_export($presenteDB, true) . ", tipo: " . gettype($presenteDB));
    error_log("justificadaDB filtrado: " . var_export($justificadaDB, true) . ", tipo: " . gettype($justificadaDB));


    // Validar que los datos requeridos no estén vacíos o sean inválidos
    // filter_var devuelve FALSE para valores inválidos, 0 para "0"
    if ($alumnoIdFromMatricula === false || $cursoIdInt === false || empty($fecha) || ($presenteDB === false && $presenteDB !== 0) || ($justificadaDB === false && $justificadaDB !== 0)) {
        $response['message'] = 'Datos incompletos o inválidos para guardar la asistencia. AlumnoID: ' . ($alumnoIdFromMatricula ?? 'NULL') . ', CursoID: ' . ($cursoIdInt ?? 'NULL') . ', Fecha: ' . ($fecha ?? 'NULL') . ', PresenteStatus: ' . ($presenteDB ?? 'NULL');
        error_log("Validación fallida en guardar_asistencia.php: " . $response['message']);
        echo json_encode($response);
        exit();
    }

    // Convertir a int si es necesario (filter_var ya lo hace para FILTER_VALIDATE_INT, pero es una buena práctica)
    $alumnoIdFromMatricula = (int)$alumnoIdFromMatricula;
    $cursoIdInt = (int)$cursoIdInt;
    $presenteDB = (int)$presenteDB;
    $justificadaDB = (int)$justificadaDB;


    // Paso 1: Verificar si ya existe un registro de asistencia para el alumno, curso y fecha
    $sql_check = "SELECT IdAsistencia FROM Asistencias WHERE AlumnoId = ? AND CursoId = ? AND Fecha = ?";
    $stmt_check = $conn->prepare($sql_check);

    if ($stmt_check === false) {
        $response['message'] = 'Error al preparar la consulta de verificación de asistencia: ' . $conn->error;
        error_log("Error al preparar SELECT (asistencias): " . $conn->error);
    } else {
        $stmt_check->bind_param("iis", $alumnoIdFromMatricula, $cursoIdInt, $fecha);
        $stmt_check->execute();
        $stmt_check->store_result();

        if ($stmt_check->num_rows > 0) {
            // Ya existe un registro, se actualiza
            $stmt_check->bind_result($idAsistenciaExistente);
            $stmt_check->fetch();

            $sql_update = "UPDATE Asistencias SET Presente = ?, Justificada = ?, HoraRegistro = ? WHERE IdAsistencia = ?";
            $stmt_update = $conn->prepare($sql_update);
            if ($stmt_update === false) {
                $response['message'] = 'Error al preparar UPDATE de asistencia: ' . $conn->error;
                error_log("Error al preparar UPDATE (asistencias): " . $conn->error);
            } else {
                $horaRegistro = date('H:i:s'); // Hora actual de la actualización
                $stmt_update->bind_param("iisi", $presenteDB, $justificadaDB, $horaRegistro, $idAsistenciaExistente);
                if ($stmt_update->execute()) {
                    $response['success'] = true;
                    $response['message'] = 'Asistencia actualizada correctamente.';
                } else {
                    $response['message'] = 'Error al actualizar asistencia: ' . $stmt_update->error;
                    error_log("Error al ejecutar UPDATE (asistencias): " . $stmt_update->error);
                }
                $stmt_update->close();
            }
        } else {
            // No existe un registro, se inserta uno nuevo
            $horaRegistro = date('H:i:s'); // Hora actual del registro
            $sql_insert = "INSERT INTO Asistencias (AlumnoId, CursoId, Fecha, HoraRegistro, Presente, Justificada, MetodoRegistro) VALUES (?, ?, ?, ?, ?, ?, 'manual')";
            $stmt_insert = $conn->prepare($sql_insert);
            if ($stmt_insert === false) {
                $response['message'] = 'Error al preparar INSERT de asistencia: ' . $conn->error;
                error_log("Error al preparar INSERT (asistencias): " . $conn->error);
            } else {
                $stmt_insert->bind_param("iisssi", $alumnoIdFromMatricula, $cursoIdInt, $fecha, $horaRegistro, $presenteDB, $justificadaDB);
                if ($stmt_insert->execute()) {
                    $response['success'] = true;
                    $response['message'] = 'Asistencia guardada correctamente.';
                } else {
                    $response['message'] = 'Error al guardar asistencia: ' . $stmt_insert->error;
                    error_log("Error al ejecutar INSERT (asistencias): " . $stmt_insert->error);
                }
                $stmt_insert->close();
            }
        }
        $stmt_check->close();
    }
} else {
    $response['message'] = 'Método de solicitud no permitido. Solo se aceptan peticiones POST.';
    error_log("Método de solicitud no permitido en guardar_asistencia.php.");
}

// Cierra la conexión a la base de datos si está abierta
if (isset($conn) && $conn instanceof mysqli) {
    $conn->close();
}

// Envía la respuesta JSON al cliente
echo json_encode($response);
exit();

?>
