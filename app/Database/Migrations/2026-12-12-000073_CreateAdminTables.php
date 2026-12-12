<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateAdminTables extends Migration
{
    public function up(): void
    {
        // 1. admin_staff — сотрудники и права
        if (! $this->db->tableExists('admin_staff')) {
            $this->forge->addField([
                'id'             => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
                'user_id'        => ['type' => 'INT', 'unsigned' => true, 'null' => false],
                'role'           => ['type' => 'VARCHAR', 'constraint' => 32, 'null' => false],
                'permissions'    => ['type' => 'JSON', 'null' => false, 'default' => '["*"]'],
                'key_hash'       => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
                'key_prefix'     => ['type' => 'VARCHAR', 'constraint' => 16, 'null' => true],
                'key_expires_at' => ['type' => 'DATETIME', 'null' => true],
                'is_active'      => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'null' => false, 'default' => 1],
                'created_by'     => ['type' => 'INT', 'unsigned' => true, 'null' => true],
                'created_at'     => ['type' => 'DATETIME', 'null' => true],
                'updated_at'     => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('user_id', false, true);
            $this->forge->createTable('admin_staff');
        }

        // 2. game_settings — динамические настройки
        if (! $this->db->tableExists('game_settings')) {
            $this->forge->addField([
                'setting_key'   => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => false],
                'setting_group' => ['type' => 'VARCHAR', 'constraint' => 32, 'null' => false],
                'setting_value' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => false],
                'value_type'    => ['type' => 'VARCHAR', 'constraint' => 16, 'null' => false],
                'label'         => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
                'updated_by'    => ['type' => 'INT', 'unsigned' => true, 'null' => true],
                'updated_at'    => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('setting_key', true);
            $this->forge->addKey('setting_group', false, false, 'idx_settings_group');
            $this->forge->createTable('game_settings');
        }

        // 3. admin_audit_logs — журнал действий
        if (! $this->db->tableExists('admin_audit_logs')) {
            $this->forge->addField([
                'id'            => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
                'admin_user_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
                'action'        => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
                'target_type'   => ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true],
                'target_id'     => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
                'details'       => ['type' => 'JSON', 'null' => true],
                'ip_address'    => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
                'created_at'    => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('admin_user_id', false, false, 'idx_admin_audit_user');
            $this->forge->addKey('action', false, false, 'idx_admin_audit_action');
            $this->forge->createTable('admin_audit_logs');
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('admin_audit_logs', true);
        $this->forge->dropTable('game_settings', true);
        $this->forge->dropTable('admin_staff', true);
    }
}