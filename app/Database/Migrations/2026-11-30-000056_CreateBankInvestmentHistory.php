<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateBankInvestmentHistory extends Migration
{
    public function up(): void
    {
        if ($this->db->tableExists('bank_investment_history')) {
            return;
        }

        $this->forge->addField([
            'id'              => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'character_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'balance_after'   => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
            'event_type'      => ['type' => 'VARCHAR', 'constraint' => 16], // deposit, withdraw, interest
            'recorded_at'     => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('character_id');
        $this->forge->createTable('bank_investment_history');
    }

    public function down(): void
    {
        $this->forge->dropTable('bank_investment_history', true);
    }
}