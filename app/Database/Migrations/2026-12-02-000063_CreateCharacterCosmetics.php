<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Косметика профиля: фоны и пиксельные аватары персонажа.
 *
 * - `characters.profile_bg`     — путь фона (по умолчанию `img/bg/default.png`);
 * - `characters.profile_avatar` — путь аватара (по умолчанию `img/avatars/default.png`);
 * - `character_cosmetics` — задел под страницу «Коллекции» (Collections):
 *   каталог косметики (`type = avatar|background`, `code`, `name`, `rarity`,
 *   `image_path`, `value`) + разблокировка на персонажа (`unlocked_at`).
 *   Строка с `character_id = NULL` — общеколлекционный шаблон косметики.
 *
 * Миграция ТОЛЬКО добавляет колонки с безопасным default и создаёт новую
 * таблицу; прогресс персонажей, инвентарь и Хранилище не затрагиваются.
 */
class CreateCharacterCosmetics extends Migration
{
    public function up(): void
    {
        $columns = [
            'profile_bg' => [
                'type'       => 'VARCHAR',
                'constraint' => 120,
                'null'       => false,
                'default'    => 'img/bg/default.png',
                'after'      => 'gender',
            ],
            'profile_avatar' => [
                'type'       => 'VARCHAR',
                'constraint' => 120,
                'null'       => false,
                'default'    => 'img/avatars/default.png',
                'after'      => 'profile_bg',
            ],
        ];

        foreach ($columns as $name => $definition) {
            if (! $this->db->fieldExists($name, 'characters')) {
                $this->forge->addColumn('characters', [$name => $definition]);
            }
        }

        if (! $this->db->tableExists('character_cosmetics')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'INT',
                    'constraint'     => 11,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'character_id' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'unsigned'   => true,
                    'null'       => true,
                ],
                'type' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 16,
                    'null'       => false,
                    'default'    => 'background',
                ],
                'code' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 64,
                    'null'       => false,
                ],
                'name' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 120,
                    'null'       => false,
                    'default'    => '',
                ],
                'rarity' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 16,
                    'null'       => false,
                    'default'    => 'common',
                ],
                'image_path' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 120,
                    'null'       => false,
                    'default'    => '',
                ],
                'value' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'unsigned'   => true,
                    'null'       => false,
                    'default'    => 0,
                ],
                'unlocked_at' => [
                    'type' => 'DATETIME',
                    'null' => true,
                ],
                'created_at' => [
                    'type' => 'DATETIME',
                    'null' => true,
                ],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['character_id', 'type', 'code'], false, false, 'idx_cosmetics_char_type');
            $this->forge->addKey(['type', 'code'], false, false, 'idx_cosmetics_type_code');
            $this->forge->createTable('character_cosmetics', true);
        }
    }

    public function down(): void
    {
        if ($this->db->tableExists('character_cosmetics')) {
            $this->forge->dropTable('character_cosmetics', true);
        }
        foreach (['profile_avatar', 'profile_bg'] as $column) {
            if ($this->db->fieldExists($column, 'characters')) {
                $this->forge->dropColumn('characters', $column);
            }
        }
    }
}
