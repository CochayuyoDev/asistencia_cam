<?php
session_start();
include("includes/db.php"); // Asegúrate de que db.php tiene la configuración correcta (puerto, contraseña)

// Obtener los datos del formulario (deben ser 'email' y 'password' de index.php)
$email = $_POST['email'] ?? '';
$clave_ingresada = $_POST['password'] ?? '';

// Variables para el registro en LoginRegistros
$id_usuario_log = null;
$nombre_completo_log = null;
$ip_address = $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN'; // Obtener la IP del cliente
$hora_inicio_sesion_db = date('Y-m-d H:i:s'); // Fecha y hora actual del intento
$current_time_hhmm = date('H:i'); // Solo hora y minuto para la lógica de autorizado/no autorizado
$tipo_registro = '';

// Definir el rango de horario autorizado
$authorized_start_time = '07:30';
$authorized_end_time = '16:00'; // 4:00 PM

// Determinar el TipoRegistro
if ($current_time_hhmm >= $authorized_start_time && $current_time_hhmm <= $authorized_end_time) {
    $tipo_registro = 'Autorizado';
} else {
    $tipo_registro = 'No Autorizado';
}

// Preparar la consulta SQL para obtener el usuario por su correo electrónico
// AHORA TAMBIÉN SE SELECCIONA u.NombreCompleto
$sql = "SELECT u.IdUsuario, u.NombreCompleto, u.ContrasenaHash, r.NombreRol FROM Usuarios u JOIN Roles r ON u.RolId = r.IdRol WHERE u.CorreoElectronico = ?";
$stmt = $conn->prepare($sql);

if ($stmt === false) {
    // Si la preparación falla, loguear el error y redirigir
    error_log("Error al preparar la consulta de login: " . $conn->error);
    
    // Registrar el intento fallido en LoginRegistros (error de DB en el servidor)
    try {
        $stmt_log_db_error = $conn->prepare("INSERT INTO LoginRegistros (IPAddress, HoraInicioSesion, TipoRegistro, NombreCompleto) VALUES (?, ?, ?, ?)");
        $stmt_log_db_error->bind_param("ssss", $ip_address, $hora_inicio_sesion_db, $tipo_registro, $email . ' (DB Error)');
        $stmt_log_db_error->execute();
        $stmt_log_db_error->close();
    } catch (Exception $e) {
        error_log("Error al registrar intento de login (DB error en login.php): " . $e->getMessage());
    }

    header("Location: index.php?error=db_error");
    exit();
}

$stmt->bind_param("s", $email); // 's' indica que es un string (correo electrónico)
$stmt->execute();
$result = $stmt->get_result();

// Verificar si se encontró un usuario
if ($row = $result->fetch_assoc()) {
    // Usuario encontrado, ahora se puede obtener su nombre completo
    $id_usuario_log = $row['IdUsuario'];
    $nombre_completo_log = $row['NombreCompleto'];

    // Verificar la contraseña usando password_verify()
    if (password_verify($clave_ingresada, $row['ContrasenaHash'])) {
        // Contraseña correcta, iniciar sesión
        $_SESSION['usuario_id'] = $row['IdUsuario']; // ID del usuario
        $_SESSION['usuario'] = $row['NombreCompleto']; // Nombre completo del usuario
        $_SESSION['rol'] = $row['NombreRol']; // Nombre del rol (ej. 'Administrador', 'Profesor')

        // Registrar el inicio de sesión exitoso en LoginRegistros
        try {
            $stmt_log = $conn->prepare("INSERT INTO LoginRegistros (IdUsuario, NombreCompleto, IPAddress, HoraInicioSesion, TipoRegistro) VALUES (?, ?, ?, ?, ?)");
            if ($stmt_log === false) {
                error_log("Error al preparar INSERT para LoginRegistros (éxito): " . $conn->error);
            } else {
                $stmt_log->bind_param("issss", $id_usuario_log, $nombre_completo_log, $ip_address, $hora_inicio_sesion_db, $tipo_registro);
                $stmt_log->execute();
                $stmt_log->close();
            }
        } catch (Exception $e) {
            error_log("Error al registrar inicio de sesión exitoso en LoginRegistros: " . $e->getMessage());
        }

        // Redirigir SIEMPRE a dashboard.php después de un login exitoso
        header("Location: dashboard.php");
        exit(); // Es FUNDAMENTAL usar exit() después de header()
    } else {
        // Contraseña incorrecta

        // Registrar el intento de inicio de sesión fallido (contraseña incorrecta) en LoginRegistros
        try {
            $stmt_log = $conn->prepare("INSERT INTO LoginRegistros (IdUsuario, NombreCompleto, IPAddress, HoraInicioSesion, TipoRegistro) VALUES (?, ?, ?, ?, ?)");
            if ($stmt_log === false) {
                error_log("Error al preparar INSERT para LoginRegistros (contraseña incorrecta): " . $conn->error);
            } else {
                $stmt_log->bind_param("issss", $id_usuario_log, $nombre_completo_log, $ip_address, $hora_inicio_sesion_db, $tipo_registro);
                $stmt_log->execute();
                $stmt_log->close();
            }
        } catch (Exception $e) {
            error_log("Error al registrar intento de login fallido (contraseña incorrecta) en LoginRegistros: " . $e->getMessage());
        }

        header("Location: index.php?error=incorrect_password");
        exit();
    }
} else {
    // Usuario no encontrado

    // Registrar el intento de inicio de sesión fallido (usuario no encontrado) en LoginRegistros
    // En este caso, IdUsuario y NombreCompleto serán NULL, pero se registra la IP y la hora.
    try {
        $stmt_log = $conn->prepare("INSERT INTO LoginRegistros (IPAddress, HoraInicioSesion, TipoRegistro, NombreCompleto) VALUES (?, ?, ?, ?)");
        if ($stmt_log === false) {
            error_log("Error al preparar INSERT para LoginRegistros (usuario no encontrado): " . $conn->error);
        } else {
            // Se puede usar $email en NombreCompleto del log para saber qué se intentó
            $stmt_log->bind_param("ssss", $ip_address, $hora_inicio_sesion_db, $tipo_registro, $email);
            $stmt_log->execute();
            $stmt_log->close();
        }
    } catch (Exception $e) {
        error_log("Error al registrar intento de login fallido (usuario no encontrado) en LoginRegistros: " . $e->getMessage());
    }
    
    header("Location: index.php?error=user_not_found");
    exit();
}

// Cierra la conexión a la base de datos al final del script si no se cierra en otro lugar.
// Aunque db.php la abre, es buena práctica cerrar si se sabe que ya no se usará.
if (isset($conn) && $conn instanceof mysqli) {
    $conn->close();
}
?>
