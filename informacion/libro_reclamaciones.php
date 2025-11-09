<?php
// Asegúrate de incluir la autenticación, base de datos y la plantilla principal
// Los includes deben ser relativos a la ubicación del archivo.
include("../includes/auth.php");
include("../includes/db.php"); // Necesario para la conexión a la DB
include("../includes/header.php");
include("../includes/sidebar.php");

$mensaje = '';

// Lógica para procesar el formulario si se envía (POST)
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // 1. Capturar y sanear los datos del formulario:
    $nombre = $conn->real_escape_string($_POST['nombre']);
    $email = $conn->real_escape_string($_POST['email']);
    $asunto = $conn->real_escape_string($_POST['asunto']);
    $detalle = $conn->real_escape_string($_POST['detalle']);
    
    // 2. Insertar el reclamo en una tabla 'reclamos':
    // Asegúrate de que la tabla 'reclamos' exista en tu base de datos
    $sql = "INSERT INTO reclamos (nombre, email, asunto, detalle, fecha_registro) VALUES (?, ?, ?, ?, NOW())";
    
    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param("ssss", $nombre, $email, $asunto, $detalle);
        
        if ($stmt->execute()) {
            $mensaje = "✅ Su reclamo ha sido registrado correctamente. Le responderemos a la brevedad posible.";
        } else {
            $mensaje = "❌ Error al registrar el reclamo: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $mensaje = "❌ Error al preparar la consulta: " . $conn->error;
    }
}
?>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <h1>Libro de Reclamaciones</h1>
            <p class="text-muted">Complete el siguiente formulario para registrar su queja o reclamo.</p>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">

            <?php if ($mensaje): ?>
                <div class="alert <?php echo (strpos($mensaje, '✅') !== false) ? 'alert-success' : 'alert-danger'; ?>">
                    <?php echo $mensaje; ?>
                </div>
            <?php endif; ?>

            <div class="card">
                <div class="card-body">
                    <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post">
                        
                        <div class="form-group">
                            <label for="nombre">Nombre Completo:</label>
                            <input type="text" class="form-control" id="nombre" name="nombre" required>
                        </div>
                        <div class="form-group">
                            <label for="email">Correo Electrónico:</label>
                            <input type="email" class="form-control" id="email" name="email" required>
                        </div>
                        
                        <hr>
                        <h4>Detalle del Reclamo</h4>
                        <div class="form-group">
                            <label for="asunto">Asunto / Título:</label>
                            <input type="text" class="form-control" id="asunto" name="asunto" required>
                        </div>
                        <div class="form-group">
                            <label for="detalle">Descripción Detallada del Reclamo:</label>
                            <textarea class="form-control" id="detalle" name="detalle" rows="5" required></textarea>
                        </div>

                        <button type="submit" class="btn btn-primary mt-3">
                            <i class="fas fa-check-circle"></i> Registrar Reclamo
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </section>
</div>

<?php
include("../includes/footer.php");
?>