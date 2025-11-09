<?php
// admin/reconocimiento_camara.php
// Este script permite al administrador utilizar la cámara para el reconocimiento facial
// sin registrar asistencia. Solo muestra el nombre del usuario reconocido.

include("../includes/auth.php");    // Protección de sesión y obtención de rol
include("../includes/header.php");   // Cabecera HTML
include("../includes/sidebar.php");  // Menú lateral
include("../includes/db.php");      // Conexión a la base de datos

// Solo permitir acceso a administradores
if ($_SESSION['rol'] !== 'Administrador') {
    header("Location: /sistema_asistencia/dashboard.php");
    exit();
}

$admin_id = $_SESSION['usuario_id']; // ID del usuario administrador logueado
?>

<div class="main-content">
    <h2>Reconocimiento Facial en Vivo (Administrador)</h2>
    <p>Utiliza la cámara para identificar a los usuarios registrados.</p>

    <div class="camera-section">
        <video id="webcamVideo" width="640" height="480" autoplay playsinline style="border-radius: var(--border-radius);"></video>
        <canvas id="canvas" width="640" height="480" style="display:none;"></canvas>

        <div class="camera-controls">
            <button id="startCameraButton" class="button button-primary">Iniciar Cámara</button>
            <button id="stopCameraButton" class="button button-secondary" disabled>Detener Cámara</button>
            <button id="toggleRecognitionButton" class="button button-edit" disabled>Activar Reconocimiento</button>
        </div>

        <div id="recognitionResult" class="recognition-result">Esperando reconocimiento...</div>
    </div>
</div>

<script>
// Referencias a elementos del DOM
const webcamVideo = document.getElementById('webcamVideo');
const canvas = document.getElementById('canvas');
const context = canvas.getContext('2d');
const startCameraButton = document.getElementById('startCameraButton');
const stopCameraButton = document.getElementById('stopCameraButton');
const toggleRecognitionButton = document.getElementById('toggleRecognitionButton');
const recognitionResultDiv = document.getElementById('recognitionResult');

let stream = null; // Para almacenar el stream de la cámara
let recognitionInterval = null; // Para el intervalo de reconocimiento

// Función para mostrar mensajes personalizados (reutilizada de otros archivos)
function showAlert(message, type = 'info') {
    const mainContent = document.querySelector('.main-content');
    let alertDiv = document.getElementById('custom-alert');

    if (!alertDiv) {
        alertDiv = document.createElement('div');
        alertDiv.id = 'custom-alert';
        alertDiv.style.cssText = `
            position: fixed;
            top: 20px;
            left: 50%;
            transform: translateX(-50%);
            padding: 15px 30px;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.2);
            z-index: 1000;
            font-weight: bold;
            display: flex;
            align-items: center;
            gap: 10px;
            opacity: 0;
            transition: opacity 0.3s ease-in-out, transform 0.3s ease-in-out;
            max-width: 90%; /* Responsive */
            text-align: center;
        `;
        mainContent.prepend(alertDiv);
    }

    alertDiv.textContent = message;
    alertDiv.className = 'message'; // Restablecer clases
    if (type === 'success') {
        alertDiv.classList.add('success');
        alertDiv.style.backgroundColor = '#d4edda';
        alertDiv.style.color = '#155724';
        alertDiv.style.border = '1px solid #c3e6cb';
    } else if (type === 'error') {
        alertDiv.classList.add('error');
        alertDiv.style.backgroundColor = '#f8d7da';
        alertDiv.style.color = '#721c24';
        alertDiv.style.border = '1px solid #f5c6cb';
    } else { // info
        alertDiv.classList.add('info');
        alertDiv.style.backgroundColor = '#d1ecf1';
        alertDiv.style.color = '#0c5460';
        alertDiv.style.border = '1px solid #bee5eb';
    }

    alertDiv.style.opacity = 1;
    alertDiv.style.transform = 'translateX(-50%) translateY(0)';

    setTimeout(() => {
        alertDiv.style.opacity = 0;
        alertDiv.style.transform = 'translateX(-50%) translateY(-20px)';
        setTimeout(() => alertDiv.remove(), 300); // Eliminar después de la transición
    }, 3000);
}

// Iniciar la cámara
startCameraButton.addEventListener('click', async () => {
    try {
        stream = await navigator.mediaDevices.getUserMedia({ video: true });
        webcamVideo.srcObject = stream;
        webcamVideo.play();
        startCameraButton.disabled = true;
        stopCameraButton.disabled = false;
        toggleRecognitionButton.disabled = false;
        recognitionResultDiv.textContent = 'Cámara iniciada. Pulsa "Activar Reconocimiento" para comenzar.';
        recognitionResultDiv.classList.remove('success', 'error'); // Limpiar clases anteriores
        recognitionResultDiv.classList.add('info');
    } catch (err) {
        console.error("Error al acceder a la cámara: ", err);
        showAlert('No se pudo acceder a la cámara. Asegúrate de que no esté en uso y da permisos.', 'error');
        recognitionResultDiv.textContent = 'Error: No se pudo acceder a la cámara.';
        recognitionResultDiv.classList.remove('success', 'info');
        recognitionResultDiv.classList.add('error');
    }
});

// Detener la cámara
stopCameraButton.addEventListener('click', () => {
    if (stream) {
        stream.getTracks().forEach(track => track.stop());
        webcamVideo.srcObject = null;
        startCameraButton.disabled = false;
        stopCameraButton.disabled = true;
        toggleRecognitionButton.disabled = true;
        recognitionResultDiv.textContent = 'Cámara detenida.';
        recognitionResultDiv.classList.remove('success', 'error');
        recognitionResultDiv.classList.add('info');
    }
    // También detener el reconocimiento si está activo
    if (recognitionInterval) {
        clearInterval(recognitionInterval);
        recognitionInterval = null;
        toggleRecognitionButton.textContent = 'Activar Reconocimiento';
        showAlert('Reconocimiento facial detenido.', 'info');
    }
});

// Activar/Desactivar reconocimiento facial
toggleRecognitionButton.addEventListener('click', () => {
    if (recognitionInterval) {
        // Detener reconocimiento
        clearInterval(recognitionInterval);
        recognitionInterval = null;
        toggleRecognitionButton.textContent = 'Activar Reconocimiento';
        recognitionResultDiv.textContent = 'Reconocimiento facial detenido.';
        recognitionResultDiv.classList.remove('success', 'error');
        recognitionResultDiv.classList.add('info');
        showAlert('Reconocimiento facial detenido.', 'info');
    } else {
        // Iniciar reconocimiento (captura cada 1 segundo)
        recognitionResultDiv.textContent = 'Reconocimiento facial activo. Esperando...';
        recognitionResultDiv.classList.remove('success', 'error');
        recognitionResultDiv.classList.add('info');
        recognitionInterval = setInterval(processFrame, 1000); // Envía un fotograma cada 1 segundo
        toggleRecognitionButton.textContent = 'Detener Reconocimiento';
        showAlert('Reconocimiento facial activado.', 'success');
    }
});

// Procesar un fotograma para reconocimiento
async function processFrame() {
    // CORRECCIÓN: Se eliminó el espacio en HAVE_ENOUGH_DATA
    if (webcamVideo.readyState === webcamVideo.HAVE_ENOUGH_DATA) {
        context.drawImage(webcamVideo, 0, 0, canvas.width, canvas.height);
        const imageDataURL = canvas.toDataURL('image/jpeg', 0.8); // Calidad 0.8
        const base64Image = imageDataURL.split(',')[1]; // Eliminar el prefijo "data:image/jpeg;base64,"

        const formData = new FormData();
        formData.append('image', base64Image);

        try {
            const response = await fetch('/sistema_asistencia/admin/process_admin_recognition.php', {
                method: 'POST',
                body: formData
            });
            const data = await response.json();

            if (data.success) {
                if (data.recognized_name && data.recognized_role) {
                    recognitionResultDiv.textContent = `¡Reconocido! Nombre: ${data.recognized_name}, Rol: ${data.recognized_role}`;
                    recognitionResultDiv.classList.remove('error', 'info');
                    recognitionResultDiv.classList.add('success');
                    // Opcional: Podrías hacer un sonido o visualización adicional aquí
                } else {
                    recognitionResultDiv.textContent = 'Rostro detectado pero no reconocido en la base de datos.';
                    recognitionResultDiv.classList.remove('success', 'error');
                    recognitionResultDiv.classList.add('info');
                }
            } else {
                recognitionResultDiv.textContent = `Error en el reconocimiento: ${data.message}`;
                recognitionResultDiv.classList.remove('success', 'info');
                recognitionResultDiv.classList.add('error');
                console.error("Error en process_admin_recognition.php:", data.message);
            }
        } catch (error) {
            recognitionResultDiv.textContent = 'Error de conexión o del servidor al procesar el reconocimiento.';
            recognitionResultDiv.classList.remove('success', 'info');
            recognitionResultDiv.classList.add('error');
            console.error("Error de red o del servidor al enviar fotograma:", error);
        }
    }
}

// Asegurarse de detener la cámara al salir de la página
window.addEventListener('beforeunload', () => {
    if (stream) {
        stream.getTracks().forEach(track => track.stop());
    }
    if (recognitionInterval) {
        clearInterval(recognitionInterval);
    }
});

// Limpia el estado inicial del botón de reconocimiento al cargar la página.
// Esto es para asegurar que el texto del botón y el estado del intervalo estén sincronizados
// si el usuario navegara hacia atrás o recargara de una manera que el JS no se reinicie completamente.
document.addEventListener('DOMContentLoaded', () => {
    toggleRecognitionButton.textContent = 'Activar Reconocimiento';
    recognitionResultDiv.textContent = 'Pulsa "Iniciar Cámara" para comenzar.';
    recognitionResultDiv.classList.add('info');
});

</script>

<?php include("../includes/footer.php"); ?>
