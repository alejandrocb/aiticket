<?php

namespace App\Controllers;

use App\Models\TicketModel;
use App\Models\ClienteModel;
use App\Models\TiposticketModel;
use App\Models\PrioridadesTicketModel;
use App\Models\EstadosTicketModel;
use App\Models\TicketMovimientoModel;
use App\Models\UsuarioModel;
use App\Models\NotificationModel;
use App\Models\EscenarioModel;
use CodeIgniter\Controller;

class Tickets extends Controller
{
    protected $ticketModel;
    protected $clienteModel;
    protected $tiposticketModel;
    protected $prioridadesTicketModel;
    protected $estadosTicketModel;
    protected $usuarioModel;
    protected $ticketMovimientoModel;
    protected $escenarioModel;
    protected $notificationModel;

    public function __construct()
    {
        $this->ticketModel = new TicketModel();
        $this->clienteModel = new ClienteModel();
        $this->tiposticketModel = new TiposticketModel();
        $this->prioridadesTicketModel = new PrioridadesTicketModel();
        $this->estadosTicketModel = new EstadosTicketModel();
        $this->usuarioModel = new UsuarioModel();
        $this->ticketMovimientoModel = new TicketMovimientoModel();
        $this->escenarioModel = new EscenarioModel();
        $this->notificationModel = new NotificationModel();
    }
    public function index()
    {
        $userId = session()->get('id');
        $roleId = session()->get('rol_id');

        $escenariosActivos = $this->getEscenariosActivos();

        // Si es admin (rol 1) o soporte (rol 2), ve todos los tickets de sus escenarios
        if ($roleId == 1 || $roleId == 2) {
             $tickets = $this->ticketModel->getTicketsWithClients();
        } else {
            // Si es cliente (rol 3), solo ve sus propios tickets
             $tickets = $this->ticketModel->getTicketsWithClients(session()->get('cliente_id'));
        }
        
        // --- Aplicar Filtros Avanzados ---
        $filters = [
            'fecha_desde' => $this->request->getGet('fecha_desde'),
            'fecha_hasta' => $this->request->getGet('fecha_hasta'),
            'cliente_id' => $this->request->getGet('cliente_id'),
            'responsable_id' => $this->request->getGet('responsable_id'),
        ];

        if ($tickets) {
            $tickets = $this->applyAdvancedFilters($tickets, $filters);
        }
        
        // --- Lógica Check 1: Marcar como Visto (visto_responsable_at) ---
        // Si el usuario actual es el responsable Y no lo ha visto aún
        if ($tickets) {
            $idsToMarkAsSeen = [];
            foreach ($tickets as $t) {
                if ($t['responsable_id'] == $userId && empty($t['visto_responsable_at'])) {
                    $idsToMarkAsSeen[] = $t['id'];
                }
            }
            if (!empty($idsToMarkAsSeen)) {
                $now = date('Y-m-d H:i:s');
                $this->ticketModel->whereIn('id', $idsToMarkAsSeen)
                                  ->set(['visto_responsable_at' => $now])
                                  ->update();
                
                // Actualizar en memoria para que se vea reflejado ya
                foreach ($tickets as &$t) {
                    if (in_array($t['id'], $idsToMarkAsSeen)) {
                        $t['visto_responsable_at'] = $now;
                    }
                }
            }
        }

        // Obtener listas para los filtros
        $clientes = $this->clienteModel->getClientes();
        $usuarios = $this->usuarioModel->findAll();

        $data = [
            'title' => 'Listado de Tickets',
            'tickets' => $tickets,
            'clientes' => $clientes,
            'usuarios' => $usuarios,
            'filters' => $filters,
            // Huella con la que se pinta esta página. El navegador la compara
            // contra /tickets/cambios para saber si hay novedades.
            'firmaCambios' => $this->ticketModel->firmaDeCambios(),
            'content' => 'tickets/index_modern'
        ];

        return view('templates/layout_modern', $data);
    }

    /**
     * Huella del listado, que el panel sondea para saber si tiene que
     * recargarse. Devuelve unos pocos bytes: la comparación la hace el
     * navegador contra la huella con la que se pintó la página.
     */
    public function cambios()
    {
        return $this->response->setJSON(['firma' => $this->ticketModel->firmaDeCambios()]);
    }

    /**
     * Aplica filtros avanzados a los tickets
     */
    private function applyAdvancedFilters($tickets, $filters)
    {
        if (empty($tickets)) {
            return $tickets;
        }

        return array_filter($tickets, function($ticket) use ($filters) {
            // Filtro por fecha desde
            if (!empty($filters['fecha_desde'])) {
                $ticketDate = strtotime($ticket['fecha_creacion']);
                $filterDate = strtotime($filters['fecha_desde']);
                if ($ticketDate < $filterDate) {
                    return false;
                }
            }

            // Filtro por fecha hasta
            if (!empty($filters['fecha_hasta'])) {
                $ticketDate = strtotime($ticket['fecha_creacion']);
                $filterDate = strtotime($filters['fecha_hasta'] . ' 23:59:59');
                if ($ticketDate > $filterDate) {
                    return false;
                }
            }

            // Filtro por cliente
            if (!empty($filters['cliente_id']) && $filters['cliente_id'] !== 'all') {
                if ($ticket['cliente_id'] != $filters['cliente_id']) {
                    return false;
                }
            }

            // Filtro por responsable/agente
            if (!empty($filters['responsable_id']) && $filters['responsable_id'] !== 'all') {
                if ($ticket['responsable_id'] != $filters['responsable_id']) {
                    return false;
                }
            }

            return true;
        });
    }

    /**
     * Lee del formulario el inicio y el fin de la tarea.
     *
     * Son opcionales. Con fecha pero sin hora, el inicio se toma a las 00:00 y
     * el fin a las 23:59, para que el día completo quede dentro.
     *
     * @return array{0: array<string, string|null>, 1: string|null} Datos a
     *         guardar y mensaje de error, si lo hay.
     */
    private function leerPlanificacion(): array
    {
        $datos = [];

        foreach (['inicio' => '00:00', 'fin' => '23:59'] as $extremo => $horaPorDefecto) {
            $fecha = $this->request->getPost('fecha_' . $extremo);

            // El campo no viene en el formulario: no se toca lo que hubiera.
            if ($fecha === null) {
                continue;
            }

            $fecha = trim((string) $fecha);
            $hora  = trim((string) $this->request->getPost('hora_' . $extremo));

            if ($fecha === '') {
                if ($hora !== '') {
                    return [[], "Has puesto hora de {$extremo} pero falta la fecha."];
                }
                $datos['fecha_' . $extremo] = null;
                continue;
            }

            $texto   = $fecha . ' ' . ($hora === '' ? $horaPorDefecto : substr($hora, 0, 5));
            $momento = \DateTime::createFromFormat('!Y-m-d H:i', $texto);

            // La segunda comprobación descarta fechas como el 31 de febrero.
            if (! $momento || $momento->format('Y-m-d H:i') !== $texto) {
                return [[], "La fecha u hora de {$extremo} no es válida."];
            }

            $datos['fecha_' . $extremo] = $momento->format('Y-m-d H:i:s');
        }

        if (! empty($datos['fecha_inicio']) && ! empty($datos['fecha_fin']) && $datos['fecha_fin'] < $datos['fecha_inicio']) {
            return [[], 'El fin no puede ser anterior al inicio.'];
        }

        return [$datos, null];
    }

    public function store()
    {
        $ticketModel = new TicketModel();
        $ticketMovimientoModel = new TicketMovimientoModel();
        $this->notificationModel = new NotificationModel();

        // 1. Recoger datos del formulario
        $clienteId = $this->request->getPost('cliente_id');
        $cliente = $this->clienteModel->find($clienteId);
        
        if (!$cliente) {
            return redirect()->back()->withInput()->with('errors', 'Cliente no válido.');
        }

        $data = [
            'cliente_id'          => $clienteId,
            'responsable_id'      => $this->request->getPost('responsable_id') ?: null,
            'tipo_ticket_id'      => $this->request->getPost('tipo_ticket_id'),
            'prioridad_ticket_id' => $this->request->getPost('prioridad_ticket_id'),
            'estado_ticket_id'    => $this->request->getPost('estado_ticket_id'),
            'descripcion'         => $this->request->getPost('descripcion'),
            'usuario_id'          => session()->get('id'), // Creador del ticket
            'escenario_id'        => $cliente['escenario'] // Heredar escenario del cliente
        ];

        // 2. Validación básica
        if (empty($data['cliente_id']) || empty($data['tipo_ticket_id']) || empty($data['descripcion'])) {
            return redirect()->back()->withInput()->with('errors', 'Campos obligatorios faltantes.');
        }

        [$planificacion, $errorPlanificacion] = $this->leerPlanificacion();
        if ($errorPlanificacion) {
            return redirect()->back()->withInput()->with('errors', $errorPlanificacion);
        }
        $data += $planificacion;
        $textoPlanificacion = TicketModel::textoPlanificacion($data);

        // 3. Insertar Ticket
        $ticketId = $ticketModel->insert($data);

        // 3. Procesar Multimedia (opcional)
        $mediaFiles = [];
        $uploadedFiles = $this->request->getFiles();
        
        if ($ticketId) {
            $ticketDir = FCPATH . 'upload/tickets/' . $ticketId;
            $thumbDir = $ticketDir . '/thumbnails';

            if ($uploadedFiles && isset($uploadedFiles['media'])) {
                foreach ($uploadedFiles['media'] as $file) {
                    if ($file->isValid() && !$file->hasMoved()) {
                        $newName = $file->getRandomName();
                        
                        if (!is_dir($ticketDir)) mkdir($ticketDir, 0777, true);
                        if (!is_dir($thumbDir)) mkdir($thumbDir, 0777, true);

                        $file->move($ticketDir, $newName);
                        
                        $fileType = $file->getClientMimeType();
                        $isImage = strpos($fileType, 'image/') === 0;
                        
                        if ($isImage) {
                            try {
                                \Config\Services::image()
                                    ->withFile($ticketDir . '/' . $newName)
                                    ->fit(100, 100, 'center')
                                    ->save($thumbDir . '/' . $newName);
                            } catch (\Exception $e) {
                                log_message('error', 'Fallo al generar thumbnail: ' . $e->getMessage());
                            }
                        }
                        
                        // Guardamos la ruta relativa incluyendo el ID del ticket
                        $mediaFiles[] = [
                            'filename' => $ticketId . '/' . $newName,
                            'type' => $isImage ? 'image' : 'video'
                        ];
                    }
                }
            }

            // Guardar media en el ticket también
            if (!empty($mediaFiles)) {
                $ticketModel->update($ticketId, ['media' => json_encode($mediaFiles)]);
            }

            // 5. Notificar al responsable y a Dirección.
            //    Sin condición previa: aunque el responsable sea el propio
            //    creador —lo habitual en el PMA, donde cada grupo da de alta
            //    sus incidencias— Dirección tiene que enterarse igual.
            //    notificarA() ya descarta al autor de la acción.
            $firstImg = null;
            if (!empty($mediaFiles)) {
                foreach ($mediaFiles as $m) {
                    if ($m['type'] === 'image') {
                        $firstImg = $m['filename'];
                        break;
                    }
                }
            }

            $this->notificationModel->notificarA(
                [$data['responsable_id'] ?? null],
                [
                    'title'      => 'Nuevo Ticket Asignado',
                    'message'    => $data['descripcion'] . ($textoPlanificacion ? " ({$textoPlanificacion})" : ''),
                    'link'       => "/tickets/detail/{$ticketId}",
                    'icon'       => session()->get('imagen'),
                    'image'      => $firstImg,
                    'created_at' => date('Y-m-d H:i:s'),
                ],
                session()->get('id')
            );

            return redirect()->to('/tickets')->with('success', 'Ticket creado correctamente.');
        } else {
            return redirect()->back()->withInput()->with('errors', $ticketModel->errors());
        }
    }

    public function update($id)
    {
        $ticketModel = new TicketModel();
        $ticketMovimientoModel = new TicketMovimientoModel();
        $usuarioModel = new UsuarioModel();
        $estadoTicketModel = new EstadosTicketModel();

        // Obtener el ticket actual
        $oldTicket = $ticketModel->find($id);

        [$planificacion, $errorPlanificacion] = $this->leerPlanificacion();
        if ($errorPlanificacion) {
            return redirect()->back()->withInput()->with('errors', $errorPlanificacion);
        }

        $data = [
            'cliente_id' => $this->request->getPost('cliente_id'),
            'responsable_id' => $this->request->getPost('responsable_id') ?: null,
            'tipo_ticket_id' => $this->request->getPost('tipo_ticket_id'),
            'prioridad_ticket_id' => $this->request->getPost('prioridad_ticket_id'),
            'estado_ticket_id' => $this->request->getPost('estado_ticket_id'),
            'descripcion' => $this->request->getPost('descripcion'),
            'fecha_creacion' => $this->request->getPost('fecha_ticket'),
            'fecha_inicio_publicacion' => $this->request->getPost('fecha_inicio_publicacion') ?: null,
        ];
        
        // Filtrar los campos vacíos
        $data = array_filter($data, function($value) {
            return !is_null($value) && $value !== '';
        });

        // Después del filtro: aquí un null sí se guarda, para poder quitar la
        // planificación dejando las fechas en blanco.
        $data = array_merge($data, $planificacion);

        // Actualizar el ticket
        $ticketModel->update($id, $data);

        // --- Procesar Archivos (NUEVO: Soporte para imágenes en edición) ---
        $mediaFiles = [];
        $uploadedFiles = $this->request->getFiles();
        if ($uploadedFiles && isset($uploadedFiles['media'])) {
            $ticketDir = FCPATH . 'upload/tickets/' . $id;
            $thumbDir = $ticketDir . '/thumbnails';

            foreach ($uploadedFiles['media'] as $file) {
                if ($file->isValid() && !$file->hasMoved()) {
                    $newName = $file->getRandomName();
                    
                    if (!is_dir($ticketDir)) mkdir($ticketDir, 0777, true);
                    if (!is_dir($thumbDir)) mkdir($thumbDir, 0777, true);

                    $file->move($ticketDir, $newName);
                    
                    $fileType = $file->getClientMimeType();
                    $isImage = strpos($fileType, 'image/') === 0;
                    
                    if ($isImage) {
                        try {
                            \Config\Services::image()
                                ->withFile($ticketDir . '/' . $newName)
                                ->fit(100, 100, 'center')
                                ->save($thumbDir . '/' . $newName);
                        } catch (\Exception $e) {
                            log_message('error', 'Fallo al generar thumbnail: ' . $e->getMessage());
                        }
                    }
                    
                    $mediaFiles[] = [
                        'filename' => $id . '/' . $newName, 
                        'type' => $isImage ? 'image' : 'video'
                    ];
                }
            }
        }

        // Si hay archivos, crear un movimiento para ellos
        if (!empty($mediaFiles)) {
            $ticketMovimientoModel->insert([
                'ticket_id' => $id,
                'tipo_movimiento' => 'Adjuntos',
                'descripcion' => 'Se han añadido nuevos archivos adjuntos.',
                'usuario_id' => session()->get('id'),
                'media' => json_encode($mediaFiles)
            ]);
        }

        // Notificaciones
        $currentUserId = session()->get('id');
        $creatorId = $oldTicket['usuario_id'];
        $responsableId = $data['responsable_id'] ?? $oldTicket['responsable_id'];
        
        $recipients = array_unique([$creatorId, $responsableId]);
        // Filter out nulls and current user
        $recipients = array_filter($recipients, function($uid) use ($currentUserId) {
            return $uid && $uid != $currentUserId;
        });

        // Obtener primera imagen de esta actualización
        $firstImg = null;
        if (!empty($mediaFiles)) {
            foreach ($mediaFiles as $m) {
                if ($m['type'] === 'image') {
                    $firstImg = $m['filename'];
                    break;
                }
            }
        }

        // Determinar mensaje preciso
        $notifMessage = "El ticket #{$id} ha sido actualizado.";
        if (isset($data['descripcion'])) {
            $notifMessage = $data['descripcion'];
        } elseif (isset($data['estado_ticket_id']) && $data['estado_ticket_id'] != $oldTicket['estado_ticket_id']) {
            $nuevoEstado = $this->estadosTicketModel->find($data['estado_ticket_id']);
            $notifMessage = "Estado cambiado a: " . ($nuevoEstado['nombre'] ?? 'Nuevo estado');
        } elseif (!empty($mediaFiles)) {
            $notifMessage = "Se han añadido nuevos archivos adjuntos.";
        }

        $this->notificationModel->notificarA(
            $recipients,
            [
                'title'      => 'Ticket Actualizado',
                'message'    => $notifMessage,
                'link'       => "/tickets/detail/{$id}",
                'icon'       => session()->get('imagen'),
                'image'      => $firstImg,
                'created_at' => date('Y-m-d H:i:s'),
            ],
            $currentUserId
        );

        // Comprobar cambios en el responsable
        if (isset($data['responsable_id']) && $data['responsable_id'] != $oldTicket['responsable_id']) {
            $oldResponsable = $usuarioModel->find($oldTicket['responsable_id']);
            $newResponsable = $usuarioModel->find($data['responsable_id']);
            $nombreOld = (is_array($oldResponsable) && isset($oldResponsable['nombre'])) ? $oldResponsable['nombre'] : 'Sin asignar';
            $nombreNew = (is_array($newResponsable) && isset($newResponsable['nombre'])) ? $newResponsable['nombre'] : 'Sin asignar';

            $movimiento = [
                'ticket_id' => $id,
                'tipo_movimiento' => 'Cambio de Responsable',
                'descripcion' => "Cambio de responsable de {$nombreOld} a {$nombreNew}",
                'auto' => 1,
                'usuario_id' => session()->get('id')
            ];
            $ticketMovimientoModel->insert($movimiento);

            // Resetear Checks porque cambió el responsable
             $ticketModel->update($id, [
                'visto_responsable_at' => null,
                'leido_responsable_at' => null
            ]);
        }

        // Comprobar cambios en el estado
        if (isset($data['estado_ticket_id']) && $data['estado_ticket_id'] != $oldTicket['estado_ticket_id']) {
            $oldEstado = $estadoTicketModel->find($oldTicket['estado_ticket_id']);
            $newEstado = $estadoTicketModel->find($data['estado_ticket_id']);
            $movimiento = [
                'ticket_id' => $id,
                'tipo_movimiento' => 'Cambio de Estado',
                'descripcion' => "Se cambia el estado de {$oldEstado['nombre']} a {$newEstado['nombre']}",
                'auto' => 1,
                'usuario_id' => session()->get('id')
            ];
            $ticketMovimientoModel->insert($movimiento);
        }

        // Comprobar cambios en el inicio o el fin de la tarea
        $antes   = TicketModel::textoPlanificacion($oldTicket);
        $despues = TicketModel::textoPlanificacion(array_merge($oldTicket, $planificacion));
        if ($antes !== $despues) {
            $ticketMovimientoModel->insert([
                'ticket_id' => $id,
                'tipo_movimiento' => 'Cambio de Planificación',
                'descripcion' => $despues ? "Se planifica la tarea: {$despues}" : 'Se quita la planificación de la tarea',
                'auto' => 1,
                'usuario_id' => session()->get('id')
            ]);
        }

        // Comprobar cambios en la programación
        if (isset($data['fecha_inicio_publicacion']) && $data['fecha_inicio_publicacion'] != $oldTicket['fecha_inicio_publicacion']) {
            $movimiento = [
                'ticket_id' => $id,
                'tipo_movimiento' => 'Cambio de Fecha de Publicación',
                'descripcion' => "Se cambia la fecha de publicación a {$data['fecha_inicio_publicacion']}",
                'auto' => 1,
                'usuario_id' => session()->get('id')
            ];
            $ticketMovimientoModel->insert($movimiento);
        }


        return redirect()->to('/tickets');
    }

    public function delete($id)
    {
        $this->ticketModel->delete($id);
        return redirect()->to('/tickets');
    }

    public function close($id)
    {
        $data = [
            'estado_ticket_id' => 3
        ];

        if ($this->ticketModel->update($id, $data)) {
            //$this->crearMovimiento($id, 'Cierre de ticket', $this->ticketModel->find($id)['tipo_ticket_id']);
            return redirect()->to('/tickets/')->with('success', 'Ticket cerrado con éxito.');
        } else {
            return redirect()->back()->with('errors', $this->ticketModel->errors());
        }
    }

    public function create()
    {
         $data = [
            'title' => 'Crear Ticket',
            'clientes' => $this->clienteModel->getClientes(),
            'tipos' => $this->tiposticketModel->findAll(),
            'prioridades' => $this->prioridadesTicketModel->findAll(),
            'estados' => $this->estadosTicketModel->findAll(),
            'usuarios' => $this->usuarioModel->findAll(),
            'usuario_id' => session()->get('id'),
            'content' => 'tickets/form_modern'
        ];

        echo view('templates/layout_modern', $data);
    }

    public function edit($id)
    {
        $userId = session()->get('id');
        // Simple find for now, permission check should be robust
        $ticket = $this->ticketModel->find($id);

        $data = [
            'title' => 'Editar Ticket',
            'ticket' => $ticket,
            'clientes' => $this->clienteModel->getClientes(),
            'tipos' => $this->tiposticketModel->findAll(),
            'prioridades' => $this->prioridadesTicketModel->findAll(),
            'estados' => $this->estadosTicketModel->findAll(),
            'usuarios' => $this->usuarioModel->findAll(),
            'usuario_id' => $userId,
            'content' => 'tickets/form_modern'
        ];

        echo view('templates/layout_modern', $data);
    }

    public function detail($id)
    {
        $ticket = $this->ticketModel->find($id);
        if (!$ticket) {
            return redirect()->to('/tickets')->with('errors', 'Ticket no encontrado.');
        }

        // --- Lógica Check 2: Marcar como Leído (leido_responsable_at) ---
        // Si el usuario actual es el responsable y entra al detalle, marcamos ambos (visto y leído) por si acaso.
        if ($ticket['responsable_id'] == session()->get('id') && empty($ticket['leido_responsable_at'])) {
             $this->ticketModel->update($id, [
                // Si entra directo al detalle sin pasar por lista (link email), también cuenta como visto
                'visto_responsable_at' => $ticket['visto_responsable_at'] ?? date('Y-m-d H:i:s'),
                'leido_responsable_at' => date('Y-m-d H:i:s')
             ]);
             // Actualizamos la variable ticket local para la vista
             $ticket['leido_responsable_at'] = date('Y-m-d H:i:s');
        }

        // Obtener todos los usuarios en una sola consulta
        $usuarios = $this->usuarioModel->findAll();
        $usuariosIndexados = array_column($usuarios, null, 'id');

        // Obtener otros datos relacionados
        $cliente = $this->clienteModel->find($ticket['cliente_id']);
        $estado = $this->estadosTicketModel->find($ticket['estado_ticket_id']);
        $tipo = $this->tiposticketModel->find($ticket['tipo_ticket_id']);
        $prioridad = $this->prioridadesTicketModel->find($ticket['prioridad_ticket_id']);
        
        // Obtener el responsable del array indexado de usuarios
        $responsable = $usuariosIndexados[$ticket['responsable_id']] ?? null;

        $data = [
            'title' => 'Detalle del Ticket',
            'ticket' => $ticket,
            'cliente_nombre' => $cliente['nombre'],
            'usuario_id' => session()->get('id'),
            'usuario_nombre' => $usuariosIndexados[session()->get('id')]['nombre'] ?? 'Usuario Desconocido',
            'usuarios' => $usuarios,
            'estado_nombre' => $estado['nombre'],
            'estados' => $this->estadosTicketModel->findAll(),
            'tipo_ticket_nombre' => $tipo['nombre'],
            'tipos_ticket' => $this->tiposticketModel->findAll(),
            'prioridad_ticket_nombre' => $prioridad['nombre'],
            'responsable_nombre' => $responsable['nombre'] ?? 'No asignado',
            'responsable_imagen' => $responsable['imagen'] ?? '',
            'responsables' => $usuarios,
            'movimientos' => $this->ticketMovimientoModel->getMovimientosWithDetails($id),
            'content' => 'tickets/detail_modern'
        ];

        echo view('templates/layout_modern', $data);
    }

    public function history($id)
    {
        $ticket = $this->ticketModel->find($id);
        $movimientos = $this->ticketMovimientoModel->getMovimientosWithDetails($id);

        $data = [
            'title' => 'Historial del Ticket',
            'ticket' => $ticket,
            'movimientos' => $movimientos,
            'content' => 'tickets/history_modern'
        ];

        echo view('templates/layout_modern', $data);
    }

    /**
     * Informe imprimible de una incidencia, con su historial completo.
     *
     * Los movimientos van del más antiguo al más reciente, al revés que en la
     * pantalla de detalle: en un documento se lee el relato en el orden en que
     * ocurrió, no empezando por el final.
     */
    public function informe($id)
    {
        $ticket = $this->ticketModel->informeDeIncidencia($id);

        if (! $ticket) {
            return redirect()->to('/tickets')->with('errors', 'Incidencia no encontrada.');
        }

        $movimientos = array_reverse($this->ticketMovimientoModel->getMovimientosWithDetails($id));

        $data = [
            'title'       => 'Informe de la incidencia #' . $id,
            'ticket'      => $ticket,
            'movimientos' => $movimientos,
            'content'     => 'tickets/informe',
        ];

        return view('templates/layout_modern', $data);
    }

    public function crearMovimiento($ticketId, $descripcion, $tipoTicketId)
    {
        $data = [
            'ticket_id'      => $ticketId,
            'tipo_ticket_id' => $tipoTicketId,
            'descripcion'    => $descripcion,
            'usuario_id'     => session()->get('id'),
        ];

        $this->ticketMovimientoModel->insert($data);
    }

    public function crearMovimientoActualizacion($ticketId, $oldTicket, $newData)
    {
        $cambios = [];
        foreach ($newData as $key => $value) {
            if (isset($oldTicket[$key]) && $oldTicket[$key] != $value) {
                $cambios[] = "$key: " . $oldTicket[$key] . " -> $value";
            }
        }

        if (!empty($cambios)) {
            $descripcion = "Actualización del ticket: " . implode(", ", $cambios);
            $this->crearMovimiento($ticketId, $descripcion, $newData['tipo_ticket_id'] ?? $oldTicket['tipo_ticket_id']);
        }
    }

    public function actualizarYCrearMovimiento()
    {
        $ticketId = $this->request->getPost('ticket_id');
        $nuevoEstadoId = $this->request->getPost('estado_ticket_id');
        $tipoTicketId = $this->request->getPost('tipo_ticket_id');
        $descripcion = $this->request->getPost('descripcion_movimiento');

        $oldTicket = $this->ticketModel->find($ticketId);
        $data = ['estado_ticket_id' => $nuevoEstadoId];

        if ($this->ticketModel->update($ticketId, $data)) {
            $this->crearMovimiento($ticketId, $descripcion, $tipoTicketId);
            return redirect()->to("/tickets/detail/$ticketId")->with('mensaje', 'Ticket actualizado y movimiento creado con éxito');
        } else {
            return redirect()->back()->with('errors', $this->ticketModel->errors());
        }
    }

    private function usuarioTieneAccesoAEscenario($userId, $escenarioId)
    {
        $db = \Config\Database::connect();
        $builder = $db->table('usuario_escenario');
        $builder->where('usuario_id', $userId)
                ->where('escenario_id', $escenarioId)
                ->where('activo', 1);

        return $builder->countAllResults() > 0;
    }

    private function generateVideoThumbnail($videoPath, $thumbnailPath)
    {
        // Asegúrate de que FFmpeg esté instalado en tu servidor
        $ffmpeg = '/usr/bin/ffmpeg'; // Ajusta esta ruta según la ubicación de FFmpeg en tu servidor

        // Comando para generar el thumbnail
        $command = "$ffmpeg -i $videoPath -ss 00:00:01 -vframes 1 -an -vf scale=100:100 $thumbnailPath";

        // Ejecutar el comando
        exec($command, $output, $returnVar);

        // Verificar si el thumbnail se generó correctamente
        if ($returnVar !== 0 || !file_exists($thumbnailPath)) {
            log_message('error', 'Error al generar el thumbnail del video: ' . implode("\n", $output));
            return false;
        }

        return true;
    }

    private function getEscenariosActivos()
    {
        $userId = session()->get('id');

        $db = \Config\Database::connect();
        $builder = $db->table('usuario_escenario');
        $builder->select('escenario_id')
                ->where('usuario_id', $userId)
                ->where('activo', 1);
        $query = $builder->get();
        return array_column($query->getResultArray(), 'escenario_id');
    }
}