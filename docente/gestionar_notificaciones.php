<?php
// admin/gestionar_notificaciones.php (or docente/enviar_notificacion.php)
include("../includes/auth.php");
include("../includes/db.php");
include("../includes/header.php");
include("../includes/sidebar.php");

// Only Admins and Professors can send notifications
if (!in_array($_SESSION['rol'], ['Administrador', 'Profesor'])) {
    header("Location: ../dashboard.php");
    exit();
}

$current_user_id = $_SESSION['usuario_id']; // ID del usuario actual

// --- Handle Send Notification ---
if (isset($_POST['action']) && $_POST['action'] === 'send_notification') {
    $destinatarioId = $_POST['destinatario_id'] ?? null;
    $mensaje = $_POST['mensaje'] ?? '';
    $remitenteId = $current_user_id; // The user sending the notification

    if (empty($destinatarioId) || empty($mensaje)) {
        echo "<div class='message error'>Por favor, complete todos los campos de la notificación.</div>";
    } else {
        $insert_sql = "INSERT INTO Notificaciones (RemitenteId, DestinatarioId, Mensaje) VALUES (?, ?, ?)";
        $stmt = $conn->prepare($insert_sql);
        if ($stmt) {
            $stmt->bind_param("iis", $remitenteId, $destinatarioId, $mensaje);
            if ($stmt->execute()) {
                echo "<div class='message success'>Notificación enviada exitosamente.</div>";
            } else {
                echo "<div class='message error'>Error al enviar notificación: " . $stmt->error . "</div>";
            }
            $stmt->close();
        } else {
            echo "<div class='message error'>Error al preparar la consulta de notificación: " . $conn->error . "</div>";
        }
    }
}

// --- Handle Delete Notification (Admin only, or if user is owner of notification) ---
if (isset($_POST['action']) && $_POST['action'] === 'delete_notification') {
    $idNotificacion = $_POST['id_notificacion'] ?? null;
    $idNotificacion = filter_var($idNotificacion, FILTER_VALIDATE_INT);

    if ($idNotificacion === false) {
        echo "<div class='message error'>ID de notificación no proporcionado para eliminar.</div>";
    } else {
        // Permitir eliminar si es Administrador O si el usuario es el remitente O si el usuario es el destinatario (para limpiar su bandeja)
        $check_ownership_sql = "SELECT RemitenteId, DestinatarioId FROM Notificaciones WHERE IdNotificacion = ?";
        $stmt_check = $conn->prepare($check_ownership_sql);
        $stmt_check->bind_param("i", $idNotificacion);
        $stmt_check->execute();
        $result_check = $stmt_check->get_result();
        $notification_info = $result_check->fetch_assoc();
        $stmt_check->close();

        if ($notification_info && ($_SESSION['rol'] === 'Administrador' || $notification_info['RemitenteId'] == $current_user_id || $notification_info['DestinatarioId'] == $current_user_id)) {
            $delete_sql = "DELETE FROM Notificaciones WHERE IdNotificacion = ?";
            $stmt = $conn->prepare($delete_sql);
            if ($stmt) {
                $stmt->bind_param("i", $idNotificacion);
                if ($stmt->execute()) {
                    echo "<div class='message success'>Notificación eliminada exitosamente.</div>";
                } else {
                    echo "<div class='message error'>Error al eliminar notificación: " . $stmt->error . "</div>";
                }
                $stmt->close();
            } else {
                echo "<div class='message error'>Error al preparar la consulta de eliminación: " . $conn->error . "</div>";
            }
        } else {
            echo "<div class='message error'>No tiene permiso para eliminar esta notificación.</div>";
        }
    }
}

// --- Handle Mark as Read ---
if (isset($_POST['action']) && $_POST['action'] === 'mark_as_read') {
    $idNotificacion = $_POST['id_notificacion'] ?? null;
    $idNotificacion = filter_var($idNotificacion, FILTER_VALIDATE_INT);

    if ($idNotificacion === false) {
        echo "<div class='message error'>ID de notificación no proporcionado para marcar como leída.</div>";
    } else {
        // Solo el destinatario o un administrador pueden marcar como leída
        $check_dest_sql = "SELECT DestinatarioId FROM Notificaciones WHERE IdNotificacion = ?";
        $stmt_check_dest = $conn->prepare($check_dest_sql);
        $stmt_check_dest->bind_param("i", $idNotificacion);
        $stmt_check_dest->execute();
        $result_check_dest = $stmt_check_dest->get_result();
        $dest_info = $result_check_dest->fetch_assoc();
        $stmt_check_dest->close();

        if ($dest_info && ($_SESSION['rol'] === 'Administrador' || $dest_info['DestinatarioId'] == $current_user_id)) {
            $update_sql = "UPDATE Notificaciones SET Leida = 1 WHERE IdNotificacion = ?";
            $stmt = $conn->prepare($update_sql);
            if ($stmt) {
                $stmt->bind_param("i", $idNotificacion);
                if ($stmt->execute()) {
                    echo "<div class='message success'>Notificación marcada como leída.</div>";
                } else {
                    echo "<div class='message error'>Error al marcar notificación como leída: " . $stmt->error . "</div>";
                }
                $stmt->close();
            } else {
                echo "<div class='message error'>Error al preparar la consulta de marcar como leída: " . $conn->error . "</div>";
            }
        } else {
            echo "<div class='message error'>No tiene permiso para marcar esta notificación como leída.</div>";
        }
    }
}


// Fetch all users for recipient dropdown (for sending notifications)
$users = [];
$users_sql = "SELECT IdUsuario, NombreCompleto, NombreRol
              FROM Usuarios u
              JOIN Roles r ON u.RolId = r.IdRol
              ORDER BY NombreCompleto";
$users_result = $conn->query($users_sql);
if ($users_result) {
    while ($row = $users_result->fetch_assoc()) {
        $users[] = $row;
    }
}
?>

<main class="main-content">
    <div class="content-header">
        <h1>Gestión de Notificaciones</h1>
    </div>

    <div class="content-section">
        <h2>Enviar Nueva Notificación</h2>
        <form action="gestionar_notificaciones.php" method="POST">
            <input type="hidden" name="action" value="send_notification">
            <div class="form-group">
                <label for="destinatario_id">Destinatario:</label>
                <select name="destinatario_id" id="destinatario_id" required>
                    <option value="">-- Seleccione un Destinatario --</option>
                    <?php foreach ($users as $user): ?>
                        <option value="<?= htmlspecialchars($user['IdUsuario']) ?>">
                            <?= htmlspecialchars($user['NombreCompleto'] . " (" . $user['NombreRol'] . ")") ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="mensaje">Mensaje:</label>
                <textarea name="mensaje" id="mensaje" rows="5" required></textarea>
            </div>
            <button type="submit" class="button button-primary">Enviar Notificación</button>
        </form>
    </div>

    <div class="content-section">
        <h2>Mis Notificaciones Recibidas</h2>
        <?php
        $sql_received_notifications = "SELECT
                                        n.IdNotificacion,
                                        u_remitente.NombreCompleto AS Remitente,
                                        n.Mensaje,
                                        n.FechaEnvio,
                                        n.Leida
                                    FROM
                                        Notificaciones n
                                    LEFT JOIN
                                        Usuarios u_remitente ON n.RemitenteId = u_remitente.IdUsuario
                                    WHERE
                                        n.DestinatarioId = ?
                                    ORDER BY
                                        n.FechaEnvio DESC";
        $stmt_received = $conn->prepare($sql_received_notifications);
        if ($stmt_received) {
            $stmt_received->bind_param("i", $current_user_id);
            $stmt_received->execute();
            $result_received_notifications = $stmt_received->get_result();

            if ($result_received_notifications->num_rows > 0) {
                echo "<table class='data-table'>";
                echo "<thead><tr><th>ID</th><th>Remitente</th><th>Mensaje</th><th>Fecha Envío</th><th>Leída</th><th>Acciones</th></tr></thead>";
                echo "<tbody>";
                while ($row = $result_received_notifications->fetch_assoc()) {
                    $is_read_class = $row['Leida'] ? 'notification-read' : 'notification-unread';
                    echo "<tr class='" . $is_read_class . "'>";
                    echo "<td>" . htmlspecialchars($row['IdNotificacion']) . "</td>";
                    echo "<td>" . htmlspecialchars($row['Remitente'] ?? 'Sistema') . "</td>";
                    echo "<td>" . htmlspecialchars($row['Mensaje']) . "</td>";
                    echo "<td>" . htmlspecialchars($row['FechaEnvio']) . "</td>";
                    echo "<td>" . ($row['Leida'] ? 'Sí' : 'No') . "</td>";
                    echo "<td>";
                    if (!$row['Leida']) {
                        echo "<form action='gestionar_notificaciones.php' method='POST' style='display:inline;'>";
                        echo "<input type='hidden' name='action' value='mark_as_read'>";
                        echo "<input type='hidden' name='id_notificacion' value='" . htmlspecialchars($row['IdNotificacion']) . "'>";
                        echo "<button type='submit' class='button button-edit button-small'>Marcar Leída</button>"; // Usamos button-edit o una nueva clase si quieres
                        echo "</form>";
                    }
                    echo "<form action='gestionar_notificaciones.php' method='POST' style='display:inline; margin-left: 5px;'>";
                    echo "<input type='hidden' name='action' value='delete_notification'>";
                    echo "<input type='hidden' name='id_notificacion' value='" . htmlspecialchars($row['IdNotificacion']) . "'>";
                    echo "<button type='submit' class='button button-delete button-small' onclick=\"return confirm('¿Está seguro de eliminar esta notificación?');\">Eliminar</button>";
                    echo "</form>";
                    echo "</td>";
                    echo "</tr>";
                }
                echo "</tbody>";
                echo "</table>";
            } else {
                echo "<p>No tiene notificaciones recibidas.</p>";
            }
            $stmt_received->close();
        } else {
            echo "<div class='message error'>Error al cargar notificaciones recibidas: " . $conn->error . "</div>";
        }
        ?>
    </div>


    <?php if ($_SESSION['rol'] === 'Administrador'): // Only admin can see all notifications and delete them ?>
    <div class="content-section">
        <h2>Notificaciones Enviadas (Todas - Solo Administrador)</h2>
        <?php
        $sql_all_notifications = "SELECT
                                    n.IdNotificacion,
                                    u_remitente.NombreCompleto AS Remitente,
                                    u_destinatario.NombreCompleto AS Destinatario,
                                    n.Mensaje,
                                    n.FechaEnvio,
                                    n.Leida
                                FROM
                                    Notificaciones n
                                LEFT JOIN
                                    Usuarios u_remitente ON n.RemitenteId = u_remitente.IdUsuario
                                JOIN
                                    Usuarios u_destinatario ON n.DestinatarioId = u_destinatario.IdUsuario
                                ORDER BY
                                    n.FechaEnvio DESC";
        $result_all_notifications = $conn->query($sql_all_notifications);

        if ($result_all_notifications) {
            if ($result_all_notifications->num_rows > 0) {
                echo "<table class='data-table'>";
                echo "<thead><tr><th>ID</th><th>Remitente</th><th>Destinatario</th><th>Mensaje</th><th>Fecha Envío</th><th>Leída</th><th>Acciones</th></tr></thead>";
                echo "<tbody>";
                while ($row = $result_all_notifications->fetch_assoc()) {
                    echo "<tr>";
                    echo "<td>" . htmlspecialchars($row['IdNotificacion']) . "</td>";
                    echo "<td>" . htmlspecialchars($row['Remitente'] ?? 'Sistema') . "</td>"; // 'Sistema' if RemitenteId is NULL
                    echo "<td>" . htmlspecialchars($row['Destinatario']) . "</td>";
                    echo "<td>" . htmlspecialchars($row['Mensaje']) . "</td>";
                    echo "<td>" . htmlspecialchars($row['FechaEnvio']) . "</td>";
                    echo "<td>" . ($row['Leida'] ? 'Sí' : 'No') . "</td>";
                    echo "<td>";
                    echo "<form action='gestionar_notificaciones.php' method='POST' style='display:inline;'>";
                    echo "<input type='hidden' name='action' value='delete_notification'>";
                    echo "<input type='hidden' name='id_notificacion' value='" . htmlspecialchars($row['IdNotificacion']) . "'>";
                    // Botón Eliminar con las nuevas clases
                    echo "<button type='submit' class='button button-delete button-small' onclick=\"return confirm('¿Está seguro de eliminar esta notificación?');\">Eliminar</button>";
                    echo "</form>";
                    echo "</td>";
                    echo "</tr>";
                }
                echo "</tbody>";
                echo "</table>";
            } else {
                echo "<p>No hay notificaciones enviadas.</p>";
            }
        } else {
            echo "<div class='message error'>Error al cargar notificaciones: " . $conn->error . "</div>";
        }
        ?>
    </div>
    <?php endif; ?>
</main>

<?php
include("../includes/footer.php");
$conn->close();
?>