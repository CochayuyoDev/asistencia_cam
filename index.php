    <!DOCTYPE html>
    <html lang="es">
    <head>
      <meta charset="UTF-8">
      <title>Iniciar Sesión</title>
      <meta name="viewport" content="width=device-width, initial-scale=1.0">
      <link rel="stylesheet" href="assets/css/estilo.css">
    </head>
    <body class="login-body">
      <div class="login-container">
        <h2>Iniciar Sesión</h2>
        <?php
        // Verifica si hay un mensaje de error en la URL (GET)
        if (isset($_GET['error'])) {
            echo '<div class="message error">'; // Usa la clase 'message error' de estilo.css
            if ($_GET['error'] == 'incorrect_password') {
                echo 'Contraseña incorrecta. Por favor, inténtalo de nuevo.';
            } elseif ($_GET['error'] == 'user_not_found') {
                echo 'Usuario no encontrado. Por favor, verifica tus datos.';
            } elseif ($_GET['error'] == 'db_error') {
                echo 'Hubo un error de conexión a la base de datos. Por favor, inténtalo más tarde.';
            }
            echo '</div>';
        }
        ?>
        <form action="login.php" method="POST">
          <input type="email" name="email" placeholder="Correo Electrónico" required>
          <input type="password" name="password" placeholder="Contraseña" required>
          <input type="submit" value="Ingresar">
        </form>
        <div class="footer">
          <p>&copy; <?php echo date("Y"); ?> Sistema Escolar. Todos los derechos reservados.</p>
        </div>
      </div>
    </body>
    </html>
