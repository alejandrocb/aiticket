<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Inicio y fin de un ticket planificado como tarea.
 *
 * No se reutiliza `fecha_inicio_publicacion` porque significa otra cosa: esa
 * columna oculta el ticket hasta que llega su fecha, y una tarea planificada
 * tiene que verse desde el primer momento.
 *
 * Las dos son opcionales. Guardan la hora tal como se escribe en el
 * formulario, que es la hora de Canarias, sin conversión de zona.
 */
class AddInicioFinToTickets extends Migration
{
    public function up()
    {
        $this->forge->addColumn('tickets', [
            'fecha_inicio' => [
                'type'    => 'DATETIME',
                'null'    => true,
                'default' => null,
                'after'   => 'fecha_inicio_publicacion',
            ],
            'fecha_fin' => [
                'type'    => 'DATETIME',
                'null'    => true,
                'default' => null,
                'after'   => 'fecha_inicio',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('tickets', ['fecha_inicio', 'fecha_fin']);
    }
}
