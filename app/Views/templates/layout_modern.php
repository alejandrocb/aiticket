<!-- layout_modern.php -->
<!DOCTYPE html>
<html lang="es">
<head>
    <script>
        // Anti-flash script: Aplicar el tema antes de que se renderice la página
        if (localStorage.getItem('theme') === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    </script>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title><?= esc($title ?? 'Panel de Tickets') ?></title>
    
    <!-- PWA Meta Tags -->
    <link rel="manifest" href="<?= base_url('manifest.json') ?>">
    <meta name="theme-color" content="<?= esc(etiqueta('colorTema'), 'attr') ?>">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="<?= esc(etiqueta('app'), 'attr') ?>">
    <?php if (etiqueta('icono')): ?>
        <link rel="apple-touch-icon" href="<?= base_url(etiqueta('icono')) ?>">
    <?php endif; ?>
    
    <link href="https://fonts.googleapis.com" rel="preconnect"/>
    <link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect"/>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;700&amp;display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
    
    <!-- Tailwind CSS Compilado -->
    <link rel="stylesheet" href="<?= base_url('css/tailwind.css?v=' . filemtime(FCPATH . 'css/tailwind.css')) ?>">
    <link rel="stylesheet" href="<?= base_url('css/app.css?v=' . filemtime(FCPATH . 'css/app.css')) ?>">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body class="bg-background-light dark:bg-background-dark text-[#111418] dark:text-white font-display overflow-x-hidden">
<div class="relative flex h-full min-h-screen w-full flex-row">
    <!-- Desktop Sidebar -->
    <div class="hidden md:flex flex-col w-64 fixed h-full bg-surface-light dark:bg-surface-dark border-r border-[#e5e7eb] dark:border-[#283039] z-30">
        <div class="p-4 border-b border-[#e5e7eb] dark:border-[#283039] flex items-center">
            <?= marca('h-10 w-auto', 'text-[#111418] dark:text-white text-2xl font-bold leading-tight tracking-[-0.015em]') ?>
        </div>
        <nav class="flex-1 overflow-y-auto p-4 space-y-2">
            <a href="<?= base_url('dashboard') ?>" class="flex items-center gap-3 w-full px-3 py-2 <?= (uri_string() == 'dashboard' || uri_string() == '/') ? 'bg-primary/10 text-primary' : 'text-text-secondary hover:text-[#111418] dark:hover:text-white hover:bg-gray-100 dark:hover:bg-[#2c3b4a]' ?> rounded-xl transition-colors">
                <span class="material-symbols-outlined">dashboard</span>
                <span class="text-sm font-medium">Panel</span>
            </a>
            <a href="<?= base_url('tickets') ?>" class="flex items-center gap-3 w-full px-3 py-2 <?= (strpos(uri_string(), 'tickets') !== false && strpos(uri_string(), 'tickets/crear') === false) ? 'bg-primary/10 text-primary' : 'text-text-secondary hover:text-[#111418] dark:hover:text-white hover:bg-gray-100 dark:hover:bg-[#2c3b4a]' ?> rounded-xl transition-colors">
                <span class="material-symbols-outlined">confirmation_number</span>
                <span class="text-sm font-medium">Tickets</span>
            </a>
            <a href="<?= base_url('clientes') ?>" class="flex items-center gap-3 w-full px-3 py-2 <?= (strpos(uri_string(), 'clientes') !== false) ? 'bg-primary/10 text-primary' : 'text-text-secondary hover:text-[#111418] dark:hover:text-white hover:bg-gray-100 dark:hover:bg-[#2c3b4a]' ?> rounded-xl transition-colors">
                <span class="material-symbols-outlined">groups</span>
                <span class="text-sm font-medium"><?= etiqueta('clientes') ?></span>
            </a>
            <?php if (session()->get('rol_id') == \App\Filters\AdminFilter::ROL_ADMIN): ?>
            <a href="<?= base_url('usuarios') ?>" class="flex items-center gap-3 w-full px-3 py-2 <?= (strpos(uri_string(), 'usuarios') !== false) ? 'bg-primary/10 text-primary' : 'text-text-secondary hover:text-[#111418] dark:hover:text-white hover:bg-gray-100 dark:hover:bg-[#2c3b4a]' ?> rounded-xl transition-colors">
                <span class="material-symbols-outlined">person</span>
                <span class="text-sm font-medium">Usuarios</span>
            </a>
            <a href="<?= base_url('claves-api') ?>" class="flex items-center gap-3 w-full px-3 py-2 <?= (strpos(uri_string(), 'claves-api') !== false) ? 'bg-primary/10 text-primary' : 'text-text-secondary hover:text-[#111418] dark:hover:text-white hover:bg-gray-100 dark:hover:bg-[#2c3b4a]' ?> rounded-xl transition-colors">
                <span class="material-symbols-outlined">key</span>
                <span class="text-sm font-medium">Claves de API</span>
            </a>
            <?php endif; ?>
            
            <div class="pt-2 pb-1 px-3">
                <p class="text-xs font-semibold text-text-secondary uppercase tracking-wider">Maestros</p>
            </div>
            
            <a href="<?= base_url('tiposticket') ?>" class="flex items-center gap-3 w-full px-3 py-2 <?= (strpos(uri_string(), 'tiposticket') !== false) ? 'bg-primary/10 text-primary' : 'text-text-secondary hover:text-[#111418] dark:hover:text-white hover:bg-gray-100 dark:hover:bg-[#2c3b4a]' ?> rounded-xl transition-colors">
                <span class="material-symbols-outlined">category</span>
                <span class="text-sm font-medium">Tipos de Ticket</span>
            </a>
            <a href="<?= base_url('estadosticket') ?>" class="flex items-center gap-3 w-full px-3 py-2 <?= (strpos(uri_string(), 'estadosticket') !== false) ? 'bg-primary/10 text-primary' : 'text-text-secondary hover:text-[#111418] dark:hover:text-white hover:bg-gray-100 dark:hover:bg-[#2c3b4a]' ?> rounded-xl transition-colors">
                <span class="material-symbols-outlined">flag</span>
                <span class="text-sm font-medium">Estados</span>
            </a>
            <a href="<?= base_url('prioridadesticket') ?>" class="flex items-center gap-3 w-full px-3 py-2 <?= (strpos(uri_string(), 'prioridadesticket') !== false) ? 'bg-primary/10 text-primary' : 'text-text-secondary hover:text-[#111418] dark:hover:text-white hover:bg-gray-100 dark:hover:bg-[#2c3b4a]' ?> rounded-xl transition-colors">
                <span class="material-symbols-outlined">priority_high</span>
                <span class="text-sm font-medium">Prioridades</span>
            </a>
            
            <a href="<?= base_url('reportes') ?>" class="flex items-center gap-3 w-full px-3 py-2 <?= (strpos(uri_string(), 'reportes') !== false) ? 'bg-primary/10 text-primary' : 'text-text-secondary hover:text-[#111418] dark:hover:text-white hover:bg-gray-100 dark:hover:bg-[#2c3b4a]' ?> rounded-xl transition-colors">
                <span class="material-symbols-outlined">bar_chart</span>
                <span class="text-sm font-medium">Reportes</span>
            </a>
        </nav>
    </div>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col md:ml-64 min-w-0 overflow-x-hidden">
        <!-- Top Sticky Header -->
        <div class="sticky top-0 z-20 bg-background-light dark:bg-background-dark/95 backdrop-blur-md border-b border-[#e5e7eb] dark:border-[#283039]">
            <div class="flex items-center p-4 pb-2 justify-between">
                <div class="flex items-center flex-1 md:hidden"><?= marca('h-8 w-auto', 'text-[#111418] dark:text-white text-2xl font-bold leading-tight tracking-[-0.015em]') ?></div>
                <h2 class="text-[#111418] dark:text-white text-2xl font-bold leading-tight tracking-[-0.015em] flex-1 hidden md:block"><?= esc($title ?? 'Dashboard') ?></h2>
                <div class="flex items-center justify-end gap-3">
                    <a href="<?= base_url('tickets/crear') ?>" class="flex items-center justify-center rounded-lg h-10 w-10 bg-primary text-white shadow-lg shadow-primary/30 hover:bg-primary/90 transition-colors">
                        <span class="material-symbols-outlined">add</span>
                    </a>

                    <!-- User Profile Area -->
                    <div class="flex items-center gap-3 ml-1 pl-3 border-l border-slate-200 dark:border-slate-800">
                        <div class="hidden md:flex flex-col items-end">
                            <span class="text-sm font-semibold text-slate-900 dark:text-white leading-none mb-1"><?= esc(session()->get('nombre')) ?></span>
                            <span class="text-[10px] text-slate-500 dark:text-slate-400 font-medium uppercase tracking-wider">Mi Perfil</span>
                        </div>
                        <a href="<?= base_url('profile') ?>" class="relative group h-10 w-10 rounded-full border-2 border-white dark:border-slate-800 shadow-sm group-hover:border-primary transition-all overflow-hidden flex items-center justify-center bg-primary/10 text-primary">
                            <!-- Initials (Underlay) -->
                            <span class="font-bold text-sm"><?= esc(mb_strtoupper(mb_substr(session()->get('nombre') ?? '', 0, 2))) ?></span>
                            
                            <!-- Image (Overlay) -->
                            <?php if (session()->get('imagen')): ?>
                                <div class="absolute inset-0 bg-cover bg-center" style="background-image: url('<?= base_url(session()->get('imagen')) ?>')"></div>
                            <?php endif; ?>
                        </a>
                    </div>

                    <div class="relative" id="notifications-container">
                        <button id="btn-notifications" class="flex items-center justify-center rounded-full h-10 w-10 bg-transparent text-[#111418] dark:text-white hover:bg-black/5 dark:hover:bg-white/10 transition-colors relative">
                            <span class="material-symbols-outlined">notifications</span>
                            <span id="notif-badge" class="absolute top-2 right-2 h-2.5 w-2.5 rounded-full bg-red-500 border border-white dark:border-[#101922] hidden"></span>
                        </button>
                        
                        <!-- Notifications Dropdown -->
                        <div id="notifications-dropdown" class="hidden absolute right-0 mt-2 w-80 bg-white dark:bg-[#1c2630] rounded-xl shadow-xl border border-slate-200 dark:border-slate-700 z-50 overflow-hidden">
                            <div class="p-3 border-b border-slate-100 dark:border-slate-700 flex justify-between items-center">
                                <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Notificaciones</h3>
                                <a href="<?= base_url('notifications/markAllRead') ?>" class="text-xs text-primary hover:underline">Marcar leídas</a>
                            </div>
                            <div id="notifications-list" class="max-h-80 overflow-y-auto">
                                <!-- Loaded via JS -->
                                <div class="p-4 text-center text-slate-500 text-xs">Cargando...</div>
                            </div>
                            <a href="<?= base_url('notifications') ?>" class="block p-2 text-center text-xs font-medium text-primary bg-slate-50 dark:bg-slate-800/50 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors">
                                Ver todas
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Dynamic Sub-header/Filters (Optional, can be passed from view) -->
        </div>

        <!-- Dynamic Content -->
        <div class="flex-1 overflow-y-auto px-4 pb-28 pt-4 space-y-4">
            <?php include(APPPATH . "Views/{$content}.php"); ?>
        </div>

        <!-- Bottom Nav (Mobile Only) -->
        <div class="fixed bottom-0 left-0 right-0 bg-surface-light dark:bg-surface-dark border-t border-[#e5e7eb] dark:border-[#2c3b4a] pb-safe z-30 md:hidden">
            <div class="flex justify-around items-center h-16 pb-2">
                <a href="<?= base_url('dashboard') ?>" class="flex flex-col items-center justify-center w-full h-full gap-1 group">
                    <span class="material-symbols-outlined <?= (uri_string() == 'dashboard' || uri_string() == '/') ? 'text-primary' : 'text-text-secondary group-hover:text-primary' ?> transition-colors">dashboard</span>
                    <span class="text-[10px] font-medium <?= (uri_string() == 'dashboard' || uri_string() == '/') ? 'text-primary' : 'text-text-secondary group-hover:text-primary' ?>">Panel</span>
                </a>
                <a href="<?= base_url('tickets') ?>" class="flex flex-col items-center justify-center w-full h-full gap-1 group">
                    <span class="material-symbols-outlined <?= (strpos(uri_string(), 'tickets') !== false) ? 'text-primary' : 'text-text-secondary group-hover:text-primary' ?> transition-colors">confirmation_number</span>
                    <span class="text-[10px] font-medium <?= (strpos(uri_string(), 'tickets') !== false) ? 'text-primary' : 'text-text-secondary group-hover:text-primary' ?>">Tickets</span>
                </a>
                <a href="<?= base_url('reportes') ?>" class="flex flex-col items-center justify-center w-full h-full gap-1 group">
                    <span class="material-symbols-outlined <?= (strpos(uri_string(), 'reportes') !== false) ? 'text-primary' : 'text-text-secondary group-hover:text-primary' ?> transition-colors">bar_chart</span>
                    <span class="text-[10px] font-medium <?= (strpos(uri_string(), 'reportes') !== false) ? 'text-primary' : 'text-text-secondary group-hover:text-primary' ?>">Reportes</span>
                </a>
            </div>
        </div>
    </div>
</div>
<script>
    // Theme logic refinement
    window.updateThemeIcons = function() {
        const darkIcon = document.getElementById('theme-toggle-dark-icon');
        const lightIcon = document.getElementById('theme-toggle-light-icon');
        if (!darkIcon || !lightIcon) return;
        
        if (document.documentElement.classList.contains('dark')) {
            darkIcon.classList.remove('hidden');
            lightIcon.classList.add('hidden');
        } else {
            darkIcon.classList.add('hidden');
            lightIcon.classList.remove('hidden');
        }
    };

    window.toggleTheme = function(e) {
        if (e) e.preventDefault();
        
        if (document.documentElement.classList.contains('dark')) {
            document.documentElement.classList.remove('dark');
            localStorage.setItem('theme', 'light');
        } else {
            document.documentElement.classList.add('dark');
            localStorage.setItem('theme', 'dark');
        }
        window.updateThemeIcons();
    };

    document.addEventListener('DOMContentLoaded', () => {
        window.updateThemeIcons();

        const btnNotif = document.getElementById('btn-notifications');
        const dropdown = document.getElementById('notifications-dropdown');
        const badge = document.getElementById('notif-badge');
        const list = document.getElementById('notifications-list');
        const container = document.getElementById('notifications-container');

        // Toggle Dropdown
        btnNotif.addEventListener('click', (e) => {
            e.stopPropagation();
            dropdown.classList.toggle('hidden');
        });

        // Close when clicking outside
        document.addEventListener('click', (e) => {
            if (!container.contains(e.target)) {
                dropdown.classList.add('hidden');
            }
        });

        // Los avisos llevan texto escrito por usuarios o por la API: nunca como HTML.
        function escapar(texto) {
            return String(texto ?? '').replace(/[&<>"']/g, c => '&#' + c.charCodeAt(0) + ';');
        }

        // Fetch Notifications
        function loadNotifications() {
            fetch('/notifications/list')
                .then(res => res.json())
                .then(data => {
                    // Update Badge
                    if (data.unread_count > 0) {
                        badge.classList.remove('hidden');
                    } else {
                        badge.classList.add('hidden');
                    }

                    // Build List
                    list.innerHTML = '';
                    if (data.notifications.length === 0) {
                        list.innerHTML = '<div class="p-4 text-center text-slate-500 text-xs">No tienes notificaciones.</div>';
                    } else {
                        data.notifications.forEach(notif => {
                            const isReadClass = notif.is_read == 1 ? 'opacity-60' : 'bg-blue-50/50 dark:bg-blue-900/10';
                            const link = notif.link ? `href="${escapar(notif.link)}"` : '#';
                            
                            // Avatar logic
                            let avatarHtml = '';
                            if (notif.icon) {
                                avatarHtml = `<div class="h-8 w-8 rounded-full bg-slate-100 dark:bg-slate-800 bg-cover bg-center shrink-0 border border-slate-200 dark:border-slate-700" style="background-image: url('<?= base_url() ?>${encodeURI(notif.icon).replace(/['()]/g, escape)}')"></div>`;
                            } else {
                                avatarHtml = `<div class="h-8 w-8 rounded-full bg-primary/10 text-primary flex items-center justify-center text-xs font-bold shrink-0 border border-primary/20">${escapar(notif.title.substring(0,1))}</div>`;
                            }

                            const html = `
                                <a ${link} class="block p-3 border-b border-slate-100 dark:border-slate-800 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors ${isReadClass}" onclick="markAsRead(${notif.id})">
                                    <div class="flex gap-3">
                                        ${avatarHtml}
                                        <div class="flex-1 min-w-0">
                                            <p class="text-sm font-medium text-slate-900 dark:text-white leading-tight mb-1 truncate">${escapar(notif.title)}</p>
                                            <p class="text-xs text-slate-500 dark:text-slate-400 line-clamp-2 leading-tight">${escapar(notif.message)}</p>
                                            <span class="text-[10px] text-slate-400 mt-1 block">${escapar(notif.created_at)}</span>
                                        </div>
                                        <div class="mt-1 h-2 w-2 rounded-full ${notif.is_read == 0 ? 'bg-primary' : 'bg-transparent'} shrink-0"></div>
                                    </div>
                                </a>
                            `;
                            list.innerHTML += html;
                        });
                    }
                })
                .catch(err => console.error('Error loading notifications:', err));
        }

        // Global function to mark read
        window.markAsRead = function(id) {
            fetch('/notifications/markRead/' + id);
            // Don't wait, proceed to link
        };

        // Initial Load and Interval
        loadNotifications();
        setInterval(loadNotifications, 60000); // Check every minute
    });
</script>
    <!-- Push Notifications -->
    <script src="<?= base_url('js/push-handler.js?v=' . filemtime(FCPATH . 'js/push-handler.js')) ?>"></script>
    <script>
        console.log("Aiticket: Cargando scripts de Push...");
        document.addEventListener('DOMContentLoaded', function() {
            console.log("Aiticket: DOM Cargado, inicializando Push...");
            const vapidKey = '<?= env('VAPID_PUBLIC_KEY') ?>';
            
            if (typeof PushHandler !== 'undefined') {
                PushHandler.log('Aiticket: Sistema iniciado.');
                if (vapidKey) {
                    PushHandler.init(vapidKey, '<?= base_url() ?>');
                } else {
                    PushHandler.log('Error: VAPID Key no encontrada.');
                }
            } else {
                // Si estamos en HTTP (no seguro), es normal que el navegador bloquee ciertas funcionalidades
                // No mostramos alerta crítica para no molestar al usuario en entornos de desarrollo/HTTP
                console.warn("Aiticket: PushHandler no está cargado. Esto es normal en entornos HTTP no seguros o si el script fue bloqueado.");
            }
        });
    </script>
</body>
</html>
