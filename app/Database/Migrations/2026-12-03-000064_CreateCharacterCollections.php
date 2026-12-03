<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateCharacterCollections extends Migration
{
    public function up(): void
    {
        $this->db->query("CREATE TABLE IF NOT EXISTS character_collections (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, character_id INT UNSIGNED NOT NULL, entity_type VARCHAR(16) NOT NULL, entity_id INT UNSIGNED NOT NULL, unlocked_at DATETIME NOT NULL, UNIQUE KEY uq_collection (character_id, entity_type, entity_id), KEY idx_collection_character (character_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->query("CREATE TABLE IF NOT EXISTS character_collection_chests (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, character_id INT UNSIGNED NOT NULL, entity_type VARCHAR(16) NOT NULL, milestone INT UNSIGNED NOT NULL, claimed_at DATETIME NOT NULL, UNIQUE KEY uq_collection_chest (character_id, entity_type, milestone)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        foreach (['inventory', 'storage'] as $table) {
            if ($this->db->tableExists($table)) {
                $this->db->query("INSERT IGNORE INTO character_collections (character_id, entity_type, entity_id, unlocked_at) SELECT DISTINCT character_id, 'item', item_id, NOW() FROM {$table} WHERE quantity > 0");
            }
        }
        if ($this->db->tableExists('market_listings')) {
            $this->db->query("INSERT IGNORE INTO character_collections (character_id, entity_type, entity_id, unlocked_at) SELECT DISTINCT seller_id, 'item', item_id, NOW() FROM market_listings WHERE status = 'active'");
        }
        $this->db->query("INSERT IGNORE INTO character_collections (character_id, entity_type, entity_id, unlocked_at) SELECT c.id, k.type, k.id, NOW() FROM characters c JOIN character_cosmetics k ON k.character_id IS NULL AND ((k.type = 'background' AND (k.code = 'bg_default' OR k.image_path = c.profile_bg)) OR (k.type = 'avatar' AND (k.code = 'avatar_default' OR k.image_path = c.profile_avatar)))");
    }

    public function down(): void
    {
        // Collection progress and claimed rewards must survive rollbacks.
    }
}
