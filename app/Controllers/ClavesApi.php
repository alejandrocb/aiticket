<?php

namespace App\Controllers;

use App\Models\ApiClaveModel;
use App\Models\EscenarioModel;
use App\Models\TicketModel;
use App\Models\UsuarioModel;
use CodeIgniter\Controller;

/** Alta, anulación y borrado de claves de la API. Solo para administradores. */
class ClavesApi extends Controller
{
    public function index()
    {
        return $this->pantalla();
    }

    public function store()
    {
        $texto      = fn (string $campo): string => is_string($v = $this->request->getPost($campo)) ? trim($v) : '';
        $nombre     = $texto('nombre');
        $usuarioId  = $texto('usuario_id');
        $caduca     = $texto('caduca');
        $elegidos   = array_filter((array) $this->request->getPost('escenarios'), 'is_string');
        $existentes = array_column((new EscenarioModel())->findAll(), 'id');
        $escenarios = array_values(array_unique(array_map('intval', array_intersect($elegidos, $existentes))));

        $caducaAt = null;
        $error    = null;

        if ($nombre === '' || mb_strlen($nombre) > 100) {
            $error = 'Escribe un nombre de hasta 100 caracteres.';
        } elseif (! ctype_digit($usuarioId) || ! (new UsuarioModel())->find($usuarioId)) {
            $error = 'Elige un usuario.';
        } elseif (! $escenarios) {
            $error = 'Elige al menos un escenario.';
        } elseif ($caduca !== '') {
            // Vale hasta el final de ese día, hora de Canarias; se guarda en UTC.
            $fecha = \DateTime::createFromFormat('!Y-m-d', $caduca, new \DateTimeZone(TicketModel::ZONA_TAREAS));

            if (! $fecha || $fecha->format('Y-m-d') !== $caduca) {
                $error = 'La fecha de caducidad no es válida.';
            } else {
                $caducaAt = $fecha->modify('+1 day')->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
                $error    = $caducaAt <= date('Y-m-d H:i:s') ? 'La fecha de caducidad ya ha pasado.' : null;
            }
        }

        if ($error) {
            return redirect()->to('/claves-api')->withInput()->with('error', $error);
        }

        $clave = (new ApiClaveModel())->crear([
            'nombre'       => $nombre,
            'usuario_id'   => $usuarioId,
            'solo_lectura' => $texto('permiso') === 'escritura' ? 0 : 1,
            'creada_por'   => session()->get('id'),
            'caduca_at'    => $caducaAt,
        ], $escenarios);

        if (! $clave) {
            return redirect()->to('/claves-api')->withInput()->with('error', 'No se pudo crear la clave.');
        }

        // Se muestra en esta misma respuesta, sin redirigir: pasarla a la
        // página siguiente la dejaría escrita en el fichero de sesión.
        $this->response->setHeader('Cache-Control', 'no-store');

        return $this->pantalla($clave);
    }

    public function anular($id)
    {
        $modelo = new ApiClaveModel();
        $modelo->where('anulada_at', null)->update((int) $id, ['anulada_at' => date('Y-m-d H:i:s')]);

        return redirect()->to('/claves-api')->with('success', 'Clave anulada. Ya no da acceso.');
    }

    public function eliminar($id)
    {
        if (! (new ApiClaveModel())->eliminar((int) $id)) {
            return redirect()->to('/claves-api')->with('error', 'No se pudo eliminar la clave.');
        }

        return redirect()->to('/claves-api')->with('success', 'Clave eliminada. Ya no da acceso.');
    }

    private function pantalla(?string $claveNueva = null): string
    {
        return view('templates/layout_modern', [
            'title'      => 'Claves de API',
            'claves'     => (new ApiClaveModel())->listado(),
            'usuarios'   => (new UsuarioModel())->select('id, nombre')->orderBy('nombre')->findAll(),
            'escenarios' => (new EscenarioModel())->orderBy('nombre')->findAll(),
            'claveNueva' => $claveNueva,
            'content'    => 'claves_api/index_modern',
        ]);
    }
}
