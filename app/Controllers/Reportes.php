<?php

namespace App\Controllers;

use App\Models\EscenarioModel;
use App\Models\TicketModel;
use App\Models\TicketMovimientoModel;
use CodeIgniter\Controller;

/**
 * Informes del dispositivo.
 *
 * Dos documentos sobre los mismos datos. `index` es el resumen de cifras que
 * se consulta mientras el dispositivo está en marcha; `dosier` es el
 * expediente completo que se entrega al terminar, con la ficha y el historial
 * de cada incidencia una por una.
 *
 * En ninguno de los dos se genera PDF en servidor: con la hoja de estilos de
 * impresión, el navegador produce el mismo documento sin añadir dependencias.
 */
class Reportes extends Controller
{
    public function index()
    {
        $ticketModel = new TicketModel();

        $desde = $this->request->getGet('desde') ?: null;
        $hasta = $this->request->getGet('hasta') ?: null;

        // Se validan como fecha para no dejar pasar cualquier cosa a la
        // consulta, aunque el constructor ya parametriza los valores.
        $desde = $this->fechaValida($desde);
        $hasta = $this->fechaValida($hasta);

        $evolucion = $ticketModel->evolucion($desde, $hasta);

        $data = [
            'title'       => 'Informe resumen',
            'desde'       => $desde,
            'hasta'       => $hasta,
            'general'     => $ticketModel->resumenGeneral($desde, $hasta),
            'porGrupo'    => $ticketModel->resumenPorGrupo($desde, $hasta),
            'porTipologia' => $this->agruparTipologias($ticketModel->resumenPorTipologia($desde, $hasta)),
            'evolucion'   => $evolucion,
            'content'     => 'reportes/index_modern',
        ];

        return view('templates/layout_modern', $data);
    }

    /**
     * Dosier del dispositivo: portada, balance y el detalle de cada incidencia.
     *
     * Es el documento de entrega, así que aquí no se resume nada: lo que el
     * resumen cuenta en una cifra, el dosier lo despliega incidencia a
     * incidencia con sus fechas, sus tiempos, quién la registró, quién la
     * atendió y todo lo que se escribió en ella.
     *
     * Las consultas son tres —incidencias, movimientos y las cifras del
     * resumen, que se reaprovechan tal cual— y el reparto por grupos y el
     * balance se calculan en PHP sobre lo ya traído, que sale más barato que
     * volver a la base una vez por grupo.
     */
    public function dosier()
    {
        $ticketModel     = new TicketModel();
        $movimientoModel = new TicketMovimientoModel();

        $desde = $this->fechaValida($this->request->getGet('desde') ?: null);
        $hasta = $this->fechaValida($this->request->getGet('hasta') ?: null);

        // El historial es lo que engorda el documento. Se consulta siempre
        // —hace falta para contar movimientos y adjuntos— pero se puede dejar
        // fuera del papel cuando solo se quiere la relación de incidencias.
        $conHistorial = $this->request->getGet('historial') !== '0';

        $incidencias = $ticketModel->dosierDeIncidencias($desde, $hasta);
        $movimientos = $movimientoModel->deIncidencias(array_column($incidencias, 'id'));
        $porGrupo    = $ticketModel->resumenPorGrupo($desde, $hasta);

        $data = [
            'title'          => 'Dosier del dispositivo',
            'desde'          => $desde,
            'hasta'          => $hasta,
            'conHistorial'   => $conHistorial,
            'escenarios'     => $this->escenariosActivos(),
            'general'        => $ticketModel->resumenGeneral($desde, $hasta),
            'porGrupo'       => $porGrupo,
            'porTipologia'   => $this->agruparTipologias($ticketModel->resumenPorTipologia($desde, $hasta)),
            'evolucion'      => $ticketModel->evolucion($desde, $hasta),
            'incidencias'    => $incidencias,
            'grupos'         => $this->agruparIncidencias($incidencias),
            'sinIncidencias' => $this->gruposSinIncidencias($porGrupo),
            'movimientos'    => $movimientos,
            'balance'        => $this->balance($incidencias, $movimientos),
            'content'        => 'reportes/dosier',
        ];

        return view('templates/layout_modern', $data);
    }

    /** Acepta solo AAAA-MM-DD; cualquier otra cosa se descarta. */
    private function fechaValida(?string $valor): ?string
    {
        if (! $valor || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
            return null;
        }

        return $valor;
    }

    /**
     * Convierte la lista plana de tipologías en un mapa por grupo, para que la
     * vista pueda pintarlas anidadas sin volver a consultar.
     */
    private function agruparTipologias(array $filas): array
    {
        $porGrupo = [];

        foreach ($filas as $fila) {
            $porGrupo[$fila['grupo']][] = $fila;
        }

        return $porGrupo;
    }

    /**
     * Nombres de los escenarios activos del usuario, para la portada.
     *
     * Lo normal es que sea uno solo y dé nombre al dispositivo. Si hubiera
     * varios activos, el dosier los mezcla —es lo que hacen todas las
     * consultas— y la portada tiene que decirlo en lugar de dar a entender
     * que el documento es de un único dispositivo.
     */
    private function escenariosActivos(): array
    {
        $escenarios = (new EscenarioModel())->getEscenariosPorUsuario(session()->get('id'));

        $activos = array_filter($escenarios, static fn ($e) => (int) $e['activo'] === 1);

        return array_values(array_column($activos, 'nombre'));
    }

    /**
     * Grupos que no registraron ninguna incidencia.
     *
     * Salen del resumen por grupo, que parte de `clientes` y por eso los
     * incluye con un cero. En el detalle no pueden aparecer —no hay nada que
     * detallar— pero en el balance de un dispositivo conviene dejar dicho
     * quiénes estuvieron sin reportar nada.
     */
    private function gruposSinIncidencias(array $porGrupo): array
    {
        $vacios = array_filter($porGrupo, static fn ($fila) => (int) $fila['total'] === 0);

        return array_values(array_column($vacios, 'grupo'));
    }

    /**
     * Reparte las incidencias entre sus grupos y calcula el balance de cada
     * uno: total, reparto entre abiertas y cerradas, tiempo medio de
     * resolución y sus tipologías más repetidas.
     */
    private function agruparIncidencias(array $incidencias): array
    {
        $grupos = [];

        foreach ($incidencias as $incidencia) {
            $id = (int) $incidencia['cliente_id'];

            $grupos[$id] ??= [
                'nombre'      => $incidencia['grupo'] ?: 'Sin ' . strtolower(etiqueta('cliente')),
                'total'       => 0,
                'abiertas'    => 0,
                'cerradas'    => 0,
                'tiempos'     => [],
                'tipologias'  => [],
                'incidencias' => [],
            ];

            $grupos[$id]['total']++;
            $grupos[$id]['incidencias'][] = $incidencia;

            if ($incidencia['cerrada']) {
                $grupos[$id]['cerradas']++;
            } elseif (! in_array((int) $incidencia['estado_ticket_id'], TicketModel::ESTADOS_NO_ABIERTOS, true)) {
                $grupos[$id]['abiertas']++;
            }

            if ($incidencia['minutos_resolucion'] !== null) {
                $grupos[$id]['tiempos'][] = $incidencia['minutos_resolucion'];
            }

            $tipologia = $incidencia['tipologia'] ?: 'Sin tipología';
            $grupos[$id]['tipologias'][$tipologia] = ($grupos[$id]['tipologias'][$tipologia] ?? 0) + 1;
        }

        foreach ($grupos as &$grupo) {
            $grupo['minutos_medios'] = $this->media($grupo['tiempos']);
            arsort($grupo['tipologias']);
            unset($grupo['tiempos']);
        }
        unset($grupo);

        // Mismo orden que la tabla del resumen: primero quien más registró.
        uasort($grupos, static fn ($a, $b) => [$b['total'], $a['nombre']] <=> [$a['total'], $b['nombre']]);

        return $grupos;
    }

    /**
     * Cifras que solo salen de recorrer el detalle: cuándo empezó y terminó la
     * actividad, cuánto se escribió, cuántos adjuntos quedaron y quién
     * intervino.
     */
    private function balance(array $incidencias, array $movimientos): array
    {
        $balance = [
            'primera'               => null,
            'ultima'                => null,
            'movimientos'           => 0,
            'adjuntos'              => 0,
            'participantes'         => [],
            'porEstado'             => [],
            'porPrioridad'          => [],
            'minutos_primera_media' => null,
        ];

        $primerasActuaciones = [];

        foreach ($incidencias as $incidencia) {
            $fecha = $incidencia['fecha_creacion'];

            if ($balance['primera'] === null || $fecha < $balance['primera']) {
                $balance['primera'] = $fecha;
            }

            if ($balance['ultima'] === null || $fecha > $balance['ultima']) {
                $balance['ultima'] = $fecha;
            }

            $balance['adjuntos'] += $this->cuantosAdjuntos($incidencia['media'] ?? null);

            $estado = $incidencia['estado_nombre'] ?: 'Sin estado';
            $balance['porEstado'][$estado] = ($balance['porEstado'][$estado] ?? 0) + 1;

            $prioridad = $incidencia['prioridad_nombre'] ?: 'Sin prioridad';
            $balance['porPrioridad'][$prioridad] = ($balance['porPrioridad'][$prioridad] ?? 0) + 1;

            if (! empty($incidencia['creador_nombre'])) {
                $nombre = $incidencia['creador_nombre'];
                $balance['participantes'][$nombre] = ($balance['participantes'][$nombre] ?? 0) + 1;
            }

            if ($incidencia['minutos_primera_actuacion'] !== null) {
                $primerasActuaciones[] = $incidencia['minutos_primera_actuacion'];
            }
        }

        foreach ($movimientos as $historial) {
            foreach ($historial as $movimiento) {
                $balance['movimientos']++;
                $balance['adjuntos'] += $this->cuantosAdjuntos($movimiento['media'] ?? null);

                $autor = $movimiento['usuario_nombre'] ?: 'Sistema';
                $balance['participantes'][$autor] = ($balance['participantes'][$autor] ?? 0) + 1;
            }
        }

        arsort($balance['participantes']);
        arsort($balance['porEstado']);
        arsort($balance['porPrioridad']);

        $balance['minutos_primera_media'] = $this->media($primerasActuaciones);

        return $balance;
    }

    /**
     * Cuántos adjuntos lleva un registro. Se guardan como JSON en la columna
     * `media`; se acepta también un array por si algún día el controlador de
     * base de datos devuelve la columna ya decodificada.
     */
    private function cuantosAdjuntos($media): int
    {
        if (is_array($media)) {
            return count($media);
        }

        if (empty($media)) {
            return 0;
        }

        $items = json_decode($media, true);

        return is_array($items) ? count($items) : 0;
    }

    /** Media redondeada de una lista de minutos, o null si está vacía. */
    private function media(array $valores): ?int
    {
        if (empty($valores)) {
            return null;
        }

        return (int) round(array_sum($valores) / count($valores));
    }
}
