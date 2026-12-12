<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateChatMessagesTable extends Migration
{
    public function up(): void
    {
        if ($this->db->tableExists('chat_messages')) {
            return;
        }

        $this->forge->addField([
            'id'           => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'channel'      => ['type' => 'VARCHAR', 'constraint' => 20],
            'character_id' => ['type' => 'INT', 'unsigned' => true],
            'message'      => ['type' => 'VARCHAR', 'constraint' => 300],
            'is_deleted'   => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 0],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addKey(['channel', 'id'], false, false, 'idx_chat_channel_id');
        $this->forge->addKey('character_id', false, false, 'idx_chat_character');
        $this->forge->createTable('chat_messages');
    }

    public function down(): void
    {
        $this->forge->dropTable('chat_messages', true);
    }
}
