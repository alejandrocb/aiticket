<!-- reportes/_graficas.php -->
<?php
/**
 * Las tres gráficas del informe: comparativa por grupo, reparto del total y
 * evolución en el tiempo.
 *
 * Vive aparte porque la usan el informe resumen y el dosier. Una gráfica
 * calculada en dos sitios acaba contando dos historias distintas en cuanto
 * alguien toca uno de los dos.
 *
 * Espera $porGrupo y $evolucion tal como los devuelve TicketModel. Quien la
 * incluye es el que decide si hay datos que pintar.
 */
?>
<div class="grid grid-cols-1 lg:grid-cols-2 gap-3 print:grid-cols-2">
    <div class="rounded-xl border border-[#e5e7eb] dark:border-transparent bg-surface-light dark:bg-surface-dark p-4 print:border-black">
        <h3 class="text-sm font-bold text-[#111418] dark:text-white mb-3 print:text-black">
            Comparativa por <?= esc(strtolower(etiqueta('cliente'))) ?>
        </h3>
        <!-- Altura fija y position:relative. Chart.js redimensiona el
             lienzo al tamaño del contenedor; si este no tiene altura
             propia, crecen el uno al otro indefinidamente. -->
        <div class="grafica-caja relative h-80">
            <canvas id="grafica-grupos"></canvas>
        </div>
    </div>
    <div class="rounded-xl border border-[#e5e7eb] dark:border-transparent bg-surface-light dark:bg-surface-dark p-4 print:border-black">
        <h3 class="text-sm font-bold text-[#111418] dark:text-white mb-3 print:text-black">
            Reparto del total
        </h3>
        <div class="grafica-caja relative h-80">
            <canvas id="grafica-reparto"></canvas>
        </div>
    </div>
</div>

<div class="rounded-xl border border-[#e5e7eb] dark:border-transparent bg-surface-light dark:bg-surface-dark p-4 print:border-black">
    <h3 class="text-sm font-bold text-[#111418] dark:text-white mb-3 print:text-black">
        Evolución por <?= $evolucion['agrupacion'] === 'hora' ? 'hora' : 'día' ?>
    </h3>
    <div class="grafica-caja relative h-64">
        <canvas id="grafica-evolucion"></canvas>
    </div>
</div>

<style>
@media print {
    /* Las gráficas necesitan una altura concreta en papel: el lienzo se
       dimensiona contra su contenedor, y en milímetros no depende del ancho
       de la ventana desde la que se imprima. */
    .grafica-caja {
        height: 62mm !important;
        page-break-inside: avoid;
        break-inside: avoid;
    }

    /* Sin esto el lienzo conserva el tamaño en píxeles con el que se dibujó
       en pantalla y se sale de la caja. */
    .grafica-caja canvas {
        max-width: 100% !important;
        max-height: 100% !important;
    }
}
</style>

<script>
(function () {
    'use strict';

    var grupos = <?= json_encode(array_map(static fn($f) => $f['grupo'], $porGrupo), JSON_HEX_TAG) ?>;
    var totales = <?= json_encode(array_map(static fn($f) => (int) $f['total'], $porGrupo), JSON_HEX_TAG) ?>;
    var abiertas = <?= json_encode(array_map(static fn($f) => (int) $f['abiertas'], $porGrupo), JSON_HEX_TAG) ?>;
    var cerradas = <?= json_encode(array_map(static fn($f) => (int) $f['cerradas'], $porGrupo), JSON_HEX_TAG) ?>;
    var momentos = <?= json_encode(array_map(static fn($f) => $f['momento'], $evolucion['filas']), JSON_HEX_TAG) ?>;
    var conteos = <?= json_encode(array_map(static fn($f) => (int) $f['total'], $evolucion['filas']), JSON_HEX_TAG) ?>;

    var AZUL = '#137fec';
    var VERDE = '#16a34a';

    /**
     * Paleta del anillo: familias de color intercaladas y luminosidad
     * alternada entre oscuro y claro.
     *
     * Las dos cosas a la vez, y por motivos distintos. El tono cambia en cada
     * porción para que en pantalla se distingan aunque solo haya tres o cuatro
     * grupos con incidencias: agrupadas por familia, los primeros salían todos
     * azules. Y la luminosidad se alterna porque el informe se imprime, muchas
     * veces en blanco y negro, donde el tono desaparece y solo queda el brillo:
     * colores distintos pero de luminosidad parecida acaban siendo el mismo
     * gris.
     */
    var PALETA = [
        '#0b3d69', // azul oscuro
        '#f59e0b', // ámbar
        '#7f1d1d', // granate
        '#93c9fa', // azul claro
        '#0f766e', // verde azulado
        '#f7b8ad', // rosa claro
        '#6b21a8', // morado
        '#86efac', // verde claro
        '#713f12', // marrón
        '#a5b4fc', // lavanda
        '#137fec'  // azul medio
    ];

    var graficas = [];

    // Comparativa: abiertas y cerradas apiladas, para ver de un vistazo cuánto
    // registró cada grupo y cuánto queda por resolver. Los grupos sin
    // incidencias aparecen igualmente, con la barra a cero.
    graficas.push(new Chart(document.getElementById('grafica-grupos'), {
        type: 'bar',
        data: {
            labels: grupos,
            datasets: [
                { label: 'Abiertas', data: abiertas, backgroundColor: AZUL },
                { label: 'Cerradas', data: cerradas, backgroundColor: VERDE }
            ]
        },
        options: {
            indexAxis: 'y',
            plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } } },
            scales: {
                x: { stacked: true, beginAtZero: true, ticks: { precision: 0 } },
                y: { stacked: true, ticks: { font: { size: 10 } } }
            },
            responsive: true,
            maintainAspectRatio: false,
            animation: false
        }
    }));

    // Reparto del total. Se excluyen los grupos a cero: una porción vacía no
    // se ve y solo ensucia la leyenda.
    var repartoEtiquetas = [], repartoDatos = [], repartoColores = [];
    grupos.forEach(function (nombre, i) {
        if (totales[i] > 0) {
            repartoColores.push(PALETA[repartoEtiquetas.length % PALETA.length]);
            repartoEtiquetas.push(nombre);
            repartoDatos.push(totales[i]);
        }
    });

    graficas.push(new Chart(document.getElementById('grafica-reparto'), {
        type: 'doughnut',
        data: {
            labels: repartoEtiquetas,
            datasets: [{ data: repartoDatos, backgroundColor: repartoColores, borderColor: '#fff', borderWidth: 1 }]
        },
        options: {
            plugins: {
                legend: { position: 'right', labels: { boxWidth: 12, font: { size: 10 } } },
                tooltip: {
                    callbacks: {
                        label: function (ctx) {
                            var suma = ctx.dataset.data.reduce(function (a, b) { return a + b; }, 0);
                            var pct = suma ? Math.round(ctx.parsed / suma * 100) : 0;
                            return ctx.label + ': ' + ctx.parsed + ' (' + pct + '%)';
                        }
                    }
                }
            },
            responsive: true,
            maintainAspectRatio: false,
            animation: false
        }
    }));

    graficas.push(new Chart(document.getElementById('grafica-evolucion'), {
        type: 'line',
        data: {
            labels: momentos,
            datasets: [{ data: conteos, borderColor: AZUL, backgroundColor: 'rgba(19,127,236,.15)', fill: true, tension: .3 }]
        },
        options: {
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
            responsive: true,
            maintainAspectRatio: false,
            animation: false
        }
    }));

    /**
     * Redibujado al entrar y salir de impresión.
     *
     * Al imprimir cambia el ancho útil de la página —desaparece el menú y se
     * anula el margen izquierdo— y el lienzo conserva el tamaño en píxeles con
     * el que se dibujó en pantalla, así que se desborda de su caja.
     *
     * Se usa matchMedia('print') y no solo el evento beforeprint porque este
     * último se dispara antes de que se apliquen los estilos de impresión: al
     * recalcular en ese momento, la gráfica se mide todavía contra el ancho de
     * pantalla. El cambio de media query sí ocurre con la maquetación de papel
     * ya aplicada.
     */
    function recalcular() {
        graficas.forEach(function (g) { g.resize(); });
    }

    if (window.matchMedia) {
        var medioImpresion = window.matchMedia('print');
        var alCambiar = function () { recalcular(); };

        if (medioImpresion.addEventListener) {
            medioImpresion.addEventListener('change', alCambiar);
        } else if (medioImpresion.addListener) {
            medioImpresion.addListener(alCambiar); // navegadores antiguos
        }
    }

    // Respaldo para navegadores que no notifican el cambio de media query.
    window.addEventListener('beforeprint', recalcular);
    window.addEventListener('afterprint', recalcular);
})();
</script>
