<?php
// Asegúrate de que db.php ya está incluido en la parte superior de tu archivo.
// Por ejemplo:
// include("../includes/db.php");
// include("../includes/auth.php"); // Si necesitas el ID de usuario para filtrar cronograma

// --- PHP para obtener actividades del cronograma ---
// Esta parte se ejecuta una vez al cargar la página para el mes actual.
// Las navegaciones de mes (prev/next) usarán AJAX.

$current_month = date('m');
$current_year = date('Y');
$current_user_id = $_SESSION['usuario_id'] ?? null; // Obtener el ID del usuario logueado
$current_user_rol = $_SESSION['rol'] ?? 'Invitado';

// Obtener los IDs de grupo a los que pertenece el usuario (si es Alumno o Padre)
$group_ids_for_user = [];
if ($current_user_rol === 'Alumno') {
    $stmt_get_grupo = $conn->prepare("SELECT m.GrupoId FROM Alumnos a JOIN Matriculas m ON a.IdAlumno = m.AlumnoId WHERE a.UsuarioId = ?");
    if ($stmt_get_grupo) {
        $stmt_get_grupo->bind_param("i", $current_user_id);
        $stmt_get_grupo->execute();
        $result_get_grupo = $stmt_get_grupo->get_result();
        while ($row = $result_get_grupo->fetch_assoc()) {
            $group_ids_for_user[] = $row['GrupoId'];
        }
        $stmt_get_grupo->close();
    }
} elseif ($current_user_rol === 'Padre') {
    // Primero obtener los IDs de los hijos
    $hijo_ids = [];
    $stmt_hijos = $conn->prepare("SELECT AlumnoId FROM PadreAlumno pa JOIN Padres p ON pa.PadreId = p.IdPadre WHERE p.UsuarioId = ?");
    if ($stmt_hijos) {
        $stmt_hijos->bind_param("i", $current_user_id);
        $stmt_hijos->execute();
        $result_hijos = $stmt_hijos->get_result();
        while ($row = $result_hijos->fetch_assoc()) {
            $hijo_ids[] = $row['AlumnoId'];
        }
        $stmt_hijos->close();
    }

    if (!empty($hijo_ids)) {
        // Luego obtener los grupos de esos hijos
        $placeholders_hijos = implode(',', array_fill(0, count($hijo_ids), '?'));
        $stmt_get_grupo_hijo = $conn->prepare("SELECT DISTINCT m.GrupoId FROM Matriculas m WHERE m.AlumnoId IN ($placeholders_hijos)");
        if ($stmt_get_grupo_hijo) {
            $types = str_repeat('i', count($hijo_ids));

            // --- INICIO DE LA CORRECCIÓN ---
            $refs_hijos = [];
            foreach ($hijo_ids as $key => $value) {
                $refs_hijos[$key] = &$hijo_ids[$key]; // Crea referencias a cada elemento
            }
            call_user_func_array([$stmt_get_grupo_hijo, 'bind_param'], array_merge([$types], $refs_hijos));
            // --- FIN DE LA CORRECCIÓN ---

            $stmt_get_grupo_hijo->execute();
            $result_get_grupo_hijo = $stmt_get_grupo_hijo->get_result();
            while ($row = $result_get_grupo_hijo->fetch_assoc()) {
                $group_ids_for_user[] = $row['GrupoId'];
            }
            $stmt_get_grupo_hijo->close();
        }
    }
}

?>

<div class="calendar-panel">
    <h3>Cronograma Institucional</h3>
    <div class="calendar-header">
        <span class="calendar-nav" id="prevMonthBtn">◀</span>
        <span class="current-month" id="currentMonthDisplay"></span>
        <span class="calendar-nav" id="nextMonthBtn">▶</span>
    </div>
    <table class="calendar-table" id="calendarTable">
        <thead>
            <tr>
                <th>Lun</th>
                <th>Mar</th>
                <th>Mié</th>
                <th>Jue</th>
                <th>Vie</th>
                <th>Sáb</th>
                <th>Dom</th>
            </tr>
        </thead>
        <tbody>
            </tbody>
    </table>
    <div class="calendar-footer">
        <h4>Actividades del Día <span id="selectedDayDisplay"></span></h4>
        <ul class="activity-list" id="dailyActivitiesList">
            <p>Selecciona un día en el calendario para ver las actividades.</p>
        </ul>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const calendarTableBody = document.querySelector('#calendarTable tbody');
    const currentMonthDisplay = document.getElementById('currentMonthDisplay');
    const prevMonthBtn = document.getElementById('prevMonthBtn');
    const nextMonthBtn = document.getElementById('nextMonthBtn');
    const selectedDayDisplay = document.getElementById('selectedDayDisplay');
    const dailyActivitiesList = document.getElementById('dailyActivitiesList');

    let currentDate = new Date(); // Represents the month currently displayed in the calendar
    let allEvents = {}; // Cache for events fetched by month (key:YYYY-MM)

    // Helper to format date for display
    function formatDate(date) {
        const options = { year: 'numeric', month: 'long', day: 'numeric' };
        return date.toLocaleDateString('es-ES', options);
    }

    // Function to fetch cronograma activities for a given month and year
    async function fetchCronogramaActivities(year, monthIndex) {
        const month = String(monthIndex + 1).padStart(2, '0'); // monthIndex is 0-based
        const monthYear = `${year}-${month}`;

        if (allEvents[monthYear]) {
            renderCalendar(year, monthIndex, allEvents[monthYear]);
            return; // Use cached data if available
        }

        const formData = new FormData();
        formData.append('month_year', monthYear);

        try {
            // Include user's role and group IDs in the fetch request for filtering
            const userRol = '<?php echo $current_user_rol; ?>';
            const userGroupIds = <?php echo json_encode($group_ids_for_user); ?>;
            formData.append('user_rol', userRol);
            formData.append('user_group_ids', JSON.stringify(userGroupIds)); // Send as JSON string

            const response = await fetch('/sistema_asistencia/includes/fetch_cronograma_events.php', {
                method: 'POST',
                body: formData
            });
            const data = await response.json();

            if (data.success) {
                allEvents[monthYear] = data.events; // Cache the fetched events
                renderCalendar(year, monthIndex, data.events);
            } else {
                console.error('Error fetching cronograma events:', data.message);
                dailyActivitiesList.innerHTML = `<p class="message error">Error al cargar actividades: ${data.message}</p>`;
                renderCalendar(year, monthIndex, []); // Render empty calendar on error
            }
        } catch (error) {
            console.error('Network error or JSON parse error:', error);
            dailyActivitiesList.innerHTML = `<p class="message error">Error de conexión al cargar actividades.</p>`;
            renderCalendar(year, monthIndex, []); // Render empty calendar on error
        }
    }

    // Function to render the calendar
    function renderCalendar(year, monthIndex, eventsForMonth = []) {
        calendarTableBody.innerHTML = ''; // Clear previous days
        dailyActivitiesList.innerHTML = '<p>Selecciona un día en el calendario para ver las actividades.</p>';
        selectedDayDisplay.textContent = ''; // Clear selected day

        const firstDayOfMonth = new Date(year, monthIndex, 1);
        const daysInMonth = new Date(year, monthIndex + 1, 0).getDate();
        const startDay = firstDayOfMonth.getDay(); // 0 for Sunday, 1 for Monday, etc.
        const monthNames = ["Enero", "Febrero", "Marzo", "Abril", "Mayo", "Junio", "Julio", "Agosto", "Septiembre", "Octubre", "Noviembre", "Diciembre"];

        currentMonthDisplay.textContent = `${monthNames[monthIndex]} ${year}`;

        let date = 1;
        for (let i = 0; i < 6; i++) { // Max 6 rows for calendar
            const row = document.createElement('tr');
            for (let j = 0; j < 7; j++) { // 7 days a week
                const cell = document.createElement('td');
                if (i === 0 && j < (startDay === 0 ? 6 : startDay - 1)) { // Handle Sunday as last day (0)
                    cell.classList.add('empty');
                } else if (date > daysInMonth) {
                    cell.classList.add('empty');
                } else {
                    cell.textContent = date;
                    const fullDate = `${year}-${String(monthIndex + 1).padStart(2, '0')}-${String(date).padStart(2, '0')}`;
                    cell.dataset.date = fullDate; // Store full date for lookup

                    // Check for events on this day
                    const dayEvents = eventsForMonth.filter(event => event.FechaActividad === fullDate);
                    if (dayEvents.length > 0) {
                        cell.classList.add('has-events');
                        const dot = document.createElement('span');
                        dot.classList.add('event-dot');
                        cell.appendChild(dot);
                    }

                    // Highlight current day
                    const today = new Date();
                    if (date === today.getDate() && monthIndex === today.getMonth() && year === today.getFullYear()) {
                        cell.classList.add('current-day');
                    }

                    // Add click listener to show daily activities
                    cell.addEventListener('click', function() {
                        // Remove 'selected-day' from previously selected cell
                        const currentlySelected = document.querySelector('.selected-day');
                        if (currentlySelected) {
                            currentlySelected.classList.remove('selected-day');
                        }
                        this.classList.add('selected-day'); // Add to current cell

                        const selectedDate = this.dataset.date;
                        showDailyActivities(selectedDate, dayEvents);
                    });
                    date++;
                }
                row.appendChild(cell);
            }
            if (date > daysInMonth && i > 0) { // Stop if all days rendered and not first row (to avoid empty last row)
                calendarTableBody.appendChild(row);
                break;
            }
            calendarTableBody.appendChild(row);
        }
    }

    // Function to display activities for a selected day
    function showDailyActivities(dateString, events) {
        selectedDayDisplay.textContent = formatDate(new Date(dateString + 'T00:00:00')); // Use T00:00:00 to avoid timezone issues
        dailyActivitiesList.innerHTML = ''; // Clear previous activities

        if (events.length > 0) {
            events.forEach(event => {
                const li = document.createElement('li');
                let horaInfo = '';
                if (event.HoraInicio) {
                    horaInfo = `Hora: ${htmlspecialchars(event.HoraInicio.substring(0, 5))} - ${htmlspecialchars(event.HoraFin ? event.HoraFin.substring(0, 5) : 'N/A')}`;
                }
                let lugarInfo = event.Lugar ? `Lugar: ${htmlspecialchars(event.Lugar)}` : '';

                li.innerHTML = `
                    <strong>${htmlspecialchars(event.Titulo)}</strong><br>
                    <small>${horaInfo} ${lugarInfo}</small>
                    <p>${nl2br(htmlspecialchars(event.Descripcion))}</p>
                `;
                dailyActivitiesList.appendChild(li);
            });
        } else {
            const p = document.createElement('p');
            p.textContent = 'No hay actividades programadas para este día.';
            dailyActivitiesList.appendChild(p);
        }
    }

    // Helper para HTML entities (simple, para texto)
    function htmlspecialchars(str) {
        if (typeof str !== 'string' && typeof str !== 'number') return str; // Retorna el valor tal cual si no es string o number
        str = String(str); // Convertir a string explícitamente
        const map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '\"': '&quot;',
            "'": '&#039;'
        };
        return str.replace(/[&<>\"']/g, function(m) { return map[m]; });
    }

    // Helper para nl2br (simula PHP nl2br)
    function nl2br(str) {
        return str.replace(/\n/g, '<br>');
    }

    // Event Listeners para las flechas de navegación
    prevMonthBtn.addEventListener('click', function() {
        currentDate.setMonth(currentDate.getMonth() - 1);
        fetchCronogramaActivities(currentDate.getFullYear(), currentDate.getMonth()); // Fetch nuevos eventos
    });

    nextMonthBtn.addEventListener('click', function() {
        currentDate.setMonth(currentDate.getMonth() + 1);
        fetchCronogramaActivities(currentDate.getFullYear(), currentDate.getMonth()); // Fetch nuevos eventos
    });

    // Cargar los eventos iniciales y renderizar el calendario al cargar la página
    fetchCronogramaActivities(currentDate.getFullYear(), currentDate.getMonth());
});
</script>