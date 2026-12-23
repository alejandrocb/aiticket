<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Claves de la API por usuario, cada una con sus escenarios.
 *
 * Los escenarios van en la clave y no se leen de `usuario_escenario` porque
 * allí `activo` lo cambia el propio usuario desde su perfil: ocultar un
 * escenario en la web dejaría sin datos a una integración, y activarlo le
 * daría acceso a más de lo que decidió el administrador.
 */
class CreateApiClaves extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
            'nombre'        => ['type' => 'VARCHAR', 'constraint' => 100],
            'usuario_id'    => ['type' => 'INT', 'constraint' => 11],
            // Principio de la clave, para reconocerla en el listado.
            'prefijo'       => ['type' => 'VARCHAR', 'constraint' => 16],
            // SHA-256 de la clave: la clave en sí no se guarda.
            'hash'          => ['type' => 'CHAR', 'constraint' => 64],
            'solo_lectura'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'creada_por'    => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'creada_at'     => ['type' => 'DATETIME'],
            'caduca_at'     => ['type' => 'DATETIME', 'null' => true],
            'ultimo_uso_at' => ['type' => 'DATETIME', 'null' => true],
            'anulada_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('hash');
        $this->forge->addForeignKey('usuario_id', 'usuarios', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('creada_por', 'usuarios', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('api_claves');

        $this->forge->addField([
            'clave_id'     => ['type' => 'INT', 'constraint' => 11],
            'escenario_id' => ['type' => 'INT', 'constraint' => 11],
        ]);
        $this->forge->addKey(['clave_id', 'escenario_id'], true);
        $this->forge->addForeignKey('clave_id', 'api_claves', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('escenario_id', 'escenarios', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('api_clave_escenario');
    }

    public function down()
    {
        $this->forge->dropTable('api_clave_escenario');
        $this->forge->dropTable('api_claves');
    }
}
