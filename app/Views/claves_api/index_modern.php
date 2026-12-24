<!-- claves_api/index_modern.php -->
<?php
$campo  = 'w-full rounded-lg border border-gray-300 dark:border-[#3b4754] bg-white dark:bg-[#1c2127] text-gray-900 dark:text-white h-12 px-4 text-base focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none transition-colors';
$rotulo = 'text-[#111418] dark:text-white text-base font-medium leading-normal';
$zona   = new DateTimeZone(\App\Models\TicketModel::ZONA_TAREAS);
$local  = static fn (?string $utc, string $formato) => $utc
    ? (new DateTime($utc, new DateTimeZone('UTC')))->setTimezone($zona)->format($formato)
    : null;
$ahora  = date('Y-m-d H:i:s');
// Lo que se había escrito, si el alta falló. Un campo manipulado puede llegar como lista.
$previo   = static fn (string $c): string => is_string($v = old($c, '', false)) ? $v : '';
$elegidos = array_filter((array) old('escenarios', [], false), 'is_string');
?>
<div class="flex-1 flex flex-col gap-5 px-4 pt-5 pb-32">
    <div>
        <h2 class="text-[#111418] dark:text-white tracking-tight text-[22px] font-bold leading-tight">Claves de API</h2>
        <p class="text-text-secondary text-sm mt-1">Cada aplicación debe tener su propia clave. Lo que haga quedará a nombre del usuario elegido.</p>
    </div>

    <?php if (session('error')): ?>
        <p role="alert" class="rounded-lg border border-red-200 dark:border-red-800 bg-red-100 dark:bg-red-900/30 text-red-700 dark:text-red-300 text-sm font-medium p-4"><?= esc(session('error')) ?></p>
    <?php endif; ?>
    <?php if (session('success')): ?>
        <p role="status" class="rounded-xl bg-green-500/10 border border-green-500/20 text-green-600 text-sm font-medium p-4"><?= esc(session('success')) ?></p>
    <?php endif; ?>

    <?php if ($claveNueva): ?>
        <div class="rounded-xl bg-green-500/10 border border-green-500/20 p-4 flex flex-col gap-3">
            <p class="text-green-600 text-sm font-medium">Clave creada. Cópiala ahora: no se podrá volver a ver.</p>
            <input id="clave-nueva" type="text" readonly value="<?= esc($claveNueva, 'attr') ?>" aria-label="Clave nueva" onclick="this.select()" class="<?= $campo ?> font-mono">
            <button type="button" id="copiar-clave" class="h-12 bg-primary hover:bg-blue-600 text-white font-bold rounded-lg transition-colors">Copiar</button>
        </div>
        <script>
            document.getElementById('copiar-clave').addEventListener('click', async function () {
                const campo = document.getElementById('clave-nueva');
                campo.select();
                try {
                    // Por la VPN se entra sin HTTPS y ahí no existe navigator.clipboard.
                    if (navigator.clipboard) { await navigator.clipboard.writeText(campo.value); }
                    else if (!document.execCommand('copy')) { throw new Error(); }
                    this.textContent = 'Copiada';
                } catch (e) {
                    this.textContent = 'Selecciónala y cópiala a mano';
                }
            });
        </script>
    <?php endif; ?>

    <form action="<?= base_url('claves-api') ?>" method="POST" class="flex flex-col gap-4 rounded-xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-surface-dark p-4">
        <h3 class="text-gray-900 dark:text-white font-bold">Nueva clave</h3>
        <div class="flex flex-col gap-2">
            <label for="nombre" class="<?= $rotulo ?>">Nombre</label>
            <input id="nombre" type="text" name="nombre" maxlength="100" required value="<?= esc($previo('nombre'), 'attr') ?>" placeholder="Para qué aplicación o dispositivo es" class="<?= $campo ?>">
        </div>
        <div class="flex flex-col gap-2">
            <label for="usuario_id" class="<?= $rotulo ?>">Usuario</label>
            <select id="usuario_id" name="usuario_id" required class="<?= $campo ?>">
                <option value="">Seleccione un usuario</option>
                <?php foreach ($usuarios as $usuario): ?>
                    <option value="<?= $usuario['id'] ?>" <?= $previo('usuario_id') === (string) $usuario['id'] ? 'selected' : '' ?>><?= esc($usuario['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <fieldset class="flex flex-col gap-2">
            <legend class="<?= $rotulo ?>">Escenarios a los que da acceso</legend>
            <?php foreach ($escenarios as $escenario): ?>
                <label class="flex items-center gap-3 p-3 rounded-xl border border-gray-200 dark:border-[#3b4754] cursor-pointer">
                    <input type="checkbox" name="escenarios[]" value="<?= $escenario['id'] ?>" <?= in_array($escenario['id'], $elegidos) ? 'checked' : '' ?> class="w-5 h-5 rounded border-gray-300 text-primary focus:ring-primary">
                    <span class="text-sm font-medium text-gray-900 dark:text-white"><?= esc($escenario['nombre']) ?></span>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <div class="flex flex-col gap-2">
            <label for="permiso" class="<?= $rotulo ?>">Permiso</label>
            <select id="permiso" name="permiso" class="<?= $campo ?>">
                <option value="lectura">Solo lectura</option>
                <option value="escritura" <?= $previo('permiso') === 'escritura' ? 'selected' : '' ?>>Lectura y escritura</option>
            </select>
        </div>
        <div class="flex flex-col gap-2">
            <label for="caduca" class="<?= $rotulo ?>">Último día de validez (opcional)</label>
            <input id="caduca" type="date" name="caduca" value="<?= esc($previo('caduca'), 'attr') ?>" class="<?= $campo ?>">
        </div>
        <button type="submit" class="w-full h-12 bg-primary hover:bg-blue-600 text-white font-bold rounded-lg transition-colors">Crear clave</button>
    </form>

    <?php if ($claves): ?>
        <div class="bg-white dark:bg-surface-dark rounded-xl border border-gray-200 dark:border-gray-800 overflow-x-auto">
            <table class="w-full text-left text-sm text-gray-600 dark:text-gray-300">
                <thead class="bg-gray-50 dark:bg-gray-800 text-xs uppercase font-medium text-gray-500 dark:text-gray-400">
                    <tr>
                        <th class="px-6 py-3">Clave</th>
                        <th class="px-6 py-3">Usuario</th>
                        <th class="px-6 py-3">Escenarios</th>
                        <th class="px-6 py-3">Permiso</th>
                        <th class="px-6 py-3">Último uso</th>
                        <th class="px-6 py-3">Estado</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-gray-800">
                    <?php foreach ($claves as $clave): ?>
                        <tr>
                            <td class="px-6 py-4">
                                <span class="font-medium text-gray-900 dark:text-white"><?= esc($clave['nombre']) ?></span><br>
                                <span class="font-mono text-xs"><?= esc($clave['prefijo']) ?>…</span>
                            </td>
                            <td class="px-6 py-4"><?= esc($clave['usuario_nombre']) ?></td>
                            <td class="px-6 py-4"><?= esc($clave['escenarios'] ?? 'Ninguno') ?></td>
                            <td class="px-6 py-4"><?= $clave['solo_lectura'] ? 'Solo lectura' : 'Lectura y escritura' ?></td>
                            <td class="px-6 py-4"><?= $local($clave['ultimo_uso_at'], 'd/m/Y H:i') ?? 'Nunca' ?></td>
                            <td class="px-6 py-4">
                                <?php if ($clave['anulada_at']): ?>
                                    Anulada el <?= $local($clave['anulada_at'], 'd/m/Y') ?>
                                <?php elseif ($clave['caduca_at'] && $clave['caduca_at'] <= $ahora): ?>
                                    Caducada
                                <?php else: ?>
                                    <?= $clave['caduca_at'] ? 'Hasta el ' . (new DateTime($clave['caduca_at'], new DateTimeZone('UTC')))->modify('-1 second')->setTimezone($zona)->format('d/m/Y') : 'Sin caducidad' ?>
                                    <form action="<?= base_url('claves-api/anular/' . $clave['id']) ?>" method="POST" onsubmit="return confirm('La aplicación que use esta clave dejará de funcionar. ¿Anularla?');">
                                        <button type="submit" class="text-red-600 font-medium">Anular</button>
                                    </form>
                                <?php endif; ?>
                                <form action="<?= base_url('claves-api/eliminar/' . $clave['id']) ?>" method="POST" onsubmit="return confirm('Se borrará del listado y dejará de dar acceso. No se puede deshacer. ¿Eliminarla?');">
                                    <button type="submit" class="text-red-600 font-medium">Eliminar</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
