<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Trainings Table (OFFICIAL PROGRAM)
     * 
     * PURPOSE: Official training programs
     * 
     * CRITICAL RULES:
     * - Every training MUST have training_type_id (SRS 4.3A)
     * - Published trainings require approval workflow
     * - training_code is system-generated, unique
     * - No deletion (soft delete only)
     * 
     * DOES NOT INCLUDE:
     * - Attendance records (Module 8)
     * - Assessment scores (Module 9)
     * - Credit calculations (Module 7)
     */
    public function up()
    {
        Schema::create('trainings', function (Blueprint $table) {
            $table->id();
            
            // Identification
            $table->string('training_code', 50)->unique()->comment('System-generated unique code (e.g., TRN-2024-001)');
            $table->string('title', 255);
            $table->text('description')->nullable();
            
            // Classification (MANDATORY - SRS 4.3A)
            $table->foreignId('training_type_id')
                ->constrained('training_types')
                ->onDelete('restrict')
                ->comment('MANDATORY: MIP, CPD, etc.');
            
            // Provider
            $table->enum('provider_type', ['internal', 'external', 'partner'])
                ->comment('Who delivers the training');
            $table->string('provider_name', 255)->nullable()->comment('Organization/institution name');
            
            // Accreditation
            $table->enum('accreditation_status', ['accredited', 'pending', 'not_applicable'])->default('not_applicable');
            $table->string('accreditation_body', 255)->nullable();
            $table->text('npst_mapping')->nullable()->comment('Mapping to National Professional Standards for Teachers');
            
            // Delivery mode
            $table->enum('mode', ['in_person', 'online', 'blended'])->default('in_person');
            
            // Duration & Credits
            $table->integer('total_contact_hours')->comment('Total training duration in hours');
            $table->decimal('credit_hour_equivalence', 5, 2)->nullable()->comment('READ-ONLY: Calculated by Credit Module');
            $table->integer('validity_years')->default(5)->comment('How long certification is valid');
            
            // Target audience
            $table->json('target_cadres')->nullable()->comment('Target teacher cadres (SST, EST, JST, PST)');
            $table->integer('max_participants')->nullable()->comment('Maximum enrollment capacity');
            
            // Objectives & Outcomes
            $table->text('learning_objectives')->nullable();
            $table->text('expected_outcomes')->nullable();
            
            // Prerequisites
            $table->text('prerequisites')->nullable();
            
            // Status & Workflow
            $table->enum('status', ['draft', 'pending_approval', 'approved', 'published', 'archived'])->default('draft');
            $table->foreignId('approved_by')->nullable()->constrained('users')->onDelete('restrict');
            $table->timestamp('approved_at')->nullable();
            
            // Audit
            $table->foreignId('created_by_user_id')->constrained('users')->onDelete('restrict');
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->onDelete('restrict');
            
            // Soft delete
            $table->softDeletes();
            $table->timestamps();
            
            // Indexes
            $table->index('training_code');
            $table->index('training_type_id');
            $table->index('status');
            $table->index('provider_type');
            $table->index('created_by_user_id');
        });

        DB::statement("
            COMMENT ON TABLE trainings IS 'Official training programs. Classification (training_type_id) is MANDATORY. Soft delete only.'
        ");

        DB::statement("
            COMMENT ON COLUMN trainings.credit_hour_equivalence IS 'READ-ONLY: Calculated by Credit Ledger Module. Do not update directly.'
        ");
    }

    public function down()
    {
        Schema::dropIfExists('trainings');
    }
};