<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Таблица сохранённых стилей цвета никнейма `character_username_colours`.
 * Только новая таблица; существующие данные игроков не затрагиваются.
 */
class CreateCharacterUsernameColours extends Migration
{
    public function up(): void
    {
        if ($this->db->tableExists('character_username_colours')) {
            return;
        }

        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'character_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'style_type' => ['type' => 'VARCHAR', 'constraint' => 20],
            'preset_code' => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'angle' => ['type' => 'SMALLINT', 'constraint' => 5, 'unsigned' => true, 'default' => 90],
            'colors_json' => ['type' => 'TEXT', 'null' => true],
            'is_equipped' => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addKey('character_id', false, false, 'idx_username_colours_character');
        $this->forge->createTable('character_username_colours');
    }

    public function down(): void
    {
        $this->forge->dropTable('character_username_colours', true);
    }
}