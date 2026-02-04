<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     * 
     * Order matters:
     * 1. Access Control Foundation (roles, permissions)
     * 2. Organizational Hierarchy
     * 3. System Users (Super Admin, AI Agent)
     * 4. Test Users (development only)
     */
    public function run(): void
    {
        $this->command->info('🚀 Seeding TLMS Database...');

        // Step 1: Access Control Foundation
        $this->command->info('Step 1/4: Seeding Access Control Foundation...');
        $this->call([
            RoleSeeder::class,
            PermissionSeeder::class,
            RolePermissionSeeder::class,
        ]);

        // Step 2: Organizational Hierarchy
        $this->command->info('Step 2/4: Seeding Organizational Hierarchy...');
        $this->call([
            HierarchyUnitSeeder::class,
        ]);

        // Step 3: System Users (REQUIRED)
        $this->command->info('Step 3/4: Creating System Users...');
        $this->call([
            SystemUserSeeder::class,
        ]);

        // Step 4: Test Users (OPTIONAL - development only)
        if (app()->environment('local', 'development')) {
            $this->command->info('Step 4/4: Creating Test Users (development mode)...');
            if ($this->command->confirm('Create test users for development?', true)) {
                $this->call([
                    TestUserSeeder::class,
                ]);
            }
        } else {
            $this->command->warn('⚠️  Skipping test users (production environment)');
        }

        $this->command->info('✅ Database seeding complete!');
        $this->command->table(
            ['Module', 'Status'],
            [
                ['Roles (10)', '✅ Seeded'],
                ['Permissions (30+)', '✅ Seeded'],
                ['Role-Permission Matrix', '✅ Seeded'],
                ['Hierarchy Units', '✅ Seeded'],
                ['System Users (2)', '✅ Created'],
                ['Test Users', app()->environment('local') ? '✅ Optional' : '⊘ Skipped'],
            ]
        );

        $this->command->warn('\n⚠️  IMPORTANT SECURITY NOTES:');
        $this->command->warn('1. Change Super Admin password immediately: admin@fde.gov.pk');
        $this->command->warn('2. AI System Agent is read-only and auditable');
        $this->command->warn('3. All actions are logged to audit_logs table');
        $this->command->warn('4. Review access_logs regularly for security monitoring\n');
    }
}