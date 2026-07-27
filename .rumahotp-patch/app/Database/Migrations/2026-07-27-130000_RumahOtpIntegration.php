<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class RumahOtpIntegration extends Migration
{
    public function up()
    {
        $this->forge->modifyColumn('orders_turbootp', [
            'order_id' => [
                'type' => 'VARCHAR',
                'constraint' => 100,
                'null' => true,
            ],
            'sms' => [
                'type' => 'TEXT',
                'null' => true,
            ],
        ]);

        $this->forge->addColumn('orders_turbootp', [
            'operator_name' => [
                'type' => 'VARCHAR',
                'constraint' => 100,
                'null' => true,
                'after' => 'service_name',
            ],
            'country' => [
                'type' => 'VARCHAR',
                'constraint' => 100,
                'null' => true,
                'after' => 'operator_name',
            ],
        ]);

        $this->forge->addColumn('services_turbootp', [
            'stock' => [
                'type' => 'INT',
                'constraint' => 11,
                'default' => 0,
                'after' => 'profit',
            ],
            'number_id' => [
                'type' => 'VARCHAR',
                'constraint' => 100,
                'null' => true,
                'after' => 'stock',
            ],
            'provider_id' => [
                'type' => 'VARCHAR',
                'constraint' => 100,
                'null' => true,
                'after' => 'number_id',
            ],
            'operator_id' => [
                'type' => 'VARCHAR',
                'constraint' => 100,
                'null' => true,
                'after' => 'provider_id',
            ],
            'country_name' => [
                'type' => 'VARCHAR',
                'constraint' => 100,
                'null' => true,
                'after' => 'operator_id',
            ],
        ]);

        $this->db->query('ALTER TABLE `orders_turbootp` ENGINE=InnoDB');
        $this->db->query('ALTER TABLE `services_turbootp` ENGINE=InnoDB');
        $this->db->query('ALTER TABLE `riwayat_saldo` ENGINE=InnoDB');
        $this->db->query('ALTER TABLE `user` ENGINE=InnoDB');
    }

    public function down()
    {
        $this->forge->dropColumn('orders_turbootp', ['operator_name', 'country']);
        $this->forge->modifyColumn('orders_turbootp', [
            'order_id' => [
                'type' => 'INT',
                'constraint' => 11,
                'null' => true,
            ],
            'sms' => [
                'type' => 'VARCHAR',
                'constraint' => 100,
                'null' => true,
            ],
        ]);

        $this->forge->dropColumn('services_turbootp', [
            'stock',
            'number_id',
            'provider_id',
            'operator_id',
            'country_name',
        ]);
    }
}
