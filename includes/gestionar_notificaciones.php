<?php
// admin/gestionar_notificaciones.php
include("../includes/auth.php");
include("../includes/db.php");
include("../includes/header.php");
include("../includes/sidebar.php");

// Solo Administradores y Profesores pueden enviar y gestionar notificaciones
if (!in_array($_SESSION['rol'], ['Administrador', 'Profesor'])) {
    header("Location: ../dashboard.php");
    exit();
}

$current_user_id = $_SESSION['usuario_id']; // ID del usuario actual
$message = '';
$message_type = '';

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
                $message = "Error al preparar la consulta de inserción: " . $conn->error;
                $message_type = "error";
            }
        }
    } elseif ($action === 'delete_notification') {
        $idNotificacion = $_POST['id_notificacion'] ?? null;

        if ($idNotificacion) {
            // Un usuario solo puede eliminar notificaciones que ha enviado o que ha recibido.
            // Un administrador puede eliminar cualquier notificación.
            $delete_sql = "DELETE FROM Notificaciones WHERE IdNotificacion = ?";
            
            // Si el usuario no es administrador, verifica que sea el remitente o el destinatario
            if ($_SESSION['rol'] !== 'Administrador') {
                $delete_sql .= " AND (RemitenteId = ? OR DestinatarioId = ?)";
                $stmt = $conn->prepare($delete_sql);
                if ($stmt) {
                    $stmt->bind_param("iii", $idNotificacion, $current_user_id, $current_user_id);
                }
            } else {
                $stmt = $conn->prepare($delete_sql);
                if ($stmt) {
                    $stmt->bind_param("i", $idNotificacion);
                }
            }

            if ($stmt) {
                if ($stmt->execute()) {
                    if ($stmt->affected_rows > 0) {
                        $message = "Notificación eliminada exitosamente.";
                        $message_type = "success";
                    } else {
                        $message = "No se pudo eliminar la notificación o no tienes permiso para hacerlo.";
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
    } elseif ($action === 'mark_as_read') { // Nueva acción: Marcar como leída
        $idNotificacion = $_POST['id_notificacion'] ?? null;

        if ($idNotificacion) {
            // Asegúrate de que la notificación sea para el usuario actual antes de marcarla como leída
            $update_sql = "UPDATE Notificaciones SET Leida = 1 WHERE IdNotificacion = ? AND DestinatarioId = ?";
            $stmt = $conn->prepare($update_sql);
            if ($stmt) {
                $stmt->bind_param("ii", $idNotificacion, $current_user_id);
                if ($stmt->execute()) {
                    if ($stmt->affected_rows > 0) {
                        $message = "Notificación marcada como leída.";
                        $message_type = "success";
                    } else {
                        $message = "La notificación ya está leída o no te pertenece.";
                        $message_type = "info";
                    }
                } else {
                    $message = "Error al marcar notificación como leída: " . $stmt->error;
                    $message_type = "error";
                }
                $stmt->close();
            } else {
                $message = "Error al preparar la consulta para marcar como leída: " . $conn->error;
                $message_type = "error";
            }
        } else {
            $message = "ID de notificación no especificado para marcar como leída.";
            $message_type = "error";
        }
        // Para AJAX, no redirigimos, enviamos la respuesta JSON directamente
        echo json_encode(['success' => ($message_type === 'success' || $message_type === 'info'), 'message' => $message]);
        exit(); // Terminar ejecución aquí para peticiones AJAX
    }
    
    // Redirigir para implementar el patrón PRG (Post/Redirect/Get) para acciones que no son AJAX
    header("Location: gestionar_notificaciones.php?message=" . urlencode($message) . "&type=" . urlencode($message_type));
    exit();
}

// --- Obtener destinatarios para el selector (todos los usuarios) ---
$destinatarios = [];
$sql_destinatarios = "SELECT IdUsuario, NombreCompleto, r.NombreRol
                      FROM Usuarios u JOIN Roles r ON u.RolId = r.IdRol
                      ORDER BY NombreCompleto";
$result_destinatarios = $conn->query($sql_destinatarios);
if ($result_destinatarios) {
    while ($row = $result_destinatarios->fetch_assoc()) {
        $destinatarios[] = $row;
    }
} else {
    $message = "Error al cargar la lista de usuarios: " . $conn->error;
    $message_type = "error";
}

// --- Obtener notificaciones enviadas por este usuario (o todas si es admin) ---
$notificaciones_enviadas = [];
$sql_enviadas = "SELECT
                            n.IdNotificacion,
                            u_remitente.NombreCompleto AS Remitente,
                            u_destinatario.NombreCompleto AS Destinatario,
                            n.Mensaje,
                            n.FechaEnvio,
                            n.Leida
                       FROM Notificaciones n
                       JOIN Usuarios u_remitente ON n.RemitenteId = u_remitente.IdUsuario
                       JOIN Usuarios u_destinatario ON n.DestinatarioId = u_destinatario.IdUsuario";

$where_clauses_enviadas = [];
$params_enviadas = [];
$types_enviadas = "";

if ($_SESSION['rol'] === 'Profesor') {
    // Los profesores solo ven las notificaciones que ellos han enviado
    $where_clauses_enviadas[] = "n.RemitenteId = ?";
    $params_enviadas[] = $current_user_id;
    $types_enviadas .= "i";
}
// Los administradores ven todas las notificaciones enviadas

if (!empty($where_clauses_enviadas)) {
    $sql_enviadas .= " WHERE " . implode(" AND ", $where_clauses_enviadas);
}

$sql_enviadas .= " ORDER BY n.FechaEnvio DESC";

$stmt_enviadas = $conn->prepare($sql_enviadas);
if ($stmt_enviadas) {
    if (!empty($params_enviadas)) {
        $stmt_enviadas->bind_param($types_enviadas, ...$params_enviadas);
    }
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

// --- Obtener notificaciones recibidas por este usuario ---
$notificaciones_recibidas = [];
$sql_recibidas = "SELECT
                            n.IdNotificacion,
                            u_remitente.NombreCompleto AS Remitente,
                            u_destinatario.NombreCompleto AS Destinatario,
                            n.Mensaje,
                            n.FechaEnvio,
                            n.Leida
                       FROM Notificaciones n
                       JOIN Usuarios u_remitente ON n.RemitenteId = u_remitente.IdUsuario
                       JOIN Usuarios u_destinatario ON n.DestinatarioId = u_destinatario.IdUsuario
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

?>

<div class="main-content">
    <h2>Gestión de Notificaciones</h2>

    <?php if ($message): ?>
        <div class="message <?php echo htmlspecialchars($message_type); ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <div class="form-section">
        <h3>Enviar Nueva Notificación</h3>
        <form action="gestionar_notificaciones.php" method="POST" class="form-container">
            <input type="hidden" name="action" value="send_notification">

            <label for="destinatario_id">Destinatario:</label>
            <select id="destinatario_id" name="destinatario_id" required>
                <option value="">-- Seleccione un usuario --</option>
                <?php foreach ($destinatarios as $dest): ?>
                    <option value="<?php echo htmlspecialchars($dest['IdUsuario']); ?>">
                        <?php echo htmlspecialchars($dest['NombreCompleto'] . ' (' . $dest['NombreRol'] . ')'); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="mensaje">Mensaje:</label>
            <textarea id="mensaje" name="mensaje" rows="4" placeholder="Escribe tu mensaje..." required></textarea>

            <div class="form-buttons">
                <button type="submit" class="button button-primary">Enviar Notificación</button>
            </div>
        </form>
    </div>

    <div class="table-section" style="margin-top: 40px;">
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
                    <?php foreach ($notificaciones_recibidas as $row): ?>
                        <tr id="notif-<?php echo htmlspecialchars($row['IdNotificacion']); ?>" class="<?php echo ($row['Leida'] ? 'read-notification' : 'unread-notification'); ?>">
                            <td><?php echo htmlspecialchars($row['Remitente']); ?></td>
                            <td>
                                <span class="notification-message clickable-message" data-id="<?php echo htmlspecialchars($row['IdNotificacion']); ?>">
                                    <?php echo htmlspecialchars($row['Mensaje']); ?>
                                </span>
                            </td>
                            <td><?php echo htmlspecialchars($row['FechaEnvio']); ?></td>
                            <td class="leida-status-cell"><?php echo ($row['Leida'] ? 'Sí' : 'No'); ?></td>
                            <td>
                                <form action="gestionar_notificaciones.php" method="POST" style="display:inline;">
                                    <input type="hidden" name="action" value="delete_notification">
                                    <input type="hidden" name="id_notificacion" value="<?php echo htmlspecialchars($row['IdNotificacion']); ?>">
                                    <button type="submit" class="button button-delete button-small" onclick="return confirm('¿Está seguro de eliminar esta notificación?');">Eliminar</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p>No hay notificaciones recibidas.</p>
        <?php endif; ?>
    </div>

    <div class="table-section" style="margin-top: 40px;">
        <h3>Notificaciones Enviadas</h3>
        <?php if (!empty($notificaciones_enviadas)): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Remitente</th>
                        <th>Destinatario</th>
                        <th>Mensaje</th>
                        <th>Fecha Envío</th>
                        <th>Leída</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($notificaciones_enviadas as $row): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['Remitente']); ?></td>
                            <td><?php echo htmlspecialchars($row['Destinatario']); ?></td>
                            <td><?php echo htmlspecialchars($row['Mensaje']); ?></td>
                            <td><?php echo htmlspecialchars($row['FechaEnvio']); ?></td>
                            <td><?php echo ($row['Leida'] ? 'Sí' : 'No'); ?></td>
                            <td>
                                <form action="gestionar_notificaciones.php" method="POST" style="display:inline;">
                                    <input type="hidden" name="action" value="delete_notification">
                                    <input type="hidden" name="id_notificacion" value="<?php echo htmlspecialchars($row['IdNotificacion']); ?>">
                                    <button type="submit" class="button button-delete button-small" onclick="return confirm('¿Está seguro de eliminar esta notificación?');">Eliminar</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p>No hay notificaciones enviadas.</p>
        <?php endif; ?>
    </div>
</div>

<style>
/* Estilos adicionales para las notificaciones */
.clickable-message {
    cursor: pointer;
    text-decoration: underline;
    color: #0d47a1; /* Color principal de tu sistema */
}

.unread-notification {
    font-weight: bold;
    background-color: #e6f7ff; /* Fondo ligeramente azul para no leídas */
}

.read-notification {
    color: #666;
    background-color: #f9f9f9; /* Fondo más claro para leídas */
}

.read-notification .clickable-message {
    text-decoration: none;
    color: #666;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const clickableMessages = document.querySelectorAll('.clickable-message');

    clickableMessages.forEach(messageSpan => {
        messageSpan.addEventListener('click', function() {
            const notificationId = this.dataset.id;
            const row = this.closest('tr');
            const leidaStatusCell = row.querySelector('.leida-status-cell');

            // Solo marcar como leída si actualmente dice 'No'
            if (leidaStatusCell.textContent.trim() === 'No') {
                const formData = new FormData();
                formData.append('action', 'mark_as_read');
                formData.append('id_notificacion', notificationId);

                fetch('gestionar_notificaciones.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        leidaStatusCell.textContent = 'Sí';
                        row.classList.remove('unread-notification');
                        row.classList.add('read-notification');
                        // Opcional: Eliminar el cursor y el subrayado si ya está leída
                        this.style.textDecoration = 'none';
                        this.style.cursor = 'default';
                        this.style.color = '#666'; // Cambiar color del texto para que no parezca un enlace activo
                    } else {
                        console.error('Error al marcar como leída:', data.message);
                        //alert('Error al marcar como leída: ' + data.message); // Usar modal personalizado
                    }
                })
                .catch(error => {
                    console.error('Error de red o parseo de JSON:', error);
                    //alert('Error de conexión al marcar como leída.'); // Usar modal personalizado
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
