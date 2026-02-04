<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RolePermissionSeeder extends Seeder
{
    public function run()
    {
        // Get role and permission IDs
        $roles = DB::table('roles')->pluck('id', 'code');
        $permissions = DB::table('permissions')->pluck('id', 'code');

        // Define role-permission mappings
        $mappings = [
            'SADM' => [
                'teachers.view', 'teachers.create', 'teachers.update', 'teachers.delete', 'teachers.export',
                'training.view', 'training.create', 'training.update', 'training.delete', 'training.enroll', 'training.mark_attendance',
                'credits.view', 'credits.award', 'credits.revoke', 'credits.audit',
                'promotions.view', 'promotions.create',
                'audit.view', 'audit.export',
                'system.config', 'system.backup', 'system.users', 'system.roles'
            ],
            'DAQA' => [
                'teachers.view', 'teachers.export',
                'training.view',
                'credits.view', 'credits.audit',
                'promotions.view',
                'audit.view', 'audit.export'
            ],
            'DDT' => [
                'teachers.view',
                'training.view', 'training.create', 'training.update', 'training.enroll', 'training.mark_attendance',
                'credits.view', 'credits.award'
            ],
            'ADDM' => [
                'teachers.view', 'teachers.create', 'teachers.update', 'teachers.export',
                'training.view',
                'credits.view',
                'promotions.view', 'promotions.create'
            ],
            'ADOps' => [
                'teachers.view',
                'training.view', 'training.enroll', 'training.mark_attendance',
                'credits.view'
            ],
            'MTR' => [
                'teachers.view',
                'training.view', 'training.mark_attendance',
                'credits.view'
            ],
            'SH' => [
                'teachers.view',
                'training.view', 'training.enroll',
                'credits.view',
                'promotions.view'
            ],
            'TCH' => [
                'teachers.view_own',
                'training.view',
                'credits.view_own',
                'promotions.view_own'
            ],
            'DPB' => [
                'teachers.view',
                'training.view',
                'credits.view', 'credits.approve', 'credits.audit',
                'promotions.view', 'promotions.verify', 'promotions.approve', 'promotions.reject',
                'audit.view', 'audit.export'
            ],
            'AISYS' => [
                // AI has very limited permissions - mostly aggregated data
                'teachers.view', // Anonymized only
                'training.view',
                'credits.view',
                'audit.view'
            ]
        ];

        foreach ($mappings as $roleCode => $permissionCodes) {
            if (!isset($roles[$roleCode])) {
                continue;
            }

            foreach ($permissionCodes as $permissionCode) {
                if (!isset($permissions[$permissionCode])) {
                    continue;
                }

                DB::table('role_permission')->insert([
                    'role_id' => $roles[$roleCode],
                    'permission_id' => $permissions[$permissionCode],
                    'is_granted' => true,
                    'created_at' => now(),
                    'updated_at' => now()
                ]);
            }
        }
    }
}