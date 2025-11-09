CREATE DATABASE IF NOT EXISTS sistema_asistencia;
USE sistema_asistencia;

-- ROLES
CREATE TABLE Roles (
    IdRol INT AUTO_INCREMENT PRIMARY KEY,
    NombreRol VARCHAR(50) NOT NULL UNIQUE -- Ej: 'Administrador', 'Profesor', 'Alumno', 'Padre'
);

-- USUARIOS (Tabla central para la autenticación)
CREATE TABLE Usuarios (
    IdUsuario INT AUTO_INCREMENT PRIMARY KEY,
    NombreCompleto VARCHAR(100) NOT NULL,
    CorreoElectronico VARCHAR(100) NOT NULL UNIQUE,
    ContrasenaHash VARCHAR(255) NOT NULL, -- Almacena el hash de la contraseña
    RolId INT,
    FechaRegistro DATETIME DEFAULT CURRENT_TIMESTAMP,
    Activo BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (RolId) REFERENCES Roles(IdRol)
);

-- DOCENTES
CREATE TABLE Docentes (
    IdDocente INT AUTO_INCREMENT PRIMARY KEY,
    UsuarioId INT NOT NULL,
    FOREIGN KEY (UsuarioId) REFERENCES Usuarios(IdUsuario)
);

-- ALUMNOS
CREATE TABLE Alumnos (
    IdAlumno INT AUTO_INCREMENT PRIMARY KEY,
    UsuarioId INT NOT NULL,
    Matricula VARCHAR(20) UNIQUE,
    FechaNacimiento DATE,
    Genero ENUM('M', 'F', 'Otro'),
    Direccion VARCHAR(255),
    TelefonoContacto VARCHAR(20),
    Grado VARCHAR(20), -- Nuevo: para identificar el grado del alumno
    FOREIGN KEY (UsuarioId) REFERENCES Usuarios(IdUsuario)
);

-- PADRES (Relacionado con Usuarios y Alumnos)
CREATE TABLE Padres (
    IdPadre INT AUTO_INCREMENT PRIMARY KEY,
    UsuarioId INT NOT NULL,
    -- Aquí se podría añadir información adicional del padre si fuera necesario
    FOREIGN KEY (UsuarioId) REFERENCES Usuarios(IdUsuario)
);

-- Relación Padre-Alumno (Un padre puede tener varios hijos, un hijo puede tener varios padres)
CREATE TABLE PadreAlumno (
    IdPadreAlumno INT AUTO_INCREMENT PRIMARY KEY,
    PadreId INT NOT NULL,
    AlumnoId INT NOT NULL,
    FOREIGN KEY (PadreId) REFERENCES Padres(IdPadre),
    FOREIGN KEY (AlumnoId) REFERENCES Alumnos(IdAlumno),
    UNIQUE (PadreId, AlumnoId) -- Para evitar duplicados en la relación
);

-- MATERIAS
CREATE TABLE Materias (
    IdMateria INT AUTO_INCREMENT PRIMARY KEY,
    NombreMateria VARCHAR(100) NOT NULL UNIQUE
);

-- GRUPOS (Secciones o salones de clase)
CREATE TABLE Grupos (
    IdGrupo INT AUTO_INCREMENT PRIMARY KEY,
    NombreGrupo VARCHAR(50) NOT NULL UNIQUE, -- Ej: "1er Grado A", "2do Grado B"
    Nivel VARCHAR(50), -- Ej: "Primaria", "Secundaria"
    AnioAcademico INT NOT NULL
);

-- CURSOS (Una materia impartida por un docente a un grupo en un horario específico)
CREATE TABLE Cursos (
    IdCurso INT AUTO_INCREMENT PRIMARY KEY,
    MateriaId INT NOT NULL,
    DocenteId INT NOT NULL,
    GrupoId INT NOT NULL,
    -- Horarios de clase para este curso (por matr, Matemáticas de 1ro A con Docente X)
    DiaSemana ENUM('Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo') NOT NULL,
    HoraInicio TIME NOT NULL,
    HoraFin TIME NOT NULL,
    FOREIGN KEY (MateriaId) REFERENCES Materias(IdMateria),
    FOREIGN KEY (DocenteId) REFERENCES Docentes(IdDocente),
    FOREIGN KEY (GrupoId) REFERENCES Grupos(IdGrupo)
);

-- ASIGNACIONES (Qué alumnos están inscritos en qué grupos/cursos)
-- Podría ser Alumno a Grupo, o Alumno a Curso. Para tu caso, si un alumno está en un grupo y ese grupo tiene N cursos, se asume que está en todos.
-- Si prefieres controlar la inscripción por curso, esta tabla debería ser AlumnoId, CursoId.
-- Para simplificar y dado que los grupos tienen sus cursos, mantendremos la matricula al grupo.
CREATE TABLE Matriculas (
    IdMatricula INT AUTO_INCREMENT PRIMARY KEY,
    AlumnoId INT NOT NULL,
    GrupoId INT NOT NULL,
    FechaMatricula DATE DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (AlumnoId) REFERENCES Alumnos(IdAlumno),
    FOREIGN KEY (GrupoId) REFERENCES Grupos(IdGrupo),
    UNIQUE (AlumnoId, GrupoId) -- Un alumno solo se matricula una vez por grupo
);

-- ASISTENCIAS
CREATE TABLE Asistencias (
    IdAsistencia INT AUTO_INCREMENT PRIMARY KEY,
    AlumnoId INT NOT NULL,
    CursoId INT NOT NULL, -- Relacionar asistencia a un curso específico
    Fecha DATE NOT NULL,
    HoraRegistro TIME NOT NULL,
    Presente BOOLEAN NOT NULL, -- TRUE para presente, FALSE para ausente
    Justificada BOOLEAN DEFAULT FALSE, -- FALSE si no ha sido justificada
    MetodoRegistro ENUM('manual', 'facial', 'QR', 'RFID') DEFAULT 'manual',
    FOREIGN KEY (AlumnoId) REFERENCES Alumnos(IdAlumno),
    FOREIGN KEY (CursoId) REFERENCES Cursos(IdCurso)
);

-- CALIFICACIONES
CREATE TABLE Calificaciones (
    IdCalificacion INT AUTO_INCREMENT PRIMARY KEY,
    AlumnoId INT NOT NULL,
    CursoId INT NOT NULL, -- La calificación es para un curso específico
    Periodo VARCHAR(20), -- Ej: "Bimestre I", "Trimestre II"
    TipoEvaluacion VARCHAR(50), -- Ej: "Examen", "Tarea", "Participación"
    Calificacion DECIMAL(5,2) NOT NULL,
    FechaCalificacion DATE DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (AlumnoId) REFERENCES Alumnos(IdAlumno),
    FOREIGN KEY (CursoId) REFERENCES Cursos(IdCurso)
);

-- INCIDENTES (Reportes de conducta, etc.)
CREATE TABLE Incidentes (
    IdIncidente INT AUTO_INCREMENT PRIMARY KEY,
    AlumnoId INT NOT NULL,
    DocenteId INT, -- Docente que reporta el incidente (puede ser NULL si lo reporta un admin directamente)
    ReportadoPorId INT NOT NULL, -- Usuario (Admin o Docente) que registra el incidente
    FechaIncidente DATE NOT NULL,
    Descripcion TEXT NOT NULL,
    Severidad ENUM('Leve', 'Moderado', 'Grave') NOT NULL,
    AccionTomada TEXT, -- Descripción de la acción correctiva
    FOREIGN KEY (AlumnoId) REFERENCES Alumnos(IdAlumno),
    FOREIGN KEY (DocenteId) REFERENCES Docentes(IdDocente), -- Docente relacionado al incidente
    FOREIGN KEY (ReportadoPorId) REFERENCES Usuarios(IdUsuario) -- Quién hizo el reporte
);

-- CRONOGRAMA_ACTIVIDADES (Eventos y actividades del colegio)
CREATE TABLE CronogramaActividades (
    IdActividad INT AUTO_INCREMENT PRIMARY KEY,
    Titulo VARCHAR(255) NOT NULL,
    Descripcion TEXT,
    FechaActividad DATE NOT NULL,
    HoraInicio TIME,
    HoraFin TIME,
    Lugar VARCHAR(100),
    PublicadoPorId INT NOT NULL, -- Usuario (Admin o Docente) que publica la actividad
    DirigidoA ENUM('Todos', 'Administradores', 'Profesores', 'Alumnos', 'Padres', 'Grupo') DEFAULT 'Todos',
    GrupoDestinoId INT, -- Opcional: si DirigidoA es 'Grupo'
    FechaPublicacion DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (PublicadoPorId) REFERENCES Usuarios(IdUsuario),
    FOREIGN KEY (GrupoDestinoId) REFERENCES Grupos(IdGrupo)
);

-- ANUNCIOS (Comunicados generales, si son distintos al cronograma)
-- Si CronogramaActividades maneja todo, esta tabla no sería necesaria.
-- Si Anuncios son más como boletines informativos, se mantiene.
CREATE TABLE Anuncios (
    IdAnuncio INT AUTO_INCREMENT PRIMARY KEY,
    Titulo VARCHAR(255) NOT NULL,
    Contenido TEXT NOT NULL,
    FechaPublicacion DATETIME DEFAULT CURRENT_TIMESTAMP,
    PublicadoPorId INT NOT NULL, -- Id del usuario que publica (ej. administrador, docente)
    DirigidoA ENUM('Todos', 'Administradores', 'Profesores', 'Alumnos', 'Padres', 'Grupo') DEFAULT 'Todos',
    GrupoDestinoId INT, -- Opcional: si DirigidoA es 'Grupo'
    FOREIGN KEY (PublicadoPorId) REFERENCES Usuarios(IdUsuario),
    FOREIGN KEY (GrupoDestinoId) REFERENCES Grupos(IdGrupo)
);

-- NOTIFICACIONES (Mensajes internos dirigidos a usuarios específicos)
CREATE TABLE Notificaciones (
    IdNotificacion INT AUTO_INCREMENT PRIMARY KEY,
    RemitenteId INT, -- Usuario que envía la notificación (puede ser NULL para notificaciones del sistema)
    DestinatarioId INT NOT NULL, -- Usuario que recibe la notificación
    Mensaje TEXT NOT NULL,
    FechaEnvio DATETIME DEFAULT CURRENT_TIMESTAMP,
    Leida BOOLEAN DEFAULT FALSE,
    FOREIGN KEY (RemitenteId) REFERENCES Usuarios(IdUsuario),
    FOREIGN KEY (DestinatarioId) REFERENCES Usuarios(IdUsuario)
);