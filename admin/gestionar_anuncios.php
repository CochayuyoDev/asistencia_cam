<?php
// admin/gestionar_anuncios.php
include("../includes/auth.php");
include("../includes/db.php");
include("../includes/header.php");
include("../includes/sidebar.php");

if ($_SESSION['rol'] !== 'Administrador') {
    header("Location: ../dashboard.php");
    exit();
}

$message = '';
$message_type = '';

// --- Handle Delete Anuncio First (to avoid conflicts with other POST actions) ---
if (isset($_POST['action']) && $_POST['action'] === 'delete_anuncio') {
    $idAnuncio = filter_var($_POST['id_anuncio'] ?? null, FILTER_VALIDATE_INT);

    if ($idAnuncio === null || $idAnuncio === false) {
        $message = "<div class='message error'>ID de anuncio no especificado o inválido para eliminar.</div>";
        $message_type = "error";
    } else {
        $delete_sql = "DELETE FROM Anuncios WHERE IdAnuncio = ?";
        $stmt = $conn->prepare($delete_sql);
        if ($stmt) {
            $stmt->bind_param("i", $idAnuncio);
            if ($stmt->execute()) {
                $message = "<div class='message success'>Anuncio eliminado exitosamente.</div>";
                $message_type = "success";
            } else {
                $message = "<div class='message error'>Error al eliminar anuncio: " . $stmt->error . "</div>";
                $message_type = "error";
            }
            $stmt->close();
        } else {
            $message = "<div class='message error'>Error al preparar la consulta de eliminación: " . $conn->error . "</div>";
            $message_type = "error";
        }
    }
    // Después de procesar la eliminación, es bueno recargar para evitar reenvío del formulario
    // y para que el mensaje se muestre claramente como un GET parameter.
    header("Location: gestionar_anuncios.php?message=" . urlencode(strip_tags($message)) . "&type=" . urlencode($message_type));
    exit();
}


// --- Handle Add/Update Anuncio ---
if (isset($_POST['action']) && ($_POST['action'] === 'add_anuncio' || $_POST['action'] === 'update_anuncio')) {
    $titulo = trim($_POST['titulo'] ?? '');
    $contenido = trim($_POST['contenido'] ?? '');
    $dirigidoA = $_POST['dirigido_a'] ?? '';
    // Usa el operador de coalescencia nula para manejar el caso cuando grupo_destino_id no se envía o es vacío
    $grupoDestinoId = isset($_POST['grupo_destino_id']) && $_POST['grupo_destino_id'] !== '' ? filter_var($_POST['grupo_destino_id'], FILTER_VALIDATE_INT) : NULL;
    $publicadoPorId = $_SESSION['usuario_id']; // Current admin user

    if (empty($titulo) || empty($contenido) || empty($dirigidoA)) {
        $message = "<div class='message error'>Todos los campos obligatorios deben ser completados.</div>";
        $message_type = "error";
    } else {
        if ($_POST['action'] === 'add_anuncio') {
            $insert_sql = "INSERT INTO Anuncios (Titulo, Contenido, PublicadoPorId, DirigidoA, GrupoDestinoId) VALUES (?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($insert_sql);
            if ($stmt) {
                // Ensure $grupoDestinoId is int or null
                $stmt->bind_param("ssisi", $titulo, $contenido, $publicadoPorId, $dirigidoA, $grupoDestinoId);
                if ($stmt->execute()) {
                    $message = "<div class='message success'>Anuncio agregado exitosamente.</div>";
                    $message_type = "success";
                } else {
                    $message = "<div class='message error'>Error al agregar anuncio: " . $stmt->error . "</div>";
                    $message_type = "error";
                }
                $stmt->close();
            } else {
                $message = "<div class='message error'>Error al preparar la consulta de agregar anuncio: " . $conn->error . "</div>";
                $message_type = "error";
            }
        } elseif ($_POST['action'] === 'update_anuncio') {
            $idAnuncio = filter_var($_POST['id_anuncio_edit'] ?? null, FILTER_VALIDATE_INT);
            if ($idAnuncio === null || $idAnuncio === false) {
                $message = "<div class='message error'>ID de anuncio no especificado o inválido para actualizar.</div>";
                $message_type = "error";
            } else {
                $update_sql = "UPDATE Anuncios SET Titulo = ?, Contenido = ?, DirigidoA = ?, GrupoDestinoId = ? WHERE IdAnuncio = ?";
                $stmt = $conn->prepare($update_sql);
                if ($stmt) {
                    // Ensure $grupoDestinoId is int or null
                    $stmt->bind_param("ssiii", $titulo, $contenido, $dirigidoA, $grupoDestinoId, $idAnuncio);
                    if ($stmt->execute()) {
                        $message = "<div class='message success'>Anuncio actualizado exitosamente.</div>";
                        $message_type = "success";
                    } else {
                        $message = "<div class='message error'>Error al actualizar anuncio: " . $stmt->error . "</div>";
                        $message_type = "error";
                    }
                    $stmt->close();
                } else {
                    $message = "<div class='message error'>Error al preparar la consulta de actualizar anuncio: " . $conn->error . "</div>";
                    $message_type = "error";
                }
            }
        }
    }
    // Después de procesar una adición/actualización, recargar para evitar reenvío y mostrar el mensaje
    header("Location: gestionar_anuncios.php?message=" . urlencode(strip_tags($message)) . "&type=" . urlencode($message_type));
    exit();
}

// --- Display messages passed via GET (after redirection) ---
if (isset($_GET['message'])) {
    $message = "<div class='message " . htmlspecialchars($_GET['type'] ?? 'info') . "'>" . htmlspecialchars($_GET['message']) . "</div>";
}

// --- Fetch Anuncios for Display ---
$anuncios_registrados = [];
// Subconsulta para obtener el NombreCompleto del PublicadoPor
// LEFT JOIN con Grupos para obtener el nombre del grupo si DirigidoA es 'Grupo'
$sql_anuncios = "SELECT
                    a.IdAnuncio,
                    a.Titulo,
                    a.Contenido,
                    a.FechaPublicacion,
                    u.NombreCompleto AS PublicadoPor,
                    a.DirigidoA,
                    g.NombreGrupo AS GrupoDestino,
                    a.GrupoDestinoId
                 FROM Anuncios a
                 JOIN Usuarios u ON a.PublicadoPorId = u.IdUsuario
                 LEFT JOIN Grupos g ON a.GrupoDestinoId = g.IdGrupo
                 ORDER BY a.FechaPublicacion DESC";

$result_anuncios = $conn->query($sql_anuncios);
if ($result_anuncios) {
    while ($row = $result_anuncios->fetch_assoc()) {
        $anuncios_registrados[] = $row;
    }
} else {
    $message = "<div class='message error'>Error al cargar anuncios: " . $conn->error . "</div>";
}

// --- Fetch Grupos for dropdown ---
$grupos = [];
$sql_grupos = "SELECT IdGrupo, NombreGrupo FROM Grupos ORDER BY NombreGrupo";
$result_grupos = $conn->query($sql_grupos);
if ($result_grupos) {
    while ($row = $result_grupos->fetch_assoc()) {
        $grupos[] = $row;
    }
} else {
    // Si hay un error al cargar grupos, se registra, pero no se muestra al usuario a menos que sea crítico
    error_log("Error al cargar grupos en gestionar_anuncios.php: " . $conn->error);
}

?>

<div class="main-content">
    <h2>Gestión de Anuncios</h2>

    <?php if ($message): ?>
        <?php echo $message; ?>
    <?php endif; ?>

    <div class="form-container">
        <h3><?php echo (isset($_POST['action']) && $_POST['action'] === 'update_anuncio') ? 'Actualizar Anuncio' : 'Agregar Nuevo Anuncio'; ?></h3>
        <form action="gestionar_anuncios.php" method="POST">
            <input type="hidden" name="action" id="anuncio_form_action" value="add_anuncio">
            <input type="hidden" name="id_anuncio_edit" id="id_anuncio_edit" value="">

            <label for="titulo">Título:</label>
            <input type="text" id="titulo" name="titulo" required value="">

            <label for="contenido">Contenido:</label>
            <textarea id="contenido" name="contenido" rows="5" required></textarea>

            <label for="dirigido_a">Dirigido A:</label>
            <select id="dirigido_a" name="dirigido_a" required>
                <option value="Todos">Todos</option>
                <option value="Administrador">Administradores</option>
                <option value="Profesor">Profesores</option>
                <option value="Alumno">Alumnos</option>
                <option value="Padre">Padres</option>
                <option value="Grupo">Grupo Específico</option>
            </select>

            <div id="grupo_destino_div" style="display: none;">
                <label for="grupo_destino_id">Seleccionar Grupo:</label>
                <select id="grupo_destino_id" name="grupo_destino_id">
                    <option value="">-- Selecciona un Grupo --</option>
                    <?php foreach ($grupos as $grupo): ?>
                        <option value="<?php echo htmlspecialchars($grupo['IdGrupo']); ?>"><?php echo htmlspecialchars($grupo['NombreGrupo']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-buttons">
                <button type="submit" class="button button-primary" id="anuncio_submit_button">Agregar Anuncio</button>
                <button type="button" class="button button-secondary" id="anuncio_cancel_edit_button" style="display:none;">Cancelar Edición</button>
            </div>
        </form>
    </div>

    <div class="data-section">
        <h3>Anuncios Registrados</h3>
        <?php if (!empty($anuncios_registrados)): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Título</th>
                        <th>Contenido</th>
                        <th>Publicado Por</th>
                        <th>Dirigido A</th>
                        <th>Grupo Destino</th>
                        <th>Fecha Publicación</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($anuncios_registrados as $anuncio): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($anuncio['IdAnuncio']); ?></td>
                            <td><?php echo htmlspecialchars($anuncio['Titulo']); ?></td>
                            <td><?php echo nl2br(htmlspecialchars($anuncio['Contenido'])); ?></td>
                            <td><?php echo htmlspecialchars($anuncio['PublicadoPor']); ?></td>
                            <td><?php echo htmlspecialchars($anuncio['DirigidoA']); ?></td>
                            <td><?php echo htmlspecialchars($anuncio['GrupoDestino'] ?? 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($anuncio['FechaPublicacion']); ?></td>
                            <td>
                                <button type="button" class="button button-edit button-small"
                                        data-id="<?php echo htmlspecialchars($anuncio['IdAnuncio']); ?>"
                                        data-titulo="<?php echo htmlspecialchars($anuncio['Titulo']); ?>"
                                        data-contenido="<?php echo htmlspecialchars($anuncio['Contenido']); ?>"
                                        data-dirigido="<?php echo htmlspecialchars($anuncio['DirigidoA']); ?>"
                                        data-grupo="<?php echo htmlspecialchars($anuncio['GrupoDestinoId'] ?? ''); ?>">
                                    Editar
                                </button>
                                <form action="gestionar_anuncios.php" method="POST" style="display:inline;" onsubmit="return confirm('¿Está seguro de eliminar este anuncio?');">
                                    <input type="hidden" name="action" value="delete_anuncio">
                                    <input type="hidden" name="id_anuncio" value="<?php echo htmlspecialchars($anuncio['IdAnuncio']); ?>">
                                    <button type="submit" class="button button-delete button-small">Eliminar</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p>No hay anuncios registrados.</p>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const dirigidoASelect = document.getElementById('dirigido_a');
    const grupoDestinoDiv = document.getElementById('grupo_destino_div');
    const grupoDestinoSelect = document.getElementById('grupo_destino_id');

    function toggleGrupoDestino() {
        if (dirigidoASelect.value === 'Grupo') {
            grupoDestinoDiv.style.display = 'block';
            grupoDestinoSelect.setAttribute('required', 'required');
        } else {
            grupoDestinoDiv.style.display = 'none';
            grupoDestinoSelect.removeAttribute('required');
            grupoDestinoSelect.value = ''; // Clear selection when hidden
        }
    }

    // Initial call to set correct visibility on page load
    toggleGrupoDestino();
    dirigidoASelect.addEventListener('change', toggleGrupoDestino);

    const idAnuncioEdit = document.getElementById('id_anuncio_edit');
    const tituloInput = document.getElementById('titulo');
    const contenidoTextarea = document.getElementById('contenido');
    const formAction = document.getElementById('anuncio_form_action');
    const submitButton = document.getElementById('anuncio_submit_button');
    const cancelEditButton = document.getElementById('anuncio_cancel_edit_button');
    const editButtons = document.querySelectorAll('.button-edit');

    editButtons.forEach(button => {
        button.addEventListener('click', function() {
            idAnuncioEdit.value = this.dataset.id;
            tituloInput.value = this.dataset.titulo;
            contenidoTextarea.value = this.dataset.contenido;
            dirigidoASelect.value = this.dataset.dirigido;
            // Si el data-grupo es una cadena vacía (del ?? ''), el value del select se establecerá correctamente en ""
            grupoDestinoSelect.value = this.dataset.grupo; 

            toggleGrupoDestino(); // Update visibility based on loaded data

            formAction.value = 'update_anuncio';
            submitButton.textContent = 'Actualizar Anuncio';
            cancelEditButton.style.display = 'inline-block';
        });
    });

    cancelEditButton.addEventListener('click', function() {
        idAnuncioEdit.value = '';
        tituloInput.value = '';
        contenidoTextarea.value = '';
        dirigidoASelect.value = 'Todos'; // Reset to default 'Todos'
        grupoDestinoSelect.value = ''; // Clear group selection

        toggleGrupoDestino(); // Hide group select and remove required

        formAction.value = 'add_anuncio';
        submitButton.textContent = 'Agregar Anuncio';
        cancelEditButton.style.display = 'none';
    });
});
</script>

<?php
include("../includes/footer.php");
// Cierra la conexión a la base de datos si está abierta
if (isset($conn) && $conn instanceof mysqli) {
    $conn->close();
}
?>
