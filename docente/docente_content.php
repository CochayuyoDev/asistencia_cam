<?php
include_once(__DIR__ . "/../includes/fetch_dashboard_announcements.php");

?>

<div class="welcome-section">
    <h2>Panel del Docente</h2>
    <p>Bienvenido, <?php echo htmlspecialchars($_SESSION['usuario'] ?? 'Docente'); ?> 👩‍🏫</p>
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
