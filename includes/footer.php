    </main>
    </div> <!-- Cierra .layout -->
    <footer class="main-footer">
      <p>© 2025 Sistema Escolar</p>
    </footer>
    
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const sidebarToggle = document.getElementById('sidebarToggle');
        const layout = document.querySelector('.layout');
        const sidebar = document.querySelector('.sidebar'); // Selecciona el sidebar

        // Recuperar el estado del sidebar de localStorage
        const isSidebarCollapsed = localStorage.getItem('sidebarCollapsed');

        if (isSidebarCollapsed === 'true') {
            layout.classList.add('sidebar-collapsed');
        } else {
            layout.classList.remove('sidebar-collapsed');
        }

        sidebarToggle.addEventListener('click', function() {
            layout.classList.toggle('sidebar-collapsed');
            
            // Guardar el estado en localStorage
            if (layout.classList.contains('sidebar-collapsed')) {
                localStorage.setItem('sidebarCollapsed', 'true');
            } else {
                localStorage.setItem('sidebarCollapsed', 'false');
            }
        });

        // Asegurarse de que el sidebar es visible en pantallas grandes y se pliega en móviles por defecto
        function handleResize() {
            if (window.innerWidth <= 768) {
                // En móviles, siempre inicia colapsado, y el botón lo abre/cierra
                if (!layout.classList.contains('sidebar-collapsed')) {
                     layout.classList.add('sidebar-collapsed'); // Colapsa si está expandido
                }
            } else {
                // En escritorio, respeta el localStorage. Si no hay, no lo colapses por defecto.
                const storedState = localStorage.getItem('sidebarCollapsed');
                if (storedState === 'true') {
                    layout.classList.add('sidebar-collapsed');
                } else {
                    layout.classList.remove('sidebar-collapsed');
                }
            }
        }

        // Ejecutar al cargar y en cada cambio de tamaño
        window.addEventListener('resize', handleResize);
        handleResize(); // Ejecutar al inicio
    });
    </script>
    </body>
    </html>
