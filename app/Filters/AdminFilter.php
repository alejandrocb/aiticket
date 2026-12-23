<?php

namespace App\Filters;

use App\Models\UsuarioModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/** Solo administradores. */
class AdminFilter implements FilterInterface
{
    public const ROL_ADMIN = 1;

    public function before(RequestInterface $request, $arguments = null)
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to('/login');
        }

        // Se mira en la base de datos y no en la sesión: a quien se le quita
        // el rol deja de ser administrador al momento, sin esperar a que salga.
        $usuario = (new UsuarioModel())->find((int) session()->get('id'));

        if ((int) ($usuario['tipo_usuario_id'] ?? 0) !== self::ROL_ADMIN) {
            return redirect()->to('/');
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
