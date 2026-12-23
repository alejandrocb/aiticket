<?php

namespace App\Controllers;

use App\Libraries\Adjuntos;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;
use App\Models\ApiClaveModel;
use App\Models\EscenarioModel;
use App\Models\TicketModel;
use App\Models\ClienteModel;
use App\Models\TicketMovimientoModel;
use App\Models\UsuarioModel;

class Api extends Controller
{
    /**
     * Clave personal con la que se ha entrado (ver ApiClaveModel::vigente).
     *
     * Es null con la clave general del .env, que lo ve todo. Con una personal,
     * todo lo que se lea o se escriba tiene que pasar por sus escenarios.
     */
    private ?array $clave = null;

    /** Lo que una clave personal puede escribir en un ticket. */
    private const CAMPOS_TICKET = [
        'cliente_id', 'tipo_ticket_id', 'prioridad_ticket_id', 'estado_ticket_id', 'descripcion', 'fecha_creacion',
        'responsable_id', 'fecha_inicio_publicacion', 'fecha_inicio', 'fecha_fin',
    ];

    public function initController(\CodeIgniter\HTTP\RequestInterface $request, \CodeIgniter\HTTP\ResponseInterface $response, \Psr\Log\LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        
        // Auth Check via ENV
        $key = $request->getHeaderLine('X-API-KEY');
        $validKey = getenv('SIMM_API_KEY');
        
        if (! empty($validKey) && hash_equals((string) $validKey, $key)) {
            return;
        }

        $this->clave = (new ApiClaveModel())->vigente($key);

        if (! $this->clave) {
            $this->failUnauthorized();
        }

        if ($this->clave['solo_lectura'] && ! in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            $this->cortar(403, 'This API key is read-only');
        }
    }

    private function failUnauthorized() {
        $this->cortar(401, 'Invalid API Key');
    }

    private function cortar(int $codigo, string $mensaje): never
    {
        header('Content-Type: application/json');
        http_response_code($codigo);
        echo json_encode(['status' => 'error', 'message' => $mensaje]);
        exit;
    }

    private function fallo(int $codigo, string $mensaje): ResponseInterface
    {
        return $this->response->setStatusCode($codigo)->setJSON(['status' => 'error', 'message' => $mensaje]);
    }

    /** ID válido como entero, o null. Descarta listas, textos y negativos. */
    private static function id($valor): ?int
    {
        return (is_int($valor) && $valor > 0) || (is_string($valor) && ctype_digit($valor)) ? (int) $valor : null;
    }

    private function alcanza($escenarioId): bool
    {
        return $this->clave === null || in_array((int) $escenarioId, $this->clave['escenarios'], true);
    }

    /** Ticket al que llega la clave; uno de otro escenario es como si no existiera. */
    private function ticketAccesible($id): ?array
    {
        $id     = self::id($id);
        $ticket = $id ? (new TicketModel())->find($id) : null;

        return $ticket && $this->alcanza($ticket['escenario_id']) ? $ticket : null;
    }

    /**
     * Con una clave personal, deja solo los campos permitidos y hace que el
     * escenario sea siempre el del cliente. Devuelve null si el cliente no es
     * válido o queda fuera de su alcance.
     */
    private function datosTicket(array $data): ?array
    {
        if ($this->clave === null) {
            return $data;
        }

        $data = array_intersect_key($data, array_flip(self::CAMPOS_TICKET));

        if (array_key_exists('cliente_id', $data)) {
            $id      = self::id($data['cliente_id']);
            $cliente = $id ? (new ClienteModel())->find($id) : null;

            if (! $cliente || ! $this->alcanza($cliente['escenario'])) {
                return null;
            }

            $data['cliente_id']   = $id;
            $data['escenario_id'] = $cliente['escenario'];
        }

        return $data;
    }

    private function getJsonInput() {
        $data = $this->request->getJSON(true); // Return as array

        return is_array($data) ? $data : [];
    }

    // --- CLIENTES ---

    public function listClients()
    {
        $model = new ClienteModel();
        // Bypass session logic by using basic findAll if needed, or stick to model logic if we simulate session?
        // Since API is admin-level, we might want ALL clients.
        if ($this->clave !== null) {
            $model->whereIn('escenario', $this->clave['escenarios'] ?: [0]);
        }
        $clients = $model->findAll();
        return $this->response->setJSON(['status' => 'success', 'data' => $clients]);
    }

    public function createClient()
    {
        $data = $this->getJsonInput();
        $model = new ClienteModel();

        if ($this->clave !== null) {
            $data['escenario'] = self::id($data['escenario'] ?? null);
            if (! $data['escenario'] || ! $this->alcanza($data['escenario'])) {
                return $this->fallo(403, 'This API key has no access to that escenario');
            }
        }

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
        
        if ($this->clave !== null) {
            $model->whereIn('tickets.escenario_id', $this->clave['escenarios'] ?: [0]);
        }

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

        if ($this->clave !== null) {
            $data = $this->datosTicket($data + ['cliente_id' => null]);
            if ($data === null) {
                return $this->fallo(403, 'cliente_id does not exist or this API key has no access to it');
            }
            $data['usuario_id'] = $this->clave['usuario_id'];
        }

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

        if ($ticket && $this->alcanza($ticket['escenario_id'])) {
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
        
        // Solo un entero: con una lista, el modelo actualizaría varios tickets.
        $id = self::id($data['id']);
        unset($data['id']); // Remove ID from update data
        
        $model = new TicketModel();
        
        // Check if ticket exists
        if (!$this->ticketAccesible($id)) {
            return $this->response->setJSON(['status' => 'error', 'message' => 'Ticket not found']);
        }

        $data = $this->datosTicket($data);
        if ($data === null) {
            return $this->fallo(403, 'cliente_id does not exist or this API key has no access to it');
        }
        if ($data === []) {
            return $this->fallo(400, 'No fields to update');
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

        if ($this->clave !== null) {
            $ticket = $this->ticketAccesible($data['ticket_id'] ?? null);
            if (! $ticket) {
                return $this->response->setJSON(['status' => 'error', 'message' => 'Ticket not found']);
            }
            // `media` e `imagen` no se aceptan: las imágenes van por addMedia.
            $data = array_intersect_key($data, array_flip(['descripcion', 'fecha_movimiento', 'tipo_movimiento', 'auto']));
            $data['ticket_id']  = $ticket['id'];
            $data['usuario_id'] = $this->clave['usuario_id'];
        }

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
        $error = $this->fallo(...);

        if (! $this->ticketAccesible($id)) {
            return $error(404, 'Ticket not found');
        }

        // Con una clave personal el autor es siempre su usuario.
        $usuarioId = $this->clave !== null ? (string) $this->clave['usuario_id'] : $this->request->getPost('usuario_id');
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
        if ($this->clave !== null && ! $this->ticketAccesible($id)) {
            return $this->fallo(404, 'Ticket not found');
        }

        $carpeta = (int) $id . '/';

        // No todos los formatos tienen miniatura (WebP, por ejemplo): en ese
        // caso se devuelve la imagen completa.
        if ($this->request->getGet('thumbnail') === '1' && is_file(Adjuntos::carpeta() . $carpeta . 'thumbnails/' . basename($fichero))) {
            $carpeta .= 'thumbnails/';
        }

        return Adjuntos::servir($this->response, $carpeta . $fichero);
    }

    /** Con qué usuario, permiso y escenarios trabaja la clave. */
    public function me()
    {
        $escenarios = new EscenarioModel();
        $usuario    = null;

        if ($this->clave !== null) {
            $escenarios->whereIn('id', $this->clave['escenarios'] ?: [0]);
            $usuario = (new UsuarioModel())->select('id, nombre')->find($this->clave['usuario_id']);
        }

        return $this->response->setJSON(['status' => 'success', 'data' => [
            'usuario'      => $usuario,
            'solo_lectura' => (bool) ($this->clave['solo_lectura'] ?? false),
            'caduca_at'    => $this->clave['caduca_at'] ?? null,
            'escenarios'   => $escenarios->select('id, nombre')->findAll(),
        ]]);
    }

    // --- METADATA (Enums) ---
    
    public function metadata() {
        $db = \Config\Database::connect();
        $estados = $db->table('estados_ticket')->get()->getResultArray();
        $tipos = $db->table('tipos_ticket')->get()->getResultArray();

        // Hay tipos propios de un cliente: fuera los de clientes que no ve.
        if ($this->clave !== null) {
            $clientes = array_column((new ClienteModel())->whereIn('escenario', $this->clave['escenarios'] ?: [0])->findAll(), 'id');
            $tipos    = array_values(array_filter($tipos, static fn ($t) => $t['cliente_id'] === null || in_array($t['cliente_id'], $clientes)));
        }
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
