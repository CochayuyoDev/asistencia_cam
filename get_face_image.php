<?php

ob_start(); 
session_start();


$allowed_roles_to_view_own = ['Administrador', 'Profesor', 'Alumno', 'Padre']; 
$is_logged_in = isset($_SESSION['usuario_id']) && isset($_SESSION['rol']);
$can_view = false;

$requested_user_id = $_GET['user_id'] ?? null;
$filename = $_GET['filename'] ?? null;

if ($is_logged_in && $requested_user_id && $filename) {
    $base_face_data_root = 'C:/xampp/htdocs/facial_recognition_backend/Data/';
    
    $safe_filename = basename($filename); 
    $image_path = $base_face_data_root . $requested_user_id . DIRECTORY_SEPARATOR . $safe_filename;

    // Verificar permisos:
    // 1. Si es administrador, puede ver cualquier foto.
    // 2. Si es el propio usuario logueado (alumno/profesor/padre), puede ver su propia foto.
    if ($_SESSION['rol'] === 'Administrador') {
        $can_view = true;
    } elseif (in_array($_SESSION['rol'], $allowed_roles_to_view_own) && (string)$_SESSION['usuario_id'] === (string)$requested_user_id) {
        $can_view = true; // El usuario logueado está pidiendo su propia foto
    }

    if ($can_view && file_exists($image_path) && is_file($image_path)) {
        $mime_type = 'application/octet-stream'; // Tipo MIME por defecto si no se detecta
        
        // Intenta determinar el tipo MIME de forma más robusta
        if (function_exists('mime_content_type')) {
            $mime_type = mime_content_type($image_path);
        } elseif (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime_type = finfo_file($finfo, $image_path);
            finfo_close($finfo);
        } else {
            // Fallback: intenta adivinar el tipo MIME por la extensión
            $extension = strtolower(pathinfo($image_path, PATHINFO_EXTENSION));
            switch ($extension) {
                case 'jpg':
                case 'jpeg':
                    $mime_type = 'image/jpeg';
                    break;
                case 'png':
                    $mime_type = 'image/png';
                    break;
                case 'gif':
                    $mime_type = 'image/gif';
                    break;
                default:
                    $mime_type = 'application/octet-stream'; // Default para archivos desconocidos
            }
        }

        if (strpos($mime_type, 'image/') === 0) {
            ob_clean(); 
            header("Content-Type: " . $mime_type);
            header("Content-Length: " . filesize($image_path));
            readfile($image_path);
            exit;
        } else {
            error_log("Intento de servir archivo no imagen con tipo MIME incorrecto: " . $image_path . " (" . $mime_type . ")");
        }
    }
}

ob_clean(); 
header("HTTP/1.0 404 Not Found");
// Ajusta la ruta a tu imagen de placeholder
$placeholder_image_path = '../assets/img/placeholder_face.png'; 
if (file_exists($placeholder_image_path)) {
    header("Content-Type: image/png");
    header("Content-Length: " . filesize($placeholder_image_path));
    readfile($placeholder_image_path);
} else {
    // Si no hay placeholder, simplemente un mensaje de texto
    header("Content-Type: text/plain");
    echo "Imagen no encontrada o acceso denegado.";
}
exit;
?>
