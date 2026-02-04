<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Training Types Table (MASTER DATA)
     * 
     * PURPOSE: Government-approved training classifications
     * 
     * SRS 4.3A: MANDATORY CLASSIFICATION
     * 
     * TYPES:
     * 1. Mandatory Induction Program (MIP)
     * 2. CPD – Instructional Excellence
     * 3. CPD – Strategic Leadership
     * 4. Master Trainer CPD
     * 5. External / Partner Training
     * 
     * CRITICAL:
     * - Seeded data (cannot be user-created)
     * - Classification is mandatory for all trainings
     * - Cannot be deleted if referenced
     */
    public function up()
    {
        Schema::create('training_types', function (Blueprint $table) {
            $table->id();
            
            // Type identification
            $table->string('code', 20)->unique()->comment('MIP, CPD_IE, CPD_SL, MT_CPD, EXT');
            $table->string('name', 100)->comment('Full display name');
            $table->text('description')->nullable();
            
            // Classification properties
            $table->boolean('is_mandatory')->default(false)->comment('Required for teacher progression');
            $table->integer('default_credit_hours')->nullable()->comment('Standard credit hours for this type');
            $table->integer('validity_years')->default(5)->comment('Validity period');
            
            // Status
            $table->boolean('is_active')->default(true);
            
            // Metadata
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            
            // Indexes
            $table->index('code');
            $table->index('is_active');
        });

        DB::statement("
            COMMENT ON TABLE training_types IS 'Master table: Government-approved training classifications. Seeded data only.'
        ");
    }

    public function down()
    {
        Schema::dropIfExists('training_types');
    }
};