<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Жалобы на сообщения чата и журнал удалений (`chat_deletions`).
 *
 * Только новые таблицы — `characters`/`inventory`/`storage`/`chat_messages` не меняются
 * и не очищаются. Сами сообщения не удаляются физически: у `chat_messages` уже есть
 * логический флаг `is_deleted`, история удалений остаётся в `chat_deletions` (аудит).
 */
class CreateChatReportsAndPlayerActions extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('chat_reports')) {
            $this->forge->addField([
                'id'              => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
                'message_id'      => ['type' => 'BIGINT', 'unsigned' => true],
                'channel'         => ['type' => 'VARCHAR', 'constraint' => 20],
                'reporter_id'     => ['type' => 'INT', 'unsigned' => true],
                'reported_id'     => ['type' => 'INT', 'unsigned' => true],
                'reason'          => ['type' => 'VARCHAR', 'constraint' => 40, 'default' => 'other'],
                'status'          => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => 'pending'],
                'created_at'      => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['message_id', 'reporter_id'], false, true, 'uniq_chat_report_message_reporter');
            $this->forge->addKey('message_id', false, false, 'idx_chat_report_message');
            $this->forge->addKey('reported_id', false, false, 'idx_chat_report_reported');
            $this->forge->createTable('chat_reports');
        }

        if (! $this->db->tableExists('chat_deletions')) {
            $this->forge->addField([
                'id'           => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
                'message_id'   => ['type' => 'BIGINT', 'unsigned' => true],
                'channel'      => ['type' => 'VARCHAR', 'constraint' => 20],
                'author_id'    => ['type' => 'INT', 'unsigned' => true],
                'deleted_by'   => ['type' => 'INT', 'unsigned' => true],
                'created_at'   => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['message_id', 'deleted_by'], false, true, 'uniq_chat_deletion_message_actor');
            $this->forge->addKey('message_id', false, false, 'idx_chat_deletion_message');
            $this->forge->createTable('chat_deletions');
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('chat_deletions', true);
        $this->forge->dropTable('chat_reports', true);
    }
}
