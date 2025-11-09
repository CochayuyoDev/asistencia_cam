<aside class="sidebar" id="mainSidebar">
  <div class="user-info">
    <h3><?php echo $_SESSION['usuario']; ?></h3>
    <span class="rol"><?php echo ucfirst($_SESSION['rol']); ?></span>
  </div>
  <nav>
    <ul>
      <?php
      $rol = $_SESSION['rol'];
      ?>
      <li><a href="/sistema_asistencia/dashboard.php">🏠 Dashboard Principal</a></li>

      <?php if ($rol == "Profesor"): ?>
        <li><a href="/sistema_asistencia/docente/asistencia.php">📝 Registrar Asistencia</a></li>
        <li><a href="/sistema_asistencia/docente/calificaciones.php">💯 Calificaciones</a></li>
        <li><a href="/sistema_asistencia/docente/incidentes.php">⚠️ Conducta</a></li>
        <li><a href="/sistema_asistencia/includes/gestionar_notificaciones.php">📧 Gestión de Notificaciones</a></li>
        <li><a href="/sistema_asistencia/docente/realtime_attendance.php">👁️ Asistencia Facial</a></li>
        
      <?php elseif ($rol == "Padre"): ?>
        <li><a href="/sistema_asistencia/padre/agenda.php">🗓️ Agenda Escolar (Hijos)</a></li>
        <li><a href="/sistema_asistencia/padre/asistencia.php">📋 Asistencias (Hijos)</a></li>
        <li><a href="/sistema_asistencia/padre/calificaciones.php">💯 Calificaciones (Hijos)</a></li>
        <li><a href="/sistema_asistencia/padre/notificaciones.php">📧 Notificaciones y Mensajes</a></li>

      <?php elseif ($rol == "Administrador"): ?>
        <li><a href="/sistema_asistencia/admin/asistencia.php">📋 Gestión de Asistencia</a></li>
        <li><a href="/sistema_asistencia/admin/usuarios.php">🔐 Gestión de Usuarios</a></li>
        <li><a href="/sistema_asistencia/admin/gestionar_relaciones.php">🤝 Relaciones Padre-Alumno</a></li>
        <li><a href="/sistema_asistencia/admin/materias.php">📚 Gestión de Materias</a></li>
        <li><a href="/sistema_asistencia/admin/gestionar_cursos_grupos.php">📚 Gestión de clases y horarios</a></li>
        <li><a href="/sistema_asistencia/admin/gestionar_matriculas.php">📝 Gestión de Matrículas</a></li>
        <li><a href="/sistema_asistencia/admin/gestionar_anuncios.php">📢 Gestión de Anuncios</a></li>
        <li><a href="/sistema_asistencia/admin/gestionar_cronograma.php">🗓️ Gestión de Cronograma</a></li>
        <li><a href="/sistema_asistencia/includes/gestionar_notificaciones.php">📧 Gestión de Notificaciones</a></li>
        <li><a href="/sistema_asistencia/admin/analisis.php">📊 Análisis Académico (IA)</a></li>
        <li><a href="/sistema_asistencia/upload_face_video.php">🎥 Subir Video (Rostros)</a></li> 
        <li><a href="/sistema_asistencia/admin/gestionar_rostros.php">👤 Gestión de Rostros</a></li> 
        <li><a href="/sistema_asistencia/admin/reconocimiento_camara.php">👁️ Reconocimiento en Vivo</a></li>

      <?php elseif ($rol == "Alumno"): ?>
        <li><a href="/sistema_asistencia/alumno/agenda.php">🗓️ Mi Agenda</a></li>
        <li><a href="/sistema_asistencia/alumno/calificaciones.php">💯 Mis Calificaciones</a></li>
        <li><a href="/sistema_asistencia/alumno/notificaciones.php">📧 Notificaciones y Mensajes</a></li>
        <li><a href="/sistema_asistencia/alumno/asistencia.php">✅ Mi Asistencia</a></li>
      <?php endif; ?>
      
      <li><a href="/sistema_asistencia/informacion/informacion.php">ℹ️ INFORMACIÓN</a></li>

      <li><a href="/sistema_asistencia/logout.php">🚪 Cerrar sesión</a></li>
    </ul>
  </nav>
</aside>
<main class="main-content">