<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RoleSeeder extends Seeder
{
    public function run()
    {
        $roles = [
            [
                'code' => 'SADM',
                'name' => 'Super Admin',
                'official_title' => 'System Administrator',
                'description' => 'Complete system control for configuration and emergency access',
                'hierarchy_level' => 0,
                'max_count' => 3,
                'is_system_role' => true,
                'is_active' => true
            ],
            [
                'code' => 'DAQA',
                'name' => 'Director Academics & Quality Assurance',
                'official_title' => 'Director Academics & Quality Assurance',
                'description' => 'Strategic oversight of training programs and quality',
                'hierarchy_level' => 1,
                'max_count' => 1,
                'is_system_role' => true,
                'is_active' => true
            ],
            [
                'code' => 'DDT',
                'name' => 'Deputy Director Training',
                'official_title' => 'Deputy Director Training',
                'description' => 'Training program management and coordination',
                'hierarchy_level' => 1,
                'max_count' => 5,
                'is_system_role' => true,
                'is_active' => true
            ],
            [
                'code' => 'ADDM',
                'name' => 'Assistant Director – Data Management',
                'official_title' => 'Assistant Director – Data Management',
                'description' => 'Teacher data accuracy and record maintenance',
                'hierarchy_level' => 2,
                'max_count' => 10,
                'is_system_role' => true,
                'is_active' => true
            ],
            [
                'code' => 'ADOps',
                'name' => 'Assistant Director – Operations',
                'official_title' => 'Assistant Director – Operations',
                'description' => 'Operational execution of training activities',
                'hierarchy_level' => 2,
                'max_count' => 10,
                'is_system_role' => true,
                'is_active' => true
            ],
            [
                'code' => 'MTR',
                'name' => 'Master Trainer',
                'official_title' => 'Master Trainer',
                'description' => 'Deliver approved training programs',
                'hierarchy_level' => 3,
                'max_count' => null,
                'is_system_role' => true,
                'is_active' => true
            ],
            [
                'code' => 'SH',
                'name' => 'School Head',
                'official_title' => 'Principal / Vice Principal',
                'description' => 'Manage school-level teacher professional development',
                'hierarchy_level' => 4,
                'max_count' => null,
                'is_system_role' => true,
                'is_active' => true
            ],
            [
                'code' => 'TCH',
                'name' => 'Teacher',
                'official_title' => 'Teacher / Participant',
                'description' => 'Personal professional development tracking',
                'hierarchy_level' => 5,
                'max_count' => null,
                'is_system_role' => true,
                'is_active' => true
            ],
            [
                'code' => 'DPB',
                'name' => 'DPB / IRB Member',
                'official_title' => 'Department Promotion Board Member',
                'description' => 'Verify promotion eligibility and compliance (Read-Only)',
                'hierarchy_level' => 1,
                'max_count' => 15,
                'is_system_role' => true,
                'is_active' => true
            ],
            [
                'code' => 'AISYS',
                'name' => 'AI System Agent',
                'official_title' => 'AI Analytics System',
                'description' => 'Automated analytics and reporting assistance (Non-Human)',
                'hierarchy_level' => 0,
                'max_count' => 1,
                'is_system_role' => true,
                'is_active' => true
            ]
        ];

        foreach ($roles as $role) {
            DB::table('roles')->insert(array_merge($role, [
                'created_at' => now(),
                'updated_at' => now()
            ]));
        }
    }
}