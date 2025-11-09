<?php
// padre/notificaciones.php
include("../includes/auth.php");
include("../includes/db.php");
include("../includes/header.php");
include("../includes/sidebar.php");

// Solo permitir acceso a Padres
if ($_SESSION['rol'] !== 'Padre') {
    header("Location: ../dashboard.php");
    exit();
}

$current_user_id = $_SESSION['usuario_id']; // ID del usuario padre logueado
$message = '';
$message_type = '';

// Obtener el IdPadre a partir del UsuarioId
$stmt_padre_id = $conn->prepare("SELECT IdPadre FROM Padres WHERE UsuarioId = ?");
if ($stmt_padre_id === false) {
    echo '<div class="main-content"><div class="message error">Error al preparar la consulta de ID de padre: ' . $conn->error . '</div></div>';
    include("../includes/footer.php");
    $conn->close();
    exit();
}
$stmt_padre_id->bind_param("i", $current_user_id);
$stmt_padre_id->execute();
$result_padre_id = $stmt_padre_id->get_result();
$padre_data = $result_padre_id->fetch_assoc();
$id_padre = $padre_data['IdPadre'] ?? null;
$stmt_padre_id->close();

if (!$id_padre) {
    echo '<div class="main-content"><div class="message error">Error: No se encontró el ID del padre para su usuario.</div></div>';
    include("../includes/footer.php");
    $conn->close();
    exit();
}

// Si hay un mensaje pasado por GET (después de una redirección POST)
if (isset($_GET['message'])) {
    $message = htmlspecialchars($_GET['message']);
    $message_type = htmlspecialchars($_GET['type'] ?? 'info');
}

// --- Manejar el envío, eliminación o marcado como leída de Notificaciones ---
if (isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'send_notification') {
        $destinatarioId = $_POST['destinatario_id'] ?? null;
        $mensaje_notificacion = $_POST['mensaje'] ?? ''; // Renombrado para evitar conflicto con $message global
        $remitenteId = $current_user_id;

        if (empty($destinatarioId) || empty($mensaje_notificacion)) {
            $message = "Por favor, complete todos los campos de la notificación.";
            $message_type = "error";
        } else {
            $insert_sql = "INSERT INTO Notificaciones (RemitenteId, DestinatarioId, Mensaje) VALUES (?, ?, ?)";
            $stmt = $conn->prepare($insert_sql);
            if ($stmt) {
                $stmt->bind_param("iis", $remitenteId, $destinatarioId, $mensaje_notificacion);
                if ($stmt->execute()) {
                    $message = "Notificación enviada exitosamente.";
                    $message_type = "success";
                } else {
                    $message = "Error al enviar notificación: " . $stmt->error;
                    $message_type = "error";
                }
                $stmt->close();
            } else {
                $message = "Error al preparar la consulta de envío de notificación: " . $conn->error;
                $message_type = "error";
            }
        }
    } elseif ($action === 'delete_notification') {
        $idNotificacion = $_POST['id_notificacion'] ?? null;
        if ($idNotificacion) {
            // Asegurarse de que el padre solo pueda eliminar sus notificaciones enviadas o recibidas
            $delete_sql = "DELETE FROM Notificaciones WHERE IdNotificacion = ? AND (RemitenteId = ? OR DestinatarioId = ?)";
            $stmt = $conn->prepare($delete_sql);
            if ($stmt) {
                $stmt->bind_param("iii", $idNotificacion, $current_user_id, $current_user_id);
                if ($stmt->execute()) {
                    if ($stmt->affected_rows > 0) {
                        $message = "Notificación eliminada exitosamente.";
                        $message_type = "success";
                    } else {
                        $message = "No tienes permiso para eliminar esta notificación o no existe.";
                        $message_type = "error";
                    }
                } else {
                    $message = "Error al eliminar notificación: " . $stmt->error;
                    $message_type = "error";
                }
                $stmt->close();
            } else {
                $message = "Error al preparar la consulta de eliminación: " . $conn->error;
                $message_type = "error";
            }
        } else {
            $message = "ID de notificación no especificado para eliminar.";
            $message_type = "error";
        }
    } elseif ($action === 'mark_as_read') {
        $idNotificacion = $_POST['id_notificacion'] ?? null;
        if ($idNotificacion) {
            // Solo marcar como leída si el usuario es el destinatario
            $update_sql = "UPDATE Notificaciones SET Leida = TRUE WHERE IdNotificacion = ? AND DestinatarioId = ?";
            $stmt = $conn->prepare($update_sql);
            if ($stmt) {
                $stmt->bind_param("ii", $idNotificacion, $current_user_id);
                if ($stmt->execute()) {
                    if ($stmt->affected_rows > 0) {
                        echo json_encode(['success' => true, 'message' => 'Notificación marcada como leída.']);
                    } else {
                        echo json_encode(['success' => false, 'message' => 'Notificación no encontrada o ya estaba leída.']);
                    }
                } else {
                    echo json_encode(['success' => false, 'message' => 'Error al marcar como leída: ' . $stmt->error]);
                }
                $stmt->close();
            } else {
                echo json_encode(['success' => false, 'message' => 'Error al preparar la consulta de marcado como leída: ' . $conn->error]);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'ID de notificación no especificado.']);
        }
        exit(); // Salir después de enviar respuesta JSON para AJAX
    }
    // Redirigir después de operaciones POST que no son AJAX
    if ($action !== 'mark_as_read') {
        header("Location: notificaciones.php?message=" . urlencode($message) . "&type=" . urlencode($message_type));
        exit();
    }
}


// --- Obtener notificaciones recibidas por el padre actual ---
$notificaciones_recibidas = [];
$sql_recibidas = "SELECT
                    n.IdNotificacion,
                    u.NombreCompleto AS Remitente,
                    n.Mensaje,
                    n.FechaEnvio,
                    n.Leida
                  FROM Notificaciones n
                  LEFT JOIN Usuarios u ON n.RemitenteId = u.IdUsuario
                  WHERE n.DestinatarioId = ?
                  ORDER BY n.FechaEnvio DESC";
$stmt_recibidas = $conn->prepare($sql_recibidas);
if ($stmt_recibidas) {
    $stmt_recibidas->bind_param("i", $current_user_id);
    $stmt_recibidas->execute();
    $result_recibidas = $stmt_recibidas->get_result();
    while ($row = $result_recibidas->fetch_assoc()) {
        $notificaciones_recibidas[] = $row;
    }
    $stmt_recibidas->close();
} else {
    $message = "Error al cargar notificaciones recibidas: " . $conn->error;
    $message_type = "error";
}

// --- Obtener notificaciones enviadas por el padre actual ---
$notificaciones_enviadas = [];
$sql_enviadas = "SELECT
                    n.IdNotificacion,
                    u.NombreCompleto AS Destinatario,
                    n.Mensaje,
                    n.FechaEnvio
                  FROM Notificaciones n
                  LEFT JOIN Usuarios u ON n.DestinatarioId = u.IdUsuario
                  WHERE n.RemitenteId = ?
                  ORDER BY n.FechaEnvio DESC";
$stmt_enviadas = $conn->prepare($sql_enviadas);
if ($stmt_enviadas) {
    $stmt_enviadas->bind_param("i", $current_user_id);
    $stmt_enviadas->execute();
    $result_enviadas = $stmt_enviadas->get_result();
    while ($row = $result_enviadas->fetch_assoc()) {
        $notificaciones_enviadas[] = $row;
    }
    $stmt_enviadas->close();
} else {
    $message = "Error al cargar notificaciones enviadas: " . $conn->error;
    $message_type = "error";
}

// Obtener posibles destinatarios (profesores de sus hijos, o administradores)
$destinatarios_posibles = [];

// Obtener los IDs de los hijos del padre
$hijo_ids_para_destinatarios = [];
$sql_hijos_ids = "SELECT AlumnoId FROM PadreAlumno WHERE PadreId = ?";
$stmt_hijos_ids = $conn->prepare($sql_hijos_ids);
if ($stmt_hijos_ids) {
    $stmt_hijos_ids->bind_param("i", $id_padre);
    $stmt_hijos_ids->execute();
    $result_hijos_ids = $stmt_hijos_ids->get_result();
    while ($row = $result_hijos_ids->fetch_assoc()) {
        $hijo_ids_para_destinatarios[] = $row['AlumnoId'];
    }
    $stmt_hijos_ids->close();
}

if (!empty($hijo_ids_para_destinatarios)) {
    // Obtener docentes de los cursos de sus hijos
    $placeholders_hijos = implode(',', array_fill(0, count($hijo_ids_para_destinatarios), '?'));
    $sql_docentes_hijos = "SELECT DISTINCT u.IdUsuario, u.NombreCompleto
                           FROM Cursos c
                           JOIN Matriculas m ON c.GrupoId = m.GrupoId
                           JOIN Alumnos a ON m.AlumnoId = a.IdAlumno
                           JOIN Docentes d ON c.DocenteId = d.IdDocente
                           JOIN Usuarios u ON d.UsuarioId = u.IdUsuario
                           WHERE a.IdAlumno IN ($placeholders_hijos)
                           ORDER BY u.NombreCompleto";
    $stmt_docentes = $conn->prepare($sql_docentes_hijos);
    if ($stmt_docentes) {
        $types = str_repeat('i', count($hijo_ids_para_destinatarios));
        $stmt_docentes->bind_param($types, ...$hijo_ids_para_destinatarios);
        $stmt_docentes->execute();
        $result_docentes = $stmt_docentes->get_result();
        while ($row = $result_docentes->fetch_assoc()) {
            $destinatarios_posibles[$row['IdUsuario']] = $row['NombreCompleto'] . " (Profesor)";
        }
        $stmt_docentes->close();
    }
}

// Obtener administradores
$sql_admins = "SELECT u.IdUsuario, u.NombreCompleto
               FROM Usuarios u
               JOIN Roles r ON u.RolId = r.IdRol
               WHERE r.NombreRol = 'Administrador'
               ORDER BY u.NombreCompleto";
$result_admins = $conn->query($sql_admins);
if ($result_admins) {
    while ($row = $result_admins->fetch_assoc()) {
        $destinatarios_posibles[$row['IdUsuario']] = $row['NombreCompleto'] . " (Administrador)";
    }
}

asort($destinatarios_posibles); // Ordenar alfabéticamente

?>

<div class="main-content">
    <h2>Notificaciones y Mensajes</h2>

    <?php if ($message): ?>
        <div class="message <?php echo $message_type; ?>">
            <?php echo $message; ?>
        </div>
    <?php endif; ?>

    <div class="form-container">
        <h3>Enviar Nuevo Mensaje</h3>
        <form action="notificaciones.php" method="POST">
            <input type="hidden" name="action" value="send_notification">
            
            <label for="destinatario_id">Destinatario:</label>
            <select id="destinatario_id" name="destinatario_id" required>
                <option value="">Selecciona un Destinatario</option>
                <?php foreach ($destinatarios_posibles as $id => $nombre): ?>
                    <option value="<?php echo htmlspecialchars($id); ?>"><?php echo htmlspecialchars($nombre); ?></option>
                <?php endforeach; ?>
            </select>

            <label for="mensaje">Mensaje:</label>
            <textarea id="mensaje" name="mensaje" rows="5" required placeholder="Escribe tu mensaje aquí..."></textarea>

            <div class="form-buttons">
                <button type="submit" class="button button-primary">Enviar Mensaje</button>
            </div>
        </form>
    </div>

    <h3>Notificaciones Recibidas</h3>
    <?php if (!empty($notificaciones_recibidas)): ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Remitente</th>
                    <th>Mensaje</th>
                    <th>Fecha Envío</th>
                    <th>Leída</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($notificaciones_recibidas as $notificacion): ?>
                    <tr class="<?php echo $notificacion['Leida'] ? 'read-notification' : 'unread-notification'; ?>" data-id="<?php echo htmlspecialchars($notificacion['IdNotificacion']); ?>">
                        <td><?php echo htmlspecialchars($notificacion['Remitente'] ?? 'Sistema'); ?></td>
                        <td>
                            <span class="clickable-message" data-id="<?php echo htmlspecialchars($notificacion['IdNotificacion']); ?>">
                                <?php echo nl2br(htmlspecialchars($notificacion['Mensaje'])); ?>
                            </span>
                        </td>
                        <td class="leida-status"><?php echo $notificacion['Leida'] ? 'Sí' : 'No'; ?></td>
                        <td>
                            <form action="notificaciones.php" method="POST" class="form-inline-display" onsubmit="return confirm('¿Está seguro de eliminar esta notificación?');">
                                <input type="hidden" name="action" value="delete_notification">
                                <input type="hidden" name="id_notificacion" value="<?php echo htmlspecialchars($notificacion['IdNotificacion']); ?>">
                                <button type="submit" class="button button-delete button-small">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>No tienes notificaciones recibidas.</p>
    <?php endif; ?>

    <h3>Notificaciones Enviadas</h3>
    <?php if (!empty($notificaciones_enviadas)): ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Destinatario</th>
                    <th>Mensaje</th>
                    <th>Fecha Envío</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($notificaciones_enviadas as $notificacion): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($notificacion['Destinatario'] ?? 'Usuario Desconocido'); ?></td>
                        <td><?php echo nl2br(htmlspecialchars($notificacion['Mensaje'])); ?></td>
                        <td><?php echo htmlspecialchars($notificacion['FechaEnvio']); ?></td>
                        <td>
                            <form action="notificaciones.php" method="POST" class="form-inline-display" onsubmit="return confirm('¿Está seguro de eliminar esta notificación?');">
                                <input type="hidden" name="action" value="delete_notification">
                                <input type="hidden" name="id_notificacion" value="<?php echo htmlspecialchars($notificacion['IdNotificacion']); ?>">
                                <button type="submit" class="button button-delete button-small">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>No has enviado notificaciones aún.</p>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const clickableMessages = document.querySelectorAll('.clickable-message');

    clickableMessages.forEach(messageDiv => {
        messageDiv.addEventListener('click', function() {
            const row = this.closest('tr');
            const notificationId = this.dataset.id;
            const leidaStatusCell = row.querySelector('.leida-status');

            // Solo si la notificación no ha sido leída
            if (leidaStatusCell.textContent.trim() === 'No') {
                const formData = new FormData();
                formData.append('action', 'mark_as_read');
                formData.append('id_notificacion', notificationId);

                fetch('notificaciones.php', { // Ruta relativa a la misma carpeta
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        leidaStatusCell.textContent = 'Sí';
                        row.classList.remove('unread-notification');
                        row.classList.add('read-notification');
                        this.style.textDecoration = 'none';
                        this.style.cursor = 'default';
                        this.style.color = '#666';
                    } else {
                        console.error('Error al marcar como leída:', data.message);
                        // Implementar un modal personalizado para errores en lugar de alert()
                    }
                })
                .catch(error => {
                    console.error('Error de red o parseo de JSON:', error);
                    // Implementar un modal personalizado para errores en lugar de alert()
                });
            }
        });
    });
});
</script>

<?php
include("../includes/footer.php");
$conn->close();
?>
