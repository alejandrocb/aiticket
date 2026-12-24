<?php

namespace App\Models;

use CodeIgniter\Model;

/** Claves de la API por usuario. La clave solo se conoce al crearla. */
class ApiClaveModel extends Model
{
    protected $table         = 'api_claves';
    protected $returnType    = 'array';
    protected $allowedFields = [
        'nombre', 'usuario_id', 'prefijo', 'hash', 'solo_lectura',
        'creada_por', 'creada_at', 'caduca_at', 'ultimo_uso_at', 'anulada_at',
    ];

    /**
     * Crea una clave y la devuelve en claro. Es la única vez que se puede ver.
     *
     * @param int[] $escenarios
     */
    public function crear(array $datos, array $escenarios): ?string
    {
        // 256 bits al azar: basta un hash rápido, no hay nada que adivinar.
        $clave = 'ait_' . bin2hex(random_bytes(32));

        $this->db->transStart();
        $id = $this->insert($datos + [
            'prefijo'   => substr($clave, 0, 12),
            'hash'      => hash('sha256', $clave),
            'creada_at' => date('Y-m-d H:i:s'),
        ]);

        if ($id) {
            $this->db->table('api_clave_escenario')->insertBatch(array_map(
                static fn ($escenario) => ['clave_id' => $id, 'escenario_id' => $escenario],
                $escenarios
            ));
        }
        $this->db->transComplete();

        return $id && $this->db->transStatus() ? $clave : null;
    }

    /** La quita del todo. Los tickets que creó no se tocan. */
    public function eliminar(int $id): bool
    {
        $this->db->transStart();
        $this->db->table('api_peticiones')->where('clave_id', $id)->delete();
        $this->delete($id);
        $this->db->transComplete();

        return $this->db->transStatus();
    }

    /** Clave en vigor, con sus escenarios en `escenarios`, o null. */
    public function vigente(string $clave): ?array
    {
        if (! str_starts_with($clave, 'ait_')) {
            return null;
        }

        $ahora = date('Y-m-d H:i:s');
        $fila  = $this->where('hash', hash('sha256', $clave))
                      ->where('anulada_at', null)
                      ->groupStart()->where('caduca_at', null)->orWhere('caduca_at >', $ahora)->groupEnd()
                      ->first();

        if (! $fila) {
            return null;
        }

        // Con saber el minuto basta; así no se escribe en cada petición.
        if (! $fila['ultimo_uso_at'] || $fila['ultimo_uso_at'] < date('Y-m-d H:i:s', time() - 60)) {
            $this->update($fila['id'], ['ultimo_uso_at' => $ahora]);
        }

        $fila['escenarios'] = array_map('intval', array_column(
            $this->db->table('api_clave_escenario')->where('clave_id', $fila['id'])->get()->getResultArray(),
            'escenario_id'
        ));

        return $fila;
    }

    /** Todas las claves para el listado; primero las que están en uso. */
    public function listado(): array
    {
        return $this->select('api_claves.id, api_claves.nombre, prefijo, solo_lectura, creada_at, caduca_at, ultimo_uso_at, anulada_at, usuarios.nombre as usuario_nombre')
                    ->select("(SELECT GROUP_CONCAT(e.nombre ORDER BY e.nombre SEPARATOR ', ') FROM api_clave_escenario ce JOIN escenarios e ON e.id = ce.escenario_id WHERE ce.clave_id = api_claves.id) as escenarios", false)
                    ->join('usuarios', 'usuarios.id = api_claves.usuario_id')
                    ->orderBy('anulada_at IS NOT NULL', '', false)
                    ->orderBy('api_claves.id', 'DESC')
                    ->findAll();
    }
}
