<?php
include("../includes/auth.php");
include("../includes/header.php");
include("../includes/sidebar.php");
include("../includes/db.php");

// Solo permitir acceso a administradores
if ($_SESSION['rol'] !== 'Administrador') {
    header("/sistema_asistencia/dashboard.php");
    exit();
}

// Lógica para obtener todos los usuarios con su rol
$sql = "SELECT u.IdUsuario, u.NombreCompleto, u.CorreoElectronico, r.NombreRol
        FROM Usuarios u
        JOIN Roles r ON u.RolId = r.IdRol
        ORDER BY r.NombreRol, u.NombreCompleto";
$result = $conn->query($sql);
?>

<div class="main-content">
    <h2>Gestión de Usuarios</h2>
    <a href="crear_usuario.php" class="button button-primary">Crear Nuevo Usuario</a>

    <?php if (isset($_GET['message'])): ?>
        <div class="message <?php echo htmlspecialchars($_GET['type']); ?>">
            <?php echo htmlspecialchars($_GET['message']); ?>
        </div>
    <?php endif; ?>

    <?php if ($result->num_rows > 0): ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Nombre Completo</th>
                    <th>Correo Electrónico</th>
                    <th>Rol</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($row = $result->fetch_assoc()): ?>
                    <tr>
                        <td><?php echo $row['IdUsuario']; ?></td>
                        <td><?php echo htmlspecialchars($row['NombreCompleto']); ?></td>
                        <td><?php echo htmlspecialchars($row['CorreoElectronico']); ?></td>
                        <td><?php echo htmlspecialchars($row['NombreRol']); ?></td>
                        <td>
                            <a href="editar_usuario.php?id=<?php echo $row['IdUsuario']; ?>" class="button button-edit button-small">Editar</a>
                            <a href="eliminar_usuario.php?id=<?php echo $row['IdUsuario']; ?>" class="button button-delete button-small" onclick="return confirm('¿Estás seguro de que quieres eliminar a este usuario? Esta acción es irreversible.');">Eliminar</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>No hay usuarios registrados.</p>
    <?php endif; ?>
</div>

<?php
$conn->close();
include("../includes/footer.php");
?>
