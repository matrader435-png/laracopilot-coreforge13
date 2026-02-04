<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Teacher;
use App\Models\User;
use App\Models\HierarchyUnit;
use App\Core\Services\Teacher\TeacherService;

class TeacherSeeder extends Seeder
{
    /**
     * Seed teacher records
     * 
     * CRITICAL:
     * - Uses TeacherService to ensure AGPR validation
     * - Creates initial history records
     * - Comprehensive audit logging
     */
    public function run()
    {
        $this->command->info('Seeding teachers...');

        $admin = User::where('email', 'admin@fde.gov.pk')->first();
        
        if (!$admin) {
            $this->command->error('Admin user not found. Run SystemUserSeeder first.');
            return;
        }

        $schools = HierarchyUnit::where('type', 'school')->get();
        
        if ($schools->isEmpty()) {
            $this->command->error('No schools found. Run HierarchyUnitSeeder first.');
            return;
        }

        // Create 50 sample teachers
        $teacherService = app(TeacherService::class);
        
        $cadreDesignations = [
            'SST' => ['Senior Subject Teacher', 16],
            'EST' => ['Elementary Subject Teacher', 14],
            'JST' => ['Junior Subject Teacher', 12],
            'PST' => ['Primary School Teacher', 9]
        ];

        $agprCounter = 10000;
        $createdCount = 0;

        for ($i = 0; $i < 50; $i++) {
            try {
                $gender = fake()->randomElement(['male', 'female']);
                $dateOfBirth = fake()->dateTimeBetween('-55 years', '-25 years');
                $dateOfJoining = fake()->dateTimeBetween('-20 years', '-1 year');
                
                $cadre = fake()->randomElement(array_keys($cadreDesignations));
                [$designation, $bps] = $cadreDesignations[$cadre];
                
                $school = $schools->random();
                
                $teacher = $teacherService->createTeacher(
                    agprNumber: 'AGPR' . str_pad($agprCounter++, 6, '0', STR_PAD_LEFT),
                    fullName: fake()->name($gender === 'male' ? 'male' : 'female'),
                    fatherName: fake()->name('male'),
                    dateOfBirth: new \DateTime($dateOfBirth->format('Y-m-d')),
                    gender: $gender,
                    initialCadre: $cadre,
                    currentDesignation: $designation,
                    currentBps: $bps,
                    dateOfJoining: new \DateTime($dateOfJoining->format('Y-m-d')),
                    currentSchoolId: $school->id,
                    createdBy: $admin,
                    cnic: fake()->numerify('#####-#######-#'),
                    additionalData: [
                        'mother_name' => fake()->name('female'),
                        'contact_number' => fake()->numerify('03##-#######'),
                        'address' => fake()->address,
                        'highest_qualification' => fake()->randomElement(['BA', 'MA', 'MSc', 'M.Phil']),
                        'professional_qualification' => fake()->randomElement(['B.Ed', 'M.Ed', 'B.T']),
                        'order_number' => 'FDE/EST/' . fake()->year . '/' . fake()->numberBetween(100, 999),
                        'order_date' => $dateOfJoining
                    ]
                );

                $createdCount++;
                
                if ($createdCount % 10 === 0) {
                    $this->command->info("Created {$createdCount} teachers...");
                }
            } catch (\Exception $e) {
                $this->command->error("Failed to create teacher: {$e->getMessage()}");
            }
        }

        $this->command->info("✅ Successfully created {$createdCount} teachers");
        $this->command->info("📊 Statistics:");
        $this->command->table(
            ['Status', 'Count'],
            [
                ['Active', Teacher::active()->count()],
                ['Total', Teacher::count()],
                ['With User Account', Teacher::whereNotNull('user_id')->count()],
                ['Without User Account', Teacher::whereNull('user_id')->count()],
            ]
        );
    }
}