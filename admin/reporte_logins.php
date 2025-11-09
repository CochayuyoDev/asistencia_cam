<?php
// padre/reporte_logins.php
include("../includes/auth.php");
include("../includes/db.php");
include("../includes/header.php");
include("../includes/sidebar.php");

// Solo permitir acceso a Administradores (o el rol que consideres adecuado para ver estos reportes)
// Ajusta esta condición según quién debería tener acceso a este reporte.
if ($_SESSION['rol'] !== 'Administrador') {
    header("Location: ../dashboard.php");
    exit();
}

$current_month = isset($_GET['month']) ? intval($_GET['month']) : date('m');
$current_year = isset($_GET['year']) ? intval($_GET['year']) : date('Y');

$login_records = [];
$summary_data = [];

// Obtener el primer y último día del mes seleccionado
$start_date = date("Y-m-01 00:00:00", strtotime("$current_year-$current_month-01"));
$end_date = date("Y-m-t 23:59:59", strtotime("$current_year-$current_month-01"));

// Consulta para obtener todos los registros de login para el mes seleccionado
$sql_all_logins = "SELECT IdLoginRegistro, IdUsuario, NombreCompleto, IPAddress, HoraInicioSesion, TipoRegistro, FechaRegistro
                   FROM LoginRegistros
                   WHERE HoraInicioSesion BETWEEN ? AND ?
                   ORDER BY HoraInicioSesion DESC";

$stmt_all_logins = $conn->prepare($sql_all_logins);
if ($stmt_all_logins) {
    $stmt_all_logins->bind_param("ss", $start_date, $end_date);
    $stmt_all_logins->execute();
    $result_all_logins = $stmt_all_logins->get_result();
    while ($row = $result_all_logins->fetch_assoc()) {
        $login_records[] = $row;
    }
    $stmt_all_logins->close();
} else {
    echo '<div class="main-content"><div class="message error">Error al cargar registros de login: ' . $conn->error . '</div></div>';
}

// Consulta para obtener el resumen por día (Total de Registros y Registros Autorizados)
// Nota: No hay una columna 'Tipo Protocolo' en tu tabla LoginRegistros.
// Si necesitas esa columna, tendrías que añadirla a tu base de datos.
// Por ahora, la omitiremos o la mostraremos como un valor fijo si es siempre 'HTTPS'.
$sql_summary_logins = "SELECT
                            DATE(HoraInicioSesion) AS Fecha,
                            COUNT(*) AS TotalRegistros,
                            SUM(CASE WHEN TipoRegistro = 'Autorizado' THEN 1 ELSE 0 END) AS RegistrosAutorizados
                        FROM LoginRegistros
                        WHERE HoraInicioSesion BETWEEN ? AND ?
                        GROUP BY DATE(HoraInicioSesion)
                        ORDER BY Fecha ASC";

$stmt_summary_logins = $conn->prepare($sql_summary_logins);
if ($stmt_summary_logins) {
    $stmt_summary_logins->bind_param("ss", $start_date, $end_date);
    $stmt_summary_logins->execute();
    $result_summary_logins = $stmt_summary_logins->get_result();
    while ($row = $result_summary_logins->fetch_assoc()) {
        $summary_data[] = $row;
    }
    $stmt_summary_logins->close();
} else {
    echo '<div class="main-content"><div class="message error">Error al cargar resumen de logins: ' . $conn->error . '</div></div>';
}

// Función para obtener el nombre del mes en español
function getMonthName($monthNum) {
    $dateObj   = DateTime::createFromFormat('!m', $monthNum);
    return strftime('%B', $dateObj->getTimestamp());
}

?>

<div class="main-content">
    <h2>Reporte de Registros de Login</h2>

    <div class="filter-section">
        <form method="GET" action="">
            <label for="month">Seleccionar Mes:</label>
            <select name="month" id="month">
                <?php for ($i = 1; $i <= 12; $i++): ?>
                    <option value="<?php echo $i; ?>" <?php echo ($i == $current_month) ? 'selected' : ''; ?>>
                        <?php echo ucfirst(getMonthName($i)); ?>
                    </option>
                <?php endfor; ?>
            </select>

            <label for="year">Seleccionar Año:</label>
            <select name="year" id="year">
                <?php for ($i = date('Y') - 5; $i <= date('Y') + 1; $i++): // Rango de años, ajusta según necesidad ?>
                    <option value="<?php echo $i; ?>" <?php echo ($i == $current_year) ? 'selected' : ''; ?>>
                        <?php echo $i; ?>
                    </option>
                <?php endfor; ?>
            </select>
            <button type="submit" class="btn btn-primary">Filtrar</button>
        </form>
    </div>

    <hr class="section-divider">

    <h3>Resumen de Registros por Día (<?php echo ucfirst(getMonthName($current_month)) . ' ' . $current_year; ?>)</h3>
    <?php if (!empty($summary_data)): ?>
        <table class="data-table summary-table">
            <thead>
                <tr>
                    <th>ITEM</th>
                    <th>FECHA</th>
                    <th>TIPO PROTOCOLO</th>
                    <th>TOTAL DE REGISTROS</th>
                    <th>REGISTROS AUTORIZADOS</th>
                </tr>
            </thead>
            <tbody>
                <?php $item_count = 1; ?>
                <?php foreach ($summary_data as $data): ?>
                    <tr>
                        <td><?php echo $item_count++; ?></td>
                        <td><?php echo date('d/m/y', strtotime($data['Fecha'])); ?></td>
                        <td>HTTPS</td> <!-- Asumiendo HTTPS, ya que no hay columna en DB -->
                        <td><?php echo htmlspecialchars($data['TotalRegistros']); ?></td>
                        <td><?php echo htmlspecialchars($data['RegistrosAutorizados']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" style="text-align: right; font-weight: bold;">TOTAL</td>
                    <td><?php echo array_sum(array_column($summary_data, 'TotalRegistros')); ?></td>
                    <td><?php echo array_sum(array_column($summary_data, 'RegistrosAutorizados')); ?></td>
                </tr>
            </tfoot>
        </table>
    <?php else: ?>
        <p>No hay datos de resumen de login para el mes seleccionado.</p>
    <?php endif; ?>

    <hr class="section-divider">

    <h3>Registros de Login Detallados (<?php echo ucfirst(getMonthName($current_month)) . ' ' . $current_year; ?>)</h3>
    <?php if (!empty($login_records)): ?>
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID Registro</th>
                    <th>ID Usuario</th>
                    <th>Nombre Completo</th>
                    <th>IP Address</th>
                    <th>Hora Inicio Sesión</th>
                    <th>Tipo Registro</th>
                    <th>Fecha Registro DB</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($login_records as $record): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($record['IdLoginRegistro']); ?></td>
                        <td><?php echo htmlspecialchars($record['IdUsuario'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($record['NombreCompleto'] ?? 'Anónimo'); ?></td>
                        <td><?php echo htmlspecialchars($record['IPAddress']); ?></td>
                        <td><?php echo htmlspecialchars($record['HoraInicioSesion']); ?></td>
                        <td><?php echo htmlspecialchars($record['TipoRegistro']); ?></td>
                        <td><?php echo htmlspecialchars($record['FechaRegistro']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>No hay registros de login detallados para el mes seleccionado.</p>
    <?php endif; ?>
</div>

<?php
include("../includes/footer.php");
$conn->close();
?>
