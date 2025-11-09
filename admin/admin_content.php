<?php
// admin/admin_content.php

include_once(__DIR__ . "/../includes/fetch_dashboard_announcements.php");

?>


<div class="welcome-section">
    <h2>Bienvenido, <?php echo htmlspecialchars($_SESSION['usuario'] ?? 'Usuario'); ?> 👋</h2>
    <p>Desde aquí puedes gestionar todos los aspectos del Sistema Escolar.</p>
</div>

<div class="anuncios-panel">
    <h4>Anuncios Recientes</h4>
    <?php if (empty($anuncios)): ?>
        <p>No hay anuncios recientes para mostrar.</p>
    <?php else: ?>
        <div class="anuncio-list">
            <?php foreach ($anuncios as $anuncio): ?>
                <div class="anuncio-item">
                    <h5><?php echo htmlspecialchars($anuncio['Titulo']); ?></h5>
                    <p class="anuncio-date">Publicado: <?php echo date('d/m/Y', strtotime($anuncio['FechaPublicacion'])); ?>
                        <?php
                        // Eliminada la referencia a FechaCaducidad aquí, ya que no existe en la tabla.
                        // Si en el futuro la añades y quieres mostrarla, podrías volver a poner el if.
                        ?>
                    </p>
                    <p><?php echo nl2br(htmlspecialchars($anuncio['Contenido'])); ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<div class="admin-dashboard-cards">
    <a href="/sistema_asistencia/admin/usuarios.php" class="dashboard-card">
        <h3>Gestión de Usuarios</h3>
        <p>Añade, edita o elimina administradores, profesores, alumnos y padres.</p>
    </a>
    <a href="/sistema_asistencia/admin/gestionar_cursos_grupos.php" class="dashboard-card">
        <h3>Grupos y Horarios</h3>
        <p>Administra los grupos de estudio y los horarios de clase.</p>
    </a>
    <a href="/sistema_asistencia/admin/analisis.php" class="dashboard-card">
        <h3>Análisis Académico (IA)</h3>
        <p>Accede a reportes y análisis impulsados por IA.</p>
    </a>
    <a href="/sistema_asistencia/admin/gestionar_relaciones.php" class="dashboard-card">
        <h3>Gestión de Relaciones</h3>
        <p>Administra las relaciones entre padres y alumnos.</p>
    </a>
    <a href="/sistema_asistencia/admin/gestionar_matriculas.php" class="dashboard-card">
        <h3>Gestión de Matrículas</h3>
        <p>Matricula y desmatricula alumnos en grupos.</p>
    </a>
    <a href="/sistema_asistencia/admin/gestionar_anuncios.php" class="dashboard-card">
        <h3>Gestión de Anuncios</h3>
        <p>Crea y gestiona comunicados y boletines.</p>
    </a>
    <a href="/sistema_asistencia/admin/gestionar_cronograma.php" class="dashboard-card">
        <h3>Gestión de Cronograma</h3>
        <p>Administra eventos y actividades institucionales.</p>
    </a>
    <a href="/sistema_asistencia/includes/gestionar_notificaciones.php" class="dashboard-card">
        <h3>Gestión de Notificaciones</h3>
        <p>Envía y gestiona mensajes a usuarios específicos.</p>
    </a>
    <a href="/sistema_asistencia/admin/materias.php" class="dashboard-card">
        <h3>Gestión de Materias</h3>
        <p>Administra las asignaturas disponibles en la institución.</p>
    </a>
    <a href="/sistema_asistencia/admin/asistencia.php" class="dashboard-card">
        <h3>Registro de Asistencia</h3>
        <p>Ver y gestionar registros de asistencia de los alumnos.</p>
    </a>
</div>
