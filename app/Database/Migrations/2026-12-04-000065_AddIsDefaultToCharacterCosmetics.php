<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Аддитивное поле `character_cosmetics.is_default` (1 — фон стартового набора).
 * Только addColumn с безопасным default; существующие записи каталога не удаляются.
 */
class AddIsDefaultToCharacterCosmetics extends Migration
{
    public function up(): void
    {
        if ($this->db->tableExists('character_cosmetics')
            && ! $this->db->fieldExists('is_default', 'character_cosmetics')) {
            $this->forge->addColumn('character_cosmetics', [
                'is_default' => [
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'unsigned'   => true,
                    'null'       => false,
                    'default'    => 0,
                    'after'      => 'value',
                ],
            ]);
        }
    }

    public function down(): void
    {
        if ($this->db->fieldExists('is_default', 'character_cosmetics')) {
            $this->forge->dropColumn('character_cosmetics', 'is_default');
        }
    }
}
