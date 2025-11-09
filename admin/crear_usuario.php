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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre_completo = $_POST['nombre_completo'] ?? '';
    $correo_electronico = $_POST['correo_electronico'] ?? '';
    $password = $_POST['password'] ?? '';
    $rol_nombre = $_POST['rol'] ?? '';

    // Validaciones básicas
    if (empty($nombre_completo) || empty($correo_electronico) || empty($password) || empty($rol_nombre)) {
        $message = "Todos los campos son obligatorios.";
        $message_type = "error";
    } elseif (!filter_var($correo_electronico, FILTER_VALIDATE_EMAIL)) {
        $message = "El formato del correo electrónico es inválido.";
        $message_type = "error";
    } else {
        // Hash de la contraseña
        $password_hash = password_hash($password, PASSWORD_DEFAULT);

        // Iniciar transacción
        $conn->begin_transaction();
        $success = true;

        try {
            // Obtener RolId
            $stmt_rol = $conn->prepare("SELECT IdRol FROM Roles WHERE NombreRol = ?");
            if ($stmt_rol === false) {
                throw new Exception("Error al preparar la consulta de rol: " . $conn->error);
            }
            $stmt_rol->bind_param("s", $rol_nombre);
            $stmt_rol->execute();
            $result_rol = $stmt_rol->get_result();
            $rol_data = $result_rol->fetch_assoc();
            $rol_id = $rol_data['IdRol'] ?? null;
            $stmt_rol->close();

            if (!$rol_id) {
                throw new Exception("Rol no encontrado o inválido.");
            }

            // Insertar en la tabla Usuarios
            $stmt_usuario = $conn->prepare("INSERT INTO Usuarios (NombreCompleto, CorreoElectronico, ContrasenaHash, RolId) VALUES (?, ?, ?, ?)");
            if ($stmt_usuario === false) {
                throw new Exception("Error al preparar la inserción de usuario: " . $conn->error);
            }
            $stmt_usuario->bind_param("sssi", $nombre_completo, $correo_electronico, $password_hash, $rol_id);
            if (!$stmt_usuario->execute()) {
                // Si el correo ya existe, puede fallar aquí.
                if ($conn->errno == 1062) { // Error de entrada duplicada para UNIQUE key
                    throw new Exception("El correo electrónico ya está registrado. Por favor, use otro.");
                }
                throw new Exception("Error al insertar usuario: " . $stmt_usuario->error);
            }
            $new_user_id = $stmt_usuario->insert_id; // Obtener el ID del nuevo usuario
            $stmt_usuario->close();

            // Insertar en la tabla específica del rol
            switch ($rol_nombre) {
                case 'Docente':
                    $stmt_especifico = $conn->prepare("INSERT INTO Docentes (UsuarioId) VALUES (?)");
                    break;
                case 'Alumno':
                    // Para alumno, puedes añadir campos adicionales si son obligatorios en tu DB
                    // Por ejemplo: 'Matricula', 'FechaNacimiento', etc.
                    // Asegúrate de que los campos no nulos sean manejados o que la tabla permita NULL.
                    $stmt_especifico = $conn->prepare("INSERT INTO Alumnos (UsuarioId) VALUES (?)");
                    break;
                case 'Padre':
                    $stmt_especifico = $conn->prepare("INSERT INTO Padres (UsuarioId) VALUES (?)");
                    break;
                default:
                    $stmt_especifico = null; // No hay tabla específica para Administrador
                    break;
            }

            if ($stmt_especifico) {
                if ($stmt_especifico === false) {
                    throw new Exception("Error al preparar la inserción específica del rol: " . $conn->error);
                }
                $stmt_especifico->bind_param("i", $new_user_id);
                if (!$stmt_especifico->execute()) {
                    throw new Exception("Error al insertar en la tabla específica del rol: " . $stmt_especifico->error);
                }
                $stmt_especifico->close();
            }

            $conn->commit();
            $message = "Usuario creado exitosamente.";
            $message_type = "success";

        } catch (Exception $e) {
            $conn->rollback();
            $message = "Error al crear usuario: " . $e->getMessage();
            $message_type = "error";
            error_log("Error al crear usuario en crear_usuario.php: " . $e->getMessage());
        }
    }
}

// Obtener roles disponibles para el select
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

?>

<div class="main-content">
    <h2>Crear Nuevo Usuario</h2>
    <?php if ($message): ?>
        <div class="message <?php echo $message_type; ?>">
            <?php echo $message; ?>
        </div>
    <?php endif; ?>

    <div class="form-container">
        <form action="crear_usuario.php" method="POST">
            <label for="nombre_completo">Nombre Completo:</label>
            <input type="text" id="nombre_completo" name="nombre_completo" required>

            <label for="correo_electronico">Correo Electrónico:</label>
            <input type="email" id="correo_electronico" name="correo_electronico" required>

            <label for="password">Contraseña:</label>
            <input type="password" id="password" name="password" required>

            <label for="rol">Rol:</label>
            <select id="rol" name="rol" required>
                <?php foreach ($roles as $rol): ?>
                    <option value="<?php echo htmlspecialchars($rol); ?>"><?php echo htmlspecialchars($rol); ?></option>
                <?php endforeach; ?>
            </select>

            <div class="form-buttons">
                <button type="submit" class="button button-primary">Crear Usuario</button>
                <a href="usuarios.php" class="button button-secondary">Volver a Usuarios</a>
            </div>
        </form>
    </div>
</div>

<?php
include("../includes/footer.php");
// Cierra la conexión a la base de datos si está abierta
if (isset($conn) && $conn instanceof mysqli) {
    $conn->close();
}
?>
