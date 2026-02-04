<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\TrainingType;
use App\Models\User;

/**
 * Attendance Threshold Seeder
 * 
 * PURPOSE: Seed default attendance thresholds for training types
 * 
 * THRESHOLDS:
 * - MIP: 100% attendance required (mandatory)
 * - CPD-IE: 75% attendance required
 * - CPD-SL: 80% attendance required
 * - MT-CPD: 90% attendance required (Master Trainers held to higher standard)
 * - EXT: 70% attendance required (external training)
 */
class AttendanceThresholdSeeder extends Seeder
{
    public function run()
    {
        $superAdmin = User::whereHas('roles', function ($query) {
            $query->where('code', 'SADM');
        })->first();

        if (!$superAdmin) {
            $this->command->warn('Super Admin not found. Skipping AttendanceThresholdSeeder.');
            return;
        }

        $trainingTypes = TrainingType::all();

        $thresholds = [
            'MIP' => [
                'minimum_attendance_percentage' => 100.00,
                'minimum_sessions_attended' => null,
                'enforcement_level' => 'strict',
                'description' => 'MIP is mandatory induction. 100% attendance required. No exceptions.'
            ],
            'CPD_IE' => [
                'minimum_attendance_percentage' => 75.00,
                'minimum_sessions_attended' => null,
                'enforcement_level' => 'strict',
                'description' => 'CPD Instructional Excellence requires 75% attendance for certification.'
            ],
            'CPD_SL' => [
                'minimum_attendance_percentage' => 80.00,
                'minimum_sessions_attended' => null,
                'enforcement_level' => 'strict',
                'description' => 'CPD Strategic Leadership requires 80% attendance for certification.'
            ],
            'MT_CPD' => [
                'minimum_attendance_percentage' => 90.00,
                'minimum_sessions_attended' => null,
                'enforcement_level' => 'strict',
                'description' => 'Master Trainer CPD requires 90% attendance. Master Trainers held to higher standard.'
            ],
            'EXT' => [
                'minimum_attendance_percentage' => 70.00,
                'minimum_sessions_attended' => null,
                'enforcement_level' => 'warning',
                'description' => 'External training requires 70% attendance. Enforcement level: warning (warns but allows completion).'
            ]
        ];

        foreach ($trainingTypes as $type) {
            if (isset($thresholds[$type->code])) {
                DB::table('attendance_thresholds')->insert([
                    'training_type_id' => $type->id,
                    'training_id' => null,
                    'minimum_attendance_percentage' => $thresholds[$type->code]['minimum_attendance_percentage'],
                    'minimum_sessions_attended' => $thresholds[$type->code]['minimum_sessions_attended'],
                    'is_active' => true,
                    'enforcement_level' => $thresholds[$type->code]['enforcement_level'],
                    'description' => $thresholds[$type->code]['description'],
                    'created_by_user_id' => $superAdmin->id,
                    'created_at' => now(),
                    'updated_at' => now()
                ]);

                $this->command->info("✅ Attendance threshold created for {$type->code}: {$thresholds[$type->code]['minimum_attendance_percentage']}%");
            }
        }

        $this->command->info('✅ AttendanceThresholdSeeder completed.');
    }
}