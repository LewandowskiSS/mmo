<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Аддитивные поля очков квестов `characters.quest_points` и `max_quest_points`
 * (нужны товарам Изумрудного магазина: восстановление/расширение очков квестов).
 * Только addColumn с безопасным default.
 */
class AddQuestPointsToCharacters extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('quest_points', 'characters')) {
            $this->forge->addColumn('characters', [
                'quest_points' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'unsigned'   => true,
                    'null'       => false,
                    'default'    => 5,
                ],
            ]);
        }
        if (! $this->db->fieldExists('max_quest_points', 'characters')) {
            $this->forge->addColumn('characters', [
                'max_quest_points' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'unsigned'   => true,
                    'null'       => false,
                    'default'    => 5,
                ],
            ]);
        }
    }

    public function down(): void
    {
        if ($this->db->fieldExists('quest_points', 'characters')) {
            $this->forge->dropColumn('characters', 'quest_points');
        }
        if ($this->db->fieldExists('max_quest_points', 'characters')) {
            $this->forge->dropColumn('characters', 'max_quest_points');
        }
    }
}