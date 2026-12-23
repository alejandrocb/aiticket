<?php

namespace App\Controllers;

use App\Libraries\Adjuntos;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;
use App\Models\TicketModel;
use App\Models\ClienteModel;
use App\Models\TicketMovimientoModel;
use App\Models\UsuarioModel;

class Api extends Controller
{

    public function initController(\CodeIgniter\HTTP\RequestInterface $request, \CodeIgniter\HTTP\ResponseInterface $response, \Psr\Log\LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        
        // Auth Check via ENV
        $key = $request->getHeaderLine('X-API-KEY');
        $validKey = getenv('SIMM_API_KEY');
        
        if (empty($validKey)) {
             // Fail safe if env is not set
             $this->failUnauthorized();
             exit;
        }

        if ($key !== $validKey) {
            $this->failUnauthorized();
            exit;
        }
    }

    private function failUnauthorized() {
        header('Content-Type: application/json');
        http_response_code(401);
        echo json_encode(['status' => 'error', 'message' => 'Invalid API Key']);
        exit;
    }

    private function getJsonInput() {
        return $this->request->getJSON(true); // Return as array
    }

    // --- CLIENTES ---

    public function listClients()
    {
        $model = new ClienteModel();
        // Bypass session logic by using basic findAll if needed, or stick to model logic if we simulate session?
        // Since API is admin-level, we might want ALL clients.
        $clients = $model->findAll(); 
        return $this->response->setJSON(['status' => 'success', 'data' => $clients]);
    }

    public function createClient()
    {
        $data = $this->getJsonInput();
        $model = new ClienteModel();

        if ($model->insert($data)) {
            return $this->response->setJSON(['status' => 'success', 'id' => $model->getInsertID()]);
        } else {
            return $this->response->setJSON(['status' => 'error', 'errors' => $model->errors()]);
        }
    }

    // --- TICKETS ---

    public function listTickets()
    {
        // We use raw model to bypass session filters if we want "ALL" tickets
        $model = new TicketModel();
        
        // Custom query to get readable names without session restriction
        $tickets = $model->select('tickets.*, clientes.nombre as cliente_nombre, estados_ticket.nombre as estado_nombre')
                         ->join('clientes', 'clientes.id = tickets.cliente_id', 'left')
                         ->join('estados_ticket', 'estados_ticket.id = tickets.estado_ticket_id', 'left')
                         ->orderBy('id', 'DESC')
                         ->findAll(100); // Limit 100 for sanity

        return $this->response->setJSON(['status' => 'success', 'data' => $tickets]);
    }

    public function createTicket()
    {
        $data = $this->getJsonInput();
        $model = new TicketModel();

        // Defaults
        if (!isset($data['fecha_creacion'])) {
            $data['fecha_creacion'] = date('Y-m-d H:i:s');
        }
        if (!isset($data['estado_ticket_id'])) {
            $data['estado_ticket_id'] = 1; // Default: Abierto/Nuevo (check DB for real IDs)
        }

        if ($model->insert($data)) {
            return $this->response->setJSON(['status' => 'success', 'id' => $model->getInsertID()]);
        } else {
            return $this->response->setJSON(['status' => 'error', 'errors' => $model->errors()]);
        }
    }

    public function getTicket($id)
    {
        $model = new TicketModel();
        $ticket = $model->select('tickets.*, clientes.nombre as cliente_nombre')
                        ->join('clientes', 'clientes.id = tickets.cliente_id', 'left')
                        ->where('tickets.id', $id)
                        ->first();

        if ($ticket) {
            // Get movements
            $movModel = new TicketMovimientoModel();
            $movements = $movModel->where('ticket_id', $id)->orderBy('fecha_movimiento', 'DESC')->findAll();
            $ticket['movimientos'] = $movements;
            
            return $this->response->setJSON(['status' => 'success', 'data' => $ticket]);
        } else {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Not found']);
        }
    }

    public function updateTicket()
    {
        $data = $this->getJsonInput();
        
        if (!isset($data['id'])) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Ticket ID is required']);
        }
        
        $id = $data['id'];
        unset($data['id']); // Remove ID from update data
        
        $model = new TicketModel();
        
        // Check if ticket exists
        $ticket = $model->find($id);
        if (!$ticket) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Ticket not found']);
        }
        
        if ($model->update($id, $data)) {
            return $this->response->setJSON(['status' => 'success', 'message' => 'Ticket updated']);
        } else {
            return $this->response->setJSON(['status' => 'error', 'errors' => $model->errors()]);
        }
    }

    // --- MOVIMIENTOS ---

    public function addMovement()
    {
        $data = $this->getJsonInput();
        $model = new TicketMovimientoModel();

        if (!isset($data['fecha_movimiento'])) {
            $data['fecha_movimiento'] = date('Y-m-d H:i:s');
        }

        if ($model->insert($data)) {
            return $this->response->setJSON(['status' => 'success', 'id' => $model->getInsertID()]);
        } else {
            return $this->response->setJSON(['status' => 'error', 'errors' => $model->errors()]);
        }
    }
    
    // --- ADJUNTOS ---

    private const MEDIA_MAX_FICHEROS = 10;
    private const MEDIA_MAX_BYTES    = 10 * 1024 * 1024;
    private const MEDIA_TIPOS        = ['image/jpeg', 'image/png', 'image/webp'];

    /**
     * Añade imágenes a un ticket. Llegan como multipart en `media[]` y quedan
     * en un movimiento nuevo, igual que al subirlas desde la web.
     */
    public function addMedia($id)
    {
        $error = fn (int $codigo, string $mensaje) => $this->response->setStatusCode($codigo)
            ->setJSON(['status' => 'error', 'message' => $mensaje]);

        if (! (new TicketModel())->find($id)) {
            return $error(404, 'Ticket not found');
        }

        $usuarioId = $this->request->getPost('usuario_id');
        if (! is_string($usuarioId) || ! ctype_digit($usuarioId) || ! (new UsuarioModel())->find($usuarioId)) {
            return $error(400, 'usuario_id is required and must exist');
        }

        $ficheros = Adjuntos::lista($this->request->getFiles()['media'] ?? null);
        if (! $ficheros || count($ficheros) > self::MEDIA_MAX_FICHEROS) {
            return $error(400, 'Send between 1 and ' . self::MEDIA_MAX_FICHEROS . ' images in media[]');
        }

        // Se comprueban todas antes de guardar ninguna.
        foreach ($ficheros as $fichero) {
            if (! $fichero->isValid()) {
                return $error(400, 'Upload failed: ' . $fichero->getErrorString());
            }
            if ($fichero->getSize() > self::MEDIA_MAX_BYTES) {
                return $error(413, 'Each image must be 10 MB or less');
            }
            $info = @getimagesize($fichero->getTempName());
            if (! $info || ! in_array($info['mime'], self::MEDIA_TIPOS, true) || $fichero->getMimeType() !== $info['mime']) {
                return $error(415, 'Only JPG, PNG and WebP images are allowed');
            }
            if ($info[0] * $info[1] > Adjuntos::MAX_PIXELES) {
                return $error(413, 'Image dimensions are too large');
            }
        }

        $guardados   = Adjuntos::guardar($ficheros, (int) $id);
        $descripcion = trim((string) $this->request->getPost('descripcion'));
        $modelo      = new TicketMovimientoModel();

        try {
            $movimientoId = $modelo->insert([
                'ticket_id'        => $id,
                'tipo_movimiento'  => 'Adjuntos',
                'descripcion'      => $descripcion !== '' ? $descripcion : 'Se han añadido nuevos archivos adjuntos.',
                'fecha_movimiento' => date('Y-m-d H:i:s'),
                'usuario_id'       => $usuarioId,
                'media'            => json_encode($guardados),
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'API addMedia: ' . $e->getMessage());
            $movimientoId = false;
        }

        if (! $movimientoId) {
            Adjuntos::borrar($guardados);

            return $error(500, 'Could not save the images');
        }

        return $this->response->setStatusCode(201)->setJSON([
            'status' => 'success',
            'id'     => $movimientoId,
            'media'  => $guardados,
        ]);
    }

    /** Descarga un adjunto; con ?thumbnail=1, su miniatura. */
    public function getMedia($id, $fichero)
    {
        $carpeta = (int) $id . '/';

        // No todos los formatos tienen miniatura (WebP, por ejemplo): en ese
        // caso se devuelve la imagen completa.
        if ($this->request->getGet('thumbnail') === '1' && is_file(Adjuntos::carpeta() . $carpeta . 'thumbnails/' . basename($fichero))) {
            $carpeta .= 'thumbnails/';
        }

        return Adjuntos::servir($this->response, $carpeta . $fichero);
    }

    // --- METADATA (Enums) ---
    
    public function metadata() {
        $db = \Config\Database::connect();
        $estados = $db->table('estados_ticket')->get()->getResultArray();
        $tipos = $db->table('tipos_ticket')->get()->getResultArray();
        $prioridades = $db->table('prioridades_ticket')->get()->getResultArray();
        
        return $this->response->setJSON([
            'status' => 'success',
            'data' => [
                'estados' => $estados,
                'tipos' => $tipos,
                'prioridades' => $prioridades
            ]
        ]);
    }
}
