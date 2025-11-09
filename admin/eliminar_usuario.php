<?php
include("../includes/auth.php");
include("../includes/db.php");

if ($_SESSION['rol'] !== 'Administrador') {
    header("Location: /dashboard.php");
    exit();
}

$usuario_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($usuario_id === 0) {
    header("Location: usuarios.php?message=" . urlencode("ID de usuario no especificado para eliminar.") . "&type=error");
    exit();
}

// Obtener el rol del usuario antes de eliminar
$sql_get_rol = "SELECT r.NombreRol FROM Usuarios u JOIN Roles r ON u.RolId = r.IdRol WHERE u.IdUsuario = ?";
$stmt_get_rol = $conn->prepare($sql_get_rol);
if ($stmt_get_rol === false) {
    $message = "Error al preparar la consulta de rol: " . $conn->error;
    $message_type = "error";
    header("Location: usuarios.php?message=" . urlencode($message) . "&type=" . urlencode($message_type));
    exit();
}
$stmt_get_rol->bind_param("i", $usuario_id);
$stmt_get_rol->execute();
$result_get_rol = $stmt_get_rol->get_result();
$row_rol = $result_get_rol->fetch_assoc();
$rol_nombre = $row_rol['NombreRol'];
$stmt_get_rol->close();

// Iniciar una transacción para asegurar la integridad de los datos
$conn->begin_transaction();
$success = true;
$message = '';
$message_type = '';

try {
    // Primero, eliminar de las tablas específicas de rol
    switch ($rol_nombre) {
        case 'Docente':
            $stmt_delete_especifico = $conn->prepare("DELETE FROM Docentes WHERE UsuarioId = ?");
            break;
        case 'Alumno':
            // Considera eliminar también matriculas, asistencias, calificaciones, incidentes
            // Esto debería hacerse con ON DELETE CASCADE en las FKs o manualmente aquí
            $stmt_delete_especifico = $conn->prepare("DELETE FROM Alumnos WHERE UsuarioId = ?");
            break;
        case 'Padre':
            // Considera eliminar también relaciones PadreAlumno
            $stmt_delete_especifico = $conn->prepare("DELETE FROM Padres WHERE UsuarioId = ?");
            break;
        default:
            $stmt_delete_especifico = null; // No hay tabla específica para Administrador
            break;
    }

    if ($stmt_delete_especifico) {
        $stmt_delete_especifico->bind_param("i", $usuario_id);
        if (!$stmt_delete_especifico->execute()) {
            throw new Exception("Error al eliminar de la tabla específica del rol: " . $stmt_delete_especifico->error);
        }
        $stmt_delete_especifico->close();
    }

    // Finalmente, eliminar de la tabla Usuarios
    $sql_delete_usuario = "DELETE FROM Usuarios WHERE IdUsuario = ?";
    $stmt_delete_usuario = $conn->prepare($sql_delete_usuario);
    if ($stmt_delete_usuario === false) {
        throw new Exception("Error al preparar eliminación de usuario: " . $conn->error);
    }
    $stmt_delete_usuario->bind_param("i", $usuario_id);

    if (!$stmt_delete_usuario->execute()) {
        throw new Exception("Error al eliminar de la tabla Usuarios: " . $stmt_delete_usuario->error);
    }
    $stmt_delete_usuario->close();

    $conn->commit();
    $message = "Usuario eliminado exitosamente.";
    $message_type = "success";

} catch (Exception $e) {
    $conn->rollback();
    $message = "Error al eliminar usuario: " . $e->getMessage();
    $message_type = "error";
}

$conn->close();
header("Location: usuarios.php?message=" . urlencode($message) . "&type=" . urlencode($message_type));
exit();
?>
