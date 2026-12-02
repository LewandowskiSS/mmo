<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddInvestmentToCharacters extends Migration
{
    public function up(): void
    {
        // Добавление полей инвестиционного вклада в таблицу characters
        $cols = $this->db->query("SHOW COLUMNS FROM characters LIKE 'invested_gold'")->getNumRows();
        if ($cols === 0) {
            $this->forge->addColumn('characters', [
                'invested_gold'     => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0, 'after' => 'bank_balance'],
                'last_interest_at'  => ['type' => 'DATETIME', 'null' => true, 'after' => 'invested_gold'],
            ]);
        }
    }

    public function down(): void
    {
        $this->forge->dropColumn('characters', ['invested_gold', 'last_interest_at']);
    }
}