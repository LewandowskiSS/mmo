<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Блокировка предмета в инвентаре (`inventory.is_locked`).
 * Заблокированный предмет нельзя быстро продать NPC, выставить на рынок
 * или переместить. Миграция только добавляет колонку с безопасным default
 * (0 — все существующие предметы игроков остаются доступными) и индекс.
 */
class AddInventoryLockToInventory extends Migration
{
    public function up(): void
    {
        if ($this->db->tableExists('inventory') && ! $this->db->fieldExists('is_locked', 'inventory')) {
            $this->forge->addColumn('inventory', [
                'is_locked' => [
                    'type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true,
                    'null' => false, 'default' => 0, 'after' => 'equipped',
                ],
            ]);
        }

        if ($this->db->tableExists('inventory')
            && $this->db->query("SHOW INDEX FROM inventory WHERE Key_name = 'idx_inventory_locked'")->getNumRows() === 0
        ) {
            $this->db->query('CREATE INDEX idx_inventory_locked ON inventory (character_id, is_locked)');
        }
    }

    public function down(): void
    {
        if ($this->db->tableExists('inventory') && $this->db->fieldExists('is_locked', 'inventory')) {
            $this->forge->dropColumn('inventory', 'is_locked');
        }
    }
}
