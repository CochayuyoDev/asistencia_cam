<?php
// informacion/informacion.php
include("../includes/auth.php");
include("../includes/db.php");
include("../includes/header.php");
include("../includes/sidebar.php");
?>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <h1>Información Institucional <i class="fas fa-building"></i></h1>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <div class="card info-card-principal">
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6 info-col-img">
                            <h4>Nuestra Institución</h4>
                            <img src="../assets/img/colegio.jpg" alt="Imagen del Colegio">
                            <h5 class="lema">"Excelencia y Liderazgo."</h5>
                        </div>
                        
                        <div class="col-md-6 info-col-datos">
                            
                            <div class="data-block">
                                <h4 class="data-title">Misión y Valores</h4>
                                <p>
                                    Formar líderes del mañana con excelencia académica, promoviendo la **integridad, el respeto y la innovación tecnológica**.
                                </p>
                            </div>

                            <div class="data-block">
                                <h4 class="data-title">Contacto Rápido</h4>
                                <ul class="contact-list">
                                    <li><i class="fas fa-phone-alt"></i> **Teléfono:** (01) 555-1234</li>
                                    <li><i class="fas fa-envelope"></i> **Correo:** info@colegioejemplo.edu.pe</li>
                                </ul>
                            </div>
                            
                            <div class="data-block">
                                <h4 class="data-title">Horario de Oficina</h4>
                                <p>Lunes a Viernes: 8:00 AM - 4:00 PM</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-md-8">
                    <div class="card">
                        <div class="card-header"><i class="fas fa-map-marked-alt"></i> Ubicación Principal</div>
                        <div class="card-body info-col-map">
                            <iframe 
                                src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3901.8152591602166!2d-77.0381676846665!3d-12.046374891461992!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x9105c87e00000001%3A0x88e7b9b1e9b2c8c4!2sPlaza%20de%20Armas%20de%20Lima!5e0!3m2!1ses-419!2spe!4v1635889700000" 
                                width="100%" 
                                height="300" 
                                allowfullscreen="" 
                                loading="lazy">
                            </iframe>
                            <p class="mt-2 address-text">
                                **Dirección:** Jr. De la Unión 555, Lima, Perú.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="card card-danger-highlight">
                        <div class="card-header text-center">Canal de Soporte</div>
                        <div class="card-body text-center">
                            <p>Si tiene una queja o reclamo, utilice nuestro canal oficial para una atención rápida.</p>
                            <a href="libro_reclamaciones.php" class="btn btn-lg btn-danger-full">
                                <i class="fas fa-book-open"></i> Libro de Reclamaciones
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<?php
include("../includes/footer.php");
?>