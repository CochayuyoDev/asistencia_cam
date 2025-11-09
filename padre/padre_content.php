<?php
include_once(__DIR__ . "/../includes/fetch_dashboard_announcements.php");

?>

<div class="welcome-section">
    <h2>Bienvenido, <?php echo htmlspecialchars($_SESSION['usuario'] ?? 'Padre'); ?> 👋</h2>
    <p>Desde aquí puedes monitorear el progreso de tus hijos.</p>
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
                    <p class="anuncio-date">Publicado: <?php echo date('d/m/Y', strtotime($anuncio['FechaPublicacion'])); ?></p>
                    <p><?php echo nl2br(htmlspecialchars($anuncio['Contenido'])); ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<div class="dashboard-cards">
    <a href="/sistema_asistencia/padre/agenda.php" class="dashboard-card">
        <h3>🗓️ Agenda Escolar (Hijos)</h3>
        <p>Consulta las clases y eventos de tus hijos.</p>
    </a>
    <a href="/sistema_asistencia/padre/calificaciones.php" class="dashboard-card">
        <h3>💯 Calificaciones de Mis Hijos</h3>
        <p>Revisa las notas de tus hijos.</p>
    </a>
    <a href="/sistema_asistencia/padre/asistencia.php" class="dashboard-card">
        <h3>🚫 Inasistencias de Mis Hijos</h3>
        <p>Consulta el historial de asistencia de tus hijos.</p>
    </a>
    <a href="/sistema_asistencia/padre/notificaciones.php" class="dashboard-card">
        <h3>📧 Notificaciones y Mensajes</h3>
        <p>Gestiona los mensajes con profesores y administración.</p>
    </a>
</div>
