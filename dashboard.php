<?php
include("includes/auth.php");    // Protección de sesión
include("includes/db.php");
include("includes/header.php");   // Cabecera HTML (abre <body>, <div class="layout">)
include("includes/sidebar.php");  // Menú lateral dinámico por rol (abre <aside>, luego <main class="main-content">)
include_once(__DIR__ . "/includes/fetch_dashboard_announcements.php"); // Para cargar anuncios en el dashboard

// Lógica para cargar el contenido específico del rol
$rol = $_SESSION['rol']; // Obtenemos el rol del usuario desde la sesión
?>

<div class="dashboard-content-wrapper">
    <div class="role-specific-content">
        <?php
        switch ($rol) {
            case 'Administrador':
                include("admin/admin_content.php"); // Incluye el contenido del administrador
                break;
            case 'Profesor':
                include("docente/docente_content.php"); // Incluye el contenido del docente
                break;
            case 'Alumno':
                include("alumno/alumno_content.php"); // Incluye el contenido del alumno
                break;
            case 'Padre':
                include("padre/padre_content.php"); // Incluye el contenido del padre
                break;
            default:
                // Mensaje por defecto si el rol no está definido o no coincide
                echo "<h2>Bienvenido al Sistema Escolar</h2>";
                echo "<p>Selecciona una opción del menú lateral para comenzar.</p>";
                break;
        }
        ?>
    </div>

    <?php include("includes/calendar_panel.php"); // Incluye el calendario para todos los roles ?>
</div>

<?php
// Opcional: Si db.php no lo cierra automáticamente, puedes cerrar la conexión aquí
// $conn->close();
include("includes/footer.php"); // Pie de página HTML (cierra </div>, </body>, </html>)
?>
