<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Por dónde entró cada ticket y cada movimiento: `web` o `api`.
 *
 * Lo anterior a esta migración queda a NULL, porque no se sabe. Después el
 * valor por defecto pasa a ser `web`: solo la API escribe otro.
 */
class AddOrigenToTickets extends Migration
{
    private const TABLAS = ['tickets', 'ticket_movimientos'];

    public function up()
    {
        foreach (self::TABLAS as $tabla) {
            $this->forge->addColumn($tabla, [
                'origen' => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => true, 'default' => null],
            ]);
            $this->db->query("ALTER TABLE {$tabla} ALTER COLUMN origen SET DEFAULT 'web'");
        }
    }

    public function down()
    {
        foreach (self::TABLAS as $tabla) {
            $this->forge->dropColumn($tabla, 'origen');
        }
    }
}
