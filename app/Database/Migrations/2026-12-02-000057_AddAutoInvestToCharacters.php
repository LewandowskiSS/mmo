<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Авто-инвестирование добычи золота: процент от наград (бои, задания, вехи),
 * который автоматически уходит на инвестиционный вклад до лимита 1 000 000.
 * Только аддитивная колонка, данные персонажей не трогаются.
 */
class AddAutoInvestToCharacters extends Migration
{
    public function up(): void
    {
        $exists = $this->db->query("SHOW COLUMNS FROM characters LIKE 'auto_invest_percent'")->getNumRows();
        if ($exists === 0) {
            $this->forge->addColumn('characters', [
                'auto_invest_percent' => [
                    'type'       => 'TINYINT',
                    'constraint' => 3,
                    'unsigned'   => true,
                    'default'    => 0,
                    'null'       => false,
                    'after'      => 'last_interest_at',
                ],
            ]);
        }
    }

    public function down(): void
    {
        if ($this->db->query("SHOW COLUMNS FROM characters LIKE 'auto_invest_percent'")->getNumRows() > 0) {
            $this->forge->dropColumn('characters', 'auto_invest_percent');
        }
    }
}
