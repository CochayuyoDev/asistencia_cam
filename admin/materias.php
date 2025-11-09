<?php
include("../includes/auth.php");
include("../includes/db.php");
include("../includes/header.php");
include("../includes/sidebar.php");

// Solo permitir acceso a administradores
if ($_SESSION['rol'] !== 'Administrador') {
    header("Location: /sistema_asistencia/dashboard.php");
    exit();
}

// Lógica para agregar, editar y eliminar materias
$mensaje = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['accion'])) {
        $accion = $_POST['accion'];
        $nombreMateria = $_POST['nombreMateria'] ?? ''; // La única columna de entrada requerida

        if ($accion === 'agregar') {
            if (!empty($nombreMateria)) {
                // El INSERT solo necesita NombreMateria
                $stmt = $conn->prepare("INSERT INTO Materias (NombreMateria) VALUES (?)");
                if ($stmt) {
                    $stmt->bind_param("s", $nombreMateria);
                    if ($stmt->execute()) {
                        $mensaje = '<div class="message success">Materia agregada exitosamente.</div>';
                    } else {
                        $mensaje = '<div class="message error">Error al agregar materia: ' . $stmt->error . '</div>';
                    }
                    $stmt->close();
                } else {
                    $mensaje = '<div class="message error">Error al preparar la consulta de agregar materia: ' . $conn->error . '</div>';
                }
            } else {
                $mensaje = '<div class="message error">El nombre de la materia no puede estar vacío.</div>';
            }
        } elseif ($accion === 'editar') {
            $idMateria = $_POST['idMateria'] ?? null;
            if (!empty($idMateria) && !empty($nombreMateria)) {
                // El UPDATE solo necesita NombreMateria
                $stmt = $conn->prepare("UPDATE Materias SET NombreMateria = ? WHERE IdMateria = ?");
                if ($stmt) {
                    $stmt->bind_param("si", $nombreMateria, $idMateria);
                    if ($stmt->execute()) {
                        $mensaje = '<div class="message success">Materia actualizada exitosamente.</div>';
                    } else {
                        $mensaje = '<div class="message error">Error al actualizar materia: ' . $stmt->error . '</div>';
                    }
                    $stmt->close();
                } else {
                    $mensaje = '<div class="message error">Error al preparar la consulta de editar materia: ' . $conn->error . '</div>';
                }
            } else {
                $mensaje = '<div class="message error">ID de materia o nombre de materia no especificados para la edición.</div>';
            }
        } elseif ($accion === 'eliminar') {
            $idMateria = $_POST['idMateria'] ?? null;
            if (!empty($idMateria)) {
                // Primero, verificar si la materia está asociada a algún curso
                $check_sql = "SELECT COUNT(*) AS count FROM Cursos WHERE MateriaId = ?";
                $stmt_check = $conn->prepare($check_sql);
                if ($stmt_check) {
                    $stmt_check->bind_param("i", $idMateria);
                    $stmt_check->execute();
                    $result_check = $stmt_check->get_result();
                    $row_check = $result_check->fetch_assoc();
                    $stmt_check->close();

                    if ($row_check['count'] > 0) {
                        $mensaje = '<div class="message error">No se puede eliminar la materia porque está asociada a ' . htmlspecialchars($row_check['count']) . ' curso(s).</div>';
                    } else {
                        // Si no está asociada, proceder con la eliminación
                        $stmt = $conn->prepare("DELETE FROM Materias WHERE IdMateria = ?");
                        if ($stmt) {
                            $stmt->bind_param("i", $idMateria);
                            if ($stmt->execute()) {
                                $mensaje = '<div class="message success">Materia eliminada exitosamente.</div>';
                            } else {
                                $mensaje = '<div class="message error">Error al eliminar materia: ' . $stmt->error . '</div>';
                            }
                            $stmt->close();
                        } else {
                            $mensaje = '<div class="message error">Error al preparar la consulta de eliminar materia: ' . $conn->error . '</div>';
                        }
                    }
                } else {
                    $mensaje = '<div class="message error">Error al verificar cursos asociados a la materia: ' . $conn->error . '</div>';
                }
            } else {
                $mensaje = '<div class="message error">ID de materia no especificado para eliminar.</div>';
            }
        }
    }
}

// Obtener todas las materias para mostrarlas en la tabla
$materias = [];
$sql_materias = "SELECT IdMateria, NombreMateria FROM Materias ORDER BY NombreMateria";
$result_materias = $conn->query($sql_materias);
if ($result_materias) {
    while ($row = $result_materias->fetch_assoc()) {
        $materias[] = $row;
    }
} else {
    $mensaje .= '<div class="message error">Error al cargar materias: ' . $conn->error . '</div>';
}

?>

<div class="main-content">
    <h2>Gestión de Materias</h2>

    <?php echo $mensaje; ?>

    <div class="form-container">
        <h3><?php echo (isset($_GET['id']) && is_numeric($_GET['id']) ? 'Editar Materia' : 'Agregar Nueva Materia'); ?></h3>
        <form action="materias.php" method="POST">
            <input type="hidden" name="accion" id="materia_accion" value="agregar">
            <input type="hidden" name="idMateria" id="id_materia_edit" value="">

            <label for="nombreMateria">Nombre de la Materia:</label>
            <input type="text" id="nombreMateria" name="nombreMateria" required placeholder="Ej: Matemáticas I, Historia Universal">

            <div class="form-buttons">
                <button type="submit" class="button button-primary" id="materia_submit_button">Agregar Materia</button>
                <button type="button" class="button button-secondary" id="materia_cancel_edit_button" style="display:none;">Cancelar Edición</button>
            </div>
        </form>
    </div>

    <h3>Materias Registradas</h3>
    <?php if (!empty($materias)): ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Nombre de la Materia</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($materias as $materia): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($materia['IdMateria']); ?></td>
                        <td><?php echo htmlspecialchars($materia['NombreMateria']); ?></td>
                        <td>
                            <button class="button button-edit button-small"
                                data-id="<?php echo htmlspecialchars($materia['IdMateria']); ?>"
                                data-nombre="<?php echo htmlspecialchars($materia['NombreMateria']); ?>">
                                Editar
                            </button>
                            <form action="materias.php" method="POST" class="form-inline-display">
                                <input type="hidden" name="accion" value="eliminar">
                                <input type="hidden" name="idMateria" value="<?php echo htmlspecialchars($materia['IdMateria']); ?>">
                                <button type="submit" class="button button-delete button-small" onclick="return confirm('¿Está seguro de eliminar esta materia? Esto podría afectar a los cursos relacionados.');">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>No hay materias registradas aún.</p>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const editButtons = document.querySelectorAll('.button-edit');
    const formActionInput = document.getElementById('materia_accion');
    const idMateriaEditInput = document.getElementById('id_materia_edit');
    const nombreMateriaInput = document.getElementById('nombreMateria');
    const submitButton = document.getElementById('materia_submit_button');
    const cancelEditButton = document.getElementById('materia_cancel_edit_button');

    editButtons.forEach(button => {
        button.addEventListener('click', function() {
            idMateriaEditInput.value = this.dataset.id;
            nombreMateriaInput.value = this.dataset.nombre;

            formActionInput.value = 'editar';
            submitButton.textContent = 'Actualizar Materia';
            cancelEditButton.style.display = 'inline-block';
        });
    });

    cancelEditButton.addEventListener('click', function() {
        // Resetear el formulario a su estado original de "Agregar"
        idMateriaEditInput.value = '';
        nombreMateriaInput.value = '';

        formActionInput.value = 'agregar';
        submitButton.textContent = 'Agregar Materia';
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
