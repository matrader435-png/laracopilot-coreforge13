<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * System User Seeder
 * 
 * Creates two critical system users:
 * 1. Initial Super Admin (placeholder for first human admin)
 * 2. AI System Agent (read-only, auditable, no write permissions)
 */
class SystemUserSeeder extends Seeder
{
    public function run()
    {
        $fdeUnit = DB::table('hierarchy_units')->where('code', 'FDE')->first();

        if (!$fdeUnit) {
            $this->command->error('FDE hierarchy unit not found. Run HierarchyUnitSeeder first.');
            return;
        }

        $roles = DB::table('roles')->pluck('id', 'code');

        // 1. Initial Super Admin (placeholder)
        $superAdminId = DB::table('users')->insertGetId([
            'name' => 'System Administrator',
            'email' => 'admin@fde.gov.pk',
            'password' => Hash::make('ChangeMe@2024'), // MUST be changed on first login
            'status' => 'active',
            'hierarchy_unit_id' => $fdeUnit->id,
            'password_change_required' => true, // Force password change
            'email_verified_at' => now(),
            'failed_login_attempts' => 0,
            'two_factor_enabled' => false,
            'created_at' => now(),
            'updated_at' => now()
        ]);

        // Assign Super Admin role
        DB::table('user_role')->insert([
            'user_id' => $superAdminId,
            'role_id' => $roles['SADM'],
            'assigned_by' => $superAdminId, // Self-assigned (system initialization)
            'valid_from' => now(),
            'valid_to' => null,
            'assignment_justification' => 'Initial system administrator account',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now()
        ]);

        // Hierarchy assignment
        DB::table('user_hierarchy_assignments')->insert([
            'user_id' => $superAdminId,
            'hierarchy_unit_id' => $fdeUnit->id,
            'role_id' => $roles['SADM'],
            'scope_type' => 'all',
            'assigned_by' => $superAdminId,
            'valid_from' => now(),
            'valid_to' => null,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now()
        ]);

        // 2. AI System Agent (read-only)
        $aiAgentId = DB::table('users')->insertGetId([
            'name' => 'AI System Agent',
            'email' => 'ai-agent@system.fde.gov.pk',
            'password' => Hash::make(bin2hex(random_bytes(32))), // Random strong password (not for login)
            'status' => 'active',
            'hierarchy_unit_id' => $fdeUnit->id,
            'password_change_required' => false,
            'email_verified_at' => now(),
            'failed_login_attempts' => 0,
            'two_factor_enabled' => false,
            'created_at' => now(),
            'updated_at' => now()
        ]);

        // Assign AI Agent role
        DB::table('user_role')->insert([
            'user_id' => $aiAgentId,
            'role_id' => $roles['AISYS'],
            'assigned_by' => $superAdminId,
            'valid_from' => now(),
            'valid_to' => null,
            'assignment_justification' => 'AI System Agent for automated operations',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now()
        ]);

        // Hierarchy assignment
        DB::table('user_hierarchy_assignments')->insert([
            'user_id' => $aiAgentId,
            'hierarchy_unit_id' => $fdeUnit->id,
            'role_id' => $roles['AISYS'],
            'scope_type' => 'all',
            'assigned_by' => $superAdminId,
            'valid_from' => now(),
            'valid_to' => null,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now()
        ]);

        $this->command->info('✅ System users created successfully');
        $this->command->warn('⚠️  SECURITY: Change Super Admin password immediately after first login!');
        $this->command->table(
            ['User', 'Email', 'Role', 'Note'],
            [
                [
                    'Super Admin',
                    'admin@fde.gov.pk',
                    'SADM',
                    '🔒 Password: ChangeMe@2024 (MUST CHANGE)'
                ],
                [
                    'AI System Agent',
                    'ai-agent@system.fde.gov.pk',
                    'AISYS',
                    '🤖 Read-only, auditable, no write permissions'
                ],
            ]
        );
    }
}