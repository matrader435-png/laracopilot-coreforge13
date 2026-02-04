<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Test User Seeder
 * 
 * Creates test users for development/testing
 * DO NOT run in production
 */
class TestUserSeeder extends Seeder
{
    public function run()
    {
        $fdeUnit = DB::table('hierarchy_units')->where('code', 'FDE')->first();
        $regionIsb = DB::table('hierarchy_units')->where('code', 'REG_ISB')->first();
        $schoolIsb = DB::table('hierarchy_units')->where('code', 'SCH_ISB_001')->first();

        if (!$fdeUnit || !$regionIsb || !$schoolIsb) {
            $this->command->error('Hierarchy units not seeded. Run HierarchyUnitSeeder first.');
            return;
        }

        $roles = DB::table('roles')->pluck('id', 'code');

        // Test users
        $users = [
            [
                'name' => 'Super Admin',
                'email' => 'admin@fde.gov.pk',
                'password' => Hash::make('admin123'),
                'status' => 'active',
                'hierarchy_unit_id' => $fdeUnit->id,
                'role_code' => 'SADM'
            ],
            [
                'name' => 'Director QA',
                'email' => 'director@fde.gov.pk',
                'password' => Hash::make('director123'),
                'status' => 'active',
                'hierarchy_unit_id' => $fdeUnit->id,
                'role_code' => 'DAQA'
            ],
            [
                'name' => 'Deputy Director Training',
                'email' => 'ddt@fde.gov.pk',
                'password' => Hash::make('ddt123'),
                'status' => 'active',
                'hierarchy_unit_id' => $fdeUnit->id,
                'role_code' => 'DDT'
            ],
            [
                'name' => 'Assistant Director Data',
                'email' => 'addm@fde.gov.pk',
                'password' => Hash::make('addm123'),
                'status' => 'active',
                'hierarchy_unit_id' => $regionIsb->id,
                'role_code' => 'ADDM'
            ],
            [
                'name' => 'School Head',
                'email' => 'principal@fde.gov.pk',
                'password' => Hash::make('principal123'),
                'status' => 'active',
                'hierarchy_unit_id' => $schoolIsb->id,
                'role_code' => 'SH'
            ],
            [
                'name' => 'Teacher Account',
                'email' => 'teacher@fde.gov.pk',
                'password' => Hash::make('teacher123'),
                'status' => 'active',
                'hierarchy_unit_id' => $schoolIsb->id,
                'role_code' => 'TCH'
            ],
            [
                'name' => 'DPB Member',
                'email' => 'dpb@fde.gov.pk',
                'password' => Hash::make('dpb123'),
                'status' => 'active',
                'hierarchy_unit_id' => $fdeUnit->id,
                'role_code' => 'DPB'
            ],
        ];

        foreach ($users as $userData) {
            $roleCode = $userData['role_code'];
            unset($userData['role_code']);

            $userId = DB::table('users')->insertGetId(array_merge($userData, [
                'email_verified_at' => now(),
                'password_change_required' => false,
                'failed_login_attempts' => 0,
                'two_factor_enabled' => false,
                'created_at' => now(),
                'updated_at' => now()
            ]));

            // Assign role
            if (isset($roles[$roleCode])) {
                DB::table('user_role')->insert([
                    'user_id' => $userId,
                    'role_id' => $roles[$roleCode],
                    'assigned_by' => 1, // System
                    'valid_from' => now(),
                    'valid_to' => null,
                    'assignment_justification' => 'Test user creation',
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now()
                ]);
            }

            // Create hierarchy assignment
            DB::table('user_hierarchy_assignments')->insert([
                'user_id' => $userId,
                'hierarchy_unit_id' => $userData['hierarchy_unit_id'],
                'role_id' => $roles[$roleCode],
                'scope_type' => 'all',
                'assigned_by' => 1,
                'valid_from' => now(),
                'valid_to' => null,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now()
            ]);
        }

        $this->command->info('✅ Test users created successfully');
        $this->command->table(
            ['Email', 'Password', 'Role'],
            [
                ['admin@fde.gov.pk', 'admin123', 'Super Admin'],
                ['director@fde.gov.pk', 'director123', 'Director QA'],
                ['ddt@fde.gov.pk', 'ddt123', 'Deputy Director Training'],
                ['addm@fde.gov.pk', 'addm123', 'Assistant Director Data'],
                ['principal@fde.gov.pk', 'principal123', 'School Head'],
                ['teacher@fde.gov.pk', 'teacher123', 'Teacher'],
                ['dpb@fde.gov.pk', 'dpb123', 'DPB Member'],
            ]
        );
    }
}