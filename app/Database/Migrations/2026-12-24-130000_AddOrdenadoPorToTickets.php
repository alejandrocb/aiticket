<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Persona que ordenó crear el ticket a través de la API.
 *
 * No es `usuario_id`, que es el usuario de la clave (la integración), ni
 * `responsable_id`, que es a quien se le asigna. Queda a NULL en los tickets
 * creados desde la web: ahí quien lo crea y quien lo ordena son el mismo.
 */
class AddOrdenadoPorToTickets extends Migration
{
    public function up()
    {
        $this->forge->addColumn('tickets', [
            'ordenado_por_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => true,
                'default'    => null,
                'after'      => 'usuario_id',
            ],
        ]);
        $this->db->query('ALTER TABLE tickets ADD CONSTRAINT tickets_ordenado_por_fk FOREIGN KEY (ordenado_por_id) REFERENCES usuarios (id) ON DELETE SET NULL ON UPDATE CASCADE');
    }

    public function down()
    {
        $this->forge->dropForeignKey('tickets', 'tickets_ordenado_por_fk');
        $this->forge->dropColumn('tickets', 'ordenado_por_id');
    }
}
