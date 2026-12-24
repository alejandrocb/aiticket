<!-- tickets/form_modern.php -->
<div class="flex-1 flex flex-col gap-5 px-4 pt-5 pb-32">
    <div class="flex justify-between items-center">
        <div>
            <h2 class="text-[#111418] dark:text-white tracking-tight text-[22px] font-bold leading-tight">Detalles del Ticket</h2>
            <p class="text-[#9dabb9] text-sm mt-1">Complete la información para registrar una nueva solicitud.</p>
        </div>
        <?php if(isset($ticket)): ?>
        <a href="<?= base_url('tickets/detail/' . $ticket['id']) ?>" class="flex items-center gap-2 bg-surface-light dark:bg-surface-dark text-primary dark:text-white px-4 py-2 rounded-lg border border-[#e5e7eb] dark:border-[#2c3b4a] hover:bg-gray-100 dark:hover:bg-[#2c3b4a] transition-colors text-sm font-medium">
            <span class="material-symbols-outlined text-[18px]">visibility</span>
            Ver Detalle / Añadir Movimiento
        </a>
        <?php endif; ?>
    </div>
    
    <?php
    // Tras un error se recupera lo que se había escrito; si no, lo guardado.
    $valor = static fn (string $campo) => old($campo, $ticket[$campo] ?? '', false);

    $planificado = static function (string $parte, string $extremo) use (&$ticket) {
        $guardada = $ticket['fecha_' . $extremo] ?? null;
        $porDefecto = $guardada ? date($parte === 'fecha' ? 'Y-m-d' : 'H:i', strtotime($guardada)) : '';

        return old("{$parte}_{$extremo}", $porDefecto, false);
    };
    ?>

    <?php if (is_string(session('errors'))): ?>
        <p role="alert" class="rounded-lg border border-red-200 dark:border-red-800 bg-red-100 dark:bg-red-900/30 text-red-700 dark:text-red-300 text-sm font-medium p-4"><?= esc(session('errors')) ?></p>
    <?php endif; ?>

    <form action="<?= isset($ticket) ? base_url('tickets/actualizar/' . $ticket['id']) : base_url('tickets/insertar') ?>" method="POST" enctype="multipart/form-data">
        <div class="flex flex-col gap-4">
            <div class="flex flex-col gap-2">
                <label class="text-[#111418] dark:text-white text-base font-medium leading-normal"><?= etiqueta('cliente') ?></label>
                <div class="relative">
                    <select class="w-full appearance-none rounded-lg border border-gray-300 dark:border-[#3b4754] bg-white dark:bg-[#1c2127] text-[#111418] dark:text-white h-14 px-4 pr-10 text-base font-normal focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none transition-colors" name="cliente_id" required>
                        <option disabled="" selected="" value="">Seleccionar <?= etiqueta('cliente') ?></option>
                        <?php foreach ($clientes as $cliente): ?>
                            <option value="<?= $cliente['id'] ?>" data-responsable="<?= esc($cliente['responsable_defecto_id'] ?? '') ?>" <?= ($valor('cliente_id') == $cliente['id']) ? 'selected' : '' ?>><?= esc($cliente['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-4 text-[#9dabb9]">
                        <span class="material-symbols-outlined">keyboard_arrow_down</span>
                    </div>
                </div>
            </div>

            <div class="flex flex-col gap-2">
                <label class="text-[#111418] dark:text-white text-base font-medium leading-normal">Responsable</label>
                <div class="relative">
                    <select class="w-full appearance-none rounded-lg border border-gray-300 dark:border-[#3b4754] bg-white dark:bg-[#1c2127] text-[#111418] dark:text-white h-14 px-4 pr-10 text-base font-normal focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none transition-colors" name="responsable_id">
                        <option value="">Asignar a...</option>
                        <?php foreach ($usuarios as $usuario): ?>
                             <?php if ($usuario['tipo_usuario_id'] != 3): // Todos menos los usuarios de tipo cliente ?>
                                <option value="<?= $usuario['id'] ?>" <?= ($valor('responsable_id') == $usuario['id']) ? 'selected' : '' ?>><?= esc($usuario['nombre']) ?></option>
                             <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                    <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-4 text-[#9dabb9]">
                        <span class="material-symbols-outlined">person</span>
                    </div>
                </div>
            </div>

            <div class="flex flex-col gap-2">
                <label class="text-[#111418] dark:text-white text-base font-medium leading-normal">Tipo de Ticket</label>
                <div class="relative">
                    <select class="w-full appearance-none rounded-lg border border-gray-300 dark:border-[#3b4754] bg-white dark:bg-[#1c2127] text-[#111418] dark:text-white h-14 px-4 pr-10 text-base font-normal focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none transition-colors" name="tipo_ticket_id" required>
                        <option disabled="" selected="" value="">Seleccione tipo</option>
                         <?php foreach ($tipos as $tipo): ?>
                            <option value="<?= $tipo['id'] ?>" data-cliente="<?= esc($tipo['cliente_id'] ?? '') ?>" <?= ($valor('tipo_ticket_id') == $tipo['id']) ? 'selected' : '' ?>><?= esc($tipo['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-4 text-[#9dabb9]">
                        <span class="material-symbols-outlined">keyboard_arrow_down</span>
                    </div>
                </div>
            </div>
            
             <!-- Escenario is usually tied to Cliente now, but if needed explicitly: -->
             <!-- For now, we assume Escenario is derived from something else or we can list them if passed -->

            <div class="flex flex-col gap-2">
                <label class="text-[#111418] dark:text-white text-base font-medium leading-normal">Prioridad</label>
                <div class="relative">
                    <select class="w-full appearance-none rounded-lg border border-gray-300 dark:border-[#3b4754] bg-white dark:bg-[#1c2127] text-[#111418] dark:text-white h-14 px-4 pr-10 text-base font-normal focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none transition-colors" name="prioridad_ticket_id" required>
                        <?php foreach ($prioridades as $prioridad): ?>
                            <option value="<?= $prioridad['id'] ?>" <?= (($valor('prioridad_ticket_id') ?: 2) == $prioridad['id']) ? 'selected' : '' ?>><?= esc($prioridad['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-4 text-[#9dabb9]">
                        <span class="material-symbols-outlined">keyboard_arrow_down</span>
                    </div>
                </div>
            </div>
            
            <div class="flex flex-col gap-2">
                <label class="text-[#111418] dark:text-white text-base font-medium leading-normal">Estado</label>
                 <div class="relative">
                    <select class="w-full appearance-none rounded-lg border border-gray-300 dark:border-[#3b4754] bg-white dark:bg-[#1c2127] text-[#111418] dark:text-white h-14 px-4 pr-10 text-base font-normal focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none transition-colors" name="estado_ticket_id" required>
                        <?php foreach ($estados as $estado): ?>
                            <option value="<?= $estado['id'] ?>" <?= ($valor('estado_ticket_id') == $estado['id']) ? 'selected' : '' ?>><?= esc($estado['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-4 text-[#9dabb9]">
                        <span class="material-symbols-outlined">keyboard_arrow_down</span>
                    </div>
                </div>
            </div>

            <hr class="border-gray-200 dark:border-[#222a33] my-2"/>

            <div class="flex flex-col gap-2">
                <label class="text-[#111418] dark:text-white text-base font-medium leading-normal">Descripción</label>
                <textarea class="w-full rounded-lg border border-gray-300 dark:border-[#3b4754] bg-white dark:bg-[#1c2127] text-[#111418] dark:text-white min-h-[140px] p-4 text-base font-normal placeholder:text-[#9dabb9] focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none transition-colors resize-none" name="descripcion" placeholder="Por favor describa el problema en detalle, incluyendo pasos para reproducirlo..."><?= esc($valor('descripcion')) ?></textarea>
            </div>

            <div class="flex flex-col gap-2">
                <span class="text-[#111418] dark:text-white text-base font-medium leading-normal">Planificación (opcional)</span>
                <div class="grid grid-cols-2 gap-3 campos-planificacion">
                    <div class="flex flex-col gap-1">
                        <label for="fecha_inicio" class="text-sm font-medium text-text-secondary">Fecha inicio</label>
                        <input type="date" id="fecha_inicio" name="fecha_inicio" value="<?= esc($planificado('fecha', 'inicio')) ?>" class="w-full h-12 rounded-lg border border-gray-300 dark:border-[#3b4754] bg-white dark:bg-[#1c2127] text-[#111418] dark:text-white px-3 focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none transition-colors">
                    </div>
                    <div class="flex flex-col gap-1">
                        <label for="hora_inicio" class="text-sm font-medium text-text-secondary">Hora inicio</label>
                        <input type="time" id="hora_inicio" name="hora_inicio" value="<?= esc($planificado('hora', 'inicio')) ?>" class="w-full h-12 rounded-lg border border-gray-300 dark:border-[#3b4754] bg-white dark:bg-[#1c2127] text-[#111418] dark:text-white px-3 focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none transition-colors">
                    </div>
                    <div class="flex flex-col gap-1">
                        <label for="fecha_fin" class="text-sm font-medium text-text-secondary">Fecha fin</label>
                        <input type="date" id="fecha_fin" name="fecha_fin" value="<?= esc($planificado('fecha', 'fin')) ?>" class="w-full h-12 rounded-lg border border-gray-300 dark:border-[#3b4754] bg-white dark:bg-[#1c2127] text-[#111418] dark:text-white px-3 focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none transition-colors">
                    </div>
                    <div class="flex flex-col gap-1">
                        <label for="hora_fin" class="text-sm font-medium text-text-secondary">Hora fin</label>
                        <input type="time" id="hora_fin" name="hora_fin" value="<?= esc($planificado('hora', 'fin')) ?>" class="w-full h-12 rounded-lg border border-gray-300 dark:border-[#3b4754] bg-white dark:bg-[#1c2127] text-[#111418] dark:text-white px-3 focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none transition-colors">
                    </div>
                </div>
            </div>

            <div class="flex flex-col gap-2">
                <label class="text-[#111418] dark:text-white text-base font-medium leading-normal">Adjuntos</label>
                <div class="flex items-center justify-center w-full">
                    <label for="dropzone-file" class="flex flex-col items-center justify-center w-full h-32 border-2 border-gray-300 border-dashed rounded-lg cursor-pointer bg-gray-50 dark:hover:bg-bray-800 dark:bg-gray-700 hover:bg-gray-100 dark:border-gray-600 dark:hover:border-gray-500 dark:hover:bg-gray-600 transition-colors">
                        <div class="flex flex-col items-center justify-center pt-5 pb-6">
                            <span class="material-symbols-outlined text-gray-500 dark:text-gray-400 text-3xl mb-2">cloud_upload</span>
                            <p class="mb-2 text-sm text-gray-500 dark:text-gray-400"><span class="font-semibold">Haga clic para subir</span> o arrastre y suelte</p>
                            <p class="text-xs text-gray-500 dark:text-gray-400">Imágenes, vídeos o audios (máx. 64 MB)</p>
                        </div>
                        <input id="dropzone-file" name="media[]" type="file" accept="image/*,video/*,audio/*" class="hidden" multiple />
                    </label>
                </div>
                <!-- Preview Container (Optional, basic JS would be needed for preview) -->
                <div id="file-preview" class="flex gap-2 flex-wrap mt-2"></div>
            </div>
        </div>

        <div class="fixed bottom-0 left-0 right-0 p-4 bg-background-light dark:bg-background-dark border-t border-gray-200 dark:border-[#222a33] z-40 md:static md:bg-transparent md:border-none md:p-0 md:mt-4">
            <button id="btn-submit-ticket" type="submit" class="w-full h-12 bg-primary hover:bg-blue-600 text-white font-bold rounded-lg shadow-lg flex items-center justify-center gap-2 transition-colors">
                <span class="material-symbols-outlined text-[20px]">add_circle</span>
                <?= isset($ticket) ? 'Actualizar Ticket' : 'Crear Ticket' ?>
            </button>
        </div>
    </form>
</div>

<script>
// Evitar envíos duplicados del formulario
document.querySelector('form').addEventListener('submit', function() {
    const btn = document.getElementById('btn-submit-ticket');
    btn.disabled = true;
    btn.innerHTML = '<span class="material-symbols-outlined text-[20px] animate-spin">progress_activity</span> <?= isset($ticket) ? "Actualizando..." : "Creando..." ?>';
});

// Planificación: se avisa en el propio campo antes de enviar, para no perder
// los adjuntos elegidos. El servidor vuelve a comprobarlo.
(function () {
    const campo = id => document.getElementById(id);
    const ids = ['fecha_inicio', 'hora_inicio', 'fecha_fin', 'hora_fin'];

    function comprobar() {
        ids.forEach(id => campo(id).setCustomValidity(''));

        ['inicio', 'fin'].forEach(extremo => {
            if (campo('hora_' + extremo).value && !campo('fecha_' + extremo).value) {
                campo('fecha_' + extremo).setCustomValidity('Pon también la fecha de ' + extremo + '.');
            }
        });

        if (campo('fecha_inicio').value && campo('fecha_fin').value) {
            const inicio = campo('fecha_inicio').value + 'T' + (campo('hora_inicio').value || '00:00');
            const fin = campo('fecha_fin').value + 'T' + (campo('hora_fin').value || '23:59');
            if (fin < inicio) {
                campo('fecha_fin').setCustomValidity('El fin no puede ser anterior al inicio.');
            }
        }
    }

    ids.forEach(id => campo(id).addEventListener('input', comprobar));
    comprobar();
})();

let selectedFiles = [];

document.getElementById('dropzone-file').addEventListener('change', function(e) {
    const preview = document.getElementById('file-preview');
    const files = Array.from(this.files);
    
    files.forEach(file => {
        // Evitar duplicados si el usuario selecciona el mismo archivo varias veces
        if (!selectedFiles.some(f => f.name === file.name && f.size === file.size)) {
            selectedFiles.push(file);
        }
    });

    renderPreviews();
    updateInput();
});

function renderPreviews() {
    const preview = document.getElementById('file-preview');
    preview.innerHTML = '';
    
    selectedFiles.forEach((file, index) => {
        const container = document.createElement('div');
        container.className = 'relative group w-20 h-20 rounded-lg overflow-hidden border border-gray-200 dark:border-[#3b4754] bg-gray-100 dark:bg-[#1c2127] shadow-sm';
        
        if (file.type.startsWith('image/')) {
            const img = document.createElement('img');
            img.className = 'w-full h-full object-cover';
            const reader = new FileReader();
            reader.onload = e => img.src = e.target.result;
            reader.readAsDataURL(file);
            container.appendChild(img);
        } else {
            const iconWrap = document.createElement('div');
            iconWrap.className = 'w-full h-full flex flex-col items-center justify-center text-gray-400';
            iconWrap.innerHTML = `
                <span class="material-symbols-outlined text-2xl">description</span>
                <span class="text-[8px] uppercase font-bold mt-1">${file.name.split('.').pop()}</span>
            `;
            container.appendChild(iconWrap);
        }
        
        // Botón Eliminar
        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'absolute top-1 right-1 bg-red-500 text-white rounded-full w-5 h-5 flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity shadow-md hover:bg-red-600';
        removeBtn.innerHTML = '<span class="material-symbols-outlined text-[14px]">close</span>';
        removeBtn.onclick = (e) => {
            e.preventDefault();
            selectedFiles.splice(index, 1);
            renderPreviews();
            updateInput();
        };
        
        container.appendChild(removeBtn);
        preview.appendChild(container);
    });
}

function updateInput() {
    const dt = new DataTransfer();
    selectedFiles.forEach(file => dt.items.add(file));
    document.getElementById('dropzone-file').files = dt.files;
}
</script>

<script>
/**
 * Los tipos de incidencia cuelgan del cliente: cada uno tiene su propio
 * catálogo. Filtramos en el navegador con los datos que ya vienen en el HTML,
 * sin ida y vuelta al servidor, para que el alta sea inmediata.
 *
 * Un tipo con data-cliente vacío es global y aparece siempre.
 */
(function () {
    const selCliente     = document.querySelector('select[name="cliente_id"]');
    const selTipo        = document.querySelector('select[name="tipo_ticket_id"]');
    const selResponsable = document.querySelector('select[name="responsable_id"]');

    if (!selCliente || !selTipo) return;

    // Guardamos las opciones antes de quitar ninguna del DOM.
    const todosLosTipos = Array.from(selTipo.querySelectorAll('option[data-cliente]'));

    function filtrarTipos() {
        const clienteId  = selCliente.value;
        const seleccion  = selTipo.value;

        todosLosTipos.forEach(op => op.remove());

        const visibles = todosLosTipos.filter(op => {
            const duenyo = op.dataset.cliente;
            return duenyo === '' || duenyo === clienteId;
        });

        visibles.forEach(op => selTipo.appendChild(op));

        // Conservamos lo elegido si sigue siendo válido para el nuevo cliente.
        if (visibles.some(op => op.value === seleccion)) {
            selTipo.value = seleccion;
        } else {
            selTipo.selectedIndex = 0;
        }
    }

    function aplicarResponsablePorDefecto() {
        if (!selResponsable) return;

        const opCliente = selCliente.options[selCliente.selectedIndex];
        const porDefecto = opCliente ? opCliente.dataset.responsable : '';
        if (!porDefecto) return;

        // Solo si ese usuario está entre los asignables; si no, lo dejamos como está.
        const existe = Array.from(selResponsable.options).some(o => o.value === porDefecto);
        if (existe) selResponsable.value = porDefecto;
    }

    selCliente.addEventListener('change', function () {
        filtrarTipos();
        aplicarResponsablePorDefecto();
    });

    // Al cargar filtramos, pero no tocamos el responsable: si estamos editando,
    // el ticket ya tiene el suyo y no debe perderlo.
    filtrarTipos();
})();
</script>

<style>
/* Que el calendario y el reloj del navegador se vean en modo oscuro. */
.dark .campos-planificacion input { color-scheme: dark; }
</style>
