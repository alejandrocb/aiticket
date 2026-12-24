<?php

namespace App\Models;

use CodeIgniter\Model;

class TicketMovimientoModel extends Model
{
    protected $table = 'ticket_movimientos';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;
    protected $returnType     = 'array';
    protected $useSoftDeletes = false;
    protected $allowedFields = ['ticket_id', 'tipo_ticket_id', 'descripcion', 'fecha_movimiento', 'usuario_id', 'imagen', 'media', 'tipo_movimiento', 'auto', 'origen'];
    protected $useTimestamps = false;
    protected $createdField  = 'fecha_movimiento';
    protected $updatedField  = '';
    protected $deletedField  = '';
    protected $validationRules    = [];
    protected $validationMessages = [];
    protected $skipValidation     = false;

    public function getMovimientosWithDetails($ticketId)
    {
        return $this->select('ticket_movimientos.*, tipos_ticket.nombre as tipo_movimiento_nombre, usuarios.nombre as usuario_nombre, usuarios.imagen as usuario_imagen')
                    ->join('tipos_ticket', 'tipos_ticket.id = ticket_movimientos.tipo_ticket_id', 'left')
                    ->join('usuarios', 'usuarios.id = ticket_movimientos.usuario_id', 'left')
                    ->where('ticket_movimientos.ticket_id', $ticketId)
                    ->orderBy('ticket_movimientos.fecha_movimiento', 'DESC')
                    ->findAll();
    }

    /**
     * Historial de varias incidencias de una sola vez, agrupado por incidencia
     * y en orden cronológico.
     *
     * El dosier lista decenas de incidencias con su historial entero: llamar a
     * `getMovimientosWithDetails` por cada una sería una consulta por
     * incidencia. Aquí se piden todas juntas y se reparten en memoria.
     *
     * El orden es del más antiguo al más reciente, al revés que en la pantalla
     * de detalle: en un documento el relato se lee en el orden en que ocurrió.
     */
    public function deIncidencias(array $ticketIds): array
    {
        if (empty($ticketIds)) {
            return [];
        }

        $filas = $this->select('ticket_movimientos.*, usuarios.nombre as usuario_nombre')
                      ->join('usuarios', 'usuarios.id = ticket_movimientos.usuario_id', 'left')
                      ->whereIn('ticket_movimientos.ticket_id', $ticketIds)
                      ->orderBy('ticket_movimientos.fecha_movimiento', 'ASC')
                      ->orderBy('ticket_movimientos.id', 'ASC')
                      ->findAll();

        $porIncidencia = [];

        foreach ($filas as $fila) {
            $porIncidencia[(int) $fila['ticket_id']][] = $fila;
        }

        return $porIncidencia;
    }
}
