<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class HierarchyUnitSeeder extends Seeder
{
    public function run()
    {
        // L0 - System Level (not in hierarchy tree)
        // L1 - Federal Level
        $fdeId = DB::table('hierarchy_units')->insertGetId([
            'code' => 'FDE',
            'name' => 'Federal Directorate of Education',
            'type' => 'federal',
            'level' => 1,
            'parent_id' => null,
            'path' => 'FDE',
            'address' => 'G-5/2, Islamabad',
            'contact_phone' => '+92-51-9252252',
            'contact_email' => 'info@fde.gov.pk',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now()
        ]);

        // L2 - Regional Offices
        $regions = [
            ['code' => 'REG_ISB', 'name' => 'Islamabad Regional Office', 'city' => 'Islamabad'],
            ['code' => 'REG_RWP', 'name' => 'Rawalpindi Regional Office', 'city' => 'Rawalpindi'],
        ];

        $regionIds = [];
        foreach ($regions as $region) {
            $regionIds[$region['code']] = DB::table('hierarchy_units')->insertGetId([
                'code' => $region['code'],
                'name' => $region['name'],
                'type' => 'regional',
                'level' => 2,
                'parent_id' => $fdeId,
                'path' => "FDE.{$region['code']}",
                'address' => $region['city'],
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now()
            ]);
        }

        // L3 - Training Centers
        $trainingCenters = [
            ['code' => 'TC_ISB_01', 'name' => 'FDE Training Center Islamabad', 'region' => 'REG_ISB'],
            ['code' => 'TC_RWP_01', 'name' => 'FDE Training Center Rawalpindi', 'region' => 'REG_RWP'],
        ];

        foreach ($trainingCenters as $tc) {
            DB::table('hierarchy_units')->insert([
                'code' => $tc['code'],
                'name' => $tc['name'],
                'type' => 'training_center',
                'level' => 3,
                'parent_id' => $regionIds[$tc['region']],
                'path' => "FDE.{$tc['region']}.{$tc['code']}",
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now()
            ]);
        }

        // L4 - Schools
        $schools = [
            ['code' => 'SCH_ISB_001', 'name' => 'FG High School G-6/1', 'region' => 'REG_ISB'],
            ['code' => 'SCH_ISB_002', 'name' => 'FG High School F-8/1', 'region' => 'REG_ISB'],
            ['code' => 'SCH_ISB_003', 'name' => 'FG Primary School G-7/2', 'region' => 'REG_ISB'],
            ['code' => 'SCH_RWP_001', 'name' => 'FG High School Rawalpindi Cantt', 'region' => 'REG_RWP'],
            ['code' => 'SCH_RWP_002', 'name' => 'FG Middle School Saddar', 'region' => 'REG_RWP'],
        ];

        foreach ($schools as $school) {
            DB::table('hierarchy_units')->insert([
                'code' => $school['code'],
                'name' => $school['name'],
                'type' => 'school',
                'level' => 4,
                'parent_id' => $regionIds[$school['region']],
                'path' => "FDE.{$school['region']}.{$school['code']}",
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now()
            ]);
        }
    }
}