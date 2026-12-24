<!-- reportes/dosier.php -->
<?php
/**
 * Dosier del dispositivo: el documento de entrega.
 *
 * Mismo criterio que el resto de informes —una sola pantalla que se consulta y
 * se imprime— pero aquí el destino natural es el papel: portada, índice,
 * balance, y después el detalle de cada incidencia con su ficha y su historial
 * entero.
 *
 * Sobre la maquetación de impresión: la portada y cada sección arrancan en
 * página nueva y llevan su propia cabecera, de modo que el documento se puede
 * separar por partes sin que ninguna quede huérfana. No se usa una cabecera
 * fija repetida en todas las páginas porque en impresión hay que reservarle
 * sitio a mano en el margen y, si la cuenta no sale exacta, pisa el texto.
 *
 * Los tiempos de resolución son los que calcula TicketModel::dosierDeIncidencias,
 * con la salvedad que allí se explica: la fecha de cierre es la del último
 * movimiento, porque no hay columna que la guarde.
 */
$fmt      = static fn (?string $f) => $f ? date('d/m/Y H:i', strtotime($f)) : '—';
$fmtCorto = static fn (?string $f) => $f ? date('d/m/y H:i', strtotime($f)) : '—';

/** Minutos a texto legible: 45 min, 3 h 20 min, 2 d 4 h. */
$duracion = static function (?int $minutos): string {
    if ($minutos === null) {
        return '—';
    }

    if ($minutos < 60) {
        return $minutos . ' min';
    }

    $horas = intdiv($minutos, 60);

    if ($horas < 24) {
        return $horas . ' h ' . ($minutos % 60) . ' min';
    }

    return intdiv($horas, 24) . ' d ' . ($horas % 24) . ' h';
};

/** Los adjuntos se guardan como JSON en la columna `media`. */
$listaAdjuntos = static function ($media): array {
    if (is_array($media)) {
        return $media;
    }

    if (empty($media)) {
        return [];
    }

    $items = json_decode($media, true);

    return is_array($items) ? $items : [];
};

$esImagen = static fn (array $item) => ($item['type'] ?? '') === 'image';

$totalIncidencias = count($incidencias);
$nombreDispositivo = $escenarios ? implode(' · ', $escenarios) : etiqueta('app');

$periodo = $desde || $hasta
    ? ($desde ? date('d/m/Y', strtotime($desde)) : 'inicio') . ' — ' . ($hasta ? date('d/m/Y', strtotime($hasta)) : 'hoy')
    : 'Todo el histórico';

$rotuloGrupo  = etiqueta('cliente');
$rotuloGrupos = etiqueta('clientes');

/** Cabecera breve que se repite al principio de cada sección impresa. */
$cabeceraSeccion = static function (string $titulo) use ($nombreDispositivo): void { ?>
    <div class="hidden print:flex items-baseline gap-3 border-b border-black pb-1 mb-3 text-[10px]">
        <span class="font-bold"><?= esc(etiqueta('app')) ?></span>
        <span><?= esc($nombreDispositivo) ?></span>
        <span class="ml-auto"><?= esc($titulo) ?></span>
    </div>
<?php };
?>

<div class="dosier flex flex-col gap-5 pb-10">

    <!-- Controles: no salen en papel -->
    <form method="get" action="<?= base_url('reportes/dosier') ?>" class="print:hidden flex flex-wrap items-end gap-3 bg-surface-light dark:bg-surface-dark rounded-xl border border-[#e5e7eb] dark:border-transparent p-4">
        <a href="<?= base_url('reportes') ?>" class="h-10 px-4 rounded-lg border border-[#e5e7eb] dark:border-[#2c3b4a] text-sm font-medium flex items-center gap-2 hover:bg-gray-100 dark:hover:bg-[#2c3b4a] transition-colors">
            <span class="material-symbols-outlined text-[18px]">arrow_back</span>
            Informe resumen
        </a>
        <div class="flex flex-col gap-1">
            <label class="text-xs font-medium text-text-secondary">Desde</label>
            <input type="date" name="desde" value="<?= esc($desde ?? '') ?>" class="form-input h-10 rounded-lg border border-gray-300 dark:border-[#3b4754] bg-white dark:bg-[#1c2127] px-3 text-sm">
        </div>
        <div class="flex flex-col gap-1">
            <label class="text-xs font-medium text-text-secondary">Hasta</label>
            <input type="date" name="hasta" value="<?= esc($hasta ?? '') ?>" class="form-input h-10 rounded-lg border border-gray-300 dark:border-[#3b4754] bg-white dark:bg-[#1c2127] px-3 text-sm">
        </div>
        <!-- El historial es lo que multiplica las páginas del documento.
             El campo oculto va delante de la casilla a propósito: una casilla
             sin marcar no se envía, así que sin él el parámetro desaparecería
             de la URL y el dosier volvería a salir siempre con historial. Al
             marcarla se envían los dos y PHP se queda con el último, el 1. -->
        <input type="hidden" name="historial" value="0">
        <label class="flex items-center gap-2 h-10 text-sm text-text-secondary cursor-pointer">
            <input type="checkbox" name="historial" value="1" <?= $conHistorial ? 'checked' : '' ?> class="h-4 w-4 rounded border-gray-300 text-primary">
            Incluir historial de movimientos
        </label>
        <button type="submit" class="h-10 px-4 rounded-lg bg-primary text-white text-sm font-semibold hover:bg-primary/90 transition-colors">
            Aplicar
        </button>
        <button type="button" onclick="window.print()" class="h-10 px-4 ml-auto rounded-lg bg-primary text-white text-sm font-semibold flex items-center gap-2 hover:bg-primary/90 transition-colors">
            <span class="material-symbols-outlined text-[18px]">print</span>
            Imprimir el dosier
        </button>
    </form>

    <!-- PORTADA -->
    <section class="portada rounded-xl border border-[#e5e7eb] dark:border-transparent bg-surface-light dark:bg-surface-dark p-6">
        <div class="flex flex-col gap-6">
            <div class="flex items-center gap-5">
                <?php if (etiqueta('logo')): ?>
                    <span class="logo-pantalla"><?= marca('h-16 w-auto') ?></span>
                    <span class="logo-papel"><?= marca('h-24 w-auto', '', true) ?></span>
                <?php endif; ?>
                <div>
                    <p class="text-sm uppercase tracking-widest text-text-secondary"><?= esc(etiqueta('app')) ?></p>
                    <h1 class="titulo-dosier text-3xl font-bold text-[#111418] dark:text-white print:text-black">Dosier del dispositivo</h1>
                </div>
            </div>

            <div class="border-t border-b border-[#e5e7eb] dark:border-[#2c3b4a] print:border-black py-4">
                <h2 class="titulo-dispositivo text-2xl font-bold text-[#111418] dark:text-white print:text-black"><?= esc($nombreDispositivo) ?></h2>
                <p class="text-text-secondary mt-1">Relación completa de incidencias registradas y de su atención</p>
            </div>

            <dl class="grid grid-cols-2 lg:grid-cols-4 gap-4 text-sm">
                <?php
                $portada = [
                    'Periodo'            => $periodo,
                    'Incidencias'        => (string) $general['total'],
                    'Cerradas'           => $general['cerradas'] . ' de ' . $general['total'],
                    'Tiempo medio'       => $duracion($general['minutos_medios']),
                    $rotuloGrupos        => (string) count($porGrupo),
                    'Actuaciones'        => (string) $balance['movimientos'],
                    'Primera incidencia' => $fmt($balance['primera']),
                    'Última incidencia'  => $fmt($balance['ultima']),
                ];
                foreach ($portada as $rotulo => $valor): ?>
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-text-secondary"><?= esc($rotulo) ?></dt>
                        <dd class="font-semibold text-[#111418] dark:text-white print:text-black"><?= esc($valor) ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>

            <p class="text-xs text-text-secondary mt-auto">
                Documento generado el <?= date('d/m/Y \a \l\a\s H:i') ?>
                <?php if (session()->get('nombre')): ?>
                    por <?= esc(session()->get('nombre')) ?>
                <?php endif; ?>.
                <br>
                Los datos proceden del registro de incidencias del dispositivo. La fecha de cierre de
                una incidencia es la de su último movimiento registrado.
            </p>
        </div>
    </section>

    <?php if ($totalIncidencias === 0): ?>
        <div class="rounded-xl border border-dashed border-[#e5e7eb] dark:border-[#2c3b4a] p-10 text-center">
            <p class="text-text-secondary">No hay incidencias registradas en el periodo seleccionado.</p>
        </div>
    <?php else: ?>

    <!-- ÍNDICE -->
    <section class="seccion-nueva rounded-xl border border-[#e5e7eb] dark:border-transparent bg-surface-light dark:bg-surface-dark p-5 print:border-black">
        <?php $cabeceraSeccion('Índice'); ?>
        <h2 class="text-lg font-bold text-[#111418] dark:text-white print:text-black mb-3">Índice</h2>
        <ol class="indice text-sm space-y-1">
            <li><a href="#balance" class="hover:underline">Balance del dispositivo</a></li>
            <li><a href="#reparto" class="hover:underline">Reparto por <?= esc(strtolower($rotuloGrupo)) ?></a></li>
            <li><a href="#tipologias" class="hover:underline">Desglose por tipología</a></li>
            <li><a href="#personal" class="hover:underline">Personal que intervino</a></li>
            <li><a href="#relacion" class="hover:underline">Relación de incidencias</a></li>
            <li>
                <a href="#detalle" class="hover:underline">Detalle de cada incidencia</a>
                <ol class="indice-grupos mt-1 space-y-1 text-text-secondary">
                    <?php foreach ($grupos as $clienteId => $grupo): ?>
                        <li>
                            <a href="#grupo-<?= (int) $clienteId ?>" class="hover:underline"><?= esc($grupo['nombre']) ?></a>
                            — <?= (int) $grupo['total'] ?> <?= $grupo['total'] === 1 ? 'incidencia' : 'incidencias' ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
            </li>
        </ol>
    </section>

    <!-- 1. BALANCE -->
    <section id="balance" class="seccion-nueva flex flex-col gap-3">
        <?php $cabeceraSeccion('1. Balance del dispositivo'); ?>
        <h2 class="text-lg font-bold text-[#111418] dark:text-white print:text-black">1. Balance del dispositivo</h2>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <?php
            $tarjetas = [
                ['Incidencias', (string) $general['total'], 'summarize'],
                ['Cerradas', (string) $general['cerradas'], 'task_alt'],
                ['Abiertas', (string) $general['abiertas'], 'pending'],
                ['Tiempo medio de resolución', $duracion($general['minutos_medios']), 'schedule'],
                ['Tiempo medio hasta la primera actuación', $duracion($balance['minutos_primera_media']), 'bolt'],
                ['Actuaciones registradas', (string) $balance['movimientos'], 'forum'],
                ['Adjuntos', (string) $balance['adjuntos'], 'attach_file'],
                [$rotuloGrupos . ' con actividad', count($grupos) . ' de ' . count($porGrupo), 'groups'],
            ];
            foreach ($tarjetas as [$rotulo, $valor, $icono]): ?>
                <div class="rounded-xl border border-[#e5e7eb] dark:border-transparent bg-surface-light dark:bg-surface-dark p-4 print:border-black">
                    <div class="flex items-center gap-2 text-text-secondary mb-1">
                        <span class="material-symbols-outlined text-[18px] print:hidden"><?= $icono ?></span>
                        <span class="text-xs font-medium uppercase tracking-wide"><?= esc($rotulo) ?></span>
                    </div>
                    <p class="text-2xl font-bold text-[#111418] dark:text-white print:text-black"><?= esc($valor) ?></p>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-3 print:grid-cols-2">
            <?php
            $repartos = [
                ['Situación de las incidencias', $balance['porEstado']],
                ['Prioridad asignada', $balance['porPrioridad']],
            ];
            foreach ($repartos as [$titulo, $filas]): ?>
                <div class="rounded-xl border border-[#e5e7eb] dark:border-transparent bg-surface-light dark:bg-surface-dark overflow-hidden print:border-black">
                    <h3 class="px-4 py-3 text-sm font-bold text-[#111418] dark:text-white border-b border-[#e5e7eb] dark:border-[#2c3b4a] print:text-black"><?= esc($titulo) ?></h3>
                    <table class="w-full text-sm">
                        <tbody>
                            <?php foreach ($filas as $nombre => $cuantas): ?>
                                <tr class="border-b border-[#e5e7eb] dark:border-[#2c3b4a] last:border-0">
                                    <td class="px-4 py-2"><?= esc($nombre) ?></td>
                                    <td class="px-4 py-2 text-right font-semibold w-16"><?= (int) $cuantas ?></td>
                                    <td class="px-4 py-2 text-right w-16 text-text-secondary"><?= $totalIncidencias ? round($cuantas / $totalIncidencias * 100) : 0 ?>%</td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- 2. REPARTO POR GRUPO -->
    <section id="reparto" class="seccion-nueva flex flex-col gap-3">
        <?php $cabeceraSeccion('2. Reparto por ' . strtolower($rotuloGrupo)); ?>
        <h2 class="text-lg font-bold text-[#111418] dark:text-white print:text-black">2. Reparto por <?= esc(strtolower($rotuloGrupo)) ?></h2>

        <div class="rounded-xl border border-[#e5e7eb] dark:border-transparent bg-surface-light dark:bg-surface-dark overflow-hidden print:border-black">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-text-secondary border-b border-[#e5e7eb] dark:border-[#2c3b4a]">
                            <th class="px-4 py-2 font-medium"><?= esc($rotuloGrupo) ?></th>
                            <th class="px-4 py-2 font-medium text-right">Total</th>
                            <th class="px-4 py-2 font-medium text-right">Abiertas</th>
                            <th class="px-4 py-2 font-medium text-right">Cerradas</th>
                            <th class="px-4 py-2 font-medium text-right">% del total</th>
                            <th class="px-4 py-2 font-medium text-right">Tiempo medio</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($porGrupo as $fila): ?>
                            <?php $detalle = $grupos[(int) $fila['cliente_id']] ?? null; ?>
                            <tr class="border-b border-[#e5e7eb] dark:border-[#2c3b4a] last:border-0">
                                <td class="px-4 py-2 font-medium text-[#111418] dark:text-white print:text-black"><?= esc($fila['grupo']) ?></td>
                                <td class="px-4 py-2 text-right font-semibold"><?= (int) $fila['total'] ?></td>
                                <td class="px-4 py-2 text-right"><?= (int) $fila['abiertas'] ?></td>
                                <td class="px-4 py-2 text-right"><?= (int) $fila['cerradas'] ?></td>
                                <td class="px-4 py-2 text-right text-text-secondary"><?= $totalIncidencias ? round($fila['total'] / $totalIncidencias * 100) : 0 ?>%</td>
                                <td class="px-4 py-2 text-right text-text-secondary"><?= esc($duracion($detalle['minutos_medios'] ?? null)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($sinIncidencias): ?>
            <p class="text-sm text-text-secondary print:text-black">
                Sin incidencias registradas en el periodo:
                <span class="font-medium"><?= esc(implode(', ', $sinIncidencias)) ?></span>.
            </p>
        <?php endif; ?>

        <?= view('reportes/_graficas', ['porGrupo' => $porGrupo, 'evolucion' => $evolucion]) ?>
    </section>

    <!-- 3. TIPOLOGÍAS -->
    <section id="tipologias" class="seccion-nueva flex flex-col gap-3">
        <?php $cabeceraSeccion('3. Desglose por tipología'); ?>
        <h2 class="text-lg font-bold text-[#111418] dark:text-white print:text-black">3. Desglose por tipología</h2>

        <div class="rounded-xl border border-[#e5e7eb] dark:border-transparent bg-surface-light dark:bg-surface-dark overflow-hidden print:border-black">
            <table class="w-full text-sm">
                <tbody>
                    <?php foreach ($porTipologia as $nombreGrupo => $tipologias): ?>
                        <tr class="bg-gray-50 dark:bg-[#2c3b4a]/40 print:bg-transparent">
                            <td colspan="4" class="px-4 py-2 font-bold text-[#111418] dark:text-white print:text-black border-y border-[#e5e7eb] dark:border-[#2c3b4a]">
                                <?= esc($nombreGrupo) ?>
                            </td>
                        </tr>
                        <?php foreach ($tipologias as $fila): ?>
                            <tr class="border-b border-[#e5e7eb] dark:border-[#2c3b4a]">
                                <td class="px-4 py-2 pl-8"><?= esc($fila['tipologia'] ?? 'Sin tipología') ?></td>
                                <td class="px-4 py-2 text-right font-semibold w-20"><?= (int) $fila['total'] ?></td>
                                <td class="px-4 py-2 text-right w-24 text-text-secondary"><?= (int) $fila['abiertas'] ?> ab.</td>
                                <td class="px-4 py-2 text-right w-24 text-text-secondary"><?= (int) $fila['cerradas'] ?> cerr.</td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- 4. PERSONAL -->
    <section id="personal" class="seccion-nueva flex flex-col gap-3">
        <?php $cabeceraSeccion('4. Personal que intervino'); ?>
        <h2 class="text-lg font-bold text-[#111418] dark:text-white print:text-black">4. Personal que intervino</h2>
        <p class="text-sm text-text-secondary print:text-black">
            Cada actuación es una incidencia registrada o un apunte escrito en el historial de una de ellas.
        </p>

        <div class="rounded-xl border border-[#e5e7eb] dark:border-transparent bg-surface-light dark:bg-surface-dark overflow-hidden print:border-black">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-text-secondary border-b border-[#e5e7eb] dark:border-[#2c3b4a]">
                        <th class="px-4 py-2 font-medium">Puesto o usuario</th>
                        <th class="px-4 py-2 font-medium text-right">Actuaciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($balance['participantes'] as $nombre => $cuantas): ?>
                        <tr class="border-b border-[#e5e7eb] dark:border-[#2c3b4a] last:border-0">
                            <td class="px-4 py-2"><?= esc($nombre) ?></td>
                            <td class="px-4 py-2 text-right font-semibold w-28"><?= (int) $cuantas ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- 5. RELACIÓN DE INCIDENCIAS -->
    <section id="relacion" class="seccion-nueva flex flex-col gap-3">
        <?php $cabeceraSeccion('5. Relación de incidencias'); ?>
        <h2 class="text-lg font-bold text-[#111418] dark:text-white print:text-black">5. Relación de incidencias</h2>
        <p class="text-sm text-text-secondary print:text-black">
            Las <?= $totalIncidencias ?> incidencias del periodo, por orden de registro.
        </p>

        <div class="rounded-xl border border-[#e5e7eb] dark:border-transparent bg-surface-light dark:bg-surface-dark overflow-hidden print:border-black">
            <div class="overflow-x-auto">
                <table class="tabla-relacion w-full text-xs">
                    <thead>
                        <tr class="text-left text-text-secondary border-b border-[#e5e7eb] dark:border-[#2c3b4a]">
                            <th class="px-2 py-2 font-medium">N.º</th>
                            <th class="px-2 py-2 font-medium">Registrada</th>
                            <th class="px-2 py-2 font-medium"><?= esc($rotuloGrupo) ?></th>
                            <th class="px-2 py-2 font-medium">Tipología</th>
                            <th class="px-2 py-2 font-medium">Prioridad</th>
                            <th class="px-2 py-2 font-medium">Estado</th>
                            <th class="px-2 py-2 font-medium">Responsable</th>
                            <th class="px-2 py-2 font-medium text-right">Resolución</th>
                            <th class="px-2 py-2 font-medium text-right">Mov.</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($incidencias as $fila): ?>
                            <tr class="border-b border-[#e5e7eb] dark:border-[#2c3b4a] last:border-0">
                                <td class="px-2 py-1 font-bold text-[#111418] dark:text-white print:text-black"><?= (int) $fila['id'] ?></td>
                                <td class="px-2 py-1 whitespace-nowrap"><?= esc($fmtCorto($fila['fecha_creacion'])) ?></td>
                                <td class="px-2 py-1"><?= esc($fila['grupo'] ?? '—') ?></td>
                                <td class="px-2 py-1"><?= esc($fila['tipologia'] ?: 'Sin tipología') ?></td>
                                <td class="px-2 py-1"><?= esc($fila['prioridad_nombre'] ?: '—') ?></td>
                                <td class="px-2 py-1"><?= esc($fila['estado_nombre'] ?: '—') ?></td>
                                <td class="px-2 py-1"><?= esc($fila['responsable_nombre'] ?: 'Sin asignar') ?></td>
                                <td class="px-2 py-1 text-right whitespace-nowrap"><?= esc($duracion($fila['minutos_resolucion'])) ?></td>
                                <td class="px-2 py-1 text-right"><?= (int) $fila['movimientos_total'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <!-- 6. DETALLE -->
    <div id="detalle">
        <?php foreach ($grupos as $clienteId => $grupo): ?>
            <section id="grupo-<?= (int) $clienteId ?>" class="seccion-nueva flex flex-col gap-3 mb-5">
                <?php $cabeceraSeccion('6. Detalle — ' . $grupo['nombre']); ?>

                <!-- Portadilla del grupo -->
                <div class="rounded-xl border border-[#e5e7eb] dark:border-transparent bg-surface-light dark:bg-surface-dark p-5 print:border-black evitar-corte">
                    <p class="text-xs uppercase tracking-wide text-text-secondary"><?= esc($rotuloGrupo) ?></p>
                    <h2 class="text-xl font-bold text-[#111418] dark:text-white print:text-black"><?= esc($grupo['nombre']) ?></h2>

                    <dl class="grid grid-cols-2 lg:grid-cols-4 gap-4 mt-4 text-sm">
                        <?php
                        $cifrasGrupo = [
                            'Incidencias'  => (string) $grupo['total'],
                            'Cerradas'     => (string) $grupo['cerradas'],
                            'Abiertas'     => (string) $grupo['abiertas'],
                            'Tiempo medio' => $duracion($grupo['minutos_medios']),
                        ];
                        foreach ($cifrasGrupo as $rotulo => $valor): ?>
                            <div>
                                <dt class="text-xs uppercase tracking-wide text-text-secondary"><?= esc($rotulo) ?></dt>
                                <dd class="font-semibold text-[#111418] dark:text-white print:text-black"><?= esc($valor) ?></dd>
                            </div>
                        <?php endforeach; ?>
                    </dl>

                    <?php if ($grupo['tipologias']): ?>
                        <p class="mt-4 text-sm text-text-secondary print:text-black">
                            Tipologías más repetidas:
                            <?php
                            $masRepetidas = array_slice($grupo['tipologias'], 0, 3, true);
                            $textos = [];
                            foreach ($masRepetidas as $tipologia => $cuantas) {
                                $textos[] = $tipologia . ' (' . $cuantas . ')';
                            }
                            ?>
                            <span class="font-medium"><?= esc(implode('; ', $textos)) ?></span>.
                        </p>
                    <?php endif; ?>
                </div>

                <?php foreach ($grupo['incidencias'] as $incidencia): ?>
                    <?php $historial = $movimientos[(int) $incidencia['id']] ?? []; ?>
                    <article class="rounded-xl border border-[#e5e7eb] dark:border-transparent bg-surface-light dark:bg-surface-dark print:border-black">

                        <!-- Encabezado de la ficha -->
                        <div class="px-5 py-3 border-b border-[#e5e7eb] dark:border-[#2c3b4a] print:border-black flex flex-wrap items-baseline gap-x-3 gap-y-1 evitar-corte">
                            <h3 class="text-base font-bold text-[#111418] dark:text-white print:text-black">
                                Incidencia n.º <?= (int) $incidencia['id'] ?>
                            </h3>
                            <span class="text-sm text-text-secondary print:text-black"><?= esc($incidencia['tipologia'] ?: 'Sin tipología') ?></span>
                            <span class="ml-auto text-xs px-2 py-0.5 rounded-full bg-gray-100 dark:bg-[#2c3b4a] text-text-secondary print:border print:border-gray-400 print:bg-transparent print:text-black">
                                <?= esc($incidencia['estado_nombre'] ?: 'Sin estado') ?>
                            </span>
                            <span class="text-xs px-2 py-0.5 rounded-full bg-gray-100 dark:bg-[#2c3b4a] text-text-secondary print:border print:border-gray-400 print:bg-transparent print:text-black">
                                <?= esc($incidencia['prioridad_nombre'] ?: 'Sin prioridad') ?>
                            </span>
                        </div>

                        <div class="cuerpo-ficha p-5 flex flex-col gap-4">
                            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-1 text-sm">
                                <?php
                                $campos = [
                                    $rotuloGrupo              => $incidencia['grupo'] ?: '—',
                                    'Registrada por'          => $incidencia['creador_nombre'] ?: '—',
                                    'Fecha y hora de registro' => $fmt($incidencia['fecha_creacion']),
                                    'Responsable asignado'    => $incidencia['responsable_nombre'] ?: 'Sin asignar',
                                    'Primera actuación'       => $incidencia['fecha_primera_actuacion']
                                        ? $fmt($incidencia['fecha_primera_actuacion']) . ' (' . $duracion($incidencia['minutos_primera_actuacion']) . ')'
                                        : 'Sin actuaciones registradas',
                                    'Cierre'                  => $incidencia['cerrada']
                                        ? $fmt($incidencia['fecha_cierre'])
                                        : 'Sin cerrar',
                                    'Tiempo de resolución'    => $duracion($incidencia['minutos_resolucion']),
                                    'Movimientos'             => (string) (int) $incidencia['movimientos_total'],
                                ];

                                // Solo las incidencias programadas llevan esta fecha; en el
                                // resto la línea sobraría.
                                if (! empty($incidencia['fecha_inicio_publicacion'])) {
                                    $campos['Programada para'] = $fmt($incidencia['fecha_inicio_publicacion']);
                                }

                                foreach ($campos as $rotulo => $valor): ?>
                                    <div class="flex justify-between gap-4 border-b border-dashed border-[#e5e7eb] dark:border-[#2c3b4a] pb-1 print:border-gray-400">
                                        <dt class="text-text-secondary shrink-0"><?= esc($rotulo) ?></dt>
                                        <dd class="font-medium text-[#111418] dark:text-white text-right print:text-black"><?= esc((string) $valor) ?></dd>
                                    </div>
                                <?php endforeach; ?>
                            </dl>

                            <div>
                                <p class="text-text-secondary text-sm mb-1">Descripción inicial</p>
                                <p class="text-sm text-[#111418] dark:text-white whitespace-pre-line print:text-black"><?= esc($incidencia['descripcion'] ?: '—') ?></p>
                            </div>

                            <?php $adjuntosTicket = $listaAdjuntos($incidencia['media'] ?? null); ?>
                            <?php if ($adjuntosTicket): ?>
                                <div>
                                    <p class="text-text-secondary text-sm mb-1">Adjuntos del registro inicial</p>
                                    <ul class="text-sm space-y-1">
                                        <?php foreach ($adjuntosTicket as $item): ?>
                                            <li class="flex items-center gap-2">
                                                <span class="material-symbols-outlined text-[16px] text-text-secondary print:hidden"><?= $esImagen($item) ? 'image' : 'description' ?></span>
                                                <a href="<?= esc(base_url('upload/tickets/' . $item['filename'])) ?>" target="_blank" class="text-primary hover:underline print:text-black"><?= esc(basename($item['filename'])) ?></a>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            <?php endif; ?>

                            <?php if ($conHistorial): ?>
                                <div>
                                    <p class="text-text-secondary text-sm mb-2">
                                        Historial — <?= count($historial) ?> <?= count($historial) === 1 ? 'movimiento' : 'movimientos' ?>
                                    </p>

                                    <?php if (empty($historial)): ?>
                                        <p class="text-sm text-text-secondary">Sin movimientos registrados.</p>
                                    <?php else: ?>
                                        <ol class="border-l border-[#e5e7eb] dark:border-[#2c3b4a] print:border-gray-400 pl-4 space-y-2">
                                            <?php foreach ($historial as $i => $mov): ?>
                                                <li class="evitar-corte">
                                                    <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                                                        <span class="text-xs font-bold text-text-secondary print:text-black"><?= $i + 1 ?>.</span>
                                                        <span class="text-sm font-semibold text-[#111418] dark:text-white print:text-black"><?= esc($mov['usuario_nombre'] ?: 'Sistema') ?></span>
                                                        <span class="text-xs text-text-secondary"><?= esc($fmt($mov['fecha_movimiento'])) ?></span>
                                                        <?php if (! empty($mov['tipo_movimiento'])): ?>
                                                            <span class="text-xs px-2 py-0.5 rounded-full bg-gray-100 dark:bg-[#2c3b4a] text-text-secondary print:border print:border-gray-400 print:bg-transparent"><?= esc($mov['tipo_movimiento']) ?></span>
                                                        <?php endif; ?>
                                                        <?php if (! empty($mov['auto'])): ?>
                                                            <span class="text-xs text-text-secondary italic">automático</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <p class="text-sm text-[#111418] dark:text-white whitespace-pre-line print:text-black"><?= esc($mov['descripcion'] ?? '') ?></p>

                                                    <?php $adjuntosMov = $listaAdjuntos($mov['media'] ?? null); ?>
                                                    <?php if ($adjuntosMov): ?>
                                                        <ul class="mt-1 text-xs space-y-1">
                                                            <?php foreach ($adjuntosMov as $item): ?>
                                                                <li class="flex items-center gap-2">
                                                                    <span class="material-symbols-outlined text-[14px] text-text-secondary print:hidden"><?= $esImagen($item) ? 'image' : 'description' ?></span>
                                                                    <a href="<?= esc(base_url('upload/tickets/' . $item['filename'])) ?>" target="_blank" class="text-primary hover:underline print:text-black"><?= esc(basename($item['filename'])) ?></a>
                                                                </li>
                                                            <?php endforeach; ?>
                                                        </ul>
                                                    <?php endif; ?>
                                                </li>
                                            <?php endforeach; ?>
                                        </ol>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endforeach; ?>
    </div>

    <p class="text-xs text-text-secondary print:text-black border-t border-[#e5e7eb] dark:border-[#2c3b4a] print:border-black pt-3">
        Fin del dosier — <?= esc($nombreDispositivo) ?>. <?= $totalIncidencias ?>
        <?= $totalIncidencias === 1 ? 'incidencia' : 'incidencias' ?>
        y <?= (int) $balance['movimientos'] ?>
        <?= (int) $balance['movimientos'] === 1 ? 'actuación' : 'actuaciones' ?>.
        Generado el <?= date('d/m/Y \a \l\a\s H:i') ?>.
    </p>

    <?php endif; ?>
</div>

<style>
/* Lo que sigue se escribe a mano, y no como clases de Tailwind, por un motivo
   concreto: en esta máquina no hay Node, así que `npm run build` no se puede
   ejecutar y cualquier clase que no esté ya en public/css/tailwind.css
   sencillamente no existiría. Escritas aquí, el dosier se ve bien desde el
   primer momento y sin depender de una compilación. */
.logo-papel { display: none; }
.indice { list-style: decimal inside; }
.indice-grupos { list-style: lower-alpha inside; margin-left: 1.25rem; }

@media print {
    /* El logotipo de papel es la variante clara: el folio es blanco. */
    .logo-pantalla { display: none !important; }
    .logo-papel { display: inline !important; }

    .titulo-dosier { font-size: 2.25rem; line-height: 2.5rem; }
    .titulo-dispositivo { font-size: 1.875rem; line-height: 2.25rem; }

    /* Nueve columnas en un A4 solo caben achicando la letra. */
    .tabla-relacion { font-size: 9px; }

    /* Fuera todo lo que no es el documento: menú lateral, cabecera pegajosa,
       barra inferior y los controles. */
    body > div > div:first-child,
    .sticky,
    .fixed,
    #aviso-novedades { display: none !important; }

    body, .dark body { background: #fff !important; color: #000 !important; }

    /* El contenido ocupa el ancho completo al desaparecer el lateral. El
       armazón de la aplicación también pasa a bloque, por lo mismo que el
       contenedor del dosier: mientras siga siendo flex, los saltos de página
       de dentro no se aplican. */
    body > div { display: block !important; }
    body > div > div:last-child { margin-left: 0 !important; }

    /* Los navegadores ignoran los saltos de página dentro de un contenedor
       flex: el salto se pide sobre el hijo, y un hijo de flex no lo acepta.
       En pantalla el flex con `gap` es lo cómodo; en papel se deshace y la
       separación se rehace con márgenes. */
    .dosier,
    .dosier section,
    .dosier #detalle { display: block !important; }

    .dosier > *,
    .dosier section > * { margin-bottom: 5mm; }

    /* La portada se queda sola en la primera hoja, sin recuadro ni relleno. */
    .portada {
        border: 0 !important;
        padding: 0 !important;
        min-height: 90vh;
        page-break-after: always;
        break-after: page;
    }

    /* Cada sección arranca en hoja nueva: así el dosier se puede separar por
       partes y ninguna queda partida a la mitad. */
    .seccion-nueva {
        page-break-before: always;
        break-before: page;
    }

    /* El cuerpo de la ficha, por lo mismo: con el historial dentro es lo que
       más veces va a tener que partirse entre dos hojas. */
    .cuerpo-ficha { display: block !important; }
    .cuerpo-ficha > * { margin-bottom: 4mm; }

    /* Lo que no debe partirse nunca: el encabezado de una ficha separado de
       sus datos, o un apunte del historial a medias. La ficha entera sí puede
       partirse, porque con el historial completo muchas ocupan más de una
       hoja y forzarla dejaría páginas medio vacías. */
    .evitar-corte {
        page-break-inside: avoid;
        break-inside: avoid;
    }

    table { page-break-inside: auto; }
    tr { page-break-inside: avoid; }
    thead { display: table-header-group; }

    /* Los enlaces del índice y de los adjuntos, en negro y sin subrayar. */
    a { color: #000 !important; text-decoration: none !important; }

    @page { margin: 14mm; }
}
</style>
