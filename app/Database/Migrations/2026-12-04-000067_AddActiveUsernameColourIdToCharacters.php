<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Аддитивное поле `characters.active_username_colour_id` — ссылка на активный
 * стиль цвета никнейма (NULL — стандартный цвет). Только addColumn.
 */
class AddActiveUsernameColourIdToCharacters extends Migration
{
    public function up(): void
    {
        if ($this->db->tableExists('characters')
            && ! $this->db->fieldExists('active_username_colour_id', 'characters')) {
            $this->forge->addColumn('characters', [
                'active_username_colour_id' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'unsigned'   => true,
                    'null'       => true,
                    'default'    => null,
                ],
            ]);
        }
    }

    public function down(): void
    {
        if ($this->db->fieldExists('active_username_colour_id', 'characters')) {
            $this->forge->dropColumn('characters', 'active_username_colour_id');
        }
    }
}