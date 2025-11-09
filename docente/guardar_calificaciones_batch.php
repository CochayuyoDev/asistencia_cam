<?php
// docente/guardar_calificaciones_batch.php
// Este script maneja la inserción/actualización de múltiples calificaciones para una evaluación.

ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

include("../includes/auth.php");
include("../includes/db.php");

// Solo permitir acceso a profesores
if ($_SESSION['rol'] !== 'Profesor') {
    // Redirigir y salir si no es profesor
    header("Location: ../dashboard.php?message=" . urlencode("Acceso no autorizado.") . "&type=error");
    exit();
}

// Inicializar la respuesta (aunque redirigiremos, es útil para depuración)
$response = ['success' => false, 'message' => ''];
$redirect_url = '../docente/calificaciones.php';
$redirect_message = '';
$redirect_type = 'error';

if (!isset($conn) || $conn->connect_error) {
    $redirect_message = 'Error interno del servidor: Falló la conexión a la base de datos.';
    error_log("Error fatal: \$conn no está definida o la conexión falló en guardar_calificaciones_batch.php: " . ($conn->connect_error ?? 'Desconocido'));
    header("Location: " . $redirect_url . "?message=" . urlencode($redirect_message) . "&type=" . urlencode($redirect_type));
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_evaluacion = filter_var($_POST['id_evaluacion'] ?? null, FILTER_VALIDATE_INT);
    $alumno_ids = $_POST['alumno_ids'] ?? [];
    $calificaciones = $_POST['calificaciones'] ?? [];

    if ($id_evaluacion === false || $id_evaluacion === null || !is_array($alumno_ids) || !is_array($calificaciones) || count($alumno_ids) !== count($calificaciones)) {
        $redirect_message = 'Datos incompletos o inválidos para guardar calificaciones.';
        error_log("Datos inválidos en guardar_calificaciones_batch.php: " . print_r($_POST, true));
    } else {
        $conn->begin_transaction();
        $all_success = true;
        $saved_count = 0;
        $error_messages = [];

        foreach ($alumno_ids as $index => $alumno_id_raw) {
            $alumno_id = filter_var($alumno_id_raw, FILTER_VALIDATE_INT);
            $calificacion_raw = trim($calificaciones[$index] ?? '');

            // Convertir la calificación a float o NULL si está vacía
            $calificacion = null;
            if ($calificacion_raw !== '' && is_numeric($calificacion_raw)) {
                $calificacion = (float)$calificacion_raw;
            }

            if ($alumno_id === false || $alumno_id === null) {
                $error_messages[] = "ID de alumno inválido para el índice $index.";
                $all_success = false;
                continue; // Saltar este alumno y continuar con el siguiente
            }

            // Paso 1: Verificar si ya existe una calificación para este alumno y evaluación
            $sql_check = "SELECT IdCalificacion FROM Calificaciones WHERE AlumnoId = ? AND IdEvaluacion = ?";
            $stmt_check = $conn->prepare($sql_check);
            if ($stmt_check === false) {
                $error_messages[] = 'Error al preparar la consulta de verificación de calificación: ' . $conn->error;
                $all_success = false;
                break; // Romper el bucle en un error grave de preparación
            }
            $stmt_check->bind_param("ii", $alumno_id, $id_evaluacion);
            $stmt_check->execute();
            $result_check = $stmt_check->get_result();
            $existing_calificacion = $result_check->fetch_assoc();
            $stmt_check->close();

            if ($calificacion !== null) { // Si hay una calificación válida para guardar
                if ($existing_calificacion) {
                    // Actualizar calificación existente
                    $sql_update = "UPDATE Calificaciones SET Calificacion = ?, FechaRegistro = NOW() WHERE IdCalificacion = ?";
                    $stmt_update = $conn->prepare($sql_update);
                    if ($stmt_update === false) {
                        $error_messages[] = 'Error al preparar la actualización de calificación: ' . $conn->error;
                        $all_success = false;
                        break;
                    }
                    $stmt_update->bind_param("di", $calificacion, $existing_calificacion['IdCalificacion']);
                    if (!$stmt_update->execute()) {
                        $error_messages[] = 'Error al actualizar calificación para alumno ' . $alumno_id . ': ' . $stmt_update->error;
                        $all_success = false;
                    } else {
                        $saved_count++;
                    }
                    $stmt_update->close();
                } else {
                    // Insertar nueva calificación
                    $sql_insert = "INSERT INTO Calificaciones (AlumnoId, IdEvaluacion, Calificacion, FechaRegistro) VALUES (?, ?, ?, NOW())";
                    $stmt_insert = $conn->prepare($sql_insert);
                    if ($stmt_insert === false) {
                        $error_messages[] = 'Error al preparar la inserción de calificación: ' . $conn->error;
                        $all_success = false;
                        break;
                    }
                    $stmt_insert->bind_param("iid", $alumno_id, $id_evaluacion, $calificacion);
                    if (!$stmt_insert->execute()) {
                        $error_messages[] = 'Error al insertar calificación para alumno ' . $alumno_id . ': ' . $stmt_insert->error;
                        $all_success = false;
                    } else {
                        $saved_count++;
                    }
                    $stmt_insert->close();
                }
            } else { // Si la calificación está vacía o no es numérica
                if ($existing_calificacion) {
                    // Si el campo de calificación se dejó vacío y ya existía una nota, la eliminamos
                    $sql_delete = "DELETE FROM Calificaciones WHERE IdCalificacion = ?";
                    $stmt_delete = $conn->prepare($sql_delete);
                    if ($stmt_delete === false) {
                        $error_messages[] = 'Error al preparar la eliminación de calificación: ' . $conn->error;
                        $all_success = false;
                        break;
                    }
                    $stmt_delete->bind_param("i", $existing_calificacion['IdCalificacion']);
                    if (!$stmt_delete->execute()) {
                        $error_messages[] = 'Error al eliminar calificación para alumno ' . $alumno_id . ': ' . $stmt_delete->error;
                        $all_success = false;
                    } else {
                        $saved_count++; // Contar como operación exitosa (eliminación)
                    }
                    $stmt_delete->close();
                }
                // Si no hay calificación y no existía, no se hace nada.
            }
        }

        if ($all_success) {
            $conn->commit();
            $redirect_message = "Calificaciones guardadas exitosamente ($saved_count operaciones).";
            $redirect_type = 'success';
        } else {
            $conn->rollback();
            $redirect_message = "Algunas calificaciones no pudieron ser guardadas. Errores: " . implode("; ", $error_messages);
            $redirect_type = 'error';
        }
    }
} else {
    $redirect_message = 'Método de solicitud no permitido.';
}

// Cierra la conexión a la base de datos
if (isset($conn) && $conn instanceof mysqli) {
    $conn->close();
}

// Redireccionar de vuelta a calificaciones.php con un mensaje
header("Location: " . $redirect_url . "?evaluacion_id_calificar=" . urlencode($id_evaluacion) . "&message=" . urlencode($redirect_message) . "&type=" . urlencode($redirect_type));
exit();

?>
