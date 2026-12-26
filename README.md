# Intranet escolar con asistencia por reconocimiento facial

Aplicación web en PHP y MySQL para la gestión de un colegio, con un panel distinto para administradores, docentes, alumnos y padres. La asistencia puede registrarse desde una cámara mediante reconocimiento facial. Proyecto académico.

![Panel del administrador](docs/sistema_escolar_2.png)
![Gestión de usuarios](docs/sistema_escolar_3.png)

*Los nombres y correos de las capturas son datos de demostración.*

## Funciones por rol

| Rol | Puede |
|---|---|
| Administrador | Gestionar usuarios, materias, grupos, horarios, matrículas, anuncios, cronograma y rostros |
| Docente | Tomar asistencia (manual o por cámara), registrar calificaciones e incidentes y enviar notificaciones |
| Alumno | Ver su agenda, asistencia, calificaciones y notificaciones |
| Padre | Seguir la asistencia, las calificaciones y la agenda de sus hijos |

## Tecnologías

PHP con mysqli, MySQL, JavaScript y CSS. El reconocimiento facial usa Python y OpenCV (LBPH).

## Cómo funciona el reconocimiento

1. El administrador sube un video de la persona.
2. Un script de Python extrae los rostros y entrena el modelo.
3. Al tomar asistencia, PHP envía la imagen de la cámara al script, que devuelve la persona identificada.

Los scripts de Python van en una carpeta aparte, `facial_recognition_backend`, que no está en este repositorio. Parten del [tutorial de OMES](https://omes-va.com/reconocimiento-facial-python-opencv/).

## Cómo ejecutarlo

1. Copia el proyecto en `htdocs` de XAMPP.
2. Importa `sql/bd.sql`.
3. Si hace falta, define `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASSWORD` y `DB_NAME`.
4. Abre el proyecto en el navegador.

## Estado

Es un prototipo. `sql/bd.sql` está incompleto: faltan las tablas `LoginRegistros`, `HorariosClase`, `Evaluaciones` y `AsignacionesDocenteMateriaGrupo`. La ruta de Python está fija en el código y hay que adaptarla.
