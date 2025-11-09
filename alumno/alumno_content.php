<?php
// alumno/alumno_content.php

// Asegurarse de que fetch_dashboard_announcements.php ya se haya incluido
// en dashboard.php para que $anuncios esté disponible.
// Si no, descomentar la línea de abajo:
include_once(__DIR__ . "/../includes/fetch_dashboard_announcements.php");

?>

<div class="welcome-section">
    <h2>Bienvenido, <?php echo htmlspecialchars($_SESSION['usuario'] ?? 'Alumno'); ?> 👋</h2>
    <p>Aquí puedes ver tu información académica y las novedades.</p>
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
