<?php

namespace App\Controllers;

use App\Libraries\Adjuntos as Almacen;
use CodeIgniter\Controller;

/** Adjuntos de los tickets, solo para quien ha iniciado sesión. */
class Adjuntos extends Controller
{
    public function ver(string ...$partes)
    {
        // Se suelta la sesión: una página con muchas imágenes las pide a la
        // vez y, con la sesión abierta, esperarían unas a otras.
        session()->close();

        return Almacen::servir($this->response, implode('/', $partes));
    }
}
