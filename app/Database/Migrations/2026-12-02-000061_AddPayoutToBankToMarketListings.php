<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Настройка выплаты продавцу для лота рынка (`market_listings.payout_to_bank`).
 *
 * 0 — выручка зачисляется продавцу в КОШЕЛЁК без комиссии;
 * 1 — выручка зачисляется на банковский счёт продавца с удержанием 2.5%
 *     (и записью в `bank_transactions`).
 *
 * Миграция только добавляет колонку с безопасным default (0 — все уже
 * выставленные лоты сохраняют прежнее поведение), существующие строки
 * `market_listings`/`inventory`/`items` не изменяются и не удаляются.
 */
class AddPayoutToBankToMarketListings extends Migration
{
    public function up(): void
    {
        if ($this->db->tableExists('market_listings') && ! $this->db->fieldExists('payout_to_bank', 'market_listings')) {
            $this->forge->addColumn('market_listings', [
                'payout_to_bank' => [
                    'type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true,
                    'null' => false, 'default' => 0, 'after' => 'rolled_value',
                ],
            ]);
        }
    }

    public function down(): void
    {
        if ($this->db->tableExists('market_listings') && $this->db->fieldExists('payout_to_bank', 'market_listings')) {
            $this->forge->dropColumn('market_listings', 'payout_to_bank');
        }
    }
}
