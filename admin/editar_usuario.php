<?php
include("../includes/auth.php");
include("../includes/header.php");
include("../includes/sidebar.php");
include("../includes/db.php");

if ($_SESSION['rol'] !== 'Administrador') {
    header("Location: /dashboard.php");
    exit();
}

$message = '';
$message_type = '';
$usuario_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($usuario_id === 0) {
    header("Location: usuarios.php?message=" . urlencode("ID de usuario no especificado.") . "&type=error");
    exit();
}

// Obtener datos del usuario para pre-llenar el formulario
$sql_user_data = "SELECT u.IdUsuario, u.NombreCompleto, u.CorreoElectronico, r.NombreRol, u.RolId
                  FROM Usuarios u
                  JOIN Roles r ON u.RolId = r.IdRol
                  WHERE u.IdUsuario = ?";
$stmt_user_data = $conn->prepare($sql_user_data);
if ($stmt_user_data === false) {
    $message = "Error al preparar la consulta de datos del usuario: " . $conn->error;
    $message_type = "error";
} else {
    $stmt_user_data->bind_param("i", $usuario_id);
    $stmt_user_data->execute();
    $result_user_data = $stmt_user_data->get_result();

    if ($result_user_data->num_rows === 0) {
        header("Location: usuarios.php?message=" . urlencode("Usuario no encontrado.") . "&type=error");
        exit();
    }
    $user_data = $result_user_data->fetch_assoc();
    $stmt_user_data->close();
}

// Obtener roles disponibles
$roles = [];
$sql_roles = "SELECT NombreRol FROM Roles";
$result_roles = $conn->query($sql_roles);
if ($result_roles) {
    while ($row_rol = $result_roles->fetch_assoc()) {
        $roles[] = $row_rol['NombreRol'];
    }
} else {
    $message = "Error al cargar roles: " . $conn->error;
    $message_type = "error";
}

// Manejar el envío del formulario para actualizar
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre_completo = $_POST['nombre_completo'] ?? '';
    $correo_electronico = $_POST['correo_electronico'] ?? '';
    $password = $_POST['password'] ?? ''; // Nueva contraseña (puede estar vacía)
    $rol_nombre = $_POST['rol'] ?? '';

    if (empty($nombre_completo) || empty($correo_electronico) || empty($rol_nombre)) {
        $message = "Todos los campos obligatorios deben ser completados.";
        $message_type = "error";
    } elseif (!filter_var($correo_electronico, FILTER_VALIDATE_EMAIL)) {
        $message = "El formato del correo electrónico es inválido.";
        $message_type = "error";
    } else {
        // Obtener RolId a partir de NombreRol
        $stmt_rol_id = $conn->prepare("SELECT IdRol FROM Roles WHERE NombreRol = ?");
        $stmt_rol_id->bind_param("s", $rol_nombre);
        $stmt_rol_id->execute();
        $result_rol_id = $stmt_rol_id->get_result();
        $rol_data = $result_rol_id->fetch_assoc();
        $rol_id = $rol_data['IdRol'] ?? null;
        $stmt_rol_id->close();

        if (!$rol_id) {
            $message = "Rol seleccionado no válido.";
            $message_type = "error";
        } else {
            // Iniciar transacción
            $conn->begin_transaction();
            $success = true;

            try {
                // Preparar la consulta SQL de actualización para Usuarios
                $sql_update_usuario = "UPDATE Usuarios SET NombreCompleto = ?, CorreoElectronico = ?, RolId = ? ";
                $params_types = "ssi";
                $params = [&$nombre_completo, &$correo_electronico, &$rol_id];

                if (!empty($password)) {
                    $password_hash = password_hash($password, PASSWORD_DEFAULT);
                    $sql_update_usuario .= ", ContrasenaHash = ? ";
                    $params_types .= "s";
                    $params[] = &$password_hash; // Añadir el hash de la contraseña por referencia
                }
                $sql_update_usuario .= "WHERE IdUsuario = ?";
                $params_types .= "i";
                $params[] = &$usuario_id; // Añadir el ID de usuario por referencia

                $stmt_update_usuario = $conn->prepare($sql_update_usuario);
                if ($stmt_update_usuario === false) {
                    throw new Exception("Error al preparar la actualización de usuario: " . $conn->error);
                }

                // Usar call_user_func_array para bind_param con referencias
                call_user_func_array([$stmt_update_usuario, 'bind_param'], array_merge([$params_types], $params));

                if (!$stmt_update_usuario->execute()) {
                    throw new Exception("Error al actualizar usuario: " . $stmt_update_usuario->error);
                }
                $stmt_update_usuario->close();

                // Manejar la actualización en tablas específicas (Docentes, Alumnos, Padres)
                // si el rol ha cambiado o si el usuario no tenía un registro en esa tabla y ahora lo necesita.
                // Aquí se asume que las tablas específicas ya tienen un registro si el usuario es de ese tipo.
                // Si el rol cambia, podríamos necesitar insertar o eliminar registros.

                // Ejemplo simplificado: Si el rol anterior era Alumno y ahora es Profesor,
                // deberías eliminar de Alumnos e insertar en Docentes.
                // Esto es más complejo y requeriría lógica adicional para cada transición de rol.
                // Por ahora, asumimos que solo se actualizan los datos del usuario en la tabla Usuarios
                // y que las tablas específicas (Docentes, Alumnos, Padres) se manejan por separado
                // si el rol del usuario cambia drásticamente.

                // Para un sistema más robusto:
                // 1. Obtener el RolId original del usuario ($user_data['RolId']).
                // 2. Si $rol_id (nuevo rol) es diferente de $user_data['RolId'] (rol original):
                //    a. Eliminar el registro de la tabla específica del rol original (si existe).
                //    b. Insertar un registro en la tabla específica del nuevo rol (si aplica).

                $conn->commit();
                $message = "Usuario actualizado exitosamente.";
                $message_type = "success";

                // Actualizar los datos de usuario en la sesión si es el propio usuario loggeado
                if ($usuario_id == $_SESSION['usuario_id']) {
                    $_SESSION['usuario'] = $nombre_completo;
                    $_SESSION['rol'] = $rol_nombre;
                }

                // Redireccionar con el mensaje de éxito
                header("Location: usuarios.php?message=" . urlencode($message) . "&type=" . urlencode($message_type));
                exit();

            } catch (Exception $e) {
                $conn->rollback();
                $message = "Error al actualizar usuario: " . $e->getMessage();
                $message_type = "error";
                error_log("Error en editar_usuario.php: " . $e->getMessage()); // Registrar el error en el log
            }
        }
    }
}
?>

<div class="main-content">
    <h2>Editar Usuario: <?php echo htmlspecialchars($user_data['NombreCompleto'] ?? ''); ?></h2>
    <?php if ($message): ?>
        <div class="message <?php echo $message_type; ?>">
            <?php echo $message; ?>
        </div>
    <?php endif; ?>

    <div class="form-container">
        <form action="editar_usuario.php?id=<?php echo $usuario_id; ?>" method="POST">
            <label for="nombre_completo">Nombre Completo:</label>
            <input type="text" id="nombre_completo" name="nombre_completo" value="<?php echo htmlspecialchars($user_data['NombreCompleto'] ?? ''); ?>" required>

            <label for="correo_electronico">Correo Electrónico:</label>
            <input type="email" id="correo_electronico" name="correo_electronico" value="<?php echo htmlspecialchars($user_data['CorreoElectronico'] ?? ''); ?>" required>

            <label for="password">Nueva Contraseña (dejar en blanco para no cambiar):</label>
            <input type="password" id="password" name="password">

            <label for="rol">Rol:</label>
            <select id="rol" name="rol" required>
                <?php foreach ($roles as $rol): ?>
                    <option value="<?php echo htmlspecialchars($rol); ?>" <?php echo ($rol === ($user_data['NombreRol'] ?? '')) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($rol); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <div class="form-buttons">
                <button type="submit" class="button button-primary">Actualizar Usuario</button>
                <a href="usuarios.php" class="button button-secondary">Volver a Usuarios</a>
            </div>
        </form>
    </div>
</div>

<?php
include("../includes/footer.php");
if (isset($conn) && $conn instanceof mysqli) {
    $conn->close();
}
?>
