<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Лоты «Рынка игроков» (активные и завершённые).
 *
 * Цена фиксируется ЗА ЕДИНИЦУ (`price`), итог покупки = price * quantity.
 * Позиция (item_level / rolled_value) вынесена в отдельные колонки: без неё
 * экземпляр экипировки нельзя выдать покупателю без потери стата.
 * Миграция строго аддитивная — только создание новой таблицы.
 */
class CreateMarketListingsTable extends Migration
{
    public function up(): void
    {
        if ($this->db->tableExists('market_listings')) {
            return;
        }

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'seller_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'item_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'quantity' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 1],
            // Цена за 1 единицу.
            'price' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
            // Экземплярные параметры (экипировка/инструменты), для материалов — 0.
            'item_level' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'rolled_value' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'status' => ['type' => 'ENUM', 'constraint' => ['active', 'sold', 'cancelled'], 'default' => 'active'],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'sold_at' => ['type' => 'DATETIME', 'null' => true],
            'buyer_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('seller_id', false, false, 'idx_market_listings_seller');
        $this->forge->addKey('item_id', false, false, 'idx_market_listings_item');
        $this->forge->addKey('status', false, false, 'idx_market_listings_status');
        $this->forge->addKey(['status', 'item_id', 'price'], false, false, 'idx_market_listings_status_item_price');
        $this->forge->createTable('market_listings', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('market_listings', true);
    }
}
