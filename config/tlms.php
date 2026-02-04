<?php

return [
    /*
    |--------------------------------------------------------------------------
    | TLMS System Configuration
    |--------------------------------------------------------------------------
    |
    | Government-level configuration for FDE TLMS access control and governance
    |
    */

    'access_control' => [
        'enabled' => true,
        'strict_mode' => env('TLMS_STRICT_ACCESS', true), // Enforce all checks
        'log_all_access' => env('TLMS_LOG_ALL_ACCESS', true),
        'log_denied_only' => env('TLMS_LOG_DENIED_ONLY', false),
    ],

    'hierarchy' => [
        'enabled' => true,
        'enforce_boundaries' => true, // Prevent upward access
        'allow_super_admin_bypass' => true,
        'allow_dpb_read_all' => true,
    ],

    'roles' => [
        'super_admin_code' => 'SADM',
        'dpb_code' => 'DPB',
        'teacher_code' => 'TCH',
        'max_role_assignments_per_user' => 3,
        'require_justification_for_assignment' => true,
        'role_change_cooling_period_days' => 30,
    ],

    'security' => [
        'log_violations' => true,
        'alert_on_high_severity' => true,
        'auto_lock_after_violations' => 5,
        'violation_cooldown_hours' => 24,
    ],

    'audit' => [
        'immutable_after_days' => 30,
        'retention_days' => 2555, // 7 years
        'require_justification_for_exports' => true,
    ],

    'hierarchy_levels' => [
        'L0' => 'System',
        'L1' => 'Federal',
        'L2' => 'Directorate',
        'L3' => 'Training',
        'L4' => 'School',
        'L5' => 'Individual',
    ],

    'hierarchy_types' => [
        'federal' => 'Federal Directorate',
        'regional' => 'Regional Office',
        'district' => 'District Office',
        'school' => 'Educational Institution',
        'training_center' => 'Training Center',
    ],
];