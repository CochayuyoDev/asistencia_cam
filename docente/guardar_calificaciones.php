<?php
// docente/guardar_calificaciones.php
// Este archivo procesa las solicitudes AJAX o POST para agregar/actualizar/eliminar calificaciones.
ini_set('display_errors', 0); // Desactivar la visualización de errores para producción
ini_set('display_startup_errors', 0);
error_reporting(E_ALL); // Asegura que los errores se registren en el log

include("../includes/db.php"); // Asegúrate de que este archivo establece $conn

header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

if (!isset($conn) || $conn->connect_error) {
    $response['message'] = 'Error interno del servidor: Fallo la conexión a la base de datos.';
    error_log("Error de conexión a la base de datos en guardar_calificaciones.php: " . ($conn->connect_error ?? 'Desconocido'));
    echo json_encode($response);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $idCalificacion = $_POST['id_calificacion'] ?? null; // Solo para update/delete

    $alumnoId = filter_var($_POST['alumno_id'] ?? null, FILTER_VALIDATE_INT);
    $cursoId = filter_var($_POST['curso_id'] ?? null, FILTER_VALIDATE_INT); // Corregido: ahora es curso_id
    $periodo = $_POST['periodo'] ?? '';
    $calificacion = filter_var($_POST['calificacion'] ?? null, FILTER_VALIDATE_FLOAT);

    // Validaciones básicas
    if (empty($alumnoId) || empty($cursoId) || empty($periodo) || !is_numeric($calificacion) || $calificacion < 0 || $calificacion > 20) {
        $response['message'] = "Datos incompletos o inválidos. Asegúrese de que la calificación sea entre 0 y 20.";
        error_log("Datos incompletos/inválidos en guardar_calificaciones.php: AlumnoId=$alumnoId, CursoId=$cursoId, Periodo=$periodo, Calificacion=$calificacion");
        echo json_encode($response);
        exit();
    }

    if ($action === 'add_calificacion') {
        // Verificar si una calificación para este alumno, curso y período ya existe
        $check_sql = "SELECT COUNT(*) FROM Calificaciones WHERE AlumnoId = ? AND CursoId = ? AND Periodo = ?";
        $stmt_check = $conn->prepare($check_sql);
        if ($stmt_check) {
            $stmt_check->bind_param("iis", $alumnoId, $cursoId, $periodo);
            $stmt_check->execute();
            $stmt_check->bind_result($count);
            $stmt_check->fetch();
            $stmt_check->close();

            if ($count > 0) {
                $response['message'] = "Ya existe una calificación para este alumno, curso y período.";
            } else {
                $insert_sql = "INSERT INTO Calificaciones (AlumnoId, CursoId, Periodo, Calificacion) VALUES (?, ?, ?, ?)";
                $stmt = $conn->prepare($insert_sql);
                if ($stmt) {
                    $stmt->bind_param("iisd", $alumnoId, $cursoId, $periodo, $calificacion); // 'd' for decimal
                    if ($stmt->execute()) {
                        $response['success'] = true;
                        $response['message'] = "Calificación agregada exitosamente.";
                    } else {
                        $response['message'] = "Error al agregar calificación: " . $stmt->error;
                        error_log("Error de MySQL al agregar calificación: " . $stmt->error);
                    }
                    $stmt->close();
                } else {
                    $response['message'] = "Error al preparar la consulta de inserción: " . $conn->error;
                    error_log("Error al preparar INSERT en guardar_calificaciones.php: " . $conn->error);
                }
            }
        } else {
            $response['message'] = "Error al preparar la consulta de verificación de duplicados: " . $conn->error;
            error_log("Error al preparar CHECK en guardar_calificaciones.php: " . $conn->error);
        }

    } elseif ($action === 'update_calificacion') {
        if ($idCalificacion === null) {
            $response['message'] = "ID de calificación no especificado para actualizar.";
        } else {
            $update_sql = "UPDATE Calificaciones SET AlumnoId = ?, CursoId = ?, Periodo = ?, Calificacion = ? WHERE IdCalificacion = ?";
            $stmt = $conn->prepare($update_sql);
            if ($stmt) {
                $stmt->bind_param("iisdi", $alumnoId, $cursoId, $periodo, $calificacion, $idCalificacion);
                if ($stmt->execute()) {
                    $response['success'] = true;
                    $response['message'] = "Calificación actualizada exitosamente.";
                } else {
                    $response['message'] = "Error al actualizar calificación: " . $stmt->error;
                    error_log("Error de MySQL al actualizar calificación: " . $stmt->error);
                }
                $stmt->close();
            } else {
                $response['message'] = "Error al preparar la consulta de actualización: " . $conn->error;
                error_log("Error al preparar UPDATE en guardar_calificaciones.php: " . $conn->error);
            }
        }
    } elseif ($action === 'delete_calificacion') {
        if ($idCalificacion === null) {
            $response['message'] = "ID de calificación no especificado para eliminar.";
        } else {
            $delete_sql = "DELETE FROM Calificaciones WHERE IdCalificacion = ?";
            $stmt = $conn->prepare($delete_sql);
            if ($stmt) {
                $stmt->bind_param("i", $idCalificacion);
                if ($stmt->execute()) {
                    $response['success'] = true;
                    $response['message'] = "Calificación eliminada exitosamente.";
                } else {
                    $response['message'] = "Error al eliminar calificación: " . $stmt->error;
                    error_log("Error de MySQL al eliminar calificación: " . $stmt->error);
                }
                $stmt->close();
            } else {
                $response['message'] = "Error al preparar la consulta de eliminación: " . $conn->error;
                error_log("Error al preparar DELETE en guardar_calificaciones.php: " . $conn->error);
            }
        }
    } else {
        $response['message'] = "Acción no válida.";
    }
} else {
    $response['message'] = 'Método de solicitud no permitido. Solo se aceptan peticiones POST.';
}

if (isset($conn) && $conn instanceof mysqli) {
    $conn->close();
}

echo json_encode($response);
?>
