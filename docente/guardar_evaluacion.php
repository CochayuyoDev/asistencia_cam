<?php
// docente/guardar_evaluacion.php
// Este script maneja la creación, actualización y eliminación de evaluaciones.

ini_set('display_errors', 0); // Desactivar la visualización de errores en producción
ini_set('display_startup_errors', 0);
error_reporting(E_ALL); // Asegura que los errores se registren en el log del servidor

include("../includes/auth.php");
include("../includes/db.php");

// REMOVIDO: header('Content-Type: application/json'); // Ya no es necesario forzar JSON aquí

$response = ['success' => false, 'message' => ''];
$redirect_url = '../docente/calificaciones.php'; // URL a la que se redirigirá al finalizar

// Verificar que la conexión a la base de datos sea válida
if (!isset($conn) || $conn->connect_error) {
    $response['message'] = 'Error interno del servidor: Fallo la conexión a la base de datos.';
    error_log("Error fatal: \$conn no está definida o la conexión falló en guardar_evaluacion.php: " . ($conn->connect_error ?? 'Desconocido'));
    // En caso de error crítico de DB, redirigir de inmediato
    header("Location: " . $redirect_url . "?message=" . urlencode(strip_tags($response['message'])) . "&type=error");
    exit();
}

// Solo permitir acceso a profesores
if ($_SESSION['rol'] !== 'Profesor') {
    $response['message'] = 'Acceso no autorizado. Solo los profesores pueden gestionar evaluaciones.';
    header("Location: " . $redirect_url . "?message=" . urlencode(strip_tags($response['message'])) . "&type=error");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id_docente = $_SESSION['usuario_id']; // ID del usuario docente logueado para verificar permisos

    // --- Lógica para ELIMINAR una evaluación ---
    if ($action === 'delete_evaluacion') {
        $id_evaluacion = filter_var($_POST['id_evaluacion'] ?? null, FILTER_VALIDATE_INT);

        if ($id_evaluacion === null || $id_evaluacion === false) {
            $response['message'] = "ID de evaluación no especificado o inválido para eliminar.";
        } else {
            // Verificar que la evaluación pertenece a este docente antes de eliminar
            $stmt_check_owner = $conn->prepare("SELECT IdEvaluacion FROM Evaluaciones WHERE IdEvaluacion = ? AND RegistradoPorId = ?");
            if ($stmt_check_owner === false) {
                $response['message'] = "Error al preparar la verificación de propiedad: " . $conn->error;
            } else {
                $stmt_check_owner->bind_param("ii", $id_evaluacion, $id_docente);
                $stmt_check_owner->execute();
                $result_check_owner = $stmt_check_owner->get_result();
                if ($result_check_owner->num_rows === 0) {
                    $response['message'] = "No tienes permiso para eliminar esta evaluación o no existe.";
                } else {
                    $conn->begin_transaction(); // Iniciar transacción para eliminar calificaciones y luego la evaluación
                    try {
                        // Primero eliminar las calificaciones asociadas
                        $stmt_delete_calificaciones = $conn->prepare("DELETE FROM Calificaciones WHERE IdEvaluacion = ?");
                        if ($stmt_delete_calificaciones === false) {
                            throw new Exception("Error al preparar eliminación de calificaciones: " . $conn->error);
                        }
                        $stmt_delete_calificaciones->bind_param("i", $id_evaluacion);
                        if (!$stmt_delete_calificaciones->execute()) {
                            throw new Exception("Error al eliminar calificaciones asociadas: " . $stmt_delete_calificaciones->error);
                        }
                        $stmt_delete_calificaciones->close();

                        // Luego eliminar la evaluación
                        $stmt_delete_evaluacion = $conn->prepare("DELETE FROM Evaluaciones WHERE IdEvaluacion = ?");
                        if ($stmt_delete_evaluacion === false) {
                            throw new Exception("Error al preparar eliminación de evaluación: " . $conn->error);
                        }
                        $stmt_delete_evaluacion->bind_param("i", $id_evaluacion);
                        if (!$stmt_delete_evaluacion->execute()) {
                            throw new Exception("Error al eliminar evaluación: " . $stmt_delete_evaluacion->error);
                        }
                        $stmt_delete_evaluacion->close();

                        $conn->commit();
                        $response['success'] = true;
                        $response['message'] = "Evaluación y calificaciones asociadas eliminadas exitosamente.";

                    } catch (Exception $e) {
                        $conn->rollback();
                        $response['message'] = "Error durante la eliminación: " . $e->getMessage();
                        error_log("Error en eliminar evaluación (guardar_evaluacion.php): " . $e->getMessage());
                    }
                }
                $stmt_check_owner->close();
            }
        }
        // Después de la eliminación, el script continuará hasta el final para la redirección
        // REMOVIDO: echo json_encode($response); // No se devuelve JSON aquí
        // REMOVIDO: exit(); // No se termina la ejecución aquí
    }

    // --- Lógica para AGREGAR o ACTUALIZAR una evaluación (solo si no es una acción de eliminación) ---
    // Esta sección solo se procesará si la acción NO fue 'delete_evaluacion'
    if ($action !== 'delete_evaluacion') {
        $id_evaluacion = filter_var($_POST['id_evaluacion'] ?? null, FILTER_VALIDATE_INT);
        $curso_id = filter_var($_POST['curso_id'] ?? null, FILTER_VALIDATE_INT);
        $nombre_evaluacion = trim($_POST['nombre_evaluacion'] ?? '');
        $tipo_evaluacion = trim($_POST['tipo_evaluacion'] ?? '');
        $fecha_evaluacion = trim($_POST['fecha_evaluacion'] ?? '');
        $puntaje_maximo = filter_var($_POST['puntaje_maximo'] ?? null, FILTER_VALIDATE_FLOAT);

        // Validaciones para agregar/actualizar
        if (empty($nombre_evaluacion) || empty($tipo_evaluacion) || empty($fecha_evaluacion) || $curso_id === false || $curso_id === null || $puntaje_maximo === false || $puntaje_maximo === null) {
            $response['message'] = "Todos los campos obligatorios (Curso, Nombre, Tipo, Fecha, Puntaje Máximo) deben ser completados.";
        } elseif ($puntaje_maximo <= 0 || $puntaje_maximo > 100) { // Ajusta el rango si es diferente
            $response['message'] = "El puntaje máximo debe ser un valor positivo entre 0 y 100.";
        } else {
            // Verificar que el curso pertenece a este docente
            $stmt_check_curso_owner = $conn->prepare("SELECT IdCurso FROM Cursos WHERE IdCurso = ? AND DocenteId = ?");
            if ($stmt_check_curso_owner === false) {
                $response['message'] = "Error al preparar la verificación de propiedad del curso: " . $conn->error;
            } else {
                $stmt_check_curso_owner->bind_param("ii", $curso_id, $id_docente);
                $stmt_check_curso_owner->execute();
                $result_check_curso_owner = $stmt_check_curso_owner->get_result();
                if ($result_check_curso_owner->num_rows === 0) {
                    $response['message'] = "No tienes permiso para registrar evaluaciones en este curso o el curso no existe.";
                } else {
                    if ($action === 'add_evaluacion') {
                        $sql = "INSERT INTO Evaluaciones (CursoId, NombreEvaluacion, TipoEvaluacion, FechaEvaluacion, PuntajeMaximo, RegistradoPorId) VALUES (?, ?, ?, ?, ?, ?)";
                        $stmt = $conn->prepare($sql);
                        if ($stmt === false) {
                            $response['message'] = 'Error al preparar la inserción de evaluación: ' . $conn->error;
                        } else {
                            $stmt->bind_param("issdsi", $curso_id, $nombre_evaluacion, $tipo_evaluacion, $fecha_evaluacion, $puntaje_maximo, $id_docente);
                            if ($stmt->execute()) {
                                $response['success'] = true;
                                $response['message'] = 'Evaluación creada exitosamente.';
                            } else {
                                $response['message'] = 'Error al crear evaluación: ' . $stmt->error;
                            }
                            $stmt->close();
                        }
                    } elseif ($action === 'update_evaluacion') {
                        if ($id_evaluacion === false || $id_evaluacion === null) {
                            $response['message'] = "ID de evaluación no especificado o inválido para actualizar.";
                        } else {
                            // Asegurarse de que solo se actualizan evaluaciones propias del docente
                            $sql = "UPDATE Evaluaciones SET CursoId = ?, NombreEvaluacion = ?, TipoEvaluacion = ?, FechaEvaluacion = ?, PuntajeMaximo = ? WHERE IdEvaluacion = ? AND RegistradoPorId = ?";
                            $stmt = $conn->prepare($sql);
                            if ($stmt === false) {
                                $response['message'] = 'Error al preparar la actualización de evaluación: ' . $conn->error;
                            } else {
                                $stmt->bind_param("issdsii", $curso_id, $nombre_evaluacion, $tipo_evaluacion, $fecha_evaluacion, $puntaje_maximo, $id_evaluacion, $id_docente);
                                if ($stmt->execute()) {
                                    if ($stmt->affected_rows > 0) {
                                        $response['success'] = true;
                                        $response['message'] = 'Evaluación actualizada exitosamente.';
                                    } else {
                                        $response['message'] = 'No se realizaron cambios o la evaluación no existe / no pertenece a este docente.';
                                    }
                                } else {
                                    $response['message'] = 'Error al actualizar evaluación: ' . $stmt->error;
                                }
                                $stmt->close();
                            }
                        }
                    } else {
                        $response['message'] = 'Acción desconocida.';
                    }
                }
                $stmt_check_curso_owner->close();
            }
        }
    }
} else {
    $response['message'] = 'Método de solicitud no permitido.';
}

// Cierra la conexión a la base de datos
if (isset($conn) && $conn instanceof mysqli) {
    $conn->close();
}

// Redireccionar siempre al final con el mensaje.
// Se usa strip_tags para limpiar HTML del mensaje antes de pasarlo por URL.
header("Location: " . $redirect_url . "?message=" . urlencode(strip_tags($response['message'])) . "&type=" . urlencode($response['success'] ? 'success' : 'error'));
exit();

?>
