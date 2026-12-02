<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Журнал выданных наград за уровни навыка «Плавильня».
 *
 * `characters.craft_rewards_claimed` — CSV-список уже оплаченных порогов
 * (5,10,15,...,100). Нужен, чтобы при прыжке уровня через несколько порогов
 * (например, 9 → 16) награды за 10 и 15 выдавались один раз и никогда не
 * повторялись, при этом старый маркер `crafting_claimed_level` (последний
 * забранный порог) продолжает работать как «до этого уровня всё получено».
 *
 * Миграция ТОЛЬКО добавляет колонку с безопасным default ('') —
 * прогресс персонажей, инвентарь и Хранилище не затрагиваются.
 */
class AddCraftRewardsClaimedToCharacters extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('craft_rewards_claimed', 'characters')) {
            $this->forge->addColumn('characters', [
                'craft_rewards_claimed' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => false,
                    'default'    => '',
                    'after'      => 'crafting_claimed_level',
                ],
            ]);
        }
    }

    public function down(): void
    {
        if ($this->db->fieldExists('craft_rewards_claimed', 'characters')) {
            $this->forge->dropColumn('characters', 'craft_rewards_claimed');
        }
    }
}
