<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Приют (/orphanage): источники и комиссии пожертвований.
 *
 * Аддитивные колонки в `orphanage_contributions` (progress/очередей не касаемся):
 *  - `currency`        VARCHAR(20) DEFAULT 'gold' — gold | bank_gold | diamonds;
 *  - `fee_paid`        BIGINT UNSIGNED DEFAULT 0 — уплаченная комиссия в золоте;
 *  - `diamonds_amount` INT UNSIGNED DEFAULT 0    — вложенные изумруды.
 *
 * `down()` удаляет только эти три колонки, строки вкладов не удаляются.
 */
class AddCurrencyToOrphanageContributions extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('currency', 'orphanage_contributions')) {
            $this->forge->addColumn('orphanage_contributions', [
                'currency' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 20,
                    'null'       => false,
                    'default'    => 'gold',
                    'after'      => 'gold_amount',
                ],
            ]);
        }
        if (! $this->db->fieldExists('fee_paid', 'orphanage_contributions')) {
            $this->forge->addColumn('orphanage_contributions', [
                'fee_paid' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => false,
                    'default'    => 0,
                    'after'      => 'currency',
                ],
            ]);
        }
        if (! $this->db->fieldExists('diamonds_amount', 'orphanage_contributions')) {
            $this->forge->addColumn('orphanage_contributions', [
                'diamonds_amount' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'unsigned'   => true,
                    'null'       => false,
                    'default'    => 0,
                    'after'      => 'fee_paid',
                ],
            ]);
        }
    }

    public function down(): void
    {
        foreach (['diamonds_amount', 'fee_paid', 'currency'] as $col) {
            if ($this->db->fieldExists($col, 'orphanage_contributions')) {
                $this->forge->dropColumn('orphanage_contributions', $col);
            }
        }
    }
}
