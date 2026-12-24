<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Creaciones hechas por la API con `Idempotency-Key`, para que un reintento
 * devuelva la respuesta original en vez de crear otro registro.
 */
class CreateApiPeticiones extends Migration
{
    public function up()
    {
        $this->forge->addField([
            // 0 es la clave general del .env; por eso no hay clave foránea.
            'clave_id'   => ['type' => 'INT', 'constraint' => 11],
            // Binario para que distinga mayúsculas de minúsculas.
            'referencia' => ['type' => 'VARBINARY', 'constraint' => 100],
            // SHA-256 de la operación y sus datos.
            'huella'     => ['type' => 'CHAR', 'constraint' => 64],
            'codigo'     => ['type' => 'SMALLINT', 'null' => true],
            'respuesta'  => ['type' => 'TEXT', 'null' => true],
            'creada_at'  => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey(['clave_id', 'referencia'], true);
        // La reserva y lo creado se confirman juntos: hace falta InnoDB.
        $this->forge->createTable('api_peticiones', false, ['ENGINE' => 'InnoDB']);
    }

    public function down()
    {
        $this->forge->dropTable('api_peticiones');
    }
}
