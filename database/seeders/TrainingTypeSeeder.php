<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Training Type Seeder
 * 
 * PURPOSE: Seed government-approved training classifications
 * 
 * SRS 4.3A: MANDATORY CLASSIFICATION TYPES
 * 
 * CRITICAL: These are master data, not user-created
 */
class TrainingTypeSeeder extends Seeder
{
    /**
     * Seed training types
     */
    public function run()
    {
        $this->command->info('Seeding training types...');

        $trainingTypes = [
            [
                'code' => 'MIP',
                'name' => 'Mandatory Induction Program (MIP)',
                'description' => 'Mandatory training for newly inducted teachers. Required for regularization and career progression.',
                'is_mandatory' => true,
                'default_credit_hours' => 120,
                'validity_years' => 0, // One-time requirement
                'is_active' => true,
                'sort_order' => 1,
                'created_at' => now(),
                'updated_at' => now()
            ],
            [
                'code' => 'CPD_IE',
                'name' => 'CPD – Instructional Excellence',
                'description' => 'Continuous Professional Development focused on teaching methodologies, subject knowledge, and classroom management.',
                'is_mandatory' => false,
                'default_credit_hours' => 30,
                'validity_years' => 5,
                'is_active' => true,
                'sort_order' => 2,
                'created_at' => now(),
                'updated_at' => now()
            ],
            [
                'code' => 'CPD_SL',
                'name' => 'CPD – Strategic Leadership',
                'description' => 'Leadership and management training for senior teachers and school administrators.',
                'is_mandatory' => false,
                'default_credit_hours' => 40,
                'validity_years' => 5,
                'is_active' => true,
                'sort_order' => 3,
                'created_at' => now(),
                'updated_at' => now()
            ],
            [
                'code' => 'MT_CPD',
                'name' => 'Master Trainer CPD',
                'description' => 'Advanced training for teachers who will train other teachers. Includes training methodology and facilitation skills.',
                'is_mandatory' => false,
                'default_credit_hours' => 50,
                'validity_years' => 3,
                'is_active' => true,
                'sort_order' => 4,
                'created_at' => now(),
                'updated_at' => now()
            ],
            [
                'code' => 'EXT',
                'name' => 'External / Partner Training',
                'description' => 'Training provided by external organizations, universities, or international partners. Subject to accreditation verification.',
                'is_mandatory' => false,
                'default_credit_hours' => null, // Varies by program
                'validity_years' => 5,
                'is_active' => true,
                'sort_order' => 5,
                'created_at' => now(),
                'updated_at' => now()
            ]
        ];

        foreach ($trainingTypes as $type) {
            DB::table('training_types')->insert($type);
            $this->command->info("  ✓ {$type['code']}: {$type['name']}");
        }

        $this->command->info('✅ Training types seeded successfully');
        $this->command->newLine();
        
        $this->command->table(
            ['Code', 'Name', 'Mandatory', 'Credit Hours', 'Validity'],
            collect($trainingTypes)->map(fn($t) => [
                $t['code'],
                $t['name'],
                $t['is_mandatory'] ? 'Yes' : 'No',
                $t['default_credit_hours'] ?? 'Varies',
                $t['validity_years'] > 0 ? $t['validity_years'] . ' years' : 'One-time'
            ])
        );
    }
}