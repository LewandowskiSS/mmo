<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Журнал завершённых сделок Рынка игроков (история и график цен).
 * Только аддитивная: создание новой таблицы, без изменения существующих.
 */
class CreateMarketHistoryTable extends Migration
{
    public function up(): void
    {
        if ($this->db->tableExists('market_history')) {
            return;
        }

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'listing_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
            'item_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'seller_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'buyer_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'quantity' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 1],
            'unit_price' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
            'total_price' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
            'fee_paid' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            'sold_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('item_id', false, false, 'idx_market_history_item');
        $this->forge->addKey('seller_id', false, false, 'idx_market_history_seller');
        $this->forge->addKey('buyer_id', false, false, 'idx_market_history_buyer');
        $this->forge->addKey('sold_at', false, false, 'idx_market_history_sold_at');
        $this->forge->createTable('market_history', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('market_history', true);
    }
}
