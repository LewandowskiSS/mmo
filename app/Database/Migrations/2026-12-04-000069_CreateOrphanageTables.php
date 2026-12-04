<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Приют (/orphanage): суточные циклы фонда пожертвований и вклады игроков.
 *
 * Только новые таблицы — существующие characters/inventory/storage не
 * изменяются и не очищаются. `down()` удаляет лишь эти две таблицы.
 */
class CreateOrphanageTables extends Migration
{
    public function up(): void
    {
        $this->db->query("CREATE TABLE IF NOT EXISTS orphanage_cycles (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, cycle_date DATE NOT NULL, total_gold BIGINT UNSIGNED NOT NULL DEFAULT 0, tier1_goal BIGINT UNSIGNED NOT NULL DEFAULT 2000000, tier2_goal BIGINT UNSIGNED NOT NULL DEFAULT 6000000, tier3_goal BIGINT UNSIGNED NOT NULL DEFAULT 15000000, updated_at DATETIME NULL, UNIQUE KEY uq_orphanage_cycle_date (cycle_date)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $this->db->query("CREATE TABLE IF NOT EXISTS orphanage_contributions (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, cycle_date DATE NOT NULL, character_id INT UNSIGNED NOT NULL, gold_amount BIGINT UNSIGNED NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, KEY idx_orphanage_contrib_date (cycle_date), KEY idx_orphanage_contrib_character (character_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public function down(): void
    {
        $this->db->query('DROP TABLE IF EXISTS orphanage_contributions');
        $this->db->query('DROP TABLE IF EXISTS orphanage_cycles');
    }
}
