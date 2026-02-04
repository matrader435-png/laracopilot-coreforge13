<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PermissionSeeder extends Seeder
{
    public function run()
    {
        $permissions = [
            // Teachers Module
            ['code' => 'teachers.view', 'module' => 'teachers', 'action' => 'view', 'description' => 'View teacher records', 'requires_hierarchy_check' => true],
            ['code' => 'teachers.view_own', 'module' => 'teachers', 'action' => 'view_own', 'description' => 'View own teacher record', 'requires_hierarchy_check' => false],
            ['code' => 'teachers.create', 'module' => 'teachers', 'action' => 'create', 'description' => 'Create new teacher records', 'requires_hierarchy_check' => true],
            ['code' => 'teachers.update', 'module' => 'teachers', 'action' => 'update', 'description' => 'Update teacher records', 'requires_hierarchy_check' => true],
            ['code' => 'teachers.delete', 'module' => 'teachers', 'action' => 'delete', 'description' => 'Soft delete teacher records', 'requires_hierarchy_check' => true],
            ['code' => 'teachers.export', 'module' => 'teachers', 'action' => 'export', 'description' => 'Export teacher data', 'requires_hierarchy_check' => true],
            
            // Training Module
            ['code' => 'training.view', 'module' => 'training', 'action' => 'view', 'description' => 'View training programs', 'requires_hierarchy_check' => true],
            ['code' => 'training.create', 'module' => 'training', 'action' => 'create', 'description' => 'Create training programs', 'requires_hierarchy_check' => true],
            ['code' => 'training.update', 'module' => 'training', 'action' => 'update', 'description' => 'Update training programs', 'requires_hierarchy_check' => true],
            ['code' => 'training.delete', 'module' => 'training', 'action' => 'delete', 'description' => 'Delete training programs', 'requires_hierarchy_check' => true],
            ['code' => 'training.enroll', 'module' => 'training', 'action' => 'enroll', 'description' => 'Enroll teachers in training', 'requires_hierarchy_check' => true],
            ['code' => 'training.mark_attendance', 'module' => 'training', 'action' => 'mark_attendance', 'description' => 'Mark training attendance', 'requires_hierarchy_check' => true],
            
            // Credits Module
            ['code' => 'credits.view', 'module' => 'credits', 'action' => 'view', 'description' => 'View credit records', 'requires_hierarchy_check' => true],
            ['code' => 'credits.view_own', 'module' => 'credits', 'action' => 'view_own', 'description' => 'View own credit balance', 'requires_hierarchy_check' => false],
            ['code' => 'credits.award', 'module' => 'credits', 'action' => 'award', 'description' => 'Award credits to teachers', 'requires_hierarchy_check' => true],
            ['code' => 'credits.approve', 'module' => 'credits', 'action' => 'approve', 'description' => 'Final approval of credits (DPB only)', 'requires_hierarchy_check' => false],
            ['code' => 'credits.revoke', 'module' => 'credits', 'action' => 'revoke', 'description' => 'Revoke credits (Emergency only)', 'requires_hierarchy_check' => true],
            ['code' => 'credits.audit', 'module' => 'credits', 'action' => 'audit', 'description' => 'Audit credit transactions', 'requires_hierarchy_check' => false],
            
            // Promotions Module
            ['code' => 'promotions.view', 'module' => 'promotions', 'action' => 'view', 'description' => 'View promotion records', 'requires_hierarchy_check' => true],
            ['code' => 'promotions.view_own', 'module' => 'promotions', 'action' => 'view_own', 'description' => 'View own promotion status', 'requires_hierarchy_check' => false],
            ['code' => 'promotions.create', 'module' => 'promotions', 'action' => 'create', 'description' => 'Create promotion applications', 'requires_hierarchy_check' => true],
            ['code' => 'promotions.verify', 'module' => 'promotions', 'action' => 'verify', 'description' => 'Verify promotion eligibility (DPB exclusive)', 'requires_hierarchy_check' => false],
            ['code' => 'promotions.approve', 'module' => 'promotions', 'action' => 'approve', 'description' => 'Approve promotions (DPB exclusive)', 'requires_hierarchy_check' => false],
            ['code' => 'promotions.reject', 'module' => 'promotions', 'action' => 'reject', 'description' => 'Reject promotion applications', 'requires_hierarchy_check' => false],
            
            // Audit Module
            ['code' => 'audit.view', 'module' => 'audit', 'action' => 'view', 'description' => 'View audit logs', 'requires_hierarchy_check' => false],
            ['code' => 'audit.export', 'module' => 'audit', 'action' => 'export', 'description' => 'Export audit logs', 'requires_hierarchy_check' => false],
            
            // System Module
            ['code' => 'system.config', 'module' => 'system', 'action' => 'config', 'description' => 'System configuration', 'requires_hierarchy_check' => false],
            ['code' => 'system.backup', 'module' => 'system', 'action' => 'backup', 'description' => 'System backup', 'requires_hierarchy_check' => false],
            ['code' => 'system.users', 'module' => 'system', 'action' => 'users', 'description' => 'Manage system users', 'requires_hierarchy_check' => false],
            ['code' => 'system.roles', 'module' => 'system', 'action' => 'roles', 'description' => 'Manage roles', 'requires_hierarchy_check' => false],
        ];

        foreach ($permissions as $permission) {
            DB::table('permissions')->insert(array_merge($permission, [
                'is_system_permission' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now()
            ]));
        }
    }
}